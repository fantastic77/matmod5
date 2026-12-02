<?php

namespace App\Services\Mulch;

/**
 * Square band matrix with half-bandwidth $w (quadratic elements give w = 2).
 * Storage: $a[$i][$j - $i + $w].
 */
class BandMatrix
{
    public array $a;

    public function __construct(public int $n, public int $w = 2)
    {
        $this->a = array_fill(0, $n, array_fill(0, 2 * $w + 1, 0.0));
    }

    public function add(int $i, int $j, float $v): void
    {
        $this->a[$i][$j - $i + $this->w] += $v;
    }

    public function get(int $i, int $j): float
    {
        $k = $j - $i + $this->w;
        return ($k < 0 || $k > 2 * $this->w) ? 0.0 : $this->a[$i][$k];
    }

    /** this*alpha + other*beta (same shape). */
    public function combine(float $alpha, BandMatrix $o, float $beta): BandMatrix
    {
        $r = new BandMatrix($this->n, $this->w);
        $wd = 2 * $this->w;
        for ($i = 0; $i < $this->n; $i++) {
            $ra = $this->a[$i];
            $rb = $o->a[$i];
            $row = [];
            for ($k = 0; $k <= $wd; $k++) {
                $row[$k] = $alpha * $ra[$k] + $beta * $rb[$k];
            }
            $r->a[$i] = $row;
        }
        return $r;
    }

    public function mul(array $x): array
    {
        $n = $this->n;
        $w = $this->w;
        $y = array_fill(0, $n, 0.0);
        for ($i = 0; $i < $n; $i++) {
            $s = 0.0;
            $j0 = max(0, $i - $w);
            $j1 = min($n - 1, $i + $w);
            $row = $this->a[$i];
            for ($j = $j0; $j <= $j1; $j++) {
                $s += $row[$j - $i + $w] * $x[$j];
            }
            $y[$i] = $s;
        }
        return $y;
    }

    /** Apply Dirichlet condition u_i = val to system (this, b) in place. */
    public function dirichlet(array &$b, int $i, float $val): void
    {
        $n = $this->n;
        $w = $this->w;
        for ($r = max(0, $i - $w); $r <= min($n - 1, $i + $w); $r++) {
            if ($r === $i) {
                continue;
            }
            $b[$r] -= $this->a[$r][$i - $r + $w] * $val;
            $this->a[$r][$i - $r + $w] = 0.0;
        }
        $this->a[$i] = array_fill(0, 2 * $w + 1, 0.0);
        $this->a[$i][$w] = 1.0;
        $b[$i] = $val;
    }

    /** Solve this * x = b by banded Gaussian elimination (no pivoting; matrices are diagonally dominant). */
    public function solve(array $b): array
    {
        $n = $this->n;
        $w = $this->w;
        $a = $this->a;
        for ($k = 0; $k < $n - 1; $k++) {
            $piv = $a[$k][$w];
            if ($piv == 0.0) {
                throw new \RuntimeException("Zero pivot at row $k");
            }
            $iEnd = min($n - 1, $k + $w);
            for ($i = $k + 1; $i <= $iEnd; $i++) {
                $f = $a[$i][$k - $i + $w] / $piv;
                if ($f == 0.0) {
                    continue;
                }
                $a[$i][$k - $i + $w] = 0.0;
                $jEnd = min($n - 1, $k + $w);
                for ($j = $k + 1; $j <= $jEnd; $j++) {
                    $a[$i][$j - $i + $w] -= $f * $a[$k][$j - $k + $w];
                }
                $b[$i] -= $f * $b[$k];
            }
        }
        $x = array_fill(0, $n, 0.0);
        for ($i = $n - 1; $i >= 0; $i--) {
            $s = $b[$i];
            $jEnd = min($n - 1, $i + $w);
            for ($j = $i + 1; $j <= $jEnd; $j++) {
                $s -= $a[$i][$j - $i + $w] * $x[$j];
            }
            $x[$i] = $s / $a[$i][$w];
        }
        return $x;
    }
}
