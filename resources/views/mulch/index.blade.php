@extends('mulch.layout')

@php
    $f = function ($name, $label, $step = 'any', $unit = '') use ($d) {
        $val = old($name, $d[$name]);
        return '<div class="col-6 col-md-3"><label class="form-label">' . $label . ($unit ? ' <span class="text-muted">[' . $unit . ']</span>' : '') . '</label>'
            . '<input type="number" step="' . $step . '" name="' . $name . '" value="' . e($val) . '" class="form-control form-control-sm"></div>';
    };
@endphp

@section('content')
    <h1 class="h3 mb-3">Тепло- та вологоперенесення в ґрунті під мульчею</h1>
    <p class="text-muted">Мульча врахована балансовими граничними умовами третього роду на межі «мульча – ґрунт».
        Метод скінченних елементів (квадратичні елементи), схема Кранка–Ніколсона, модифікований метод Пікара, адаптивний крок.</p>

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="post" action="{{ route('mulch.run') }}" class="card card-body mb-4" id="runForm">
        @csrf
        <h2 class="h6 text-uppercase text-muted">Мульча</h2>
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-3">
                <label class="form-label">Матеріал</label>
                <select name="material" class="form-select form-select-sm">
                    @foreach ($materials as $k => $m)
                        <option value="{{ $k }}" @selected(old('material', $d['material']) === $k)>{{ $m['label'] }}</option>
                    @endforeach
                </select>
            </div>
            {!! $f('L_cm', 'Товщина шару L<sub>m</sub>', '0.1', 'см') !!}
            <div class="col-6 col-md-3 d-flex align-items-end">
                <div class="form-check">
                    <input type="hidden" name="variable" value="0">
                    <input class="form-check-input" type="checkbox" name="variable" value="1" id="variable" @checked(old('variable', $d['variable']))>
                    <label class="form-check-label" for="variable">Змінна λ<sub>m</sub>(θ<sub>m</sub>, T)</label>
                </div>
            </div>
            {!! $f('days', 'Тривалість', '0.25', 'діб') !!}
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
            {!! $f('ra', 'r<sub>a</sub>', 'any', 'с/м') !!}
        </div>

        <h2 class="h6 text-uppercase text-muted">Профіль і сітка</h2>
        <div class="row g-2 mb-3">
            {!! $f('h_top0', 'Початковий напір на поверхні', 'any', 'м') !!}
            {!! $f('T_top0', 'Початкова T на поверхні', 'any', '°C') !!}
            {!! $f('h_bottom', 'Напір на глибині 1 м', 'any', 'м') !!}
            {!! $f('T_bottom', 'T на глибині 1 м', 'any', '°C') !!}
            {!! $f('ne', 'Кількість елементів', '1') !!}
            {!! $f('dt_max', 'Максимальний крок', 'any', 'с') !!}
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label">Назва розрахунку (необов’язково)</label>
                <input type="text" name="title" value="{{ old('title') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-6 text-md-end">
                <button class="btn btn-primary" id="runBtn">Розрахувати</button>
            </div>
        </div>
        <div class="small text-muted mt-2">Під мульчею 10 діб рахуються ~15–60 с; для відкритого ґрунту крок за часом дрібніший, і розрахунок триває кілька хвилин.</div>
    </form>

    <h2 class="h5">Збережені розрахунки</h2>
    @if (empty($runs))
        <p class="text-muted">Ще немає. Серію експериментів статті можна запустити командою <code>php artisan mulch:experiments</code>.</p>
    @else
        <div class="card"><div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead><tr><th>Назва</th><th>Дата</th><th class="text-end">E, мм</th><th class="text-end">A(T 5 см), K</th>
                    <th class="text-end">Кроків</th><th class="text-end">Час, с</th><th></th></tr></thead>
                <tbody>
                @foreach ($runs as $r)
                    <tr>
                        <td><a href="{{ route('mulch.show', $r['id']) }}">{{ $r['title'] }}</a>
                            @if ($r['article_case'])<span class="badge text-bg-light">стаття</span>@endif</td>
                        <td class="text-muted small">{{ $r['created_at'] }}</td>
                        <td class="text-end">{{ number_format($r['metrics']['E'], 2) }}</td>
                        <td class="text-end">{{ number_format($r['metrics']['A5'], 2) }}</td>
                        <td class="text-end">{{ $r['metrics']['steps'] }}</td>
                        <td class="text-end">{{ $r['cpu'] !== null ? number_format($r['cpu'], 0) : '' }}</td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('mulch.export', $r['id']) }}">Excel</a>
                            <form method="post" action="{{ route('mulch.destroy', $r['id']) }}" class="d-inline" onsubmit="return confirm('Видалити розрахунок?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">×</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif
@endsection

@push('scripts')
<script>
document.getElementById('runForm').addEventListener('submit', function () {
    const b = document.getElementById('runBtn');
    b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Рахую…';
});
</script>
@endpush
