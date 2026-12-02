# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Laravel 10 (PHP ≥ 8.1) app that runs the numerical experiments for a research article on **coupled heat and moisture transfer in soil under a thin mulch layer**. The Laravel skeleton (auth, Sanctum, User model, migrations, Vite assets) is unused boilerplate. All real code is the `Mulch` feature, described in `MULCH.md`. The UI text, validation messages and Excel sheet names are in Ukrainian. Keep that language when you edit user-facing strings. Code comments are in English.

It does **not** use a database. Each computed run is saved as a JSON file in `storage/app/mulch/runs/` (default `local` disk). It runs locally under OSPanel. The required PHP extensions are `zip` (for the Excel export) and `mbstring`.

## Commands

```
php artisan mulch:experiments              # all 10 article cases (Table 3); slow, the bare-soil case L0 takes longest
php artisan mulch:experiments L0 L5        # selected cases: L0 L1 L2 L5 L10 L15 bark5 chips5 gravel5 L5const
php artisan serve                          # web UI at /mulch (or the OSPanel site)
php artisan test                           # PHPUnit (only the stock example tests exist)
php artisan test --filter=ExampleTest      # a single test
vendor/bin/pint                            # code style (Laravel Pint)
```

Pages: `/mulch` (parameter form and list of runs), `/mulch/runs/{id}` (results and `.xlsx` export), `/mulch/article` (Table 3 and Figs. 2–5). `/mulch/article` only shows data after `mulch:experiments` has run.

## Architecture (`app/Services/Mulch/`)

Pipeline: `Scenario::run($params)` → `Scenario::build()` builds the objects → `Model::run()` integrates in time → `Analyzer::metrics()` computes the indicators → `RunStore::save()` writes the JSON → `Report::series()` / `Report::workbook()` turn it into charts and Excel.

- **Scenario**: the single source of parameters. `defaults()` holds the field scenario (loam, sinusoidal atmosphere, 1 m profile, 10 days). `MATERIALS` corresponds to the article's Table 2 and `ARTICLE_CASES` to Table 3. The web form (`MulchController::run`) and the console command both pass a partial params array that is merged over `defaults()`. To add a parameter, add it to `defaults()`, to the controller validation rules, and to the form in `resources/views/mulch/index.blade.php`.
- **Model**: the solver.
  - It solves two equations at each step: the Richards equation (mixed form, unknown `h` = pressure head in m) and the heat equation with a convective term (unknown `T` in °C).
  - The depth axis `x` points down. Node 0 is the soil surface and the last node is the bottom.
  - **The mulch is not meshed.** It enters only through Robin-type "balance" boundary conditions at node 0, which `topBc()` builds: thermal resistance `RT` and vapour resistance `Rh` (article eqs. 3.12, 3.16–3.18, 3.23–3.24).
  - The bottom uses Dirichlet conditions, `tBottom` and `hBottom`.
  - `step()` is one Crank–Nicolson step. Each Picard iteration solves Richards first, then heat with the new `h`.
  - `run()` adapts Δt from the iteration count: it halves Δt when the step does not converge and grows or shrinks it based on `k`. It also tracks the cumulative evaporation `E`, the bottom flux `B` and the mass-balance error `mb_err`.
  - The cached system from the previous step (`$cache`) supplies the time-level-n terms.
- **FiniteElements**: 1D quadratic Lagrange elements (nodes include mid-nodes, so `nn = 2·ne + 1`), 5-point Gauss quadrature, and a geometrically graded mesh (the first element is `first_mm` thick). `assemble()` returns `[M, K, F]` as `BandMatrix` objects.
- **BandMatrix**: banded storage (half-bandwidth 2) with a direct solver. It applies Dirichlet rows with `dirichlet()`. All linear algebra is hand-written; the code uses no math library.
- **Soil**: the van Genuchten–Mualem model (θ, C, K(h,T)), the Chung–Horton thermal conductivity and the heat capacity. **Mulch**: λ_m(φ,T) via the Oswin isotherm and the vapour resistance `rv`. The `variable=false` flag switches to a constant λ_m (case `L5const`). **Atmosphere**: sinusoidal daily `Ta(t)` and `φ(t)`. **Physics**: constants and air/vapour property functions.
- Everything uses SI units internally. The exceptions are form inputs that `Scenario::build()` converts: `L_cm` (cm to m), `Ks_md` (m/day to m/s) and `first_mm` (mm to m).

### Stored runs (`RunStore`)

- Run IDs are timestamps (`Ymd-His-xxxx`). Article runs use the fixed ID `article-<case>`, so re-running a case overwrites its file.
- `articleRuns()` picks the run for each case by its `article_case` field.
- Before saving, `save()` thins the time series (`qw`, `qT`, `RT`, `Rh`, `dt`) to about 4000 points and rounds the `h`/`T` profiles to 6 decimals.
- Output snapshots are taken every `out_every` seconds (default 1800 s).
- Older JSON files must keep loading. If you add a field to the record, read it with a fallback (`?? null`) in `RunStore::all()`, `Report` and the views.

### Web layer

- `MulchController` runs the solver synchronously during the request. It calls `set_time_limit(0)` and uses no queue.
- Blade views (`resources/views/mulch/`) load Bootstrap 5 and Chart.js from a CDN. `_charts.blade.php` provides the shared `lineChart()` helper and palette.
- Vite and `resources/js` are not used.
- `XlsxWriter` is a minimal hand-written `.xlsx` generator built on `ZipArchive`. The project has no PhpSpreadsheet dependency.
