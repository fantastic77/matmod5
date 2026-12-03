<?php

namespace App\Services\Heat;

use App\Services\Mulch\Atmosphere;
use App\Services\Mulch\BandMatrix;
use App\Services\Mulch\FiniteElements;
use App\Services\Mulch\Mulch;
use App\Services\Mulch\Physics;
use App\Services\Mulch\Scenario;
use App\Services\Mulch\Soil;

/**
 * Heat transfer in soil covered by a mulch layer, at constant moisture of soil (θ) and mulch (φ_m).
 * The same problem is solved three ways and compared:
 *   - 'balance':  the mulch is not meshed; balance (Robin) condition at x = 0 with
 *                 R_T = 1/α + L_m/λ_m(φ_m, T̄), T̄ = (T(0) + T_a)/2  (article eqs. 3.12, 3.23);
 *   - 'resolved': the mulch layer (−L_m, 0) is meshed with its own heat capacity C_m and λ_m(φ_m, T);
 *                 perfect contact at x = 0, Robin condition α(T − T_a) at x = −L_m (reference solution);
 *   - 'bare':     bare soil, R_T = 1/α.
 * x points down, x = 0 is the soil surface. Quadratic FEM, θ-scheme (Crank–Nicolson with Rannacher start-up),
 * Picard iterations for the temperature dependence of λ_m and R_T.
 */
class HeatMulchProblem
{
    /** Bulk density (kg/m3) and dry specific heat (J/(kg K)) of mulch materials, used for C_m of the resolved layer. */
    public const MULCH_HEAT = [
        'straw'  => ['rho' => 80.0,   'c' => 1500.0],
        'bark'   => ['rho' => 300.0,  'c' => 1400.0],
        'chips'  => ['rho' => 250.0,  'c' => 1400.0],
        'gravel' => ['rho' => 1600.0, 'c' => 800.0],
    ];

    public const METHODS = ['balance' => 'Балансова умова', 'resolved' => 'Шар мульчі в області (еталон)', 'bare' => 'Без мульчі'];

    public static function defaults(): array
    {
        return [
            'material' => 'straw', 'L_cm' => 5.0, 'phi_m' => 0.55, 'variable' => true,
            'rho_m' => null, 'c_m' => null,          // null → MULCH_HEAT defaults
            'theta' => 0.25, 'thr' => 0.078, 'ths' => 0.43, 'Csk_MJ' => 2.0,
            'Ta_mean' => 22.0, 'Ta_amp' => 10.0, 'alpha' => 15.0,
            'T_top0' => 18.0, 'T_grad' => -3.0, 'T_bottom' => 15.0,
            'depth' => 1.0, 'ne' => 60, 'first_mm' => 1.0, 'ne_m' => 10,
            'days' => 10.0, 'dt' => 600.0, 'out_every' => 1800.0,
        ];
    }

    public const DEPTHS = [0.0, 0.02, 0.05, 0.10, 0.20, 0.30];

    /** Solve all three variants. */
    public static function run(array $p): array
    {
        $p = array_merge(self::defaults(), array_filter($p, fn ($v) => $v !== null && $v !== ''));
        $mh = self::MULCH_HEAT[$p['material']];
        $p['rho_m'] = (float) ($p['rho_m'] ?? $mh['rho']);
        $p['c_m'] = (float) ($p['c_m'] ?? $mh['c']);
        $t0 = microtime(true);
        $res = [];
        foreach (array_keys(self::METHODS) as $method) {
            if ($method !== 'bare' && $p['L_cm'] <= 0) {
                continue;
            }
            $res[$method] = self::solve($p, $method);
        }
        return ['params' => $p, 'runs' => $res, 'cpu' => microtime(true) - $t0];
    }

