<?php

namespace App\Http\Controllers;

use App\Services\Heat\HeatMulchProblem;
use App\Services\Mulch\Scenario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HeatMulchController extends Controller
{
    private const RULES = [
        'material' => 'required|in:straw,bark,chips,gravel',
        'L_cm' => 'required|numeric|min:0|max:50',
        'phi_m' => 'required|numeric|min:0.05|max:0.98',
        'variable' => 'nullable|boolean',
        'rho_m' => 'nullable|numeric|min:10|max:3000',
        'c_m' => 'nullable|numeric|min:100|max:5000',
        'theta' => 'required|numeric|min:0|max:0.8',
        'thr' => 'required|numeric|min:0|max:0.5',
        'ths' => 'required|numeric|min:0.1|max:0.8',
        'Csk_MJ' => 'required|numeric|min:0.5|max:5',
        'Ta_mean' => 'required|numeric|min:-30|max:50',
        'Ta_amp' => 'required|numeric|min:0|max:30',
        'alpha' => 'required|numeric|min:1|max:100',
        'T_top0' => 'required|numeric|min:-20|max:50',
        'T_grad' => 'required|numeric|min:-50|max:50',
        'T_bottom' => 'required|numeric|min:-20|max:50',
        'depth' => 'required|numeric|min:0.2|max:5',
        'ne' => 'required|integer|min:10|max:200',
        'ne_m' => 'required|integer|min:2|max:50',
        'days' => 'required|numeric|min:0.25|max:60',
        'dt' => 'required|numeric|min:10|max:3600',
    ];

    /** Form with defaults; with ?run=1 the three variants are solved and compared on the same page. */
    public function index(Request $request)
    {
        $d = HeatMulchProblem::defaults();
        $input = array_merge(array_intersect_key($d, self::RULES), $request->only(array_keys(self::RULES)));
        if ($request->has('run')) {
            $input['variable'] = $request->boolean('variable');
        }
        $errors = [];
        $r = null;
        $s = null;

        if ($request->has('run')) {
            $v = Validator::make($input, self::RULES);
            $v->after(function ($v) use ($input) {
                if (is_numeric($input['theta']) && is_numeric($input['thr']) && is_numeric($input['ths'])
                    && ($input['theta'] < $input['thr'] || $input['theta'] > $input['ths'])) {
                    $v->errors()->add('theta', 'Вологість θ має бути в межах [θr, θs].');
                }
            });
            if ($v->fails()) {
                $errors = $v->errors()->all();
            } else {
                $p = [];
                foreach ($v->validated() as $k => $val) {
                    $p[$k] = match (true) {
                        $k === 'material' => $val,
                        $k === 'variable' => (bool) $val,
                        in_array($k, ['ne', 'ne_m']) => (int) $val,
                        $val === null || $val === '' => null,
                        default => (float) $val,
                    };
                }
                set_time_limit(0);
                $r = HeatMulchProblem::run($p);
                $s = HeatMulchProblem::series($r);
            }
        }

        return view('heat.mulch', [
            'in' => $input, 'errs' => $errors, 'r' => $r, 's' => $s,
            'materials' => Scenario::MATERIALS, 'heat' => HeatMulchProblem::MULCH_HEAT, 'methods' => HeatMulchProblem::METHODS,
        ]);
    }
}
