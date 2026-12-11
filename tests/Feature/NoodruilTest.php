<?php

namespace Tests\Feature;

use App\Models\Dienst;
use App\Models\DienstSoort;
use App\Models\Medewerker;
use App\Models\RoosterWeek;
use App\Models\Ruiling;
use App\Models\Toewijzing;
use App\Services\Ruilen;
use App\Services\Toewijzingen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Wim 11-12-2026: noodruil — beheerder wisselt direct, zonder bevestiging; alleen de beheerdersrol. */
class NoodruilTest extends TestCase
{
    use RefreshDatabase;

    private function opzet(): array
    {
        $a = Medewerker::create(['naam' => 'Anne Vasseur', 'email' => 'a@boels.nl', 'actief' => true]);
        $b = Medewerker::create(['naam' => 'Daniel Marques', 'email' => 'b@boels.nl', 'actief' => true]);
        $s = DienstSoort::create(['naam' => 'Spoedverhuur 1e lijns', 'volgorde' => 0]);
        $volgende = now('Europe/Amsterdam')->addWeek();
        $over2 = now('Europe/Amsterdam')->addWeeks(2);
        $w1 = RoosterWeek::voor((int) $volgende->isoFormat('GGGG'), (int) $volgende->isoWeek());
        $w2 = RoosterWeek::voor((int) $over2->isoFormat('GGGG'), (int) $over2->isoWeek());
        $d1 = Dienst::create(['rooster_week_id' => $w1->id, 'dienst_soort_id' => $s->id, 'medewerker_id' => $a->id]);
        $d2 = Dienst::create(['rooster_week_id' => $w2->id, 'dienst_soort_id' => $s->id, 'medewerker_id' => $b->id]);
        app(Toewijzingen::class)->herbereken($w1);
        app(Toewijzingen::class)->herbereken($w2);

        return [$a, $b, $d1, $d2];
    }

    public function test_overname_direct_bevestigd_en_in_rooster(): void
    {
        [$a, $b, $d1] = $this->opzet();
        $open = Ruiling::create(['type' => 'overname', 'dienst_id' => $d1->id, 'van_medewerker_id' => $a->id, 'naar_medewerker_id' => $b->id, 'status' => 'aangevraagd', 'aangevraagd_door_id' => $a->id, 'token' => 'x']);

        $r = app(Ruilen::class)->directDoorBeheerder(['dienst_id' => $d1->id, 'type' => 'overname', 'naar_medewerker_id' => $b->id, 'opmerking' => 'Anne ziek'], 'Wim');

        $this->assertSame('bevestigd', $r->status);
        $this->assertStringContainsString('noodruil', $r->afgehandeld_door);
        $this->assertSame('ingetrokken', $open->fresh()->status, 'open verzoek op dezelfde dienst vervalt');
        $ids = Toewijzing::where('dienst_id', $d1->id)->pluck('medewerker_id')->unique()->values()->all();
        $this->assertSame([$b->id], $ids, 'rooster staat direct op de nieuwe naam');
    }

    public function test_ruil_wisselt_beide_diensten(): void
    {
        [$a, $b, $d1, $d2] = $this->opzet();
        app(Ruilen::class)->directDoorBeheerder(['dienst_id' => $d1->id, 'type' => 'ruil', 'naar_medewerker_id' => $b->id, 'tegen_dienst_id' => $d2->id, 'opmerking' => 'nood'], 'Wim');
        $this->assertSame([$b->id], Toewijzing::where('dienst_id', $d1->id)->pluck('medewerker_id')->unique()->values()->all());
        $this->assertSame([$a->id], Toewijzing::where('dienst_id', $d2->id)->pluck('medewerker_id')->unique()->values()->all());
    }

    public function test_reden_verplicht(): void
    {
        [, $b, $d1] = $this->opzet();
        $this->expectException(ValidationException::class);
        app(Ruilen::class)->directDoorBeheerder(['dienst_id' => $d1->id, 'type' => 'overname', 'naar_medewerker_id' => $b->id, 'opmerking' => ' '], 'Wim');
    }

    public function test_alleen_beheerdersrol(): void
    {
        foreach (['admin.ruilingen.direct', 'admin.ruilingen.direct.opslaan'] as $naam) {
            $this->assertContains('rol:admin', Route::getRoutes()->getByName($naam)->gatherMiddleware());
        }
    }
}
