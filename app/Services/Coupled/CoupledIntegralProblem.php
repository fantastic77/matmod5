<?php

namespace App\Services\Coupled;

use App\Services\Mulch\Physics;
use App\Services\Mulch\Scenario;
use App\Services\Heat\HeatMulchProblem;

/**
 * Coupled heat and moisture transfer under mulch: R_h from the closed form (3.18) versus R_h from its integral
 * definition evaluated numerically on the previous time layer (IntegralRhModel); optionally the resolved mulch layer
 * (CoupledMulchProblem::resolved) as the reference.
 */
class CoupledIntegralProblem
{
    public const METHODS = [
        'balance' => 'R_h за формулою (18)',
        'integral' => 'R_h — чисельні інтеграли (попередній шар)',
        'resolved' => 'Шар мульчі в області (еталон)',
    ];

    public static function defaults(): array
    {
        $d = CoupledMulchProblem::defaults();
        unset($d['with_bare']);
        return array_merge($d, ['n_sub' => 4, 'with_ref' => true]);
    }

    public static function run(array $p): array
    {
        $p = array_merge(Scenario::defaults(), self::defaults(), array_filter($p, fn ($v) => $v !== null && $v !== ''));
        $mh = HeatMulchProblem::MULCH_HEAT[$p['material']];
        $p['rho_m'] = (float) ($p['rho_m'] ?? $mh['rho']);
        $p['c_m'] = (float) ($p['c_m'] ?? $mh['c']);
        $t0 = microtime(true);
        $runs = ['balance' => CoupledMulchProblem::balance($p)];

        [$m, $h0, $T0] = Scenario::build($p);
        $im = new IntegralRhModel($m->fe, $m->soil, $m->mulch, $m->atm, $p['T_bottom'], $p['h_bottom']);
        $im->nSub = (int) $p['n_sub'];
        $c = microtime(true);
        $rec = $im->run($h0, $T0, $p['days'] * Physics::DAY, $p['dt0'], 0.5, $p['dt_max'], $p['out_every'], $p['tol'], 30);
        $runs['integral'] = CoupledMulchProblem::pack($rec, $m->soil, null, 0, microtime(true) - $c, $p);

        if (!empty($p['with_ref'])) {
            $runs['resolved'] = CoupledMulchProblem::resolved($p);
        }

        // R_h histories: integral (lagged) and closed form at the same states; head at the outer mulch surface
        $n = count($im->hist);
        $step = max(1, intdiv($n, 1500));
        $rh = [];
        $dev = 0.0;
        foreach ($im->hist as $i => [$t, $ri, $rf, $hm]) {
            $dev = max($dev, abs($ri / $rf - 1));
            if ($i % $step === 0) {
                $rh[] = [round($t / Physics::DAY, 4), $ri, $rf, round($hm, 1)];
            }
        }
        return ['params' => $p, 'runs' => $runs, 'rh' => $rh, 'rh_dev' => $dev, 'cpu' => microtime(true) - $t0];
    }

    public static function series(array $r): array
    {
        $s = CoupledMulchProblem::series($r);
        $s['rh'] = $r['rh'];
        return $s;
    }
}
