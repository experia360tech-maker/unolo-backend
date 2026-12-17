<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesPerformance
{
    public const TOTALS = ['order_count', 'order_subtotal_paise', 'order_discount_paise', 'sales_paise', 'order_paid_paise', 'order_balance_paise', 'collections_paise'];

    public const COLUMNS = [
        ...self::TOTALS, 'target_period',
        'sales_target_paise', 'sales_achievement_percent',
        'visits_target', 'visits_achievement_percent',
        'collections_target_paise', 'collections_achievement_percent',
    ];

    public const GOALS = [
        'sales_paise' => ['sales_target_paise', 'sales_achievement_percent'],
        'visits' => ['visits_target', 'visits_achievement_percent'],
        'collections_paise' => ['collections_target_paise', 'collections_achievement_percent'],
    ];

    private function matchingPeriod(string $from, string $to): ?string
    {
        foreach (['daily', 'weekly', 'monthly'] as $period) {
            $range = new TargetProgress($period, $from);
            if ($range->start->toDateString() === $from && $range->until->subDay()->toDateString() === $to) {
                return $period;
            }
        }

        return null;
    }

    public function rows(Collection $ids, Carbon $start, Carbon $end, string $from, string $to, Collection $visits): Collection
    {
        $orders = DB::table('sales_orders')->whereIn('user_id', $ids)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('user_id, count(*) as order_count, sum(subtotal_paise) as order_subtotal_paise,
                sum(discount_paise) as order_discount_paise, sum(total_paise) as sales_paise,
                sum(paid_paise) as order_paid_paise, sum(total_paise - paid_paise) as order_balance_paise')
            ->groupBy('user_id')->get()->keyBy('user_id');
        $collections = DB::table('order_payments')->whereIn('collected_by', $ids)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('collected_by, sum(amount_paise) as amount')->groupBy('collected_by')->pluck('amount', 'collected_by');
        $period = $this->matchingPeriod($from, $to);
        $targets = $period ? DB::table('performance_targets')->whereIn('user_id', $ids)
            ->where('period', $period)->where('starts_on', $from)->get()->keyBy('user_id') : collect();

        return $ids->mapWithKeys(function ($id) use ($orders, $collections, $period, $targets, $visits) {
            $order = $orders->get($id);
            $row = [];
            foreach (self::TOTALS as $column) {
                $row[$column] = (int) ($order->$column ?? 0);
            }
            $row['collections_paise'] = (int) $collections->get($id, 0);
            $row['target_period'] = $period;
            foreach (self::GOALS as $metric => [$target, $percent]) {
                $actual = $metric === 'visits' ? (int) $visits->get($id)?->visits : $row[$metric];
                $goal = $targets->get($id)?->$metric;
                $row[$target] = $goal;
                $row[$percent] = $goal ? round(100 * $actual / $goal, 2) : null;
            }

            return [$id => $row];
        });
    }
}
