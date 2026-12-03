<?php

namespace App\Services\Coupled;

use App\Services\Mulch\Analyzer;
use App\Services\Mulch\Atmosphere;
use App\Services\Mulch\Physics;
use App\Services\Mulch\Scenario;

/**
 * Coupled heat and moisture transfer in bare soil (no mulch): the article model (Richards equation in mixed form +
 * heat equation with convection, Crank–Nicolson + modified Picard, adaptive Δt) with L_m = 0, i.e.
 *   R_T = 1/α,   q_w = ρ_sv(T̄)[φ_a − H_r(h(0), T̄)] / (ρ_w r_a)   (article eqs. 3.12, 3.17 with r_m = 0).
 * Reuses Mulch\Scenario / Mulch\Model unchanged; this class only picks the parameters and builds the charts.
 */
class CoupledBareProblem
{
    public static function defaults(): array
    {
        $d = Scenario::defaults();
        return [
            'days' => 3.0,
            'thr' => $d['thr'], 'ths' => $d['ths'], 'a' => $d['a'], 'n' => $d['n'], 'Ks_md' => $d['Ks_md'],
            'Ta_mean' => $d['Ta_mean'], 'Ta_amp' => $d['Ta_amp'], 'phi_mean' => $d['phi_mean'], 'phi_amp' => $d['phi_amp'],
            'alpha' => $d['alpha'], 'ra' => $d['ra'],
            'h_top0' => $d['h_top0'], 'T_top0' => $d['T_top0'], 'T_grad' => $d['T_grad'],
            'h_bottom' => $d['h_bottom'], 'T_bottom' => $d['T_bottom'],
            'depth' => $d['depth'], 'ne' => $d['ne'], 'dt_max' => $d['dt_max'],
        ];
    }

    public const DEPTHS = [0.0, 0.01, 0.05, 0.10, 0.20];

    public static function run(array $p): array
    {
        $p = array_merge(Scenario::defaults(), self::defaults(), $p, ['L_cm' => 0.0]);
        [$model, $h0, $T0] = Scenario::build($p);
        $t0 = microtime(true);
        $rec = $model->run($h0, $T0, $p['days'] * Physics::DAY, $p['dt0'], 0.5, $p['dt_max'], $p['out_every'], $p['tol'], 30);
        $rec['cpu'] = microtime(true) - $t0;
        $rec['params'] = $p;
        $rec['metrics'] = Analyzer::metrics($rec, $model);
        $soil = $model->soil;
        $rec['theta'] = array_map(fn ($row) => array_map(fn ($h) => $soil->theta($h), $row), $rec['h']);
        $rec['W0'] = $rec['W'][0];
        return $rec;
    }

    public static function series(array $r): array
    {
        $p = $r['params'];
        $x = $r['x'];
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], $p['phi_mean'], $p['phi_amp']);
        $time = $evap = [];
        foreach ($r['t'] as $i => $t) {
            $d = round($t / Physics::DAY, 4);
            $row = [$d, round($atm->ta($t), 3), round($atm->phi($t), 4)];
            foreach (self::DEPTHS as $z) {
                $row[] = round(Analyzer::interp($z, $x, $r['T'][$i]), 3);
            }
            foreach (self::DEPTHS as $z) {
                $row[] = round(Analyzer::interp($z, $x, $r['theta'][$i]), 4);
            }
            $row[] = round($r['h'][$i][0], 3);
            $time[] = $row;
            $evap[] = [$d, round($r['E'][$i] * 1e3, 4), round(($r['W'][$i] - $r['W0']) * 1e3, 4)];
        }
        // evaporation rate, mm/day (thinned)
        $rate = [];
        $n = count($r['qw']);
        $step = max(1, intdiv($n, 3000));
        for ($k = 0; $k < $n; $k += $step) {
            $rate[] = [round($r['qw'][$k][0] / Physics::DAY, 4), round(-$r['qw'][$k][1] * 86400e3, 4)];
        }
        // moisture profiles at the start of each day and at the end; temperature profiles over the last day
        $prof = $tprof = [];
        $days = (int) ceil($p['days']);
        $targets = range(0, $days);
        foreach ($targets as $dd) {
            $i = self::nearest($r['t'], min($dd, $p['days']) * Physics::DAY);
            $prof[] = ['label' => sprintf('t = %g доби', round($r['t'][$i] / Physics::DAY, 2)), 'data' => self::profile($x, $r['theta'][$i], 4)];
        }
        $start = max(0.0, $p['days'] - 1) * Physics::DAY;
        foreach ([0, 6, 12, 18] as $hr) {
            $i = self::nearest($r['t'], $start + $hr * 3600);
            $tprof[] = ['label' => sprintf('%02d:00', $hr), 'data' => self::profile($x, $r['T'][$i], 3)];
        }
        return compact('time', 'evap', 'rate', 'prof', 'tprof');
    }

    private static function nearest(array $ts, float $target): int
    {
        $best = 0;
        foreach ($ts as $i => $t) {
            if (abs($t - $target) < abs($ts[$best] - $target)) {
                $best = $i;
            }
        }
        return $best;
    }

    private static function profile(array $x, array $v, int $dec): array
    {
        $pts = [];
        foreach ($x as $j => $xx) {
            if ($xx <= 0.30 + 1e-9) {
                $pts[] = [round($v[$j], $dec), round($xx * 100, 2)];
            }
        }
        return $pts;
    }
}
