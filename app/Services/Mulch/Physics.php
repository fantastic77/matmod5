<?php

namespace App\Services\Mulch;

/**
 * Physical constants and property functions shared by soil, mulch and boundary conditions.
 */
final class Physics
{
    public const RHO_W = 1000.0;   // water density, kg/m3
    public const C_W = 4180.0;     // specific heat of water, J/(kg K)
    public const MW = 0.018015;    // molar mass of water, kg/mol
    public const G = 9.81;         // gravity, m/s2
    public const RG = 8.314;       // universal gas constant, J/(mol K)
    public const DAY = 86400.0;

    public static function tk(float $t): float
    {
        return $t + 273.15;
    }

    /** Saturated vapour density, kg/m3. */
    public static function rhoSv(float $t): float
    {
        $k = $t + 273.15;
        return 1e-3 * exp(31.3716 - 6014.79 / $k - 7.92495e-3 * $k) / $k;
    }

    /** Vapour diffusion coefficient in free air, m2/s. */
    public static function dAir(float $t): float
    {
        return 2.12e-5 * (($t + 273.15) / 273.15) ** 2;
    }

    /** Relative humidity of pore air (Kelvin equation). */
    public static function hr(float $h, float $t): float
    {
        return exp(min($h, 0.0) * self::MW * self::G / (self::RG * ($t + 273.15)));
    }

    /** Pressure head in equilibrium with relative humidity phi, m. */
    public static function hOfPhi(float $phi, float $t): float
    {
        return self::RG * ($t + 273.15) * log($phi) / (self::MW * self::G);
    }

    /** Dynamic viscosity of water, Pa s. */
    public static function visc(float $t): float
    {
        return 2.414e-5 * 10 ** (247.8 / ($t + 273.15 - 140.0));
    }
}
