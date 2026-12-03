<?php

namespace App\Services\Coupled;

use App\Services\Heat\HeatMulchProblem;
use App\Services\Mulch\Analyzer;
use App\Services\Mulch\Atmosphere;
use App\Services\Mulch\FiniteElements;
use App\Services\Mulch\Mulch;
use App\Services\Mulch\Physics;
use App\Services\Mulch\Scenario;
use App\Services\Mulch\Soil;

/**
 * Coupled heat and moisture transfer in soil under a mulch layer, solved two (optionally three) ways:
 *   - 'balance':  the article model — the mulch is not meshed, balance conditions (3.23), (3.24) with R_T, R_h;
 *   - 'resolved': reference — the mulch layer is part of the domain (LayeredModel + MulchMedium):
 *                 sorption isotherm, vapour-only water flow and λ_m(φ, T) inside the layer, heat capacity C_m,
 *                 atmospheric conditions at its outer surface;
 *   - 'bare':     bare soil (optional, slow: small time steps on a drying surface).
 * Metrics refer to the soil surface x = 0 (node i0) so that the variants are comparable.
 */
class CoupledMulchProblem
{
    public const METHODS = ['balance' => 'Балансові умови', 'resolved' => 'Шар мульчі в області (еталон)', 'bare' => 'Без мульчі'];

    public static function defaults(): array
    {
        return array_merge(CoupledBareProblem::defaults(), [
            'material' => 'straw', 'L_cm' => 5.0, 'variable' => true,
            'rho_m' => null, 'c_m' => null, 'phi_m0' => 0.55, 'ne_m' => 10, 'with_bare' => false,
        ]);
    }

    public static function run(array $p): array
    {
        $p = array_merge(Scenario::defaults(), self::defaults(), array_filter($p, fn ($v) => $v !== null && $v !== ''));
        $mh = HeatMulchProblem::MULCH_HEAT[$p['material']];
        $p['rho_m'] = (float) ($p['rho_m'] ?? $mh['rho']);
        $p['c_m'] = (float) ($p['c_m'] ?? $mh['c']);
        $t0 = microtime(true);
        $runs = ['balance' => self::balance($p), 'resolved' => self::resolved($p)];
        if (!empty($p['with_bare'])) {
            $runs['bare'] = self::balance(array_merge($p, ['L_cm' => 0.0]));
        }
        return ['params' => $p, 'runs' => $runs, 'cpu' => microtime(true) - $t0];
    }

    public static function balance(array $p): array
    {
        [$model, $h0, $T0] = Scenario::build($p);
        $t0 = microtime(true);
        $rec = $model->run($h0, $T0, $p['days'] * Physics::DAY, $p['dt0'], 0.5, $p['dt_max'], $p['out_every'], $p['tol'], 30);
        return self::pack($rec, $model->soil, null, 0, microtime(true) - $t0, $p);
    }

