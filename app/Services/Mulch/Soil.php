<?php

namespace App\Services\Mulch;

/**
 * Van Genuchten–Mualem soil with isothermal vapour conductivity and Chung–Horton thermal conductivity.
 */
class Soil
{
    public float $m;
    private float $visc20;

    public function __construct(
        public float $thr = 0.078,
        public float $ths = 0.43,
        public float $a = 3.6,          // 1/m
        public float $n = 1.56,
        public float $ks = 0.2496 / 86400, // m/s
        public array $b = [0.243, 0.393, 1.534],
        public float $rcs = 2.0e6,      // volumetric heat capacity of solids, J/(m3 K)
        public bool $vapor = true,
        public bool $viscosity = true,
    ) {
        $this->m = 1 - 1 / $n;
        $this->visc20 = Physics::visc(20.0);
    }

    public function se(float $h): float
    {
        $hn = min($h, 0.0);
        return (1 + ($this->a * abs($hn)) ** $this->n) ** (-$this->m);
    }

    public function theta(float $h): float
    {
        return $this->thr + ($this->ths - $this->thr) * $this->se($h);
    }

    /** Specific moisture capacity dθ/dh, 1/m. */
    public function c(float $h): float
    {
        if ($h >= 0) {
            return 1e-9;
        }
        $ah = $this->a * abs($h);
        $c = ($this->ths - $this->thr) * $this->m * $this->n * $this->a * $ah ** ($this->n - 1)
            * (1 + $ah ** $this->n) ** (-$this->m - 1);
        return max($c, 1e-12);
    }

    /** Hydraulic conductivity (liquid + isothermal vapour), m/s. */
    public function k(float $h, float $t): float
    {
        $se = min(max($this->se($h), 1e-300), 1.0);
        $kl = $this->ks * sqrt($se) * (1 - (1 - $se ** (1 / $this->m)) ** $this->m) ** 2;
        if ($this->viscosity) {
            $kl *= $this->visc20 / Physics::visc($t);
        }
        if ($this->vapor) {
            $sa = max($this->ths - $this->theta($h), 0.0);
            $tau = $sa ** (7 / 3) / ($this->ths ** 2);
            $dv = $tau * $sa * Physics::dAir($t);
            $tk = $t + 273.15;
            $kl += $dv / Physics::RHO_W * Physics::rhoSv($t) * Physics::MW * Physics::G / (Physics::RG * $tk) * Physics::hr($h, $t);
        }
        return $kl;
    }

    /** Thermal conductivity λ_s(θ), W/(m K). */
    public function lambda(float $th): float
    {
        return $this->b[0] + $this->b[1] * $th + $this->b[2] * sqrt(max($th, 0.0));
    }

    /** Volumetric heat capacity, J/(m3 K). */
    public function cv(float $th): float
    {
        return Physics::RHO_W * Physics::C_W * $th + $this->rcs * (1 - $this->ths);
    }
}
