<?php

namespace App\Services\Coupled;

use App\Services\Mulch\Model;
use App\Services\Mulch\Physics;

/**
 * Article model with R_h computed from its integral definition instead of the closed form (3.18):
 *
 *   R_h = R_a^h + R_m^h,   R_a^h = ∫_0^δ dz / K_a(h, T),   R_m^h = ∫_{−L_m}^0 dx / K_m(h, T),
 *   q_w = (h_a + L_m − h(0)) / R_h,
 *
 * K_a = D_a ρ_sv β H_r / ρ_w (vapour "conductivity" of still air), K_m = τ_m σ_m K_a, β = M_w g / (R T_K), δ = r_a D_a.
 * The integrals are taken numerically (composite Gauss–Legendre) over the profiles of the PREVIOUS time layer:
 * h and T are linear in each sub-layer between the known values at the interfaces
 *   air:   h_a … h_m,   T_a … T_m;      mulch: h_m … h^n(0),   T_m … T^n(0),
 * where h_m is the head at the outer mulch surface stored from the previous layer and
 * T_m = T_a − (T_a − T^n(0)) / (α R_T). On a time step R_h is therefore constant and the condition is linear in h.
 * After each accepted step h_m is updated from the flux through the air layer: h_m = h_a − q_w^{n+1} R_a^h.
 * The integrals contain T(x) explicitly, so no single averaged temperature T̄ is needed (unlike the Kirchhoff form).
 */
class IntegralRhModel extends Model
{
    private const GX = [-0.9061798459386640, -0.5384693101056831, 0.0, 0.5384693101056831, 0.9061798459386640];
    private const GW = [0.2369268850561891, 0.4786286704993665, 0.5688888888888889, 0.4786286704993665, 0.2369268850561891];

    public int $nSub = 4;          // sub-intervals per layer (× 5 Gauss points)
    public ?float $hm = null;      // head at the outer mulch surface, previous layer
    private ?array $lag = null;    // ['Rh', 'Ra', 'Rm', 'T0', 'h0', 'Tm']
    private ?array $pending = null;
    public array $hist = [];       // [t, R_h(integral), R_h(formula 3.18), h_m]

    /** Vapour conductivity of still air, m/s. */
    public static function ka(float $h, float $t): float
    {
        $beta = Physics::MW * Physics::G / (Physics::RG * ($t + 273.15));
        return Physics::dAir($t) * Physics::rhoSv($t) * $beta * Physics::hr($h, $t) / Physics::RHO_W;
    }

    /** ∫ ds / K over a layer of thickness d with h and T linear from (ha, ta) to (hb, tb). */
    private function resistance(float $d, float $ha, float $hb, float $ta, float $tb, float $factor): float
    {
        $s = 0.0;
        $n = $this->nSub;
        for ($i = 0; $i < $n; $i++) {
            foreach (self::GX as $g => $xi) {
                $u = ($i + 0.5 * ($xi + 1)) / $n;
                $s += self::GW[$g] * 0.5 / $n / ($factor * self::ka($ha + $u * ($hb - $ha), $ta + $u * ($tb - $ta)));
            }
        }
        return $d * $s;
    }

    /** Initial h_m: steady Kirchhoff (Fick) estimate H_r(h_m) = (r_m φ_a + r_a H_r(h0)) / (r_a + r_m). */
    private function initHm(float $t0, float $h0, float $t): float
    {
        $ta = $this->atm->ta($t);
        $tb = 0.5 * ($t0 + $ta);
        $ra = $this->atm->ra;
        $rm = $this->mulch->rv($tb);
        $hr = ($rm * $this->atm->phi($t) + $ra * Physics::hr($h0, $tb)) / ($ra + $rm);
        return Physics::hOfPhi($hr, $tb);
    }

    private function updateLag(float $t0, float $h0, float $t): void
    {
        $this->hm ??= $this->initHm($t0, $h0, $t);
        $ta = $this->atm->ta($t);
        $rt = parent::topBc($t0, $h0, $t)['RT'];
        $tm = $ta - ($ta - $t0) / ($this->atm->alpha * $rt);
        $ha = Physics::hOfPhi($this->atm->phi($t), $ta);
        $delta = $this->atm->ra * Physics::dAir($ta);
        $m = $this->mulch;
        $Ra = $this->resistance($delta, $ha, $this->hm, $ta, $tm, 1.0);
        $Rm = $this->resistance($m->l, $this->hm, $h0, $tm, $t0, $m->tau * $m->por);
        $this->lag = ['Rh' => $Ra + $Rm, 'Ra' => $Ra, 'Rm' => $Rm, 'T0' => $t0, 'h0' => $h0, 'Tm' => $tm];
        $this->hist[] = [$t, $Ra + $Rm, parent::topBc($t0, $h0, $t)['Rh'], $this->hm];
    }

    public function topBc(float $t0, float $h0, float $t): array
    {
        $bc = parent::topBc($t0, $h0, $t);
        if ($this->lag === null) {
            $this->updateLag($t0, $h0, $t);
        }
        $ta = $this->atm->ta($t);
        $haL = Physics::hOfPhi($this->atm->phi($t), $ta) + $this->mulch->l;
        $bc['Rh'] = $this->lag['Rh'];
        $bc['haL'] = $haL;
        $bc['qw'] = ($haL - $h0) / $this->lag['Rh'];
        return $bc;
    }

    public function step(array $hn, array $Tn, float $t, float $dt, float $tol, int $kmax, ?array $cache): array
    {
        // the previous step was accepted iff time has advanced to its end: commit its h_m
        if ($this->pending !== null && abs($this->pending['t'] - $t) < 1e-6) {
            $this->hm = $this->pending['hm'];
        }
        $this->pending = null;
        $this->updateLag($Tn[0], $hn[0], $t);
        $res = parent::step($hn, $Tn, $t, $dt, $tol, $kmax, $cache);
        $h1 = $res[0][0];
        $ta = $this->atm->ta($t + $dt);
        $ha = Physics::hOfPhi($this->atm->phi($t + $dt), $ta);
        $q = ($ha + $this->mulch->l - $h1) / $this->lag['Rh'];
        $this->pending = ['t' => $t + $dt, 'hm' => min($ha - $q * $this->lag['Ra'], 0.0)];
        return $res;
    }
}
