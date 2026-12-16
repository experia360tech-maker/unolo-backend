<?php

namespace App\Services;

use App\Models\AttendanceShift;
use App\Models\Expense;
use App\Models\ExpensePolicy;
use App\Models\LocationPing;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ExpenseClaim
{
    // The caller holds the employee row lock through validation and submission.
    public function prepare(User $user, array $data): Expense
    {
        $policies = ExpensePolicy::where('company_id', $user->company_id)->get();
        $category = mb_strtolower($data['category']);
        $policy = $policies->firstWhere('category', '===', $category);
        if ($policies->isNotEmpty() && ! $policy?->active) {
            throw ValidationException::withMessages(['category' => 'Select an active company category.']);
        }
        if ($policy?->require_receipt && ! isset($data['receipt'])) {
            throw ValidationException::withMessages(['receipt' => 'This category requires a receipt.']);
        }
        unset($data['receipt']);
        $data['category'] = $policy?->category ?? $data['category'];
        $held = Expense::where('user_id', $user->id)->whereDate('expense_date', $data['expense_date'])->whereIn('status', ['pending', 'approved']);
        if ($policy?->vehicle_rates) {
            $this->calculateTravel($user, $policy, $data);
            if ($data['distance_source'] === 'gps') {
                abort_if((clone $held)->where('distance_source', 'gps')->exists(), 409, 'GPS travel already claimed for this day.');
            }
        } else {
            if (isset($data['vehicle']) || isset($data['distance_source']) || isset($data['distance_km'])) {
                throw ValidationException::withMessages(['category' => 'Select a category with vehicle rates.']);
            }
            if (! isset($data['amount'])) {
                throw ValidationException::withMessages(['amount' => 'Enter a claim amount.']);
            }
        }
        $amount = BigDecimal::of((string) $data['amount']);
        if ($policy?->claim_limit && $amount->isGreaterThan($policy->claim_limit)) {
            throw ValidationException::withMessages(['amount' => 'Claim exceeds the category limit.']);
        }
        if ($policy?->daily_limit) {
            $total = $amount;
            foreach ($held->get(['amount', 'category']) as $row) {
                if (mb_strtolower($row->category) === $category) {
                    $total = $total->plus($row->amount);
                }
            }
            abort_if($total->isGreaterThan($policy->daily_limit), 409, 'Daily category limit exceeded.');
        }
        if ($policy?->two_step) {
            $manager = $user->employee?->manager_id;
            $active = User::where('company_id', $user->company_id)->where('is_active', true);
            abort_unless($manager && (clone $active)->whereKey($manager)->whereIn('role', ['manager', 'admin'])->exists(), 409, 'An active reporting manager is required.');
            abort_unless($active->where('role', 'admin')->whereNotIn('id', [$manager, $user->id])->exists(), 409, 'A separate admin must be available for final review.');
        }
        $expense = new Expense($data + ['user_id' => $user->id, 'stage' => $policy?->two_step ? 'manager' : 'single', 'status' => 'pending']);
        $expense->recordAction($user, 'submitted');

        return $expense;
    }

    private function calculateTravel(User $user, ExpensePolicy $policy, array &$data): void
    {
        $rate = $policy->vehicle_rates[$data['vehicle'] ?? ''] ?? null;
        if (! $rate) {
            throw ValidationException::withMessages(['vehicle' => 'Select a configured vehicle.']);
        }
        if (isset($data['amount'])) {
            throw ValidationException::withMessages(['amount' => 'Omit amount for distance claims.']);
        }
        $data['distance_source'] ??= 'manual';
        if ($data['distance_source'] === 'gps') {
            if (isset($data['distance_km'])) {
                throw ValidationException::withMessages(['distance_km' => 'Omit manual distance for GPS claims.']);
            }
            $start = Carbon::parse($data['expense_date'], AttendanceShift::ZONE)->utc();
            $meters = LocationPing::where('user_id', $user->id)->where('recorded_at', '>=', $start)->where('recorded_at', '<', $start->copy()->addDay())->sum('step_m');
            $data['distance_km'] = (string) BigDecimal::of((string) $meters)->dividedBy(1000, 3, RoundingMode::HalfUp);
        }
        $distance = BigDecimal::of((string) ($data['distance_km'] ?? 0));
        if (! $distance->isPositive() || $distance->isGreaterThan('999999.999')) {
            throw ValidationException::withMessages(['distance_km' => 'A positive travel distance within range is required.']);
        }
        $data['rate_per_km'] = (string) $rate;
        $value = $distance->multipliedBy((string) $rate)->toScale(2, RoundingMode::HalfUp);
        if (! $value->isPositive()) {
            throw ValidationException::withMessages(['distance_km' => 'Distance is too small for reimbursement.']);
        }
        $data['amount'] = (string) $value;
    }
}
