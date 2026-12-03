<?php

namespace App\Services\Coupled;

use App\Services\Mulch\Mulch;
use App\Services\Mulch\Physics;

/**
 * Mulch as a porous medium for the resolved-layer model: water is held by sorption (Oswin isotherm X(φ),
 * φ = H_r(h, T)) and moves only as vapour (isothermal vapour conductivity, article eq. 3.5 with D = τ_m σ_a D_a).
 * Volumetric water content θ_m = ρ_b X / ρ_w.
 */
class MulchMedium
{
    public function __construct(
        public Mulch $mulch,          // λ_m(φ, T), isotherm parameters, porosity, tortuosity
        public float $rhoB,           // bulk density, kg/m3
        public float $cDry,           // dry specific heat, J/(kg K)
    ) {
    }

    public function x(float $h, float $t): float
    {
        $phi = min(max(Physics::hr($h, $t), 1e-6), 0.999);
        $m = $this->mulch;
        return min($m->isoA * ($phi / (1 - $phi)) ** $m->isoB, $m->xMax);
    }

    public function theta(float $h, float $t): float
    {
        return $this->rhoB * $this->x($h, $t) / Physics::RHO_W;
    }

    /** dθ/dh by central difference (only used in the iteration matrix of the mixed form). */
    public function c(float $h, float $t): float
    {
        $d = 1e-3 * max(1.0, abs($h));
        return max(($this->theta(min($h + $d, 0.0), $t) - $this->theta($h - $d, $t)) / (min($h + $d, 0.0) - $h + $d), 1e-12);
    }

    public function k(float $h, float $t): float
    {
        $sa = max($this->mulch->por - $this->theta($h, $t), 0.0);
        $dv = $this->mulch->tau * $sa * Physics::dAir($t);
        return $dv / Physics::RHO_W * Physics::rhoSv($t) * Physics::MW * Physics::G / (Physics::RG * ($t + 273.15)) * Physics::hr($h, $t);
    }

    public function lambda(float $h, float $t): float
    {
        return $this->mulch->lambda(Physics::hr($h, $t), $t);
    }

    public function cv(float $h, float $t): float
    {
        return $this->rhoB * ($this->cDry + $this->x($h, $t) * Physics::C_W);
    }
}
