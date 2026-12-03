<?php

namespace App\Services\Heat;

use App\Services\Mulch\Atmosphere;
use App\Services\Mulch\BandMatrix;
use App\Services\Mulch\FiniteElements;
use App\Services\Mulch\Physics;
use App\Services\Mulch\Soil;

/**
 * Heat conduction in a bare soil layer (no mulch) at constant moisture θ:
 *   C_s(θ) ∂T/∂t = ∂/∂x(λ_s(θ) ∂T/∂x),  x ∈ (0, L),
 *   λ_s ∂T/∂x|₀ = (T(0) − T_a(t)) / R_T,  R_T = 1/α   (eq. 3.12/3.23 with L_m → 0),
 *   T(L) = T_b,  T(x, 0) = T_top0 + T_grad·x.
 * Quadratic FEM (same mesh and assembly as the mulch model), Crank–Nicolson with a fixed step and
 * Rannacher start-up (4 implicit Euler half-steps).
 * The problem is linear, so one solve per step is enough (no Picard iterations).
 */
class HeatProblem
{
    public static function defaults(): array
    {
        return [
            'theta' => 0.25, 'thr' => 0.078, 'ths' => 0.43, 'Csk_MJ' => 2.0,
            'Ta_mean' => 22.0, 'Ta_amp' => 10.0, 'alpha' => 15.0,
            'T_top0' => 18.0, 'T_grad' => -3.0, 'T_bottom' => 15.0,
            'depth' => 1.0, 'ne' => 60, 'first_mm' => 1.0,
            'days' => 10.0, 'dt' => 600.0, 'out_every' => 1800.0,
        ];
    }

    /** Depths (m) at which time series and amplitudes are reported. */
    public const DEPTHS = [0.0, 0.02, 0.05, 0.10, 0.20, 0.30, 0.50];

