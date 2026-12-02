@extends('mulch.layout')
@section('title', 'Експерименти статті')

@section('content')
    <h1 class="h3 mb-3">Чисельні експерименти статті (табл. 3, рис. 2–5)</h1>
    @if (empty($runs))
        <div class="alert alert-info">Результатів ще немає. Запустіть у терміналі в папці проєкту:
            <code>php artisan mulch:experiments</code> (усі 10 випадків, кілька хвилин) або, наприклад,
            <code>php artisan mulch:experiments L0 L5</code>.</div>
    @else
        @php $bare = $runs['L0']['metrics'] ?? null; @endphp
        <div class="card mb-4"><div class="table-responsive">
            <table class="table table-sm mb-0 text-end align-middle">
                <thead><tr class="text-center"><th class="text-start">Випадок</th><th>r<sub>m</sub>, с/м</th><th>R<sub>T</sub>, м²·К/Вт (10-та доба)</th>
                    <th>Випаровування за 10 діб, мм</th><th>Зменшення за 1-шу добу, %</th><th>Зменшення за 10 діб, %</th>
                    <th>Амплітуда T на 5 см, K</th><th>T₀ мін…макс, °C</th><th>Кроків</th><th>Ітер./крок</th></tr></thead>
                <tbody>
                @foreach ($cases as $k => $c)
                    @continue(!isset($runs[$k]))
                    @php $m = $runs[$k]['metrics']; @endphp
                    <tr>
                        <td class="text-start"><a href="{{ route('mulch.show', $runs[$k]['id']) }}">{{ $c['label'] }}</a></td>
                        <td>{{ number_format($m['rv'], 0, '.', '') }}</td>
                        <td>{{ $m['RTmin'] === null ? '' : ($c['variable'] ? sprintf('%.3f…%.3f', $m['RTmin'], $m['RTmax']) : sprintf('%.3f', $m['RTmin'])) }}</td>
                        <td>{{ number_format($m['E'], 2) }}</td>
                        <td>{{ $bare && $k !== 'L0' ? number_format(100 * (1 - $m['E1'] / $bare['E1']), 1) : '–' }}</td>
                        <td>{{ $bare && $k !== 'L0' ? number_format(100 * (1 - $m['E'] / $bare['E']), 1) : '–' }}</td>
                        <td>{{ number_format($m['A5'], 2) }}</td>
                        <td>{{ sprintf('%.1f…%.1f', $m['T0min'], $m['T0max']) }}</td>
                        <td>{{ $m['steps'] }}</td>
                        <td>{{ number_format($m['it'], 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>

        <div class="row g-3">
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Рис. 2. Сумарне випаровування за різної товщини соломи</h2><div class="chart-box"><canvas id="f2"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Рис. 3. Температура на глибині 5 см (10-та доба)</h2><div class="chart-box"><canvas id="f3"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Рис. 4. Профілі вологості наприкінці 10-ї доби</h2><div class="chart-box"><canvas id="f4"></canvas></div></div></div>
            <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Рис. 5. Солома 5 см: змінні та сталі властивості</h2><div class="chart-box"><canvas id="f5"></canvas></div></div></div>
        </div>
    @endif
@endsection

@push('scripts')
@if (!empty($runs))
@include('mulch._charts')
<script>
const S = @json($series);
const C = @json($labels);
const pick = keys => keys.filter(k => S[k]);
lineChart('f2', pick(['L0','L1','L2','L5','L10','L15']).map(k => ({ label: C[k], data: xy(S[k].evap, 0, 1) })), 'час, діб', 'сумарне випаровування, мм');
const f3 = pick(['L0','L2','L5','L10','gravel5']).map(k => ({ label: C[k], data: xy(S[k].temp, 0, 1) }));
const anyK = Object.keys(S)[0];
f3.push({ label: 'Tₐ', data: xy(S[anyK].temp, 0, 3), borderDash: [6, 4], borderColor: '#9ca3af' });
lineChart('f3', f3, 'година доби', 'температура, °C', { x: { min: 0, max: 24 } });
const f4 = pick(['L0','L1','L2','L5','L10']).map(k => ({ label: C[k], data: S[k].prof.map(r => ({ x: r[2], y: r[0] })) }));
f4.push({ label: 'початковий', data: S[anyK].prof.map(r => ({ x: r[1], y: r[0] })), borderDash: [6, 4], borderColor: '#9ca3af' });
lineChart('f4', f4, 'об’ємна вологість θ', 'глибина, см', { y: { reverse: true, min: 0, max: 30 } });
const f5 = [];
pick(['L5','L5const']).forEach((k, i) => {
    f5.push({ label: C[k] + ': випаровування, мм/добу', data: xy(S[k].rate, 0, 1), yAxisID: 'y', borderDash: i ? [6, 4] : [] });
    f5.push({ label: C[k] + ': R_T', data: xy(S[k].rate, 0, 2), yAxisID: 'y1', borderDash: i ? [6, 4] : [], borderColor: '#dc2626' });
});
lineChart('f5', f5, 'година доби', '', { root: { scales: {
    x: { type: 'linear', min: 0, max: 24, title: { display: true, text: 'година доби' } },
    y: { title: { display: true, text: 'мм/добу' } },
    y1: { position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'R_T, м²·К/Вт' } } } } });
</script>
@endif
@endpush
