<?php

namespace App\Http\Controllers;

use App\Services\Mulch\Report;
use App\Services\Mulch\RunStore;
use App\Services\Mulch\Scenario;
use Illuminate\Http\Request;

class MulchController extends Controller
{
    public function index()
    {
        return view('mulch.index', [
            'd' => Scenario::defaults(),
            'materials' => Scenario::MATERIALS,
            'runs' => RunStore::all(),
        ]);
    }

    public function run(Request $request)
    {
        $v = $request->validate([
            'title' => 'nullable|string|max:100',
            'material' => 'required|in:' . implode(',', array_keys(Scenario::MATERIALS)),
            'L_cm' => 'required|numeric|min:0|max:50',
            'days' => 'required|numeric|min:0.25|max:60',
            'thr' => 'required|numeric|min:0|max:0.5', 'ths' => 'required|numeric|min:0.1|max:0.8',
            'a' => 'required|numeric|min:0.01|max:50', 'n' => 'required|numeric|min:1.01|max:10',
            'Ks_md' => 'required|numeric|min:1e-5|max:20',
            'Ta_mean' => 'required|numeric|min:-30|max:50', 'Ta_amp' => 'required|numeric|min:0|max:30',
            'phi_mean' => 'required|numeric|min:0.05|max:0.98', 'phi_amp' => 'required|numeric|min:0|max:0.6',
            'alpha' => 'required|numeric|min:1|max:100', 'ra' => 'required|numeric|min:10|max:2000',
            'h_top0' => 'required|numeric|min:-100|max:0', 'T_top0' => 'required|numeric|min:-20|max:50',
            'T_bottom' => 'required|numeric|min:-20|max:50', 'h_bottom' => 'required|numeric|min:-100|max:0',
            'ne' => 'required|integer|min:10|max:200', 'dt_max' => 'required|numeric|min:10|max:3600',
        ]);
        if ($v['phi_mean'] + $v['phi_amp'] >= 1 || $v['phi_mean'] - $v['phi_amp'] <= 0) {
            return back()->withInput()->withErrors(['phi_amp' => 'Вологість повітря має лишатися в межах (0, 1).']);
        }
        $p = array_merge($v, ['variable' => $request->boolean('variable')]);
        foreach ($p as $k => $val) {
            if (is_numeric($val) && !in_array($k, ['title', 'material'])) {
                $p[$k] = $k === 'ne' ? (int) $val : (float) $val;
            }
        }
        $title = $p['title'] ?? '';
        unset($p['title']);

        set_time_limit(0);
        ignore_user_abort(true);
        try {
            $rec = Scenario::run($p);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['run' => 'Помилка розрахунку: ' . $e->getMessage()]);
        }
        $id = RunStore::save($rec, null, $title);
        return redirect()->route('mulch.show', $id);
    }

    public function show(string $id)
    {
        $r = RunStore::load($id) ?? abort(404);
        $bare = collect(RunStore::articleRuns())->get('L0');
        return view('mulch.show', ['r' => $r, 's' => Report::series($r), 'bare' => $bare]);
    }

    public function export(string $id)
    {
        $r = RunStore::load($id) ?? abort(404);
        $tmp = tempnam(sys_get_temp_dir(), 'mulch') . '.xlsx';
        Report::workbook($r, $tmp);
        return response()->download($tmp, "mulch-{$id}.xlsx")->deleteFileAfterSend();
    }

    public function destroy(string $id)
    {
        RunStore::delete($id);
        return redirect()->route('mulch.index');
    }

    public function article()
    {
        $runs = RunStore::articleRuns();
        $full = [];
        foreach ($runs as $case => $r) {
            $full[$case] = RunStore::load($r['id']);
        }
        $series = array_map(fn ($r) => Report::series($r), $full);
        $labels = array_map(fn ($c) => $c['label'], Scenario::ARTICLE_CASES);
        return view('mulch.article', ['runs' => $runs, 'series' => $series, 'cases' => Scenario::ARTICLE_CASES, 'labels' => $labels]);
    }
}