    public static function solve(array $p, string $method): array
    {
        $soil = new Soil($p['thr'], $p['ths'], rcs: $p['Csk_MJ'] * 1e6);
        $lamS = $soil->lambda($p['theta']);
        $capS = $soil->cv($p['theta']);
        $m = Scenario::MATERIALS[$p['material']];
        $L = $p['L_cm'] / 100;
        $mulch = new Mulch($L, $m['por'], 0.66, $m['lamD'], $m['lamW'], $m['beta'], $m['isoA'], $m['isoB'], $m['xMax'], (bool) $p['variable']);
        $X = $mulch->se($p['phi_m']) * $m['xMax'];                       // mulch moisture, kg/kg
        $capM = $p['rho_m'] * ($p['c_m'] + $X * Physics::C_W);            // J/(m3 K)
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], alpha: $p['alpha']);
        $alpha = $p['alpha'];

        $xs = FiniteElements::gradedMesh((float) $p['depth'], (int) $p['ne'], $p['first_mm'] / 1000);
        $resolved = $method === 'resolved';
        if ($resolved) {
            $nm = (int) $p['ne_m'];
            $xm = array_map(fn ($i) => -$L + $L * $i / $nm, range(0, $nm - 1));
            $xe = array_merge($xm, $xs);
        } else {
            $nm = 0;
            $xe = $xs;
        }
        $fe = new FiniteElements($xe);
        $n = $fe->nn;
        $last = $n - 1;
        $i0 = 2 * $nm;                                                   // node at x = 0
        $isMulch = fn (int $e) => $e < $nm;

        // heat capacity: constant in time → M assembled once; M_soil for the heat stored in the soil only
        $cM = $cS = $zero = [];
        for ($e = 0; $e < $fe->ne; $e++) {
            for ($g = 0; $g < $fe->ng; $g++) {
                $cM[$e][$g] = $isMulch($e) ? $capM : $capS;
                $cS[$e][$g] = $isMulch($e) ? 0.0 : $capS;
                $zero[$e][$g] = 0.0;
            }
        }
        [$M] = $fe->assemble($cM, $zero);
        [$Ms] = $fe->assemble($cS, $zero);
        $msRow = $Ms->mul(array_fill(0, $n, 1.0));
        $heatSoil = fn (array $T) => array_sum(array_map(fn ($a, $b) => $a * $b, $msRow, $T));

        // conductivity matrix and Robin coefficient for a given temperature field
        $system = function (array $T, float $t) use ($fe, $mulch, $isMulch, $lamS, $p, $method, $L, $atm, $alpha) {
            $tg = $fe->atGp($T);
            $cK = [];
            for ($e = 0; $e < $fe->ne; $e++) {
                for ($g = 0; $g < $fe->ng; $g++) {
                    $cK[$e][$g] = $isMulch($e) ? $mulch->lambda($p['phi_m'], $tg[$e][$g]) : $lamS;
                }
            }
            $zero = array_fill(0, $fe->ne, array_fill(0, $fe->ng, 0.0));
            [, $K] = $fe->assemble($zero, $cK);
            $ta = $atm->ta($t);
            $rt = 1 / $alpha;
            if ($method === 'balance') {
                $rt += $L / $mulch->lambda($p['phi_m'], 0.5 * ($T[0] + $ta));
            }
            $K->add(0, 0, 1 / $rt);
            $F = array_fill(0, $fe->nn, 0.0);
            $F[0] = $ta / $rt;
            return [$K, $F, $rt, $ta];
        };

        $T = array_map(fn ($x) => $p['T_top0'] + $p['T_grad'] * max($x, 0.0), $fe->x);
        $T[$last] = $p['T_bottom'];
        $Hs0 = $heatSoil($T);
        $H0 = array_sum(array_map(fn ($a, $b) => $a * $b, $M->mul(array_fill(0, $n, 1.0)), $T));

        $rec = ['t' => [0.0], 'T' => [$T], 'Ta' => [$atm->ta(0.0)], 'qSoil' => [], 'RT' => []];
        $dt = (float) $p['dt'];
        $tEnd = $p['days'] * Physics::DAY;
        $lastDayFrom = max(0.0, $tEnd - Physics::DAY);
        $tMax = array_fill(0, $n, -INF);
        $tMin = array_fill(0, $n, INF);
        $nextOut = (float) $p['out_every'];
        $t = 0.0;
        $steps = $iters = 0;
        $cumTop = $cumBot = 0.0;
        [$Kn, $Fn, $rtN] = $system($T, 0.0);
        $startup = 4;
        while ($t < $tEnd - 1e-9) {
            $be = $steps < $startup;
            $th = $be ? 1.0 : 0.5;
            $h = min($be ? $dt / 2 : $dt, $tEnd - $t);
            $rhsN = $M->combine(1 / $h, $Kn, $th - 1)->mul($T);
            $Tk = $T;
            for ($k = 1; $k <= 30; $k++) {
                [$K1, $F1, $rt1, $ta1] = $system($Tk, $t + $h);
                $A = $M->combine(1 / $h, $K1, $th);
                $b = [];
                foreach ($rhsN as $i => $v) {
                    $b[$i] = $v + $th * $F1[$i] + (1 - $th) * $Fn[$i];
                }
                $A->dirichlet($b, $last, $p['T_bottom']);
                $Tn = $A->solve($b);
                $d = 0.0;
                foreach ($Tn as $i => $v) {
                    $d = max($d, abs($v - $Tk[$i]));
                }
                $Tk = $Tn;
                if ($d < 1e-8) {
                    break;
                }
            }
            $iters += min($k, 30);
            [$K1, $F1, $rt1, $ta1] = $system($Tk, $t + $h);
            // bottom flux from the residual of the Dirichlet row (full operator, before the Dirichlet modification)
            $res = $M->combine(1 / $h, $K1, $th)->mul($Tk);
            $qBot = -($res[$last] - $rhsN[$last] - $th * $F1[$last] - (1 - $th) * $Fn[$last]);
            $taN = $atm->ta($t);
            $qTop = $th * ($ta1 - $Tk[0]) / $rt1 + (1 - $th) * ($taN - $T[0]) / $rtN;
            $qSoil = ($heatSoil($Tk) - $heatSoil($T)) / $h + $qBot;       // heat flux into the soil at x = 0
            $cumTop += $qTop * $h;
            $cumBot += $qBot * $h;
            $T = $Tk;
            $Kn = $K1;
            $Fn = $F1;
            $rtN = $rt1;
            $t += $h;
            $steps++;
            if ($t > $lastDayFrom + 1e-9) {
                foreach ($T as $i => $v) {
                    $tMax[$i] = max($tMax[$i], $v);
                    $tMin[$i] = min($tMin[$i], $v);
                }
            }
            $rec['qSoil'][] = [$t, $qSoil];
            $rec['RT'][] = [$t, $method === 'resolved' ? null : $rt1];
            if ($t >= $nextOut - 1e-9 || $t >= $tEnd - 1e-9) {
                $rec['t'][] = $t;
                $rec['T'][] = $T;
                $rec['Ta'][] = $ta1;
                $nextOut += $p['out_every'];
            }
        }
        $H1 = array_sum(array_map(fn ($a, $b) => $a * $b, $M->mul(array_fill(0, $n, 1.0)), $T));
        $balErr = ($H1 - $H0) - ($cumTop - $cumBot);
        $amp = fn (float $z) => 0.5 * (self::interp($z, $fe->x, $tMax) - self::interp($z, $fe->x, $tMin));
        $rtv = array_filter(array_column(array_filter($rec['RT'], fn ($q) => $q[0] > $lastDayFrom), 1), fn ($v) => $v !== null);

        return [
            'method' => $method,
            'x' => $fe->x,
            'i0' => $i0,
            'rec' => $rec,
            'props' => ['lambdaS' => $lamS, 'CS' => $capS, 'CM' => $capM, 'X' => $X,
                        'lambdaM20' => $mulch->lambda($p['phi_m'], 20.0)],
            'metrics' => [
                'T0min' => $tMin[$i0], 'T0max' => $tMax[$i0],
                'Tmmin' => $resolved ? $tMin[0] : null, 'Tmmax' => $resolved ? $tMax[0] : null,
                'A0' => $amp(0.0), 'A5' => $amp(0.05),
                'Qsoil' => ($heatSoil($T) - $Hs0 + $cumBot) / 1e6,
                'RTmin' => $rtv ? min($rtv) : null, 'RTmax' => $rtv ? max($rtv) : null,
                'bal_rel' => abs($balErr) / max(abs($H1 - $H0), abs($cumTop), 1.0),
                'steps' => $steps, 'it' => $iters / max($steps, 1),
            ],
        ];
    }

    /** Chart series for all variants. */
    public static function series(array $r): array
    {
        $p = $r['params'];
        $days = $p['days'];
        $from = max(0.0, $days - 2);                        // last two days
        $out = ['surf' => [], 'd5' => [], 'flux' => [], 'rt' => [], 'prof' => [], 'Ta' => []];
        foreach ($r['runs'] as $k => $run) {
            $s = $d5 = [];
            foreach ($run['rec']['t'] as $i => $t) {
                $d = $t / Physics::DAY;
                if ($d < $from - 1e-9) {
                    continue;
                }
                $s[] = [round($d, 4), round($run['rec']['T'][$i][$run['i0']], 3)];
                $d5[] = [round($d, 4), round(self::interp(0.05, $run['x'], $run['rec']['T'][$i]), 3)];
                if ($k === array_key_first($r['runs'])) {
                    $out['Ta'][] = [round($d, 4), round($run['rec']['Ta'][$i], 3)];
                }
            }
            $out['surf'][$k] = $s;
            $out['d5'][$k] = $d5;
            $out['flux'][$k] = array_values(array_map(fn ($q) => [round($q[0] / Physics::DAY, 4), round($q[1], 2)],
                array_filter($run['rec']['qSoil'], fn ($q) => $q[0] / Physics::DAY >= $from - 1e-9)));
            if ($k === 'balance') {
                $out['rt'] = array_values(array_map(fn ($q) => [round($q[0] / Physics::DAY, 4), round($q[1], 4)],
                    array_filter($run['rec']['RT'], fn ($q) => $q[0] / Physics::DAY >= $from - 1e-9)));
            }
        }
        // profiles at 06:00 and 15:00 of the last day, incl. the mulch layer in the resolved run
        foreach ([6, 15] as $hr) {
            $target = (max(0.0, $days - 1)) * Physics::DAY + $hr * 3600;
            foreach ($r['runs'] as $k => $run) {
                $best = 0;
                foreach ($run['rec']['t'] as $i => $t) {
                    if (abs($t - $target) < abs($run['rec']['t'][$best] - $target)) {
                        $best = $i;
                    }
                }
                $pts = [];
                foreach ($run['x'] as $j => $xx) {
                    if ($xx <= 0.30 + 1e-9) {
                        $pts[] = [round($run['rec']['T'][$best][$j], 3), round($xx * 100, 2)];
                    }
                }
                $out['prof'][] = ['label' => self::METHODS[$k] . sprintf(', %02d:00', $hr), 'method' => $k, 'hour' => $hr, 'data' => $pts];
            }
        }
        return $out;
    }

    private static function interp(float $z, array $xs, array $ys): float
    {
        $n = count($xs);
        if ($z <= $xs[0]) {
            return $ys[0];
        }
        for ($i = 1; $i < $n; $i++) {
            if ($z <= $xs[$i]) {
                $w = ($z - $xs[$i - 1]) / ($xs[$i] - $xs[$i - 1]);
                return $ys[$i - 1] + $w * ($ys[$i] - $ys[$i - 1]);
            }
        }
        return $ys[$n - 1];
    }
}
