<?php

namespace App\Http\Controllers;

use App\Services\Heat\HeatProblem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HeatController extends Controller
{
    private const RULES = [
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
        'days' => 'required|numeric|min:0.25|max:60',
        'dt' => 'required|numeric|min:10|max:3600',
    ];

    /** Form with defaults; with ?run=1 the problem is solved and results are shown on the same page. */
    public function index(Request $request)
    {
        $d = HeatProblem::defaults();
        $input = array_merge(array_intersect_key($d, self::RULES), $request->only(array_keys(self::RULES)));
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
                $p = array_map(fn ($x) => (float) $x, $v->validated());
                $p['ne'] = (int) $p['ne'];
                $r = HeatProblem::run($p);
                $s = HeatProblem::series($r);
            }
        }

        return view('heat.index', ['in' => $input, 'errs' => $errors, 'r' => $r, 's' => $s, 'depths' => HeatProblem::DEPTHS]);
    }
}
