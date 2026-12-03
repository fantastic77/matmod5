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

### Task hub and other problems

- `/` (`tasks.index` view) is the task hub: a list of cards with buttons, defined as a PHP array at the top of `resources/views/tasks/index.blade.php`. To add a task, add an entry there.
- `App\Services\Heat\HeatProblem` handles pure heat conduction in bare soil at constant θ (Robin condition with R_T = 1/α at the top, Dirichlet at the bottom). It reuses `Mulch\FiniteElements`, `BandMatrix`, `Soil` and `Atmosphere`. The problem is linear: one solve per step, Crank–Nicolson with Rannacher start-up (4 implicit Euler half-steps). The start-up is needed because plain CN leaves persistent surface oscillations on the 1 mm graded mesh. The solver also checks the heat balance and compares the diurnal amplitude against the analytic semi-infinite solution.
- `App\Services\Heat\HeatMulchProblem` is the same heat-only problem with a mulch layer (constant θ in soil, constant relative humidity φ_m in the mulch). `run()` solves it three ways and `series()` builds the comparison charts:
  - `balance`: mulch not meshed, Robin condition with R_T = 1/α + L_m/λ_m(φ_m, T̄), T̄ = (T(0)+T_a)/2 (article eqs. 3.12, 3.23);
  - `resolved`: reference solution, the mulch layer (−L_m, 0) is meshed (`ne_m` uniform elements) with its own heat capacity C_m = ρ_m(c_m + X·c_w) and λ_m(φ_m, T); perfect contact at x = 0, Robin α(T − T_a) at x = −L_m. Mesh nodes have negative x in the mulch; node `i0` is the soil surface;
  - `bare`: R_T = 1/α (must reproduce `HeatProblem` exactly).
  λ_m(T) makes the problem nonlinear, so each θ-scheme step uses Picard iterations (max-norm 1e-8). Same Rannacher start-up as `HeatProblem`. `MULCH_HEAT` holds bulk density and dry heat capacity per material (only used by the resolved layer). The heat flux into the soil at x = 0 is computed as ΔH_soil/Δt + q_bottom, so it is comparable across the three variants. Route `/heat/mulch` (`HeatMulchController`, GET-only, nothing stored).
- `App\Services\Coupled\CoupledBareProblem` is the coupled heat and moisture problem in bare soil: it calls `Mulch\Scenario::build()` with `L_cm = 0` and `Mulch\Model::run()` unchanged (so it is exactly the article's bare-soil case L0), and only adds its own defaults (3 days, because bare soil needs small time steps) and chart series (θ and T at depths, evaporation and ΔW, profiles, h(0,t)). Route `/coupled` (`CoupledController`, GET-only, synchronous, nothing stored).
- `App\Services\Coupled\CoupledMulchProblem` is the coupled heat and moisture problem under mulch, solved two (optionally three) ways:
  - `balance`: `Scenario::build()` with `L_cm > 0` and `Model::run()` unchanged (the article model, balance conditions with R_T, R_h);
  - `resolved`: reference. `LayeredModel` (extends `Model`, overrides `richardsSys`, `heatSys`, `storage`) meshes the mulch layer (−L_m, 0) with `ne_m` uniform elements; `MulchMedium` gives the mulch constitutive functions: Oswin isotherm X(φ = H_r(h, T)), θ = ρ_b X/ρ_w, vapour-only conductivity, λ_m(H_r, T), C_m = ρ_b(c_dry + X c_w); no convection in the mulch. `topBc` is applied at node 0 (outer mulch surface) with the mulch removed from the resistances (`mulch = null` in the parent), so only 1/α and r_a remain. Initial mulch h = h(φ_m0). `i0 = 2·ne_m` is the soil-surface node; metrics (T(0), A5, θ) use it. E and q_w of the resolved run are fluxes at the outer mulch surface, so they include the change of water stored in the mulch;
  - `bare` (optional checkbox): same as `balance` with `L_cm = 0`; slow.
  Defaults are those of `CoupledBareProblem` plus straw 5 cm; ρ_b and c_dry default to `HeatMulchProblem::MULCH_HEAT`. Route `/coupled/mulch` (`CoupledMulchController`, GET-only, synchronous, nothing stored). Typical cost: 3 days ≈ 6 s for both variants.
- `App\Services\Coupled\IntegralRhModel` (extends `Model`) computes R_h from its integral definition instead of eq. (18): R_h = ∫_0^δ dz/K_a + ∫_{−L_m}^0 dx/K_m, K_a = D_a ρ_sv β H_r/ρ_w, K_m = τ σ_m K_a, δ = r_a D_a, by composite 5-point Gauss–Legendre (`nSub` sub-intervals per layer). The integrands use linear h, T profiles of the PREVIOUS time layer (h_a…h_m in air, h_m…h^n(0) in mulch; T_m = T_a − (T_a − T^n(0))/(α R_T)), so R_h is constant within a step (`step()` override calls `updateLag()` before `parent::step()`). h_m (outer mulch surface head) is state: initialised from the Kirchhoff steady estimate, updated after each accepted step as h_m = h_a − q_w^{n+1} R_a^h (the update is held in `pending` and committed only when the next step starts at its end time, so rejected steps don't change it). `hist` keeps [t, R_h integral, R_h formula, h_m]. `CoupledIntegralProblem` compares `balance` (formula 18), `integral` and optionally `resolved` (reference from `CoupledMulchProblem`, whose `balance`, `resolved` and `pack` are public for this). Route `/coupled/integral` (`CoupledIntegralController`).
- `HeatController` is GET-only (`/heat?run=1&...`). It solves synchronously and renders the results on the same page. Nothing is stored.

### Web layer

- `MulchController` runs the solver synchronously during the request. It calls `set_time_limit(0)` and uses no queue.
- Blade views (`resources/views/mulch/`) load Bootstrap 5 and Chart.js from a CDN. `_charts.blade.php` provides the shared `lineChart()` helper and palette.
- Vite and `resources/js` are not used.
- `XlsxWriter` is a minimal hand-written `.xlsx` generator built on `ZipArchive`. The project has no PhpSpreadsheet dependency.
