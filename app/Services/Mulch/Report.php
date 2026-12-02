<?php

namespace App\Services\Mulch;

/**
 * Builds chart series and Excel workbooks from a stored run.
 */
class Report
{
    public static function series(array $r): array
    {
        $days = $r['params']['days'];
        $x = $r['x'];
        $atm = new Atmosphere($r['params']['Ta_mean'], $r['params']['Ta_amp'], $r['params']['phi_mean'], $r['params']['phi_amp']);
        $evap = $temp = [];
        foreach ($r['t'] as $i => $t) {
            $d = $t / Physics::DAY;
            $evap[] = [round($d, 4), round($r['E'][$i] * 1e3, 4)];
            if ($d >= $days - 1 - 1e-9) {
                $temp[] = [round(($d - ($days - 1)) * 24, 3), round(Analyzer::interp(0.05, $x, $r['T'][$i]), 3),
                           round($r['T'][$i][0], 3), round($atm->ta($t), 3)];
            }
        }
        $prof = [];
        $Tend = end($r['T']);
        foreach ($x as $j => $xx) {
            if ($xx <= 0.30 + 1e-9) {
                $prof[] = [round($xx * 100, 3), round($r['theta_init'][$j], 4), round($r['theta_end'][$j], 4), round($Tend[$j], 3)];
            }
        }
        $rate = [];
        foreach ($r['qw'] as $k => [$t, $q]) {
            if ($t >= ($days - 1) * Physics::DAY) {
                $rt = $r['RT'][$k][1] ?? null;
                $rate[] = [round(($t / Physics::DAY - ($days - 1)) * 24, 3), round(-$q * 86400e3, 4), $rt !== null ? round($rt, 4) : null];
            }
        }
        return compact('evap', 'temp', 'prof', 'rate');
    }

    public static function workbook(array $r, string $path): void
    {
        $s = self::series($r);
        $m = $r['metrics'];
        $w = new XlsxWriter();
        $par = [['Параметр', 'Значення']];
        foreach ($r['params'] as $k => $v) {
            $par[] = [$k, is_bool($v) ? ($v ? 'так' : 'ні') : $v];
        }
        $w->addSheet('Параметри', $par);
        $w->addSheet('Підсумки', [
            ['Показник', 'Значення'],
            ['Випаровування за період, мм', $m['E']],
            ['Випаровування за 1-шу добу, мм', $m['E1']],
            ['Амплітуда T на 5 см (остання доба), K', $m['A5']],
            ['T на 5 см, мін, °C', $m['T5min']], ['T на 5 см, макс, °C', $m['T5max']],
            ['T поверхні ґрунту, мін, °C', $m['T0min']], ['T поверхні ґрунту, макс, °C', $m['T0max']],
            ['R_T мін (остання доба), м²·К/Вт', $m['RTmin']], ['R_T макс (остання доба), м²·К/Вт', $m['RTmax']],
            ['r_m (22 °C), с/м', $m['rv']],
            ['θ на глибині 1 см наприкінці', $m['theta1']],
            ['Кроків за часом', $m['steps']], ['Ітерацій на крок', $m['it']],
            ['Відносна похибка балансу маси', $m['mb_rel']],
            ['Час розрахунку, с', $r['cpu'] ?? null],
        ]);
        $w->addSheet('Випаровування', array_merge([['t, діб', 'Сумарне випаровування, мм']], $s['evap']));
        $w->addSheet('Температура', array_merge([['Година останньої доби', 'T на 5 см, °C', 'T поверхні ґрунту, °C', 'Ta, °C']], $s['temp']));
        $w->addSheet('Профілі', array_merge([['Глибина, см', 'θ початкова', 'θ наприкінці', 'T наприкінці, °C']], $s['prof']));
        $w->addSheet('Інтенсивність і R_T', array_merge([['Година останньої доби', 'Випаровування, мм/добу', 'R_T, м²·К/Вт']], $s['rate']));
        $w->save($path);
    }
}
