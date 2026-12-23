<?php

namespace App\Http\Controllers\Api;

use App\Models\Expense;
use App\Models\User;
use App\Services\ExpenseClaim;
use App\Services\PushAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExpenseController
{
    private function filtered(Request $r)
    {
        $d = $r->validate(['scope' => 'sometimes|in:mine,team', 'user_id' => 'sometimes|integer|min:1', 'category' => 'sometimes|string|max:80', 'status' => 'sometimes|in:pending,approved,rejected', 'from' => 'required_with:to|date_format:Y-m-d', 'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from']);
        $query = Expense::visibleTo($r->user());
        if (isset($d['user_id'])) {
            $query->where('user_id', $d['user_id']);
        } elseif (($d['scope'] ?? 'mine') === 'mine') {
            $query->where('user_id', $r->user()->id);
        }
        if (isset($d['status'])) {
            $query->where('status', $d['status']);
        }
        if (isset($d['category'])) {
            $query->where('category', $d['category']);
        }
        if (isset($d['from'])) {
            $query->whereDate('expense_date', '>=', $d['from'])->whereDate('expense_date', '<=', $d['to']);
        }

        return $query;
    }

    public function index(Request $r)
    {
        return $this->filtered($r)->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Request $r, int $expense)
    {
        return Expense::visibleTo($r->user())->findOrFail($expense);
    }

    public function report(Request $r)
    {
        $rows = $this->filtered($r)->toBase()->selectRaw("category,count(*) as claim_count,sum(amount) as total,
 sum(case when status='pending' then amount else 0 end) as pending,
 sum(case when status='approved' then amount else 0 end) as approved,
 sum(case when status='rejected' then amount else 0 end) as rejected,
 sum(coalesce(distance_km,0)) as distance_km")->groupBy('category')->orderBy('category')->paginate(50)->withQueryString();

        return $rows->through(function ($row) {
            foreach (['total', 'pending', 'approved', 'rejected', 'distance_km'] as $field) {
                $row->$field = number_format($row->$field, $field === 'distance_km' ? 3 : 2, '.', '');
            }

            return $row;
        });
    }

    public function store(Request $r, ExpenseClaim $claim)
    {
        $data = $r->validate(['category' => 'required|string|max:80', 'amount' => 'nullable|numeric|decimal:0,2|between:0.01,9999999999.99', 'expense_date' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Kolkata')->toDateString(), 'description' => 'nullable|string|max:5000', 'receipt' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120', 'vehicle' => 'nullable|string|max:40', 'distance_source' => 'nullable|in:manual,gps', 'distance_km' => 'nullable|numeric|decimal:0,3|between:0.001,999999.999']);
        $path = null;
        try {
            return DB::transaction(function () use ($r, $data, $claim, &$path) {
                $actor = $r->user();
                DB::table('companies')->where('id', $actor->company_id)->lockForUpdate()->first();
                $user = User::lockForUpdate()->findOrFail($actor->id);
                $expense = $claim->prepare($user, $data);
                if ($r->hasFile('receipt')) {
                    $path = $r->file('receipt')->store('expenses', 'local');
                    abort_unless($path, 500);
                    $expense->receipt_path = $path;
                }
                $expense->save();

                return response()->json($expense->refresh(), 201);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function receipt(Request $r, int $id)
    {
        $path = $this->show($r, $id)->receipt_path;
        abort_unless($path, 404);
        $disk = Storage::disk(str_starts_with($path, 'receipts/') ? 'public' : 'local');
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function review(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|in:approved,rejected', 'review_note' => 'nullable|required_if:status,rejected|string|max:1000']);
        $actor = $r->user();

        return DB::transaction(function () use ($actor, $id, $d) {
            $ownerId = Expense::visibleTo($actor)->findOrFail($id)->user_id;
            $owner = $actor->visibleUsers()->lockForUpdate()->findOrFail($ownerId);
            abort_if($actor->is($owner) || ! in_array($actor->role, ['admin', 'manager'], true), 403);
            $expense = Expense::lockForUpdate()->findOrFail($id);
            abort_unless($expense->status === 'pending', 409, 'Expense already reviewed.');
            if ($expense->stage === 'manager') {
                abort_unless($actor->id == $owner->employee?->manager_id, 403);
            }
            if ($expense->stage === 'admin') {
                abort_unless($actor->role === 'admin' && $expense->reviewed_by != $actor->id, 403);
            }
            $decision = $d['status'];
            if ($expense->stage === 'manager' && $decision === 'approved') {
                $expense->stage = 'admin';
                $decision = 'manager_approved';
            } else {
                $expense->status = $decision;
                $expense->stage = null;
            }
            $expense->reviewed_by = $actor->id;
            $expense->review_note = $d['review_note'] ?? null;
            $expense->recordAction($actor, $decision, $expense->review_note);
            $expense->save();
            PushAlerts::queue($owner->id, 'expense.'.$decision, $expense->id);

            return $expense;
        });
    }
}
