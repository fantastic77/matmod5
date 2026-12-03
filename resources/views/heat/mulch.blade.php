@extends('mulch.layout')
@section('title', 'Теплоперенесення з шаром мульчі')

@php
    $f = function ($name, $label, $step = 'any', $unit = '', $ph = '') use ($in) {
        return '<div class="col-6 col-md-3"><label class="form-label">' . $label . ($unit ? ' <span class="text-muted">[' . $unit . ']</span>' : '') . '</label>'
            . '<input type="number" step="' . $step . '" name="' . $name . '" value="' . e($in[$name] ?? '') . '" placeholder="' . e($ph) . '" class="form-control form-control-sm"></div>';
    };
@endphp

@section('content')
    <h1 class="h3 mb-2">Теплоперенесення в ґрунті під шаром мульчі</h1>
    <p class="text-muted mb-1">
        C<sub>s</sub> ∂T/∂t = ∂/∂x(λ<sub>s</sub> ∂T/∂x), x ∈ (0, L), вісь x — вниз; T(L,t) = T<sub>b</sub>.
        Вологість ґрунту θ і мульчі (через відносну вологість φ<sub>m</sub>) сталі.
    </p>
    <p class="text-muted small">Одна задача розв’язується трьома способами:
        <b>балансова умова</b> — мульча не входить в область, λ<sub>s</sub> ∂T/∂x|<sub>0</sub> = (T(0,t) − T<sub>a</sub>)/R<sub>T</sub>,
        R<sub>T</sub> = 1/α + L<sub>m</sub>/λ<sub>m</sub>(φ<sub>m</sub>, T̄), T̄ = (T(0,t) + T<sub>a</sub>)/2 (формули (3.12), (3.23) статті);
        <b>шар мульчі в області</b> — еталон: шар (−L<sub>m</sub>, 0) розраховується як частина області з власною теплоємністю C<sub>m</sub>
        і λ<sub>m</sub>(φ<sub>m</sub>, T), ідеальний контакт при x = 0, умова α(T − T<sub>a</sub>) на зовнішній поверхні мульчі;
        <b>без мульчі</b> — R<sub>T</sub> = 1/α. Різниця перших двох показує похибку квазістаціонарного наближення (нехтування теплоємністю шару).</p>

    @if ($errs)
        <div class="alert alert-danger">@foreach ($errs as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="get" action="{{ route('heat.mulch') }}" class="card card-body mb-4">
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
            {!! $f('phi_m', 'Відносна вологість у мульчі φ<sub>m</sub>') !!}
            <div class="col-6 col-md-3 d-flex align-items-end">
                <div class="form-check">
                    <input type="hidden" name="variable" value="0">
                    <input class="form-check-input" type="checkbox" name="variable" value="1" id="variable" @checked($in['variable'])>
                    <label class="form-check-label" for="variable">λ<sub>m</sub> залежить від T</label>
                </div>
            </div>
            @php $mh = $heat[$in['material']] ?? $heat['straw']; @endphp
            {!! $f('rho_m', 'Насипна густина мульчі', 'any', 'кг/м³', 'за матеріалом: ' . $mh['rho']) !!}
            {!! $f('c_m', 'Питома теплоємність сухої мульчі', 'any', 'Дж/(кг·К)', 'за матеріалом: ' . $mh['c']) !!}
            {!! $f('ne_m', 'Елементів у шарі мульчі (еталон)', '1') !!}
        </div>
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
        <h2 class="h6 text-uppercase text-muted">Початкові й граничні умови, сітка, час</h2>
        <div class="row g-2 mb-3">
            {!! $f('T_top0', 'Початкова T на поверхні', 'any', '°C') !!}
            {!! $f('T_grad', 'Початковий градієнт', 'any', 'К/м') !!}
            {!! $f('T_bottom', 'T на нижній межі', 'any', '°C') !!}
            {!! $f('depth', 'Товщина шару ґрунту L', 'any', 'м') !!}
            {!! $f('ne', 'Елементів у ґрунті', '1') !!}
            {!! $f('dt', 'Крок за часом', 'any', 'с') !!}
            {!! $f('days', 'Тривалість', '0.25', 'діб') !!}
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary">Розрахувати</button>
            <a class="btn btn-outline-secondary" href="{{ route('heat.mulch') }}">Скинути</a>
        </div>
    </form>

    @if ($r)
        @php $runs = $r['runs']; $pr = $runs['resolved']['props'] ?? $runs['bare']['props']; @endphp
        <h2 class="h5">Результати</h2>
        <div class="text-muted small mb-3">Час розрахунку {{ number_format($r['cpu'], 1) }} с ·
            λ<sub>s</sub> = {{ number_format($pr['lambdaS'], 3) }} Вт/(м·К), C<sub>s</sub> = {{ number_format($pr['CS'] / 1e6, 3) }} МДж/(м³·К) ·
            вологовміст мульчі X = {{ number_format($pr['X'], 3) }} кг/кг, λ<sub>m</sub>(20 °C) = {{ number_format($pr['lambdaM20'], 3) }} Вт/(м·К),
            C<sub>m</sub> = {{ number_format($pr['CM'] / 1e6, 3) }} МДж/(м³·К)</div>

        <div class="card mb-4"><div class="table-responsive">
            <table class="table table-sm mb-0 text-end align-middle">
                <thead><tr><th class="text-start">Спосіб</th><th>T поверхні ґрунту, °C (остання доба)</th><th>Півамплітуда T(0), K</th>
                    <th>Півамплітуда T на 5 см, K</th><th>T зовнішньої поверхні мульчі, °C</th><th>R<sub>T</sub>, м²·К/Вт</th>
                    <th>Теплота в ґрунт за період, МДж/м²</th><th>Ітер./крок</th><th>Похибка балансу</th></tr></thead>
                <tbody>
                @foreach ($runs as $k => $run)
                    @php $m = $run['metrics']; @endphp
                    <tr>
                        <td class="text-start">{{ $methods[$k] }}</td>
                        <td>{{ number_format($m['T0min'], 2) }}…{{ number_format($m['T0max'], 2) }}</td>
                        <td>{{ number_format($m['A0'], 3) }}</td>
                        <td>{{ number_format($m['A5'], 3) }}</td>
                        <td>{{ $m['Tmmin'] !== null ? number_format($m['Tmmin'], 2) . '…' . number_format($m['Tmmax'], 2) : '—' }}</td>
                        <td>{{ $m['RTmin'] !== null ? ($m['RTmax'] - $m['RTmin'] > 5e-4 ? number_format($m['RTmin'], 3) . '…' . number_format($m['RTmax'], 3) : number_format($m['RTmin'], 3)) : '—' }}</td>
                        <td>{{ number_format($m['Qsoil'], 3) }}</td>
                        <td>{{ number_format($m['it'], 2) }}</td>
                        <td>{{ sprintf('%.1e', $m['bal_rel']) }}</td>
                    </tr>
                @endforeach
                @if (isset($runs['balance'], $runs['resolved']))
                    @php $a = $runs['balance']['metrics']; $b = $runs['resolved']['metrics']; @endphp
                    <tr class="table-light">
                        <td class="text-start">Відхилення балансової умови від еталона</td>
                        <td>{{ sprintf('%+.2f / %+.2f', $a['T0min'] - $b['T0min'], $a['T0max'] - $b['T0max']) }}</td>
                        <td>{{ $b['A0'] > 1e-6 ? sprintf('%+.1f %%', 100 * ($a['A0'] - $b['A0']) / $b['A0']) : '—' }}</td>
                        <td>{{ $b['A5'] > 1e-6 ? sprintf('%+.1f %%', 100 * ($a['A5'] - $b['A5']) / $b['A5']) : '—' }}</td>
                        <td></td><td></td>
                        <td>{{ abs($b['Qsoil']) > 1e-9 ? sprintf('%+.1f %%', 100 * ($a['Qsoil'] - $b['Qsoil']) / $b['Qsoil']) : '—' }}</td>
                        <td></td><td></td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div></div>

        <div class="row g-3">
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура поверхні ґрунту (x = 0), останні дві доби</h2><div class="chart-box"><canvas id="cS"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура на глибині 5 см</h2><div class="chart-box"><canvas id="c5"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Тепловий потік у ґрунт при x = 0</h2><div class="chart-box"><canvas id="cQ"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Профілі T(x) останньої доби (від’ємні глибини — шар мульчі)</h2><div class="chart-box"><canvas id="cP"></canvas></div></div></div>
            @if (!empty($s['rt']))
                <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Термічний опір R<sub>T</sub> у балансовій умові</h2><div class="chart-box"><canvas id="cR"></canvas></div></div></div>
            @endif
        </div>
    @endif
@endsection

@if ($r)
@push('scripts')
@include('mulch._charts')
<script>
const S = @json($s);
const N = @json($methods);
const dash = { balance: [], resolved: [6, 4], bare: [2, 3] };
const color = { balance: '#2563eb', resolved: '#1f2937', bare: '#dc2626' };
const sets = key => Object.keys(S[key]).map(k => ({ label: N[k], data: xy(S[key][k], 0, 1), borderDash: dash[k], borderColor: color[k], backgroundColor: color[k] }));
lineChart('cS', sets('surf').concat([{ label: 'Tₐ', data: xy(S.Ta, 0, 1), borderColor: '#9ca3af', borderDash: [1, 3] }]), 'час, діб', '°C');
lineChart('c5', sets('d5'), 'час, діб', '°C');
lineChart('cQ', sets('flux'), 'час, діб', 'Вт/м² (додатний — у ґрунт)');
lineChart('cP', S.prof.map(p => ({ label: p.label, data: p.data.map(r => ({ x: r[0], y: r[1] })),
    borderColor: color[p.method], backgroundColor: color[p.method], borderDash: p.hour === 6 ? [6, 4] : [] })),
    'T, °C', 'глибина, см', { y: { reverse: true } });
if (S.rt.length) lineChart('cR', [{ label: 'R_T, м²·К/Вт', data: xy(S.rt, 0, 1) }], 'час, діб', 'м²·К/Вт');
</script>
@endpush
@endif
