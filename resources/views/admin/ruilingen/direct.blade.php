@extends('layouts.app')
@section('titel', 'Noodruil')
@section('inhoud')
@php($type = old('type', 'overname'))
<div class="page-header mb-3">
    <h1><i class="bi bi-lightning-charge me-2 text-danger"></i>Noodruil</h1>
    <p>Alleen voor noodsituaties: je wisselt als beheerder direct een dienst tussen twee medewerkers, <strong>zonder bevestiging</strong>. Het rooster past zich meteen aan en beide medewerkers krijgen een mail met de reden.</p>
</div>

@if($errors->any())
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-2"></i><strong>De noodruil is niet doorgevoerd:</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="row">
    <div class="col-lg-8">
        <div class="card border-danger">
            <div class="card-body">
                <form method="post" action="{{ route('admin.ruilingen.direct.opslaan') }}" id="noodform">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">1. Medewerker die de dienst nu heeft</label>
                        <select id="van_id" class="form-select" data-old="{{ old('van_id') }}" name="van_id">
                            <option value="">— kies een medewerker —</option>
                            @foreach($medewerkers as $m)<option value="{{ $m->id }}" {{ (int) old('van_id') === $m->id ? 'selected' : '' }}>{{ $m->naam }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">2. Welke dienst</label>
                        <select name="dienst_id" id="dienst_id" class="form-select" data-old="{{ old('dienst_id') }}">
                            <option value="">— kies eerst een medewerker —</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">3. Wat moet er gebeuren?</label>
                        <div class="list-group">
                            <label class="list-group-item d-flex gap-3"><input type="radio" name="type" value="overname" class="form-check-input flex-shrink-0 type-radio" {{ $type === 'overname' ? 'checked' : '' }}><span><strong>Overname</strong> <span class="text-muted">— de ander neemt de hele dienst over.</span></span></label>
                            <label class="list-group-item d-flex gap-3"><input type="radio" name="type" value="ruil" class="form-check-input flex-shrink-0 type-radio" {{ $type === 'ruil' ? 'checked' : '' }}><span><strong>Ruilen</strong> <span class="text-muted">— twee diensten wisselen van eigenaar.</span></span></label>
                            <label class="list-group-item d-flex gap-3"><input type="radio" name="type" value="deel" class="form-check-input flex-shrink-0 type-radio" {{ $type === 'deel' ? 'checked' : '' }}><span><strong>Dagen</strong> <span class="text-muted">— de ander neemt een deel van de dagen over.</span></span></label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">4. Wie neemt de dienst over</label>
                        <select name="naar_medewerker_id" id="naar_id" class="form-select">
                            <option value="">— kies een medewerker —</option>
                            @foreach($medewerkers as $m)<option value="{{ $m->id }}" {{ (int) old('naar_medewerker_id') === $m->id ? 'selected' : '' }}>{{ $m->naam }}{{ $m->emailEffectief() ? '' : ' (geen e-mail bekend)' }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3" id="blok-tegen">
                        <label class="form-label fw-semibold">Tegendienst <span class="text-muted fw-normal">(die gaat naar de eerste medewerker)</span></label>
                        <select name="tegen_dienst_id" id="tegen_dienst_id" class="form-select" data-old="{{ old('tegen_dienst_id') }}">
                            <option value="">— kies eerst wie overneemt —</option>
                        </select>
                    </div>
                    <div class="mb-3" id="blok-deel">
                        <label class="form-label fw-semibold">Welke dagen gaan over?</label>
                        <div class="row g-2">
                            <div class="col-sm-6"><div class="input-group"><span class="input-group-text">van</span>
                                <select name="dagen_van" id="dagen_van" class="form-select">@foreach($dagNamen as $nr => $naam)<option value="{{ $nr }}" {{ (int) old('dagen_van', 6) === $nr ? 'selected' : '' }}>{{ $naam }}</option>@endforeach</select></div></div>
                            <div class="col-sm-6"><div class="input-group"><span class="input-group-text">t/m</span>
                                <select name="dagen_tm" id="dagen_tm" class="form-select">@foreach($dagNamen as $nr => $naam)<option value="{{ $nr }}" {{ (int) old('dagen_tm', 7) === $nr ? 'selected' : '' }}>{{ $naam }}</option>@endforeach</select></div></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Reden <span class="text-danger">*</span></label>
                        <textarea name="opmerking" class="form-control" rows="2" maxlength="1000" required placeholder="Bijv. ziek gemeld, niet bereikbaar">{{ old('opmerking') }}</textarea>
                        <div class="form-text">Gaat mee in de mail aan beide medewerkers en in het logboek.</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-danger"><i class="bi bi-lightning-charge me-1"></i>Direct doorvoeren</button>
                        <a href="{{ route('admin.ruilingen') }}" class="btn btn-light">Annuleren</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-4 mt-3 mt-lg-0">
        <div class="card"><div class="card-body small">
            <p class="mb-2"><i class="bi bi-info-circle me-1 text-boels"></i>Open ruilverzoeken op deze dienst(en) vervallen automatisch.</p>
            <p class="mb-0">Verkeerd gegaan? Draai de noodruil terug via <em>Ruilingen beheren</em>; het rooster staat dan weer zoals ervoor.</p>
        </div></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var url = '{{ route('ruilen.diensten-van', ['medewerker' => '__ID__']) }}';
    var grenzen = {};
    function laad(id, select, leeg, cb) {
        select.innerHTML = '<option value="">' + (id ? 'laden…' : leeg) + '</option>';
        if (!id) { return; }
        fetch(url.replace('__ID__', id), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                select.innerHTML = '';
                var o0 = document.createElement('option'); o0.value = '';
                o0.textContent = data.diensten.length ? '— kies een dienst —' : 'Geen toekomstige diensten';
                select.appendChild(o0);
                var oud = select.getAttribute('data-old') || '';
                data.diensten.forEach(function (d) {
                    grenzen[d.id] = [d.dag_van, d.dag_tm];
                    var o = document.createElement('option'); o.value = d.id; o.textContent = d.label;
                    if (String(d.id) === oud) { o.selected = true; }
                    select.appendChild(o);
                });
                select.setAttribute('data-old', '');
                if (cb) { cb(); }
            })
            .catch(function () { select.innerHTML = '<option value="">Ophalen mislukt; probeer opnieuw</option>'; });
    }
    function type() { var r = document.querySelector('.type-radio:checked'); return r ? r.value : 'overname'; }
    function toon() {
        document.getElementById('blok-tegen').style.display = type() === 'ruil' ? '' : 'none';
        document.getElementById('blok-deel').style.display = type() === 'deel' ? '' : 'none';
        beperk();
    }
    function beperk() {
        var g = grenzen[document.getElementById('dienst_id').value] || [1, 7];
        ['dagen_van', 'dagen_tm'].forEach(function (id) {
            var s = document.getElementById(id);
            Array.prototype.forEach.call(s.options, function (o) { var n = parseInt(o.value, 10); o.disabled = n < g[0] || n > g[1]; });
            var v = parseInt(s.value, 10);
            if (v < g[0]) { s.value = String(g[0]); }
            if (v > g[1]) { s.value = String(g[1]); }
        });
    }
    var van = document.getElementById('van_id'), dienst = document.getElementById('dienst_id');
    var naar = document.getElementById('naar_id'), tegen = document.getElementById('tegen_dienst_id');
    van.addEventListener('change', function () { laad(van.value, dienst, '— kies eerst een medewerker —', beperk); });
    naar.addEventListener('change', function () { laad(naar.value, tegen, '— kies eerst wie overneemt —'); });
    dienst.addEventListener('change', beperk);
    document.querySelectorAll('.type-radio').forEach(function (r) { r.addEventListener('change', toon); });
    if (van.value) { laad(van.value, dienst, '', beperk); }
    if (naar.value) { laad(naar.value, tegen, ''); }
    toon();
})();
</script>
@endpush