    public static function run(array $p): array
    {
        $p = array_merge(self::defaults(), $p);
        $t0 = microtime(true);

        $soil = new Soil($p['thr'], $p['ths'], rcs: $p['Csk_MJ'] * 1e6);
        $lam = $soil->lambda($p['theta']);
        $cap = $soil->cv($p['theta']);
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], alpha: $p['alpha']);
        $rt = 1 / $p['alpha'];

        $fe = new FiniteElements(FiniteElements::gradedMesh((float) $p['depth'], (int) $p['ne'], $p['first_mm'] / 1000));
        $n = $fe->nn;
        $last = $n - 1;
        $cM = array_fill(0, $fe->ne, array_fill(0, $fe->ng, $cap));
        $cK = array_fill(0, $fe->ne, array_fill(0, $fe->ng, $lam));
        [$M, $K] = $fe->assemble($cM, $cK);
        $K->add(0, 0, 1 / $rt);

        $dt = (float) $p['dt'];
        $tEnd = $p['days'] * Physics::DAY;
        // θ-scheme matrices: A = M/h + θK (left), B = M/h − (1−θ)K (right); cached per (h, θ)
        $mats = [];
        $system = function (float $h, float $th) use (&$mats, $M, $K, $last, $n, $p) {
            $key = sprintf('%.9g/%.2f', $h, $th);
            if (!isset($mats[$key])) {
                $A = $M->combine(1 / $h, $K, $th);
                $Adir = $A->combine(1.0, $A, 0.0);
                $dummy = array_fill(0, $n, 0.0);
                $Adir->dirichlet($dummy, $last, $p['T_bottom']);
                $mats[$key] = [$A, $M->combine(1 / $h, $K, $th - 1), $Adir];
            }
            return $mats[$key];
        };
        $ones = array_fill(0, $n, 1.0);
        $mRow = $M->mul($ones);                  // ∫C φ_i dx: stored heat H = Σ mRow_i T_i (M symmetric)

        $T = array_map(fn ($x) => $p['T_top0'] + $p['T_grad'] * $x, $fe->x);
        $T[$last] = $p['T_bottom'];
        $heat = fn (array $v) => array_sum(array_map(fn ($a, $b) => $a * $b, $mRow, $v));
        $H0 = $heat($T);

        $rec = ['t' => [0.0], 'T' => [$T], 'Ta' => [$atm->ta(0.0)], 'qTop' => [], 'qBot' => []];
        $cumTop = $cumBot = 0.0;
        $lastDayFrom = max(0.0, $tEnd - Physics::DAY);
        $tMax = array_fill(0, $n, -INF);
        $tMin = array_fill(0, $n, INF);
        $nextOut = (float) $p['out_every'];
        $t = 0.0;
        $steps = 0;
        // Rannacher start-up: the first 4 steps are implicit Euler with Δt/2. Crank–Nicolson alone does not damp
        // the stiff modes excited by the initial data on the fine surface mesh (amplification → −1), which then
        // persist for weeks as node-to-node oscillations of the surface temperature.
        $startup = 4;
        while ($t < $tEnd - 1e-9) {
            $be = $steps < $startup;
            $th = $be ? 1.0 : 0.5;
            $h = min($be ? $dt / 2 : $dt, $tEnd - $t);
            [$A, $B, $Adir] = $system($h, $th);
            $taN = $atm->ta($t);
            $taN1 = $atm->ta($t + $h);
            $b = $B->mul($T);
            $b[0] += ((1 - $th) * $taN + $th * $taN1) / $rt;
            // apply the Dirichlet row to the right-hand side the same way dirichlet() does for the matrix
            for ($r = max(0, $last - 2); $r < $last; $r++) {
                $b[$r] -= $A->get($r, $last) * $p['T_bottom'];
            }
            $b[$last] = $p['T_bottom'];
            $Tn1 = $Adir->solve($b);

            // residual of the last (Dirichlet) row = −(heat flux leaving through the bottom)
            $res = self::axpy($A->mul($Tn1), $B->mul($T), -1.0);
            $qBot = -($res[$last]);
            $qTop = ((1 - $th) * ($taN - $T[0]) + $th * ($taN1 - $Tn1[0])) / $rt;
            $cumTop += $qTop * $h;
            $cumBot += $qBot * $h;

            $T = $Tn1;
            $t += $h;
            $steps++;
            if ($t > $lastDayFrom + 1e-9) {
                foreach ($T as $i => $v) {
                    $tMax[$i] = max($tMax[$i], $v);
                    $tMin[$i] = min($tMin[$i], $v);
                }
            }
            $rec['qTop'][] = [$t, $qTop];
            $rec['qBot'][] = [$t, $qBot];
            if ($t >= $nextOut - 1e-9 || $t >= $tEnd - 1e-9) {
                $rec['t'][] = $t;
                $rec['T'][] = $T;
                $rec['Ta'][] = $taN1;
                $nextOut += $p['out_every'];
            }
        }
        $H1 = $heat($T);
        $balErr = ($H1 - $H0) - ($cumTop - $cumBot);

        // analytic quasi-steady diurnal wave in a semi-infinite medium with a Robin surface condition
        $kappa = $lam / $cap;
        $omega = 2 * M_PI / Physics::DAY;
        $k = sqrt($omega / (2 * $kappa));
        $a0 = $p['Ta_amp'] * $p['alpha'] / sqrt(($p['alpha'] + $lam * $k) ** 2 + ($lam * $k) ** 2);
        $amp = [];
        foreach (self::DEPTHS as $z) {
            if ($z > $p['depth']) {
                continue;
            }
            $num = 0.5 * (self::interp($z, $fe->x, $tMax) - self::interp($z, $fe->x, $tMin));
            $amp[] = ['x' => $z, 'num' => $num, 'exact' => $a0 * exp(-$k * $z)];
        }

        return [
            'params' => $p,
            'x' => $fe->x,
            'rec' => $rec,
            'props' => ['lambda' => $lam, 'C' => $cap, 'kappa' => $kappa, 'd' => 1 / $k, 'RT' => $rt],
            'metrics' => [
                'T0min' => $tMin[0], 'T0max' => $tMax[0],
                'A5' => 0.5 * (self::interp(0.05, $fe->x, $tMax) - self::interp(0.05, $fe->x, $tMin)),
                'Qtop' => $cumTop / 1e6, 'Qbot' => $cumBot / 1e6, 'dH' => ($H1 - $H0) / 1e6,
                'bal_rel' => abs($balErr) / max(abs($H1 - $H0), abs($cumTop), 1.0),
                'steps' => $steps,
            ],
            'amp' => $amp,
            'cpu' => microtime(true) - $t0,
        ];
    }

    /** Chart series: time series at depths, last-day profiles, amplitude vs depth. */
    public static function series(array $r): array
    {
        $x = $r['x'];
        $p = $r['params'];
        $days = $p['days'];
        $time = [];
        foreach ($r['rec']['t'] as $i => $t) {
            $row = [round($t / Physics::DAY, 4), round($r['rec']['Ta'][$i], 3)];
            foreach (self::DEPTHS as $z) {
                $row[] = $z <= $p['depth'] ? round(self::interp($z, $x, $r['rec']['T'][$i]), 3) : null;
            }
            $time[] = $row;
        }
        // profiles at 0, 6, 12, 18 h of the last day (nearest output)
        $prof = [];
        $start = max(0.0, $days - 1) * Physics::DAY;
        foreach ([0, 6, 12, 18] as $hr) {
            $target = $start + $hr * 3600;
            $best = 0;
            foreach ($r['rec']['t'] as $i => $t) {
                if (abs($t - $target) < abs($r['rec']['t'][$best] - $target)) {
                    $best = $i;
                }
            }
            $pts = [];
            foreach ($x as $j => $xx) {
                if ($xx <= min(0.5, $p['depth']) + 1e-9) {
                    $pts[] = [round($r['rec']['T'][$best][$j], 3), round($xx * 100, 2)];
                }
            }
            $prof[] = ['label' => sprintf('%02d:00', $hr), 'data' => $pts];
        }
        $flux = array_map(fn ($q) => [round($q[0] / Physics::DAY, 4), round($q[1], 2)], self::thin($r['rec']['qTop'], 2000));
        return compact('time', 'prof', 'flux');
    }

    private static function axpy(array $a, array $b, float $c): array
    {
        foreach ($a as $i => $v) {
            $a[$i] = $v + $c * $b[$i];
        }
        return $a;
    }

    private static function interp(float $z, array $xs, array $ys): float
    {
        $n = count($xs);
        for ($i = 1; $i < $n; $i++) {
            if ($z <= $xs[$i]) {
                $w = ($z - $xs[$i - 1]) / ($xs[$i] - $xs[$i - 1]);
                return $ys[$i - 1] + $w * ($ys[$i] - $ys[$i - 1]);
            }
        }
        return $ys[$n - 1];
    }

    private static function thin(array $pts, int $max): array
    {
        $n = count($pts);
        if ($n <= $max) {
            return $pts;
        }
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $pts[(int) floor($i * $n / $max)];
        }
        $out[] = $pts[$n - 1];
        return $out;
    }
}
