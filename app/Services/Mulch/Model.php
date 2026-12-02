<?php

namespace App\Services\Mulch;

/**
 * Coupled heat and moisture transfer in soil under a thin mulch layer with balance (Robin) boundary
 * conditions at x = 0. Quadratic FEM, Crank–Nicolson scheme, modified Picard iterations, adaptive Δt.
 */
class Model
{
    public function __construct(
        public FiniteElements $fe,
        public Soil $soil,
        public ?Mulch $mulch,
        public Atmosphere $atm,
        public float $tBottom = 15.0,
        public float $hBottom = -0.5,
    ) {
    }

    /**
     * Balance boundary condition coefficients (eqs. 3.12, 3.16–3.18).
     * @return array{RT: float, Rh: float, Ta: float, haL: float, qT: float, qw: float}
     */
    public function topBc(float $t0, float $h0, float $t): array
    {
        $ta = $this->atm->ta($t);
        $phia = $this->atm->phi($t);
        $tb = 0.5 * ($t0 + $ta);
        $L = $this->mulch?->l ?? 0.0;
        $h0r = Physics::hr($h0, $tb);
        $phim = 0.5 * ($phia + $h0r);
        $rt = 1 / $this->atm->alpha + ($L > 0 ? $L / $this->mulch->lambda($phim, $tb) : 0.0);
        $r = $this->atm->ra + ($L > 0 ? $this->mulch->rv($tb) : 0.0);
        $rs = Physics::rhoSv($tb);
        $qw = $rs * ($phia - $h0r) / (Physics::RHO_W * $r);
        $ha = Physics::hOfPhi($phia, $tb);
        $num = $ha + $L - $h0;
        $dq = $rs * $h0r * Physics::MW * Physics::G / (Physics::RG * ($tb + 273.15)) / (Physics::RHO_W * $r);
        if (abs($qw) < 1e-30 || $num / $qw <= 0 || abs($num) < 1e-3) {
            $rh = 1 / $dq;   // tangent limit
        } else {
            $rh = $num / $qw;
        }
        return ['RT' => $rt, 'Rh' => $rh, 'Ta' => $ta, 'haL' => $ha + $L, 'qT' => ($ta - $t0) / $rt, 'qw' => $qw];
    }

