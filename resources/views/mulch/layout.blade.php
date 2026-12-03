<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Мульча: тепло- та вологоперенесення')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        body { background: #f6f7f9; }
        .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .metric .v { font-size: 1.5rem; font-weight: 600; }
        .metric .l { color: #6c757d; font-size: .85rem; }
        .chart-box { position: relative; height: 320px; }
        .form-label { font-size: .85rem; margin-bottom: .2rem; }
        th, td { white-space: nowrap; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand bg-white border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand" href="{{ route('tasks') }}">Ґрунт – мульча</a>
        <div class="navbar-nav">
            <a class="nav-link" href="{{ route('tasks') }}">Задачі</a>
            <a class="nav-link" href="{{ route('mulch.index') }}">Новий розрахунок</a>
            <a class="nav-link" href="{{ route('mulch.article') }}">Експерименти статті</a>
        </div>
    </div>
</nav>
<main class="container pb-5">
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
