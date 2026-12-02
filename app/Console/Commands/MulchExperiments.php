<?php

namespace App\Console\Commands;

use App\Services\Mulch\RunStore;
use App\Services\Mulch\Scenario;
use Illuminate\Console\Command;

class MulchExperiments extends Command
{
    protected $signature = 'mulch:experiments {cases?* : L0 L1 L2 L5 L10 L15 bark5 chips5 gravel5 L5const (за замовчуванням усі)}';

    protected $description = 'Чисельні експерименти статті (табл. 3): польовий сценарій, 10 діб';

    public function handle(): int
    {
        $cases = $this->argument('cases') ?: array_keys(Scenario::ARTICLE_CASES);
        $rows = [];
        $bare = null;
        foreach ($cases as $case) {
            if (!isset(Scenario::ARTICLE_CASES[$case])) {
                $this->error("Невідомий випадок: $case");
                return self::FAILURE;
            }
            $c = Scenario::ARTICLE_CASES[$case];
            $this->info("▶ {$c['label']} ...");
            $bar = $this->output->createProgressBar(240);
            $rec = Scenario::run(['material' => $c['material'], 'L_cm' => $c['L'] * 100, 'variable' => $c['variable']],
                function ($t, $tEnd) use ($bar) { $bar->setProgress((int) round($t / 3600)); });
            $bar->finish();
            $this->newLine();
            $rec['article_case'] = $case;
            RunStore::save($rec, 'article-' . $case, $c['label']);
            $m = $rec['metrics'];
            if ($case === 'L0') {
                $bare = $m;
            }
            $rows[] = [$c['label'], round($m['rv']), $m['RTmin'] !== null ? sprintf('%.3f…%.3f', $m['RTmin'], $m['RTmax']) : '',
                       sprintf('%.2f', $m['E']), $m, sprintf('%.2f', $m['A5']), sprintf('%.1f…%.1f', $m['T0min'], $m['T0max']),
                       $m['steps'], sprintf('%.2f', $m['it']), sprintf('%.1e', $m['mb_rel']), sprintf('%.0f', $rec['cpu'])];
        }
        $bare = $bare ?? (RunStore::articleRuns()['L0']['metrics'] ?? null);
        $table = [];
        foreach ($rows as $r) {
            $m = $r[4];
            $red1 = $bare ? sprintf('%.1f', 100 * (1 - $m['E1'] / $bare['E1'])) : '—';
            $red = $bare ? sprintf('%.1f', 100 * (1 - $m['E'] / $bare['E'])) : '—';
            $table[] = [$r[0], $r[1], $r[2], $r[3], $red1, $red, $r[5], $r[6], $r[7], $r[8], $r[9], $r[10]];
        }
        $this->table(['Випадок', 'r_m, с/м', 'R_T, м²К/Вт', 'E, мм', 'Зменш. 1 доба, %', 'Зменш. 10 діб, %',
                      'A(T 5 см), K', 'T₀ мін…макс', 'Кроків', 'Ітер./крок', 'Баланс маси', 'Час, с'], $table);
        $this->info('Результати збережено; сторінка: /mulch/article');
        return self::SUCCESS;
    }
}
