@extends('mulch.layout')
@section('title', 'Тепло- та вологоперенесення без мульчі')

@php
    $f = function ($name, $label, $step = 'any', $unit = '') use ($in) {
        return '<div class="col-6 col-md-3"><label class="form-label">' . $label . ($unit ? ' <span class="text-muted">[' . $unit . ']</span>' : '') . '</label>'
            . '<input type="number" step="' . $step . '" name="' . $name . '" value="' . e($in[$name]) . '" class="form-control form-control-sm"></div>';
    };
@endphp

@section('content')
    <h1 class="h3 mb-2">Сумісне тепло- та вологоперенесення у ґрунті без мульчі</h1>
    <p class="text-muted mb-1">
        C<sub>s</sub>(θ) ∂T/∂t = ∂/∂x(λ<sub>s</sub>(θ) ∂T/∂x) − ρ<sub>w</sub>c<sub>w</sub> u ∂T/∂x, &nbsp;
        C(h) ∂h/∂t = ∂/∂x[K(h,T)(∂h/∂x − 1)], &nbsp; u = −K(∂h/∂x − 1), &nbsp; x ∈ (0, L), вісь x — вниз.
    </p>
    <p class="text-muted small">
        На поверхні — умови третього роду (статті (3.23), (3.24) при L<sub>m</sub> = 0):
        λ<sub>s</sub> ∂T/∂x|<sub>0</sub> = α (T(0,t) − T<sub>a</sub>), &nbsp;
        випаровування q<sub>w</sub> = ρ<sub>sv</sub>(T̄)[φ<sub>a</sub> − H<sub>r</sub>(h(0), T̄)] / (ρ<sub>w</sub> r<sub>a</sub>);
        на нижній межі T = T<sub>b</sub>, h = h<sub>b</sub>. Ван Генухтен – Муалем з паровою провідністю, λ<sub>s</sub>(θ) за Chung–Horton.
        МСЕ з квадратичними елементами, Кранк–Ніколсон, модифікований метод Пікара (змішана форма), адаптивний крок за часом.
    </p>
    <div class="alert alert-warning small py-2">Поверхня відкритого ґрунту швидко пересихає, і крок за часом стає дрібним:
        3 доби рахуються близько хвилини, 10 діб — кілька хвилин.</div>

    @if ($errs)
        <div class="alert alert-danger">@foreach ($errs as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="get" action="{{ route('coupled.index') }}" class="card card-body mb-4" id="runForm">
        <input type="hidden" name="run" value="1">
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
            {!! $f('depth', 'Товщина шару L', 'any', 'м') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Сітка і час</h2>
        <div class="row g-2 mb-3">
            {!! $f('ne', 'Кількість елементів', '1') !!}
            {!! $f('dt_max', 'Максимальний крок', 'any', 'с') !!}
            {!! $f('days', 'Тривалість', '0.25', 'діб') !!}
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" id="runBtn">Розрахувати</button>
            <a class="btn btn-outline-secondary" href="{{ route('coupled.index') }}">Скинути</a>
        </div>
    </form>

    @if ($r)
        @php $m = $r['metrics']; @endphp
        <h2 class="h5">Результати</h2>
        <div class="text-muted small mb-3">{{ $m['steps'] }} кроків, {{ number_format($m['it'], 2) }} ітер./крок ·
            {{ number_format($r['cpu'], 1) }} с · відносна похибка балансу маси {{ sprintf('%.1e', $m['mb_rel']) }}</div>
        <div class="row g-3 mb-4">
            @foreach ([
                ['Сумарне випаровування', number_format($m['E'], 3) . ' мм'],
                ['Випаровування за 1-шу добу', number_format($m['E1'], 3) . ' мм'],
                ['θ на глибині 1 см наприкінці', number_format($m['theta1'], 3)],
                ['T поверхні (остання доба)', number_format($m['T0min'], 1) . '…' . number_format($m['T0max'], 1) . ' °C'],
                ['Розмах T на 5 см (остання доба)', number_format($m['A5'], 2) . ' K'],
            ] as [$l, $v])
                <div class="col-6 col-md-3"><div class="card card-body metric"><div class="v">{{ $v }}</div><div class="l">{{ $l }}</div></div></div>
            @endforeach
        </div>

        <div class="row g-3">
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Сумарне випаровування і зміна запасу води в профілі</h2><div class="chart-box"><canvas id="cE"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Інтенсивність випаровування</h2><div class="chart-box"><canvas id="cR"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Вологість на різних глибинах</h2><div class="chart-box"><canvas id="cW"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура на різних глибинах</h2><div class="chart-box"><canvas id="cT"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Профілі вологості у шарі 0–30 см</h2><div class="chart-box"><canvas id="cP"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Профілі температури протягом останньої доби</h2><div class="chart-box"><canvas id="cQ"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Напір на поверхні h(0, t)</h2><div class="chart-box"><canvas id="cH"></canvas></div></div></div>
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
const D = @json($depths);
const nd = D.length;
const lab = z => z === 0 ? 'поверхня' : (z * 100) + ' см';
lineChart('cE', [
    { label: 'сумарне випаровування, мм', data: xy(S.evap, 0, 1) },
    { label: 'зміна запасу води ΔW, мм', data: xy(S.evap, 0, 2), borderDash: [6, 4] },
], 'час, діб', 'мм');
lineChart('cR', [{ label: 'мм/добу', data: xy(S.rate, 0, 1) }], 'час, діб', 'мм/добу');
lineChart('cW', D.map((z, i) => ({ label: lab(z), data: xy(S.time, 0, 3 + nd + i) })), 'час, діб', 'θ');
lineChart('cT', [{ label: 'Tₐ', data: xy(S.time, 0, 1), borderDash: [6, 4], borderColor: '#9ca3af' }]
    .concat(D.map((z, i) => ({ label: lab(z), data: xy(S.time, 0, 3 + i) }))), 'час, діб', '°C');
lineChart('cP', S.prof.map(p => ({ label: p.label, data: p.data.map(r => ({ x: r[0], y: r[1] })) })),
    'об’ємна вологість θ', 'глибина, см', { y: { reverse: true, min: 0, max: 30 } });
lineChart('cQ', S.tprof.map(p => ({ label: p.label, data: p.data.map(r => ({ x: r[0], y: r[1] })) })),
    'T, °C', 'глибина, см', { y: { reverse: true, min: 0, max: 30 } });
lineChart('cH', [{ label: 'h(0, t), м', data: xy(S.time, 0, 3 + 2 * nd) }], 'час, діб', 'м');
</script>
@endif
@endpush
