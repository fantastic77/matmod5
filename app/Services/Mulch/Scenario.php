<?php

namespace App\Services\Mulch;

/**
 * Field scenario of the article (Section 5): loam, mulch materials, sinusoidal atmosphere,
 * 1 m profile with Dirichlet conditions at the bottom.
 */
class Scenario
{
    /** Mulch materials (Table 2 of the article). */
    public const MATERIALS = [
        'straw'  => ['label' => 'Солома',      'por' => 0.94, 'lamD' => 0.06, 'lamW' => 0.12, 'beta' => 0.005, 'isoA' => 0.10,  'isoB' => 0.4,  'xMax' => 0.30],
        'bark'   => ['label' => 'Кора',        'por' => 0.82, 'lamD' => 0.08, 'lamW' => 0.16, 'beta' => 0.004, 'isoA' => 0.09,  'isoB' => 0.35, 'xMax' => 0.30],
        'chips'  => ['label' => 'Тріска',      'por' => 0.70, 'lamD' => 0.10, 'lamW' => 0.20, 'beta' => 0.003, 'isoA' => 0.09,  'isoB' => 0.35, 'xMax' => 0.30],
        'gravel' => ['label' => 'Гравій',      'por' => 0.40, 'lamD' => 0.50, 'lamW' => 0.60, 'beta' => 0.0,   'isoA' => 0.002, 'isoB' => 0.3,  'xMax' => 0.01],
    ];

    /** Cases of Table 3 of the article. */
    public const ARTICLE_CASES = [
        'L0'      => ['material' => 'straw',  'L' => 0.00, 'variable' => true,  'label' => 'Без мульчі'],
        'L1'      => ['material' => 'straw',  'L' => 0.01, 'variable' => true,  'label' => 'Солома 1 см'],
        'L2'      => ['material' => 'straw',  'L' => 0.02, 'variable' => true,  'label' => 'Солома 2 см'],
        'L5'      => ['material' => 'straw',  'L' => 0.05, 'variable' => true,  'label' => 'Солома 5 см'],
        'L10'     => ['material' => 'straw',  'L' => 0.10, 'variable' => true,  'label' => 'Солома 10 см'],
        'L15'     => ['material' => 'straw',  'L' => 0.15, 'variable' => true,  'label' => 'Солома 15 см'],
        'bark5'   => ['material' => 'bark',   'L' => 0.05, 'variable' => true,  'label' => 'Кора 5 см'],
        'chips5'  => ['material' => 'chips',  'L' => 0.05, 'variable' => true,  'label' => 'Тріска 5 см'],
        'gravel5' => ['material' => 'gravel', 'L' => 0.05, 'variable' => true,  'label' => 'Гравій 5 см'],
        'L5const' => ['material' => 'straw',  'L' => 0.05, 'variable' => false, 'label' => 'Солома 5 см, сталі λm'],
    ];

    /** Default parameters (field scenario). */
    public static function defaults(): array
    {
        return [
            'material' => 'straw', 'L_cm' => 5.0, 'variable' => true,
            'days' => 10,
            // soil (loam)
            'thr' => 0.078, 'ths' => 0.43, 'a' => 3.6, 'n' => 1.56, 'Ks_md' => 0.2496,
            // atmosphere
            'Ta_mean' => 22.0, 'Ta_amp' => 10.0, 'phi_mean' => 0.55, 'phi_amp' => 0.25, 'alpha' => 15.0, 'ra' => 150.0,
            // profile
            'depth' => 1.0, 'ne' => 60, 'first_mm' => 1.0,
            'h_top0' => -1.5, 'T_top0' => 18.0, 'T_grad' => -3.0, 'T_bottom' => 15.0, 'h_bottom' => -0.5,
            // numerics
            'dt0' => 30.0, 'dt_max' => 900.0, 'tol' => 1e-7, 'out_every' => 1800.0,
        ];
    }

    /** @return array{0: Model, 1: float[], 2: float[]} */
    public static function build(array $p): array
    {
        $p = array_merge(self::defaults(), $p);
        $fe = new FiniteElements(FiniteElements::gradedMesh((float) $p['depth'], (int) $p['ne'], $p['first_mm'] / 1000));
        $soil = new Soil($p['thr'], $p['ths'], $p['a'], $p['n'], $p['Ks_md'] / 86400);
        $L = $p['L_cm'] / 100;
        $mulch = null;
        if ($L > 0) {
            $m = self::MATERIALS[$p['material']];
            $mulch = new Mulch($L, $m['por'], 0.66, $m['lamD'], $m['lamW'], $m['beta'], $m['isoA'], $m['isoB'], $m['xMax'], (bool) $p['variable']);
        }
        $atm = new Atmosphere($p['Ta_mean'], $p['Ta_amp'], $p['phi_mean'], $p['phi_amp'], 9.0, $p['alpha'], $p['ra']);
        $model = new Model($fe, $soil, $mulch, $atm, $p['T_bottom'], $p['h_bottom']);
        $h0 = array_map(fn ($x) => $p['h_top0'] + $x, $fe->x);
        $T0 = array_map(fn ($x) => $p['T_top0'] + $p['T_grad'] * $x, $fe->x);
        return [$model, $h0, $T0];
    }

    public static function run(array $p, ?callable $progress = null): array
    {
        $p = array_merge(self::defaults(), $p);
        [$model, $h0, $T0] = self::build($p);
        $t0 = microtime(true);
        $rec = $model->run($h0, $T0, $p['days'] * Physics::DAY, $p['dt0'], 0.5, $p['dt_max'], $p['out_every'], $p['tol'], 30, $progress);
        $rec['cpu'] = microtime(true) - $t0;
        $rec['params'] = $p;
        $rec['metrics'] = Analyzer::metrics($rec, $model);
        $rec['theta_end'] = array_map(fn ($h) => $model->soil->theta($h), end($rec['h']));
        $rec['theta_init'] = array_map(fn ($h) => $model->soil->theta($h), $rec['h'][0]);
        return $rec;
    }
}
