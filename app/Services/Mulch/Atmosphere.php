<?php

namespace App\Services\Mulch;

/**
 * Sinusoidal diurnal forcing: effective air temperature and relative humidity.
 */
class Atmosphere
{
    public function __construct(
        public float $tMean = 22.0,
        public float $tAmp = 10.0,
        public float $phiMean = 0.55,
        public float $phiAmp = 0.25,
        public float $phaseHours = 9.0,
        public float $alpha = 15.0,    // heat transfer coefficient, W/(m2 K)
        public float $ra = 150.0,      // aerodynamic resistance, s/m
    ) {
    }

    private function s(float $t): float
    {
        return sin(2 * M_PI * ($t / Physics::DAY - $this->phaseHours / 24));
    }

    public function ta(float $t): float
    {
        return $this->tMean + $this->tAmp * $this->s($t);
    }

    public function phi(float $t): float
    {
        return $this->phiMean - $this->phiAmp * $this->s($t);
    }
}
