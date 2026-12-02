<?php

namespace App\Services\Mulch;

/**
 * 1D quadratic Lagrange finite elements on a graded mesh, 5-point Gauss quadrature.
 */
class FiniteElements
{
    public int $ne;
    public int $nn;
    /** @var float[] node coordinates (incl. mid-nodes) */
    public array $x = [];
    /** @var int[][] element connectivity */
    public array $conn = [];
    /** @var float[][] N[g][a] */
    public array $N = [];
    /** @var float[][][] B[e][g][a] = dN/dx */
    public array $B = [];
    /** @var float[][] wJ[e][g] */
    public array $wJ = [];
    public int $ng = 5;

    public function __construct(public array $xe)
    {
        $s = sqrt(10 / 7);
        $gp = [-sqrt(5 + 2 * $s) / 3, -sqrt(5 - 2 * $s) / 3, 0.0, sqrt(5 - 2 * $s) / 3, sqrt(5 + 2 * $s) / 3];
        $r = sqrt(70);
        $gw = [(322 - 13 * $r) / 900, (322 + 13 * $r) / 900, 128 / 225, (322 + 13 * $r) / 900, (322 - 13 * $r) / 900];

        $this->ne = count($xe) - 1;
        $this->nn = 2 * $this->ne + 1;
        for ($e = 0; $e < $this->ne; $e++) {
            $this->x[2 * $e] = $xe[$e];
            $this->x[2 * $e + 1] = 0.5 * ($xe[$e] + $xe[$e + 1]);
            $this->conn[$e] = [2 * $e, 2 * $e + 1, 2 * $e + 2];
        }
        $this->x[2 * $this->ne] = $xe[$this->ne];
        $dN = [];
        foreach ($gp as $g => $xi) {
            $this->N[$g] = [$xi * ($xi - 1) / 2, 1 - $xi * $xi, $xi * ($xi + 1) / 2];
            $dN[$g] = [$xi - 0.5, -2 * $xi, $xi + 0.5];
        }
        for ($e = 0; $e < $this->ne; $e++) {
            $le = $xe[$e + 1] - $xe[$e];
            foreach ($gp as $g => $xi) {
                $this->wJ[$e][$g] = $gw[$g] * $le / 2;
                for ($a = 0; $a < 3; $a++) {
                    $this->B[$e][$g][$a] = $dN[$g][$a] * 2 / $le;
                }
            }
        }
    }

    /** Graded mesh on [0, L] with Ne elements, first element length $first (geometric progression). */
    public static function gradedMesh(float $L, int $ne, ?float $first): array
    {
        if ($first === null || abs($first * $ne - $L) < 1e-12) {
            return array_map(fn ($i) => $L * $i / $ne, range(0, $ne));
        }
        $lo = 1.0 + 1e-9;
        $hi = 2.0;
        $f = fn ($q) => $first * ($q ** $ne - 1) / ($q - 1) - $L;
        for ($k = 0; $k < 200; $k++) {
            $mid = 0.5 * ($lo + $hi);
            if ($f($mid) > 0) {
                $hi = $mid;
            } else {
                $lo = $mid;
            }
        }
        $q = 0.5 * ($lo + $hi);
        $dx = [];
        for ($i = 0; $i < $ne; $i++) {
            $dx[] = $first * $q ** $i;
        }
        $sum = array_sum($dx);
        $x = [0.0];
        $c = 0.0;
        foreach ($dx as $d) {
            $c += $d;
            $x[] = $c * $L / $sum;
        }
        return $x;
    }

    /** Values at Gauss points: [e][g]. */
    public function atGp(array $u): array
    {
        $out = [];
        for ($e = 0; $e < $this->ne; $e++) {
            [$i, $j, $k] = $this->conn[$e];
            $ui = $u[$i]; $uj = $u[$j]; $uk = $u[$k];
            for ($g = 0; $g < $this->ng; $g++) {
                $n = $this->N[$g];
                $out[$e][$g] = $n[0] * $ui + $n[1] * $uj + $n[2] * $uk;
            }
        }
        return $out;
    }

    public function gradGp(array $u): array
    {
        $out = [];
        for ($e = 0; $e < $this->ne; $e++) {
            [$i, $j, $k] = $this->conn[$e];
            for ($g = 0; $g < $this->ng; $g++) {
                $b = $this->B[$e][$g];
                $out[$e][$g] = $b[0] * $u[$i] + $b[1] * $u[$j] + $b[2] * $u[$k];
            }
        }
        return $out;
    }

    /**
     * M_ab = ∫ cMass N_a N_b,  K_ab = ∫ cDiff B_a B_b + ∫ cAdv N_a B_b,  f_a = ∫ cSrc B_a.
     * Coefficients are given at Gauss points [e][g].
     * @return array{0: BandMatrix, 1: BandMatrix, 2: float[]}
     */
    public function assemble(array $cMass, array $cDiff, ?array $cAdv = null, ?array $cSrc = null): array
    {
        $M = new BandMatrix($this->nn, 2);
        $K = new BandMatrix($this->nn, 2);
        $f = array_fill(0, $this->nn, 0.0);
        for ($e = 0; $e < $this->ne; $e++) {
            $c = $this->conn[$e];
            $me = [[0, 0, 0], [0, 0, 0], [0, 0, 0]];
            $ke = [[0, 0, 0], [0, 0, 0], [0, 0, 0]];
            $fe = [0, 0, 0];
            for ($g = 0; $g < $this->ng; $g++) {
                $w = $this->wJ[$e][$g];
                $n = $this->N[$g];
                $b = $this->B[$e][$g];
                $cm = $w * $cMass[$e][$g];
                $cd = $w * $cDiff[$e][$g];
                $ca = $cAdv !== null ? $w * $cAdv[$e][$g] : 0.0;
                for ($a = 0; $a < 3; $a++) {
                    for ($bb = 0; $bb < 3; $bb++) {
                        $me[$a][$bb] += $cm * $n[$a] * $n[$bb];
                        $ke[$a][$bb] += $cd * $b[$a] * $b[$bb] + $ca * $n[$a] * $b[$bb];
                    }
                    if ($cSrc !== null) {
                        $fe[$a] += $w * $cSrc[$e][$g] * $b[$a];
                    }
                }
            }
            for ($a = 0; $a < 3; $a++) {
                for ($bb = 0; $bb < 3; $bb++) {
                    $M->add($c[$a], $c[$bb], $me[$a][$bb]);
                    $K->add($c[$a], $c[$bb], $ke[$a][$bb]);
                }
                $f[$c[$a]] += $fe[$a];
            }
        }
        return [$M, $K, $f];
    }

    /** Lumped vector ∫ v N_a (v given at Gauss points). */
    public function loadVector(array $v): array
    {
        $f = array_fill(0, $this->nn, 0.0);
        for ($e = 0; $e < $this->ne; $e++) {
            $c = $this->conn[$e];
            for ($g = 0; $g < $this->ng; $g++) {
                $w = $this->wJ[$e][$g] * $v[$e][$g];
                $n = $this->N[$g];
                $f[$c[0]] += $w * $n[0];
                $f[$c[1]] += $w * $n[1];
                $f[$c[2]] += $w * $n[2];
            }
        }
        return $f;
    }

    public function integrate(array $v): float
    {
        $s = 0.0;
        for ($e = 0; $e < $this->ne; $e++) {
            for ($g = 0; $g < $this->ng; $g++) {
                $s += $this->wJ[$e][$g] * $v[$e][$g];
            }
        }
        return $s;
    }
}
