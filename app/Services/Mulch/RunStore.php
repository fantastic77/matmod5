<?php

namespace App\Services\Mulch;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores computed runs as JSON files in storage/app/mulch (no database needed).
 */
class RunStore
{
    private const DIR = 'mulch/runs';

    public static function save(array $rec, ?string $id = null, string $title = ''): string
    {
        $id = $id ?: now()->format('Ymd-His') . '-' . Str::lower(Str::random(4));
        $rec['id'] = $id;
        $rec['title'] = $title ?: self::autoTitle($rec['params']);
        $rec['created_at'] = now()->toDateTimeString();
        foreach (['qw', 'qT', 'RT', 'Rh', 'dt'] as $k) {
            $rec[$k] = self::thin($rec[$k], 4000);
        }
        $round = fn ($v) => round($v, 6);
        $rec['h'] = array_map(fn ($row) => array_map($round, $row), $rec['h']);
        $rec['T'] = array_map(fn ($row) => array_map($round, $row), $rec['T']);
        Storage::put(self::DIR . "/$id.json", json_encode($rec));
        return $id;
    }

    public static function load(string $id): ?array
    {
        $path = self::DIR . '/' . basename($id) . '.json';
        return Storage::exists($path) ? json_decode(Storage::get($path), true) : null;
    }

    public static function delete(string $id): void
    {
        Storage::delete(self::DIR . '/' . basename($id) . '.json');
    }

    /** List of runs (light summaries), newest first. */
    public static function all(): array
    {
        $out = [];
        foreach (Storage::files(self::DIR) as $f) {
            if (!str_ends_with($f, '.json')) {
                continue;
            }
            $r = json_decode(Storage::get($f), true);
            if (!$r) {
                continue;
            }
            $out[] = ['id' => $r['id'], 'title' => $r['title'], 'created_at' => $r['created_at'] ?? '',
                      'metrics' => $r['metrics'], 'params' => $r['params'], 'cpu' => $r['cpu'] ?? null,
                      'article_case' => $r['article_case'] ?? null];
        }
        usort($out, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $out;
    }

    /** Latest run for each article case (from `php artisan mulch:experiments`). */
    public static function articleRuns(): array
    {
        $res = [];
        foreach (array_reverse(self::all()) as $r) {
            if ($r['article_case']) {
                $res[$r['article_case']] = $r;
            }
        }
        return $res;
    }

    public static function autoTitle(array $p): string
    {
        if (($p['L_cm'] ?? 0) <= 0) {
            return 'Без мульчі';
        }
        $m = Scenario::MATERIALS[$p['material']]['label'] ?? $p['material'];
        return sprintf('%s %s см%s', $m, rtrim(rtrim(number_format($p['L_cm'], 2, '.', ''), '0'), '.'),
            empty($p['variable']) ? ', сталі λm' : '');
    }

    /** Keep at most $max points (uniform thinning, always keeps the last one). */
    public static function thin(array $pts, int $max): array
    {
        $n = count($pts);
        if ($n <= $max) {
            return $pts;
        }
        $step = $n / $max;
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $pts[(int) floor($i * $step)];
        }
        $out[] = $pts[$n - 1];
        return $out;
    }
}
