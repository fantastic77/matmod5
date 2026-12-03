<?php

namespace App\Http\Controllers;

use App\Services\Coupled\CoupledBareProblem;
use App\Services\Coupled\CoupledIntegralProblem;
use App\Services\Heat\HeatMulchProblem;
use App\Services\Mulch\Scenario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CoupledIntegralController extends Controller
{
    private const RULES = [
        'material' => 'required|in:straw,bark,chips,gravel',
        'L_cm' => 'required|numeric|min:0.5|max:30',
        'variable' => 'nullable|boolean',
        'with_ref' => 'nullable|boolean',
        'n_sub' => 'required|integer|min:1|max:50',
        'rho_m' => 'nullable|numeric|min:10|max:3000',
        'c_m' => 'nullable|numeric|min:100|max:5000',
        'phi_m0' => 'required|numeric|min:0.05|max:0.98',
        'ne_m' => 'required|integer|min:4|max:40',
        'days' => 'required|numeric|min:0.25|max:30',
        'thr' => 'required|numeric|min:0|max:0.5', 'ths' => 'required|numeric|min:0.1|max:0.8',
        'a' => 'required|numeric|min:0.01|max:50', 'n' => 'required|numeric|min:1.01|max:10',
        'Ks_md' => 'required|numeric|min:1e-5|max:20',
        'Ta_mean' => 'required|numeric|min:-30|max:50', 'Ta_amp' => 'required|numeric|min:0|max:30',
        'phi_mean' => 'required|numeric|min:0.05|max:0.98', 'phi_amp' => 'required|numeric|min:0|max:0.6',
        'alpha' => 'required|numeric|min:1|max:100', 'ra' => 'required|numeric|min:10|max:2000',
        'h_top0' => 'required|numeric|min:-100|max:0', 'T_top0' => 'required|numeric|min:-20|max:50',
        'T_grad' => 'required|numeric|min:-50|max:50',
        'h_bottom' => 'required|numeric|min:-100|max:0', 'T_bottom' => 'required|numeric|min:-20|max:50',
        'depth' => 'required|numeric|min:0.2|max:5',
        'ne' => 'required|integer|min:10|max:200', 'dt_max' => 'required|numeric|min:10|max:3600',
    ];

    /** Form with defaults; with ?run=1 R_h from formula (18) is compared with R_h from numerical integrals on the previous time layer. */
    public function index(Request $request)
    {
        $d = CoupledIntegralProblem::defaults();
        $input = array_merge(array_intersect_key($d, self::RULES), $request->only(array_keys(self::RULES)));
        if ($request->has('run')) {
            $input['variable'] = $request->boolean('variable');
            $input['with_ref'] = $request->boolean('with_ref');
        }
        $errors = [];
        $r = null;
        $s = null;
        if ($request->has('run')) {
            $v = Validator::make($input, self::RULES);
            $v->after(function ($v) use ($input) {
                if (is_numeric($input['phi_mean']) && is_numeric($input['phi_amp'])
                    && ($input['phi_mean'] + $input['phi_amp'] >= 1 || $input['phi_mean'] - $input['phi_amp'] <= 0)) {
                    $v->errors()->add('phi_amp', 'Вологість повітря має лишатися в межах (0, 1).');
                }
                if (is_numeric($input['thr']) && is_numeric($input['ths']) && $input['thr'] >= $input['ths']) {
                    $v->errors()->add('thr', 'Має бути θr < θs.');
                }
            });
            if ($v->fails()) {
                $errors = $v->errors()->all();
            } else {
                $p = [];
                foreach ($v->validated() as $k => $val) {
                    $p[$k] = match (true) {
                        $k === 'material' => $val,
                        in_array($k, ['variable', 'with_ref']) => (bool) $val,
                        in_array($k, ['ne', 'ne_m', 'n_sub']) => (int) $val,
                        $val === null || $val === '' => null,
                        default => (float) $val,
                    };
                }
                set_time_limit(0);
                try {
                    $r = CoupledIntegralProblem::run($p);
                    $s = CoupledIntegralProblem::series($r);
                } catch (\Throwable $e) {
                    $errors = ['Помилка розрахунку: ' . $e->getMessage()];
                }
            }
        }
        return view('coupled.integral', [
            'in' => $input, 'errs' => $errors, 'r' => $r, 's' => $s,
            'materials' => Scenario::MATERIALS, 'heat' => HeatMulchProblem::MULCH_HEAT, 'methods' => CoupledIntegralProblem::METHODS,
        ]);
    }
}