    /** Richards system: M (capacity), K, F (gravity + BC), qw, Θ (nodal water storages). */
    public function richardsSys(array $h, array $T, float $t): array
    {
        $fe = $this->fe;
        $s = $this->soil;
        $hg = $fe->atGp($h);
        $tg = $fe->atGp($T);
        $cg = $kg = $thg = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $hv) {
                $cg[$e][$g] = $s->c($hv);
                $kg[$e][$g] = $s->k($hv, $tg[$e][$g]);
                $thg[$e][$g] = $s->theta($hv);
            }
        }
        [$M, $K, $f] = $fe->assemble($cg, $kg, null, $kg);
        $th = $fe->loadVector($thg);
        $bc = $this->topBc($T[0], $h[0], $t);
        $K->add(0, 0, 1 / $bc['Rh']);
        $f[0] += $bc['haL'] / $bc['Rh'];
        return ['M' => $M, 'K' => $K, 'F' => $f, 'qw' => $bc['qw'], 'Th' => $th];
    }

    /** Heat system with convective term: M, K, F, qT. */
    public function heatSys(array $h, array $T, float $t): array
    {
        $fe = $this->fe;
        $s = $this->soil;
        $hg = $fe->atGp($h);
        $tg = $fe->atGp($T);
        $dh = $fe->gradGp($h);
        $cm = $cd = $ca = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $hv) {
                $th = $s->theta($hv);
                $u = -$s->k($hv, $tg[$e][$g]) * ($dh[$e][$g] - 1.0);
                $cm[$e][$g] = $s->cv($th);
                $cd[$e][$g] = $s->lambda($th);
                $ca[$e][$g] = Physics::RHO_W * Physics::C_W * $u;
            }
        }
        [$M, $K] = $fe->assemble($cm, $cd, $ca);
        $bc = $this->topBc($T[0], $h[0], $t);
        $K->add(0, 0, 1 / $bc['RT']);
        $F = array_fill(0, $fe->nn, 0.0);
        $F[0] = $bc['Ta'] / $bc['RT'];
        return ['M' => $M, 'K' => $K, 'F' => $F, 'qT' => $bc['qT']];
    }

    private static function axpy(array ...$terms): array
    {
        // terms: [coef, vector] pairs flattened as arrays [c, v]
        $n = count($terms[0][1]);
        $r = array_fill(0, $n, 0.0);
        foreach ($terms as [$c, $v]) {
            for ($i = 0; $i < $n; $i++) {
                $r[$i] += $c * $v[$i];
            }
        }
        return $r;
    }

    private static function relDiff(array $a, array $b): float
    {
        $d = 0.0;
        $na = 0.0;
        foreach ($a as $i => $v) {
            $d += ($v - $b[$i]) ** 2;
            $na += $v * $v;
        }
        return sqrt($d) / max(sqrt($na), 1.0);
    }

    /** One Crank–Nicolson step with Picard iterations. */
    public function step(array $hn, array $Tn, float $t, float $dt, float $tol, int $kmax, ?array $cache): array
    {
        $sh = $cache['h'] ?? $this->richardsSys($hn, $Tn, $t);
        $sT = $cache['T'] ?? $this->heatSys($hn, $Tn, $t);
        $qwN = $sh['qw1'] ?? $sh['qw'];
        $KhnHn = $sh['K']->mul($hn);
        $KTnTn = $sT['K']->mul($Tn);
        $hk = $hn;
        $Tk = $Tn;
        $eh = $eT = 1.0;
        $last = $this->fe->nn - 1;
        for ($k = 1; $k <= $kmax; $k++) {
            $r = $this->richardsSys($hk, $Tk, $t + $dt);
            $A = $r['M']->combine(1 / $dt, $r['K'], 0.5);
            $b = self::axpy(
                [1 / $dt, $r['M']->mul($hk)],
                [-1 / $dt, $r['Th']],
                [1 / $dt, $sh['Th']],
                [-0.5, $KhnHn],
                [0.5, $r['F']],
                [0.5, $sh['F']],
            );
            $A->dirichlet($b, $last, $this->hBottom);
            $hNew = $A->solve($b);

            $q = $this->heatSys($hNew, $Tk, $t + $dt);
            $Mb = $q['M']->combine(0.5, $sT['M'], 0.5);
            $A2 = $Mb->combine(1 / $dt, $q['K'], 0.5);
            $b2 = self::axpy([1 / $dt, $Mb->mul($Tn)], [-0.5, $KTnTn], [0.5, $q['F']], [0.5, $sT['F']]);
            $A2->dirichlet($b2, $last, $this->tBottom);
            $TNew = $A2->solve($b2);

            $eh = self::relDiff($hNew, $hk);
            $eT = self::relDiff($TNew, $Tk);
            $hk = $hNew;
            $Tk = $TNew;
            if ($eh < $tol && $eT < $tol) {
                break;
            }
        }
        $k = min($k, $kmax);
        $conv = $eh < $tol && $eT < $tol;
        $rh = $this->richardsSys($hk, $Tk, $t + $dt);
        $rT = $this->heatSys($hk, $Tk, $t + $dt);
        // residual of the mixed-form CN equation → bottom flux (mass balance bookkeeping)
        $Khk = $rh['K']->mul($hk);
        $res = self::axpy([1 / $dt, $rh['Th']], [-1 / $dt, $sh['Th']], [0.5, $Khk], [0.5, $KhnHn], [-0.5, $rh['F']], [-0.5, $sh['F']]);
        $qBot = -$res[$last];
        $rh['qw1'] = $rh['qw'];
        $info = ['q_top' => 0.5 * ($qwN + $rh['qw']), 'q_bot' => $qBot, 'qT_top' => 0.5 * ($sT['qT'] + $rT['qT'])];
        return [$hk, $Tk, $k, $conv, ['h' => $rh, 'T' => $rT], $info];
    }

    public function storage(array $h): float
    {
        $hg = $this->fe->atGp($h);
        $th = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $v) {
                $th[$e][$g] = $this->soil->theta($v);
            }
        }
        return $this->fe->integrate($th);
    }

    /**
     * Time integration with adaptive step.
     * @param callable|null $progress fn(float $t, float $tEnd)
     */
    public function run(array $h0, array $T0, float $tEnd, float $dt0 = 30.0, float $dtMin = 0.5, float $dtMax = 900.0,
                        float $outEvery = 1800.0, float $tol = 1e-7, int $kmax = 30, ?callable $progress = null): array
    {
        $h = $h0;
        $T = $T0;
        $t = 0.0;
        $dt = $dt0;
        $cache = null;
        $w0 = $this->storage($h);
        $cumE = $cumB = 0.0;
        $nit = $nsteps = 0;
        $rec = ['t' => [0.0], 'h' => [$h], 'T' => [$T], 'W' => [$w0], 'E' => [0.0], 'B' => [0.0],
                'qw' => [], 'qT' => [], 'RT' => [], 'Rh' => [], 'dt' => []];
        $nextOut = $outEvery;
        $lastReport = 0.0;
        while ($t < $tEnd - 1e-9) {
            $dtTry = min($dt, $tEnd - $t, $nextOut - $t);
            [$hn, $Tn, $k, $conv, $sys, $info] = $this->step($h, $T, $t, $dtTry, $tol, $kmax, $cache);
            if (!$conv && $dtTry > $dtMin) {
                $dt = max($dtTry / 2, $dtMin);
                continue;
            }
            foreach ($hn as $v) {
                if (!is_finite($v)) {
                    throw new \RuntimeException(sprintf('Розрахунок розбігся при t = %.0f с', $t));
                }
            }
            $cache = $sys;
            $h = $hn;
            $T = $Tn;
            $t += $dtTry;
            $cumE += -$info['q_top'] * $dtTry;
            $cumB += $info['q_bot'] * $dtTry;
            $nit += $k;
            $nsteps++;
            if ($k <= 4) {
                $dt = min($dtTry * 1.3, $dtMax);
            } elseif ($k > 10) {
                $dt = max($dtTry * 0.7, $dtMin);
            } else {
                $dt = $dtTry;
            }
            $bc = $this->topBc($T[0], $h[0], $t);
            $rec['qw'][] = [$t, $info['q_top']];
            $rec['qT'][] = [$t, $info['qT_top']];
            $rec['RT'][] = [$t, $bc['RT']];
            $rec['Rh'][] = [$t, $bc['Rh']];
            $rec['dt'][] = [$t, $dtTry];
            if ($t >= $nextOut - 1e-9) {
                $rec['t'][] = $t;
                $rec['h'][] = $h;
                $rec['T'][] = $T;
                $rec['W'][] = $this->storage($h);
                $rec['E'][] = $cumE;
                $rec['B'][] = $cumB;
                $nextOut += $outEvery;
            }
            if ($progress && $t - $lastReport >= 3600) {
                $progress($t, $tEnd);
                $lastReport = $t;
            }
        }
        $w1 = $this->storage($h);
        $rec['mb_err'] = ($w1 - $w0) - (-$cumE - $cumB);
        $rec['nit'] = $nit;
        $rec['nsteps'] = $nsteps;
        $rec['x'] = $this->fe->x;
        return $rec;
    }
}
