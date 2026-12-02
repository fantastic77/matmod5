<?php

namespace App\Services\Mulch;

/**
 * Indicators used in Table 3 of the article.
 */
class Analyzer
{
    public static function interp(float $x, array $xs, array $ys): float
    {
        $n = count($xs);
        if ($x <= $xs[0]) {
            return $ys[0];
        }
        for ($i = 1; $i < $n; $i++) {
            if ($x <= $xs[$i]) {
                $w = ($x - $xs[$i - 1]) / ($xs[$i] - $xs[$i - 1]);
                return $ys[$i - 1] + $w * ($ys[$i] - $ys[$i - 1]);
            }
        }
        return $ys[$n - 1];
    }

    public static function metrics(array $r, Model $m): array
    {
        $days = $r['params']['days'] ?? 10;
        $tDays = array_map(fn ($t) => $t / Physics::DAY, $r['t']);
        $last = $days;
        $T5 = $T0 = [];
        foreach ($r['t'] as $i => $t) {
            $d = $t / Physics::DAY;
            if ($d >= $last - 1 - 1e-9 && $d <= $last + 1e-9) {
                $T5[] = self::interp(0.05, $r['x'], $r['T'][$i]);
                $T0[] = $r['T'][$i][0];
            }
        }
        $rt = array_values(array_filter($r['RT'], fn ($p) => $p[0] > ($last - 1) * Physics::DAY));
        $rtv = array_column($rt, 1);
        $mid = 22.0;
        $E = end($r['E']) * 1e3;
        return [
            'E' => $E,
            'E1' => self::interp(1.0, $tDays, $r['E']) * 1e3,
            'A5' => max($T5) - min($T5),
            'T5min' => min($T5), 'T5max' => max($T5),
            'T0min' => min($T0), 'T0max' => max($T0),
            'RTmin' => $rtv ? min($rtv) : null, 'RTmax' => $rtv ? max($rtv) : null,
            'rv' => $m->mulch ? $m->mulch->rv($mid) : 0.0,
            'steps' => $r['nsteps'], 'it' => $r['nit'] / max($r['nsteps'], 1),
            'mb_rel' => $r['mb_err'] / $r['W'][0],
            'theta1' => self::interp(0.01, $r['x'], array_map(fn ($h) => $m->soil->theta($h), end($r['h']))),
        ];
    }
}
