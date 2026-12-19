<?php

namespace App\Http\Controllers\Api;

use App\Models\Expense;
use App\Models\TravelRequest;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TravelController
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => 'sometimes|in:pending,approved,rejected,cancelled,settled',
            'user_id' => 'sometimes|integer|min:1',
        ]);

        return TravelRequest::visibleTo($request->user())->where($filters)
            ->orderByDesc('id')->paginate(25)->withQueryString();
    }

    public function show(Request $request, int $id)
    {
        $trip = TravelRequest::visibleTo($request->user())->findOrFail($id);
        if ($request->user()->role === 'admin') {
            $trip->expenses = DB::table('travel_expenses')->where('travel_request_id', $id)
                ->orderBy('expense_id')->get(['expense_id', 'amount_paise']);
        }

        return $trip;
    }

    public function store(Request $request)
    {
        $trip = new TravelRequest($request->validate([
            'origin' => 'required|string|max:160',
            'destination' => 'required|string|max:160',
            'purpose' => 'required|string|max:2000',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'requested_advance_paise' => 'sometimes|integer|between:0,9999999999',
            'user_id' => 'prohibited',
        ]));
        $trip->user_id = $request->user()->id;
        $trip->company_id = $request->user()->company_id;
        $trip->save();

        return response()->json($trip->refresh(), 201);
    }

    private function change(Request $request, int $id, callable $apply)
    {
        return DB::transaction(function () use ($request, $id, $apply) {
            $trip = TravelRequest::visibleTo($request->user())->lockForUpdate()->findOrFail($id);
            $apply($trip);
            $trip->save();

            return $trip;
        });
    }

    public function review(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:approved,rejected',
            'review_note' => 'required_if:status,rejected|nullable|string|max:1000',
        ]);
        $actor = $request->user();

        return $this->change($request, $id, function ($trip) use ($actor, $data) {
            abort_unless(in_array($actor->role, ['manager', 'admin'], true) && $actor->id != $trip->user_id, 403);
            abort_unless($trip->status === 'pending', 409, 'Only pending trips can be reviewed.');
            $trip->status = $data['status'];
            $trip->review_note = $data['review_note'] ?? null;
            $trip->reviewed_by = $actor->id;
            $trip->reviewed_at = now();
        });
    }

    public function cancel(Request $request, int $id)
    {
        return $this->change($request, $id, function ($trip) use ($request) {
            abort_unless($trip->user_id == $request->user()->id, 403);
            abort_unless(in_array($trip->status, ['pending', 'approved'], true) && ! $trip->advanced_at, 409, 'This trip cannot be cancelled.');
            $trip->status = 'cancelled';
        });
    }

    public function advance(Request $request, int $id)
    {
        $amount = $request->validate(['advance_paise' => 'required|integer|between:1,9999999999'])['advance_paise'];

        return $this->change($request, $id, function ($trip) use ($request, $amount) {
            abort_if($trip->user_id == $request->user()->id, 403);
            abort_unless($trip->status === 'approved' && ! $trip->advanced_at, 409, 'An approved trip can receive one advance.');
            if ($amount > $trip->requested_advance_paise) {
                throw ValidationException::withMessages(['advance_paise' => 'Advance exceeds the requested amount.']);
            }
            $trip->advance_paise = (int) $amount;
            $trip->advanced_by = $request->user()->id;
            $trip->advanced_at = now();
        });
    }

    public function settle(Request $request, int $id)
    {
        $ids = $request->validate([
            'expense_ids' => 'present|array|list|max:100',
            'expense_ids.*' => 'required|integer|min:1|distinct',
        ])['expense_ids'];

        return $this->change($request, $id, function ($trip) use ($request, $ids) {
            abort_if($trip->user_id == $request->user()->id, 403);
            abort_unless($trip->status === 'approved', 409, 'Only approved trips can be settled.');
            abort_if($trip->end_date > now('Asia/Kolkata')->toDateString(), 409, 'Trip has not ended.');

            $claims = Expense::where('user_id', $trip->user_id)->whereIn('id', $ids)
                ->where('status', 'approved')->whereBetween('expense_date', [$trip->start_date, $trip->end_date])
                ->orderBy('id')->lockForUpdate()->get();
            if ($claims->count() !== count($ids)) {
                throw ValidationException::withMessages(['expense_ids' => 'Use approved claims for this traveler within the trip dates.']);
            }

            $total = 0;
            $rows = [];
            foreach ($claims as $claim) {
                $amount = BigDecimal::of($claim->amount)->multipliedBy(100)->toInt();
                $rows[] = ['expense_id' => $claim->id, 'travel_request_id' => $trip->id, 'amount_paise' => $amount];
                $total += $amount;
            }
            try {
                DB::table('travel_expenses')->insert($rows);
            } catch (UniqueConstraintViolationException) {
                abort(409, 'A claim is already linked to another settlement.');
            }

            $trip->total_paise = $total;
            $trip->balance_paise = $total - $trip->advance_paise;
            $trip->status = 'settled';
            $trip->settled_by = $request->user()->id;
            $trip->settled_at = now();
        });
    }
}
