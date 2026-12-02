@extends('mulch.layout')
@section('title', $r['title'])

@section('content')
    @php $m = $r['metrics']; @endphp
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h1 class="h3 mb-1">{{ $r['title'] }}</h1>
            <div class="text-muted small">{{ $r['created_at'] }} · {{ $r['params']['days'] }} діб · {{ $m['steps'] }} кроків,
                {{ number_format($m['it'], 2) }} ітер./крок · баланс маси {{ sprintf('%.1e', $m['mb_rel']) }}
                @if (isset($r['cpu'])) · {{ number_format($r['cpu'], 0) }} с @endif</div>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('mulch.export', $r['id']) }}">Завантажити Excel</a>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['Сумарне випаровування', number_format($m['E'], 2) . ' мм'],
                ['Випаровування за 1-шу добу', number_format($m['E1'], 3) . ' мм'],
                ['Амплітуда T на 5 см', number_format($m['A5'], 2) . ' K'],
                ['T поверхні ґрунту', number_format($m['T0min'], 1) . '…' . number_format($m['T0max'], 1) . ' °C'],
                ['R_T (остання доба)', $m['RTmin'] !== null ? number_format($m['RTmin'], 3) . '…' . number_format($m['RTmax'], 3) : '—'],
                ['r_m при 22 °C', number_format($m['rv'], 0) . ' с/м'],
            ];
            if ($bare && $bare['id'] !== $r['id'] && $r['params']['days'] == ($bare['params']['days'] ?? null)) {
                $cards[] = ['Зменшення випаровування відносно відкритого ґрунту', number_format(100 * (1 - $m['E'] / $bare['metrics']['E']), 1) . ' %'];
            }
        @endphp
        @foreach ($cards as [$l, $v])
            <div class="col-6 col-md-3"><div class="card card-body metric"><div class="v">{{ $v }}</div><div class="l">{{ $l }}</div></div></div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Сумарне випаровування</h2><div class="chart-box"><canvas id="cE"></canvas></div></div></div>
        <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Температура протягом останньої доби</h2><div class="chart-box"><canvas id="cT"></canvas></div></div></div>
        <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Профілі вологості у шарі 0–30 см</h2><div class="chart-box"><canvas id="cP"></canvas></div></div></div>
        <div class="col-lg-6"><div class="card card-body"><h2 class="h6">Інтенсивність випаровування і R<sub>T</sub> (остання доба)</h2><div class="chart-box"><canvas id="cR"></canvas></div></div></div>
    </div>

    <details class="mt-4"><summary>Параметри розрахунку</summary>
        <pre class="small bg-white p-3 mt-2">{{ json_encode($r['params'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </details>
@endsection

@push('scripts')
@include('mulch._charts')
<script>
const S = @json($s);
lineChart('cE', [{ label: 'E, мм', data: xy(S.evap, 0, 1) }], 'час, діб', 'мм');
lineChart('cT', [
    { label: 'T на 5 см', data: xy(S.temp, 0, 1) },
    { label: 'T поверхні ґрунту', data: xy(S.temp, 0, 2) },
    { label: 'Tₐ', data: xy(S.temp, 0, 3), borderDash: [6, 4] },
], 'година доби', '°C', { x: { min: 0, max: 24 } });
lineChart('cP', [
    { label: 'початковий', data: S.prof.map(r => ({ x: r[1], y: r[0] })), borderDash: [6, 4] },
    { label: 'наприкінці', data: S.prof.map(r => ({ x: r[2], y: r[0] })) },
], 'об’ємна вологість θ', 'глибина, см', { y: { reverse: true, min: 0, max: 30 } });
lineChart('cR', [
    { label: 'випаровування, мм/добу', data: xy(S.rate, 0, 1), yAxisID: 'y' },
    { label: 'R_T, м²·К/Вт', data: xy(S.rate, 0, 2), yAxisID: 'y1' },
], 'година доби', 'мм/добу', { x: { min: 0, max: 24 }, root: { scales: {
    x: { type: 'linear', min: 0, max: 24, title: { display: true, text: 'година доби' } },
    y: { title: { display: true, text: 'мм/добу' } },
    y1: { position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'R_T, м²·К/Вт' } } } } });
</script>
@endpush
