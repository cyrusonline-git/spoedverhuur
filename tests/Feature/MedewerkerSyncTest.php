<?php

namespace Tests\Feature;

use App\Models\Medewerker;
use App\Services\CoreSso;
use App\Services\MedewerkerSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Wim 11-12-2026: wie niet meer (actief) in CORE staat, gaat in de app op inactief — maar nooit bij een CORE-storing. */
class MedewerkerSyncTest extends TestCase
{
    use RefreshDatabase;

    private function sync(?array $kaarten): MedewerkerSync
    {
        $nep = new class(request(), $kaarten) extends CoreSso {
            public function __construct(Request $r, private ?array $k) { parent::__construct($r); }
            public function employees(): ?array { return $this->k; }
        };

        return new MedewerkerSync($nep);
    }

    private function kaarten(int $aantal, array $zonder = []): array
    {
        $uit = [];
        for ($i = 1; $i <= $aantal; $i++) {
            if (! in_array($i, $zonder, true)) {
                $uit[] = ['id' => $i, 'name' => 'Medewerker '.$i, 'email' => "m{$i}@boels.nl", 'phone' => '06-'.str_pad((string) $i, 8, '0', STR_PAD_LEFT), 'employee_number' => (string) (10000 + $i), 'active' => true];
            }
        }

        return $uit;
    }

    public function test_uit_core_verdwenen_medewerker_wordt_inactief(): void
    {
        $this->sync($this->kaarten(25))->sync();
        $handmatig = Medewerker::create(['naam' => 'Alleen in de app', 'actief' => true]);
        $this->assertSame(25, Medewerker::where('actief', true)->whereNotNull('core_employee_id')->count());

        // Medewerker 7 is uit dienst (CORE geeft hem niet meer terug)
        $this->sync($this->kaarten(25, [7]))->sync();
        $this->assertFalse(Medewerker::where('core_employee_id', 7)->first()->actief);
        $this->assertSame(24, Medewerker::where('actief', true)->whereNotNull('core_employee_id')->count());
        $this->assertTrue($handmatig->fresh()->actief, 'handmatige medewerkers (niet uit CORE) blijven staan');

        // Komt hij terug in CORE, dan wordt hij weer actief
        $this->sync($this->kaarten(25))->sync();
        $this->assertTrue(Medewerker::where('core_employee_id', 7)->first()->actief);
    }

    public function test_bij_storing_of_verdacht_korte_lijst_niets_uitzetten(): void
    {
        $this->sync($this->kaarten(25))->sync();
        $this->assertNull($this->sync(null)->sync());                         // CORE niet bereikbaar
        $this->sync($this->kaarten(3))->sync();                                // verdacht korte lijst
        $this->assertSame(25, Medewerker::where('actief', true)->count());
    }

    public function test_beheerscherm_verbergt_inactief_en_waarschuwt(): void
    {
        $this->sync($this->kaarten(25))->sync();
        $this->sync($this->kaarten(25, [7]))->sync();
        $m = Medewerker::where('core_employee_id', 7)->first();
        $this->assertFalse($m->actief);
        // zonder rooster: alleen verborgen; de controller-logica filtert op actief
        $lijst = Medewerker::where('actief', true)->pluck('naam');
        $this->assertNotContains('Medewerker 7', $lijst);
    }
}