    public static function resolved(array $p): array
    {
        $soil = new Soil($p['thr'], $p['ths'], $p['a'], $p['n'], $p['Ks_md'] / 86400);
        $m = Scenario::MATERIALS[$p['material']];
        $L = $p['L_cm'] / 100;
        $mulch = new Mulch($L, $m['por'], 0.66, $m['lamD'], $m['lamW'], $m['beta'], $m['isoA'], $m['isoB'], $m['xMax'], (bool) $p['variable']);
        $medium = new MulchMedium($mulch, $p['rho_m'], $p['c_m']);
        $nm = (int) $p['ne_m'];
        $xs = FiniteElements::gradedMesh((float) $p['depth'], (int) $p['ne'], $p['first_mm'] / 1000);
        $xm = array_map(fn ($i) => -$L + $L * $i / $nm, range(0, $nm - 1));
        $fe = new FiniteElements(array_merge($xm, $xs));
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], $p['phi_mean'], $p['phi_amp'], 9.0, $p['alpha'], $p['ra']);
        $model = new LayeredModel($fe, $soil, $medium, $nm, $atm, $p['T_bottom'], $p['h_bottom']);
        $T0 = array_map(fn ($x) => $p['T_top0'] + $p['T_grad'] * max($x, 0.0), $fe->x);
        $hm0 = Physics::hOfPhi($p['phi_m0'], $p['T_top0']);
        $i0 = 2 * $nm;
        $h0 = array_map(fn ($x) => $x < 0 ? $hm0 : $p['h_top0'] + $x, $fe->x);
        $h0[$i0] = $p['h_top0'];
        $model->tLast = $T0;
        $t0 = microtime(true);
        $rec = $model->run($h0, $T0, $p['days'] * Physics::DAY, $p['dt0'], 0.5, $p['dt_max'], $p['out_every'], $p['tol'], 30);
        return self::pack($rec, $soil, $medium, $i0, microtime(true) - $t0, $p);
    }

    /** Common record: soil-surface series and metrics, mulch-surface temperature for the resolved layer. */
    public static function pack(array $rec, Soil $soil, ?MulchMedium $medium, int $i0, float $cpu, array $p): array
    {
        $x = $rec['x'];
        $days = $p['days'];
        $T5 = $T0 = $Tm = [];
        $theta = [];
        foreach ($rec['t'] as $i => $t) {
            $theta[$i] = [];
            foreach ($rec['h'][$i] as $j => $hv) {
                $theta[$i][$j] = ($x[$j] < 0 && $medium) ? $medium->theta($hv, $rec['T'][$i][$j]) : $soil->theta($hv);
            }
            if ($t / Physics::DAY >= $days - 1 - 1e-9) {
                $T5[] = Analyzer::interp(0.05, $x, $rec['T'][$i]);
                $T0[] = $rec['T'][$i][$i0];
                $Tm[] = $rec['T'][$i][0];
            }
        }
        $tDays = array_map(fn ($t) => $t / Physics::DAY, $rec['t']);
        $end = count($rec['t']) - 1;
        return [
            'x' => $x, 'i0' => $i0, 't' => $rec['t'], 'T' => $rec['T'], 'h' => $rec['h'], 'theta' => $theta,
            'E' => $rec['E'], 'qw' => $rec['qw'],
            'metrics' => [
                'E' => end($rec['E']) * 1e3,
                'E1' => Analyzer::interp(min(1.0, $days), $tDays, $rec['E']) * 1e3,
                'T0min' => min($T0), 'T0max' => max($T0), 'A5' => max($T5) - min($T5),
                'Tmmin' => $medium ? min($Tm) : null, 'Tmmax' => $medium ? max($Tm) : null,
                'theta1' => Analyzer::interp(0.01, $x, $theta[$end]),
                'theta0' => $theta[$end][$i0],
                'steps' => $rec['nsteps'], 'it' => $rec['nit'] / max($rec['nsteps'], 1),
                'mb_rel' => $rec['mb_err'] / $rec['W'][0], 'cpu' => $cpu,
            ],
        ];
    }

    public static function series(array $r): array
    {
        $p = $r['params'];
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], $p['phi_mean'], $p['phi_amp']);
        $out = ['evap' => [], 'rate' => [], 'T0' => [], 'T5' => [], 'th1' => [], 'Ta' => [], 'prof' => [], 'tprof' => []];
        foreach ($r['runs'] as $k => $run) {
            foreach ($run['t'] as $i => $t) {
                $d = round($t / Physics::DAY, 4);
                $out['evap'][$k][] = [$d, round($run['E'][$i] * 1e3, 4)];
                $out['T0'][$k][] = [$d, round($run['T'][$i][$run['i0']], 3)];
                $out['T5'][$k][] = [$d, round(Analyzer::interp(0.05, $run['x'], $run['T'][$i]), 3)];
                $out['th1'][$k][] = [$d, round(Analyzer::interp(0.01, $run['x'], $run['theta'][$i]), 4)];
                if ($k === 'balance') {
                    $out['Ta'][] = [$d, round($atm->ta($t), 3)];
                }
            }
            $n = count($run['qw']);
            $step = max(1, intdiv($n, 1500));
            for ($j = 0; $j < $n; $j += $step) {
                $out['rate'][$k][] = [round($run['qw'][$j][0] / Physics::DAY, 4), round(-$run['qw'][$j][1] * 86400e3, 4)];
            }
            $end = count($run['t']) - 1;
            $pts = $tp = [];
            foreach ($run['x'] as $j => $xx) {
                if ($xx <= 0.30 + 1e-9) {
                    if ($xx >= 0) {
                        $pts[] = [round($run['theta'][$end][$j], 4), round($xx * 100, 2)];
                    }
                    $tp[] = [round($run['T'][$end][$j], 3), round($xx * 100, 2)];
                }
            }
            $out['prof'][$k] = $pts;
            $out['tprof'][$k] = $tp;
        }
        return $out;
    }
}
