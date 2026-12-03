@extends('mulch.layout')
@section('title', 'Тепло- та вологоперенесення з мульчею')

@php
    $f = function ($name, $label, $step = 'any', $unit = '', $ph = '') use ($in) {
        return '<div class="col-6 col-md-3"><label class="form-label">' . $label . ($unit ? ' <span class="text-muted">[' . $unit . ']</span>' : '') . '</label>'
            . '<input type="number" step="' . $step . '" name="' . $name . '" value="' . e($in[$name] ?? '') . '" placeholder="' . e($ph) . '" class="form-control form-control-sm"></div>';
    };
    $chk = function ($name, $label) use ($in) {
        return '<div class="col-6 col-md-3 d-flex align-items-end"><div class="form-check">'
            . '<input type="hidden" name="' . $name . '" value="0">'
            . '<input class="form-check-input" type="checkbox" name="' . $name . '" value="1" id="' . $name . '"' . (!empty($in[$name]) ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="' . $name . '">' . $label . '</label></div></div>';
    };
@endphp

@section('content')
    <h1 class="h3 mb-2">Сумісне тепло- та вологоперенесення у ґрунті під шаром мульчі</h1>
    <p class="text-muted mb-1">
        C<sub>s</sub>(θ) ∂T/∂t = ∂/∂x(λ<sub>s</sub>(θ) ∂T/∂x) − ρ<sub>w</sub>c<sub>w</sub> u ∂T/∂x, &nbsp;
        C(h) ∂h/∂t = ∂/∂x[K(h,T)(∂h/∂x − 1)], &nbsp; x ∈ (0, L), вісь x — вниз, x = 0 — поверхня ґрунту.
    </p>
    <p class="text-muted small mb-1">
        <b>Балансові умови</b> (модель статті): шар мульчі не входить в область, на x = 0 —
        λ<sub>s</sub> ∂T/∂x = (T(0,t) − T<sub>a</sub>)/R<sub>T</sub>, R<sub>T</sub> = 1/α + L<sub>m</sub>/λ<sub>m</sub>(φ<sub>m</sub>, T̄);
        q<sub>w</sub> = ρ<sub>sv</sub>(T̄)[φ<sub>a</sub> − H<sub>r</sub>(h(0), T̄)] / (ρ<sub>w</sub>(r<sub>a</sub> + r<sub>m</sub>)).
    </p>
    <p class="text-muted small">
        <b>Шар мульчі в області (еталон)</b>: x ∈ (−L<sub>m</sub>, L), у мульчі — ізотерма сорбції Освіна, перенесення води лише парою
        (дифузія з урахуванням пористості й звивистості), λ<sub>m</sub>(φ, T), теплоємність ρ<sub>b</sub>(c<sub>сух</sub> + X c<sub>w</sub>);
        на зовнішній поверхні мульчі — α(T − T<sub>a</sub>) і випаровування через r<sub>a</sub>. Показники порівнюються на поверхні ґрунту x = 0.
    </p>

    @if ($errs)
        <div class="alert alert-danger">@foreach ($errs as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="get" action="{{ route('coupled.mulch') }}" class="card card-body mb-4" id="runForm">
        <input type="hidden" name="run" value="1">
        <h2 class="h6 text-uppercase text-muted">Мульча</h2>
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-3">
                <label class="form-label">Матеріал</label>
                <select name="material" class="form-select form-select-sm">
                    @foreach ($materials as $k => $m)
                        <option value="{{ $k }}" @selected($in['material'] === $k)>{{ $m['label'] }}</option>
                    @endforeach
                </select>
            </div>
            {!! $f('L_cm', 'Товщина L<sub>m</sub>', '0.1', 'см') !!}
            {!! $f('phi_m0', 'Початкова відносна вологість у мульчі (еталон)') !!}
            {!! $chk('variable', 'λ<sub>m</sub> залежить від T') !!}
            @php $mh = $heat[$in['material']] ?? $heat['straw']; @endphp
            {!! $f('rho_m', 'Насипна густина мульчі', 'any', 'кг/м³', 'за матеріалом: ' . $mh['rho']) !!}
            {!! $f('c_m', 'Питома теплоємність сухої мульчі', 'any', 'Дж/(кг·К)', 'за матеріалом: ' . $mh['c']) !!}
            {!! $f('ne_m', 'Елементів у шарі мульчі (еталон)', '1') !!}
            {!! $chk('with_bare', 'Додати розрахунок без мульчі (повільно)') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Ґрунт (ван Генухтен – Муалем)</h2>
        <div class="row g-2 mb-3">
            {!! $f('thr', 'θ<sub>r</sub>') !!}
            {!! $f('ths', 'θ<sub>s</sub>') !!}
            {!! $f('a', 'α<sub>vG</sub>', 'any', 'м⁻¹') !!}
            {!! $f('n', 'n') !!}
            {!! $f('Ks_md', 'K<sub>s</sub>', 'any', 'м/добу') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Атмосфера</h2>
        <div class="row g-2 mb-3">
            {!! $f('Ta_mean', 'Середня T<sub>a</sub>', 'any', '°C') !!}
            {!! $f('Ta_amp', 'Амплітуда T<sub>a</sub>', 'any', '°C') !!}
            {!! $f('phi_mean', 'Середня φ<sub>a</sub>') !!}
            {!! $f('phi_amp', 'Амплітуда φ<sub>a</sub>') !!}
            {!! $f('alpha', 'α (тепловіддача)', 'any', 'Вт/(м²·К)') !!}
            {!! $f('ra', 'r<sub>a</sub> (аеродинамічний опір)', 'any', 'с/м') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Початкові й граничні умови</h2>
        <div class="row g-2 mb-3">
            {!! $f('h_top0', 'Початковий напір на поверхні (h = h₀ + x)', 'any', 'м') !!}
            {!! $f('T_top0', 'Початкова T на поверхні', 'any', '°C') !!}
            {!! $f('T_grad', 'Початковий градієнт T', 'any', 'К/м') !!}
            {!! $f('h_bottom', 'Напір на нижній межі', 'any', 'м') !!}
            {!! $f('T_bottom', 'T на нижній межі', 'any', '°C') !!}
            {!! $f('depth', 'Товщина шару ґрунту L', 'any', 'м') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Сітка і час</h2>
        <div class="row g-2 mb-3">
            {!! $f('ne', 'Елементів у ґрунті', '1') !!}
            {!! $f('dt_max', 'Максимальний крок', 'any', 'с') !!}
            {!! $f('days', 'Тривалість', '0.25', 'діб') !!}
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" id="runBtn">Розрахувати</button>
            <a class="btn btn-outline-secondary" href="{{ route('coupled.mulch') }}">Скинути</a>
        </div>
    </form>

    @if ($r)
        <h2 class="h5">Результати <span class="text-muted small">· {{ number_format($r['cpu'], 1) }} с</span></h2>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered align-middle small">
                <thead class="table-light"><tr>
                    <th>Варіант</th><th>E, мм</th><th>E за 1-шу добу, мм</th><th>T(0) min…max, °C</th><th>A₅, K</th>
                    <th>T поверхні мульчі, °C</th><th>θ(0) кінц.</th><th>θ(1 см) кінц.</th><th>Кроків / ітер.</th><th>Похибка балансу</th><th>с</th>
                </tr></thead>
                <tbody>
                @foreach ($r['runs'] as $k => $run)
                    @php $m = $run['metrics']; @endphp
                    <tr>
                        <td>{{ $methods[$k] }}</td>
                        <td>{{ number_format($m['E'], 3) }}</td>
                        <td>{{ number_format($m['E1'], 3) }}</td>
                        <td>{{ number_format($m['T0min'], 2) }}…{{ number_format($m['T0max'], 2) }}</td>
                        <td>{{ number_format($m['A5'], 2) }}</td>
                        <td>{{ $m['Tmmin'] !== null ? number_format($m['Tmmin'], 1) . '…' . number_format($m['Tmmax'], 1) : '—' }}</td>
                        <td>{{ number_format($m['theta0'], 4) }}</td>
                        <td>{{ number_format($m['theta1'], 4) }}</td>
                        <td>{{ $m['steps'] }} / {{ number_format($m['it'], 2) }}</td>
                        <td>{{ sprintf('%.1e', $m['mb_rel']) }}</td>
                        <td>{{ number_format($m['cpu'], 1) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="text-muted small">T(0), A₅ — температура поверхні ґрунту та розмах коливань на глибині 5 см протягом останньої доби.
                E — випаровування в атмосферу; для еталона це потік із зовнішньої поверхні мульчі, тож він враховує й зміну запасу води в самій мульчі.</div>
        </div>

        <div class="row g-3">
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Сумарне випаровування в атмосферу</h2><div class="chart-box"><canvas id="cE"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Інтенсивність випаровування</h2><div class="chart-box"><canvas id="cR"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура поверхні ґрунту T(0, t)</h2><div class="chart-box"><canvas id="cT0"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура на глибині 5 см</h2><div class="chart-box"><canvas id="cT5"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Вологість на глибині 1 см</h2><div class="chart-box"><canvas id="cW"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Кінцеві профілі вологості ґрунту (0–30 см)</h2><div class="chart-box"><canvas id="cP"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Кінцеві профілі температури (з мульчею, x &lt; 0)</h2><div class="chart-box"><canvas id="cQ"></canvas></div></div></div>
        </div>
    @endif
@endsection

@push('scripts')
<script>
document.getElementById('runForm').addEventListener('submit', function () {
    const b = document.getElementById('runBtn');
    b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Рахую…';
});
</script>
@if ($r)
@include('mulch._charts')
<script>
const S = @json($s);
const M = @json($methods);
const keys = Object.keys(S.evap);
const dash = { balance: [], resolved: [6, 4], bare: [2, 3] };
const ds = (src, extra = {}) => keys.map(k => Object.assign({ label: M[k], data: xy(src[k], 0, 1), borderDash: dash[k] }, extra));
lineChart('cE', ds(S.evap), 'час, діб', 'мм');
lineChart('cR', ds(S.rate), 'час, діб', 'мм/добу');
lineChart('cT0', [{ label: 'Tₐ', data: xy(S.Ta, 0, 1), borderColor: '#9ca3af', borderDash: [6, 4] }].concat(ds(S.T0)), 'час, діб', '°C');
lineChart('cT5', ds(S.T5), 'час, діб', '°C');
lineChart('cW', ds(S.th1), 'час, діб', 'θ');
lineChart('cP', keys.map(k => ({ label: M[k], data: S.prof[k].map(r => ({ x: r[0], y: r[1] })), borderDash: dash[k] })),
    'об’ємна вологість θ', 'глибина, см', { y: { reverse: true, min: 0, max: 30 } });
lineChart('cQ', keys.map(k => ({ label: M[k], data: S.tprof[k].map(r => ({ x: r[0], y: r[1] })), borderDash: dash[k] })),
    'T, °C', 'x, см', { y: { reverse: true, max: 30 } });
</script>
@endif
@endpush
