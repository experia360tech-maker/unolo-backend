<?php

namespace App\Http\Controllers\Api;

use App\Models\Payslip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollController
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'month' => 'sometimes|date_format:Y-m',
            'user_id' => 'sometimes|integer|min:1',
        ]);

        return Payslip::visibleTo($request->user())->where($filters)
            ->orderByDesc('month')->orderByDesc('id')->paginate(25)->appends($filters);
    }

    public function show(Request $request, int $id)
    {
        return Payslip::visibleTo($request->user())->findOrFail($id);
    }

    public function save(Request $request)
    {
        $amount = 'required|integer|min:0|max:9999999999';
        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'month' => 'required|date_format:Y-m',
            'version' => 'required|integer|min:0',
            'base_paise' => $amount,
            'overtime_minutes' => 'required|integer|between:0,44640',
            'hourly_rate_paise' => $amount,
            'incentives_paise' => $amount,
            'deductions_paise' => $amount,
        ]);
        if ($data['overtime_minutes'] > 0 && ! $data['hourly_rate_paise']) {
            throw ValidationException::withMessages(['hourly_rate_paise' => 'Enter a positive overtime rate.']);
        }

        // Round once to the nearest paise, with half paise rounded up.
        $overtime = intdiv($data['overtime_minutes'] * $data['hourly_rate_paise'] + 30, 60);
        $gross = $data['base_paise'] + $overtime + $data['incentives_paise'];
        if ($data['deductions_paise'] > $gross) {
            throw ValidationException::withMessages(['deductions_paise' => 'Deductions exceed gross pay.']);
        }

        $actor = $request->user();

        return DB::transaction(function () use ($actor, $data, $gross, $overtime) {
            $user = $actor->visibleUsers()->has('employee')->with('employee')
                ->lockForUpdate()->findOrFail($data['user_id']);
            $slip = Payslip::visibleTo($actor)->where('user_id', $user->id)
                ->where('month', $data['month'])->lockForUpdate()->first() ?? new Payslip;
            $creating = ! $slip->exists;
            $this->checkDraft($slip, $data['version']);
            $slip->forceFill(array_merge($data, [
                'company_id' => $actor->company_id,
                'employee_name' => $user->name,
                'employee_code' => $user->employee->employee_code,
                'prepared_by' => $actor->id,
                'version' => $data['version'] + 1,
                'overtime_paise' => $overtime,
                'gross_paise' => $gross,
                'net_paise' => $gross - $data['deductions_paise'],
            ]))->save();

            return response()->json($slip->refresh(), $creating ? 201 : 200);
        });
    }

    public function publish(Request $request, int $id)
    {
        $data = $request->validate(['version' => 'required|integer|min:1']);

        return DB::transaction(function () use ($request, $id, $data) {
            $slip = Payslip::visibleTo($request->user())->lockForUpdate()->findOrFail($id);
            $this->checkDraft($slip, $data['version']);
            $slip->published_by = $request->user()->id;
            $slip->published_at = now();
            $slip->version++;
            $slip->save();

            return $slip;
        });
    }

    private function checkDraft(Payslip $slip, int $version): void
    {
        abort_if($slip->published_at !== null, 409, 'Payslip already published.');
        abort_if((int) $slip->version !== $version, 409, 'Reload the current draft before continuing.');
    }
}
