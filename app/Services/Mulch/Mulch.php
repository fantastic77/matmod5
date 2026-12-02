<?php

namespace App\Services\Mulch;

/**
 * Thin mulch layer accounted for through balance boundary conditions.
 * Oswin isotherm X = A (φ/(1−φ))^B, X ≤ Xmax.
 */
class Mulch
{
    public function __construct(
        public float $l,               // thickness, m
        public float $por = 0.94,
        public float $tau = 0.66,      // tortuosity factor
        public float $lamD = 0.06,     // dry thermal conductivity, W/(m K)
        public float $lamW = 0.12,     // wet thermal conductivity, W/(m K)
        public float $beta = 0.005,    // temperature coefficient, 1/K
        public float $isoA = 0.10,
        public float $isoB = 0.4,
        public float $xMax = 0.30,
        public bool $variable = true,
    ) {
    }

    public function se(float $phi): float
    {
        $phi = min(max($phi, 1e-6), 0.999);
        return min($this->isoA * ($phi / (1 - $phi)) ** $this->isoB, $this->xMax) / $this->xMax;
    }

    public function lambda(float $phi, float $t): float
    {
        if (!$this->variable) {
            return $this->lamD + ($this->lamW - $this->lamD) * $this->se(0.5);
        }
        return ($this->lamD + ($this->lamW - $this->lamD) * $this->se($phi)) * (1 + $this->beta * ($t - 20.0));
    }

    /** Vapour diffusion resistance of the layer, s/m (eq. 3.17). */
    public function rv(float $t): float
    {
        return $this->l > 0 ? $this->l / ($this->tau * $this->por * Physics::dAir($t)) : 0.0;
    }
}
