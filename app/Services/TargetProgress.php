<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TargetProgress
{
    public const METRICS = ['sales_paise', 'visits', 'collections_paise'];

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $until;

    public function __construct(public readonly string $period, string $date)
    {
        $day = CarbonImmutable::parse($date, 'Asia/Kolkata');
        [$this->start, $this->until] = match ($period) {
            'weekly' => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
            'monthly' => [$day->startOfMonth(), $day->startOfMonth()->addMonth()],
            'daily' => [$day, $day->addDay()],
        };
    }

    public function key(): array
    {
        return ['period' => $this->period, 'starts_on' => $this->start->toDateString()];
    }

    public function report(User $actor, string $subject, $page): array
    {
        $ids = $page->pluck('id');
        $targets = DB::table('performance_targets')->where($this->key())->whereIn($subject, $ids)->get()->keyBy($subject);
        $actuals = [];
        foreach ([
            'sales_paise' => ['sales_orders', 'user_id', 'created_at', 'sum(f.total_paise)'],
            'visits' => ['visits', 'user_id', 'check_in_at', 'count(*)'],
            'collections_paise' => ['order_payments', 'collected_by', 'created_at', 'sum(f.amount_paise)'],
        ] as $metric => [$table, $owner, $time, $aggregate]) {
            $query = DB::table("$table as f")->where("f.$time", '>=', $this->start->utc())
                ->where("f.$time", '<', $this->until->utc());
            $column = "f.$owner";
            if ($subject === 'team_id') {
                $query->join('employees as e', 'e.user_id', '=', $column)
                    ->whereIn('e.user_id', $actor->visibleUsers()->select('id'));
                $column = 'e.team_id';
            }
            $actuals[$metric] = $query->whereIn($column, $ids)->groupBy($column)
                ->selectRaw("$column as subject_id, $aggregate as amount")->pluck('amount', 'subject_id');
        }

        $page->through(function ($row) use ($subject, $targets, $actuals) {
            $result = [$subject => $row->id, 'name' => $row->name];
            foreach (self::METRICS as $metric) {
                $actual = (int) $actuals[$metric]->get($row->id, 0);
                $goal = $targets->get($row->id)?->$metric;
                $result[$metric] = [
                    'target' => $goal, 'actual' => $actual,
                    'achievement_percent' => $goal ? round($actual * 100 / $goal, 2) : null,
                    'remaining' => $goal ? max(0, $goal - $actual) : null,
                ];
            }

            return $result;
        });

        return $this->key() + ['ends_on' => $this->until->subDay()->toDateString(), 'results' => $page];
    }
}
