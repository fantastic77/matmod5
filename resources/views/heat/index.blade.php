@extends('mulch.layout')
@section('title', 'Теплоперенесення без мульчі')

@php
    $f = function ($name, $label, $step = 'any', $unit = '') use ($in) {
        return '<div class="col-6 col-md-3"><label class="form-label">' . $label . ($unit ? ' <span class="text-muted">[' . $unit . ']</span>' : '') . '</label>'
            . '<input type="number" step="' . $step . '" name="' . $name . '" value="' . e($in[$name]) . '" class="form-control form-control-sm"></div>';
    };
@endphp

@section('content')
    <h1 class="h3 mb-2">Теплоперенесення у шарі ґрунту без мульчі</h1>
    <p class="text-muted mb-1">
        C<sub>s</sub>(θ) ∂T/∂t = ∂/∂x(λ<sub>s</sub>(θ) ∂T/∂x), &nbsp; x ∈ (0, L), вісь x — вниз;
        &nbsp; λ<sub>s</sub> ∂T/∂x|<sub>x=0</sub> = α (T(0,t) − T<sub>a</sub>(t)); &nbsp; T(L,t) = T<sub>b</sub>; &nbsp; T(x,0) = T<sub>0</sub> + g·x.
    </p>
    <p class="text-muted small">Вологість стала, тому λ<sub>s</sub> (Chung–Horton) і C<sub>s</sub> не залежать від x і t.
        T<sub>a</sub>(t) = T̄<sub>a</sub> + A<sub>a</sub> sin(2π(t − 9 год)/24 год). МСЕ з квадратичними елементами, схема Кранка–Ніколсона зі сталим кроком
        (перші 4 півкроки — неявна схема Ейлера для гасіння осциляцій від початкових умов).</p>

    @if ($errs)
        <div class="alert alert-danger">@foreach ($errs as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="get" action="{{ route('heat.index') }}" class="card card-body mb-4">
        <input type="hidden" name="run" value="1">
        <h2 class="h6 text-uppercase text-muted">Ґрунт</h2>
        <div class="row g-2 mb-3">
            {!! $f('theta', 'Вологість θ') !!}
            {!! $f('thr', 'θ<sub>r</sub>') !!}
            {!! $f('ths', 'θ<sub>s</sub> (пористість)') !!}
            {!! $f('Csk_MJ', 'C<sub>sk</sub> скелета', 'any', 'МДж/(м³·К)') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Атмосфера</h2>
        <div class="row g-2 mb-3">
            {!! $f('Ta_mean', 'Середня T<sub>a</sub>', 'any', '°C') !!}
            {!! $f('Ta_amp', 'Амплітуда T<sub>a</sub>', 'any', '°C') !!}
            {!! $f('alpha', 'α (тепловіддача)', 'any', 'Вт/(м²·К)') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Початкові й граничні умови</h2>
        <div class="row g-2 mb-3">
            {!! $f('T_top0', 'Початкова T на поверхні T<sub>0</sub>', 'any', '°C') !!}
            {!! $f('T_grad', 'Початковий градієнт g', 'any', 'К/м') !!}
            {!! $f('T_bottom', 'T на нижній межі T<sub>b</sub>', 'any', '°C') !!}
            {!! $f('depth', 'Товщина шару L', 'any', 'м') !!}
        </div>
        <h2 class="h6 text-uppercase text-muted">Сітка і час</h2>
        <div class="row g-2 mb-3">
            {!! $f('ne', 'Кількість елементів', '1') !!}
            {!! $f('dt', 'Крок за часом', 'any', 'с') !!}
            {!! $f('days', 'Тривалість', '0.25', 'діб') !!}
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary">Розрахувати</button>
            <a class="btn btn-outline-secondary" href="{{ route('heat.index') }}">Скинути</a>
        </div>
    </form>

    @if ($r)
        @php $m = $r['metrics']; $pr = $r['props']; @endphp
        <h2 class="h5">Результати</h2>
        <div class="text-muted small mb-3">{{ $m['steps'] }} кроків · {{ number_format($r['cpu'], 2) }} с ·
            відносна похибка теплового балансу {{ sprintf('%.1e', $m['bal_rel']) }}</div>
        <div class="row g-3 mb-4">
            @foreach ([
                ['T поверхні (остання доба)', number_format($m['T0min'], 2) . '…' . number_format($m['T0max'], 2) . ' °C'],
                ['Амплітуда T на 5 см', number_format($m['A5'], 2) . ' K'],
                ['λ_s / C_s', number_format($pr['lambda'], 3) . ' Вт/(м·К) · ' . number_format($pr['C'] / 1e6, 3) . ' МДж/(м³·К)'],
                ['Глибина затухання добової хвилі d = √(2κ/ω)', number_format($pr['d'] * 100, 1) . ' см'],
                ['Теплота через поверхню за період', number_format($m['Qtop'], 3) . ' МДж/м²'],
                ['Теплота через нижню межу', number_format($m['Qbot'], 3) . ' МДж/м²'],
                ['Зміна теплозапасу шару', number_format($m['dH'], 3) . ' МДж/м²'],
            ] as [$l, $v])
                <div class="col-6 col-md-3"><div class="card card-body metric"><div class="v">{{ $v }}</div><div class="l">{{ $l }}</div></div></div>
            @endforeach
        </div>

        <div class="row g-3">
            <div class="col-12"><div class="card card-body"><h2 class="h6">Температура на різних глибинах</h2><div class="chart-box"><canvas id="cT"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Профілі T(x) протягом останньої доби</h2><div class="chart-box"><canvas id="cP"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Тепловий потік у ґрунт через поверхню</h2><div class="chart-box"><canvas id="cQ"></canvas></div></div></div>
        </div>

        <h2 class="h6 mt-4">Перевірка: амплітуда добової хвилі (остання доба) і аналітичний розв’язок</h2>
        <p class="small text-muted">Аналітично для напівнескінченного шару з умовою третього роду:
            A(x) = A<sub>a</sub> α / √((α + λk)² + (λk)²) · e<sup>−kx</sup>, k = √(ω/2κ).
            Збіг очікуваний, коли L ≫ d і перехідний процес від початкових умов уже затух.</p>
        <div class="card mb-4"><div class="table-responsive">
            <table class="table table-sm mb-0 text-end">
                <thead><tr><th class="text-start">Глибина, см</th><th>МСЕ, K</th><th>Аналітично, K</th><th>Різниця, %</th></tr></thead>
                <tbody>
                @foreach ($r['amp'] as $a)
                    <tr><td class="text-start">{{ $a['x'] * 100 }}</td><td>{{ number_format($a['num'], 3) }}</td><td>{{ number_format($a['exact'], 3) }}</td>
                        <td>{{ $a['exact'] > 1e-6 ? number_format(100 * ($a['num'] - $a['exact']) / $a['exact'], 2) : '—' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif
@endsection

@if ($r)
@push('scripts')
@include('mulch._charts')
<script>
const S = @json($s);
const D = @json($depths);
const shown = [0, 0.05, 0.10, 0.20];
lineChart('cT', [{ label: 'Tₐ', data: xy(S.time, 0, 1), borderDash: [6, 4] }].concat(
    shown.filter(z => D.indexOf(z) >= 0).map(z => ({ label: z === 0 ? 'поверхня' : (z * 100) + ' см', data: xy(S.time, 0, 2 + D.indexOf(z)) }))
), 'час, діб', '°C');
lineChart('cP', S.prof.map(p => ({ label: p.label, data: p.data.map(r => ({ x: r[0], y: r[1] })) })),
    'T, °C', 'глибина, см', { y: { reverse: true, min: 0 } });
lineChart('cQ', [{ label: 'q, Вт/м² (додатний — у ґрунт)', data: xy(S.flux, 0, 1) }], 'час, діб', 'Вт/м²');
</script>
@endpush
@endif
