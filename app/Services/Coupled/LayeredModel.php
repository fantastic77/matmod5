<?php

namespace App\Services\Coupled;

use App\Services\Mulch\Atmosphere;
use App\Services\Mulch\FiniteElements;
use App\Services\Mulch\Model;
use App\Services\Mulch\Physics;
use App\Services\Mulch\Soil;

/**
 * The article's coupled model on a domain that contains the mulch layer itself (reference solution):
 * elements with index < $nMulch are mulch (MulchMedium), the rest are soil. The atmospheric Robin conditions
 * (Model::topBc with no mulch, i.e. R_T = 1/α and r_a only) act on node 0 = the outer surface of the mulch.
 * Liquid flow and convective heat transport in the mulch are neglected (article eq. 3.6).
 * Time stepping, Picard iterations and bookkeeping are inherited from Model unchanged.
 */
class LayeredModel extends Model
{
    /** Temperature field used to evaluate water stored in the mulch (θ_m depends on T). */
    public array $tLast = [];

    public function __construct(FiniteElements $fe, Soil $soil, public MulchMedium $medium, public int $nMulch,
                                Atmosphere $atm, float $tBottom, float $hBottom)
    {
        parent::__construct($fe, $soil, null, $atm, $tBottom, $hBottom);
    }

    public function richardsSys(array $h, array $T, float $t): array
    {
        $fe = $this->fe;
        $s = $this->soil;
        $m = $this->medium;
        $hg = $fe->atGp($h);
        $tg = $fe->atGp($T);
        $cg = $kg = $thg = $src = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $hv) {
                $tv = $tg[$e][$g];
                if ($e < $this->nMulch) {
                    $cg[$e][$g] = $m->c($hv, $tv);
                    $kg[$e][$g] = $m->k($hv, $tv);
                    $thg[$e][$g] = $m->theta($hv, $tv);
                } else {
                    $cg[$e][$g] = $s->c($hv);
                    $kg[$e][$g] = $s->k($hv, $tv);
                    $thg[$e][$g] = $s->theta($hv);
                }
            }
        }
        [$M, $K, $f] = $fe->assemble($cg, $kg, null, $kg);
        $th = $fe->loadVector($thg);
        $bc = $this->topBc($T[0], $h[0], $t);
        $K->add(0, 0, 1 / $bc['Rh']);
        $f[0] += $bc['haL'] / $bc['Rh'];
        return ['M' => $M, 'K' => $K, 'F' => $f, 'qw' => $bc['qw'], 'Th' => $th];
    }

    public function heatSys(array $h, array $T, float $t): array
    {
        $fe = $this->fe;
        $s = $this->soil;
        $m = $this->medium;
        $this->tLast = $T;
        $hg = $fe->atGp($h);
        $tg = $fe->atGp($T);
        $dh = $fe->gradGp($h);
        $cm = $cd = $ca = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $hv) {
                $tv = $tg[$e][$g];
                if ($e < $this->nMulch) {
                    $cm[$e][$g] = $m->cv($hv, $tv);
                    $cd[$e][$g] = $m->lambda($hv, $tv);
                    $ca[$e][$g] = 0.0;
                } else {
                    $th = $s->theta($hv);
                    $cm[$e][$g] = $s->cv($th);
                    $cd[$e][$g] = $s->lambda($th);
                    $ca[$e][$g] = Physics::RHO_W * Physics::C_W * (-$s->k($hv, $tv) * ($dh[$e][$g] - 1.0));
                }
            }
        }
        [$M, $K] = $fe->assemble($cm, $cd, $ca);
        $bc = $this->topBc($T[0], $h[0], $t);
        $K->add(0, 0, 1 / $bc['RT']);
        $F = array_fill(0, $fe->nn, 0.0);
        $F[0] = $bc['Ta'] / $bc['RT'];
        return ['M' => $M, 'K' => $K, 'F' => $F, 'qT' => $bc['qT']];
    }

    public function storage(array $h): float
    {
        $hg = $this->fe->atGp($h);
        $tg = $this->tLast ? $this->fe->atGp($this->tLast) : null;
        $th = [];
        foreach ($hg as $e => $row) {
            foreach ($row as $g => $v) {
                $th[$e][$g] = $e < $this->nMulch ? $this->medium->theta($v, $tg ? $tg[$e][$g] : 20.0) : $this->soil->theta($v);
            }
        }
        return $this->fe->integrate($th);
    }
}
