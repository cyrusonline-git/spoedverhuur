<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Medewerker;
use App\Models\Ruiling;
use App\Services\Ruilen;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Beheer: alle ruilingen met filters, terugdraaien (bevestigd) en afwijzen (open). */
class RuilBeheerController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->input('status', '');
        $medewerkerId = (int) $request->input('medewerker', 0);
        $van = (string) $request->input('van', '');
        $tm = (string) $request->input('tm', '');

        $q = Ruiling::with(['dienst.week', 'dienst.soort', 'tegenDienst.week', 'tegenDienst.soort', 'van', 'naar', 'aangevraagdDoor'])->orderBy('created_at', 'desc');
        if ($status !== '' && isset(Ruiling::STATUSSEN[$status])) {
            $q->where('status', $status);
        }
        if ($medewerkerId) {
            $q->where(fn ($w) => $w->where('van_medewerker_id', $medewerkerId)->orWhere('naar_medewerker_id', $medewerkerId));
        }
        if ($van !== '' && strtotime($van)) {
            $q->whereDate('created_at', '>=', $van);
        }
        if ($tm !== '' && strtotime($tm)) {
            $q->whereDate('created_at', '<=', $tm);
        }
        $ruilingen = $q->paginate(50)->withQueryString();

        $stats = [];
        foreach (Ruiling::STATUSSEN as $slug => $label) {
            $stats[$slug] = 0;
        }
        foreach (Ruiling::selectRaw('status, count(*) as n')->groupBy('status')->get() as $rij) {
            $stats[$rij->status] = (int) $rij->n;
        }

        return view('admin.ruilingen.index', [
            'ruilingen' => $ruilingen,
            'stats' => $stats,
            'totaal' => array_sum($stats),
            'medewerkers' => Medewerker::orderBy('naam')->get(),
            'filter' => ['status' => $status, 'medewerker' => $medewerkerId, 'van' => $van, 'tm' => $tm],
            'service' => app(Ruilen::class),
        ]);
    }

    public function terugdraai(Request $request, Ruiling $ruiling)
    {
        $data = $request->validate(['reden' => 'required|string|min:3|max:500'], ['reden.required' => 'Geef een reden op voor het terugdraaien.', 'reden.min' => 'Geef een reden op voor het terugdraaien.']);
        try {
            app(Ruilen::class)->terugdraaien($ruiling, $this->naam(), trim($data['reden']));
        } catch (ValidationException $e) {
            return back()->with('fout', $this->fout($e));
        }

        return back()->with('ok', 'Ruiling #'.$ruiling->id.' teruggedraaid; het rooster staat weer zoals ervoor en beide partijen krijgen een mail.');
    }

    public function afwijs(Request $request, Ruiling $ruiling)
    {
        $reden = trim((string) $request->input('reden', ''));
        try {
            app(Ruilen::class)->afwijzen($ruiling, $this->naam().' (beheer)', $reden ?: null);
        } catch (ValidationException $e) {
            return back()->with('fout', $this->fout($e));
        }

        return back()->with('ok', 'Ruilverzoek #'.$ruiling->id.' afgewezen; de aanvrager krijgt een mail.');
    }

    /** Noodruil (Wim 11-12-2026): beheerder wisselt direct een dienst tussen twee mensen, zonder bevestiging. */
    public function direct()
    {
        return view('admin.ruilingen.direct', [
            'medewerkers' => Medewerker::where('actief', true)->orderBy('naam')->get(),
            'dagNamen' => array_combine(range(1, 7), array_map(fn ($d) => \App\Services\Weekindeling::dagNaam($d), range(1, 7))),
        ]);
    }

    public function directOpslaan(Request $request)
    {
        $data = $request->validate([
            'dienst_id' => 'required|integer',
            'type' => 'required|string',
            'naar_medewerker_id' => 'required|integer',
            'tegen_dienst_id' => 'nullable|integer',
            'dagen_van' => 'nullable|integer|min:1|max:7',
            'dagen_tm' => 'nullable|integer|min:1|max:7',
            'opmerking' => 'required|string|min:3|max:1000',
        ], [
            'dienst_id.required' => 'Kies de dienst die gewisseld moet worden.',
            'naar_medewerker_id.required' => 'Kies wie de dienst overneemt.',
            'opmerking.required' => 'Vul de reden van de noodruil in.',
            'opmerking.min' => 'Vul de reden van de noodruil in.',
        ]);
        try {
            $r = app(Ruilen::class)->directDoorBeheerder($data, $this->naam());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('admin.ruilingen')->with('ok', 'Noodruil #'.$r->id.' doorgevoerd: '.app(Ruilen::class)->omschrijving($r).'. Het rooster is aangepast en beide medewerkers krijgen een mail.');
    }

    private function naam(): string
    {
        return core_gebruiker()['name'] ?? 'beheerder';
    }

    private function fout(ValidationException $e): string
    {
        return implode(' ', array_map(fn ($m) => implode(' ', (array) $m), $e->errors()));
    }
}
