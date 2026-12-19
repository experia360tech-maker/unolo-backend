<?php

namespace App\Services;

use App\Models\CustomRole;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class PushDelivery
{
    public function __construct(private FirebasePush $firebase) {}

    public function run(): int
    {
        $pending = DB::table('push_deliveries');
        (clone $pending)->where('created_at', '<', now()->subDay())->delete();
        $path = config('push.credentials');
        if (! $path) {
            return 0;
        }
        $ids = (clone $pending)->where('available_at', '<=', now())->orderBy('id')->limit(100)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        $auth = $this->firebase->authenticate($path);
        $failed = 0;
        foreach ($ids as $id) {
            $item = (clone $pending)->where('id', $id);
            // Lease one delivery so overlapping workers cannot send it at the same time.
            if (! (clone $item)->where('available_at', '<=', now())->update(['available_at' => now()->addMinutes(2)])) {
                continue;
            }
            $row = $this->authorizedDelivery($id);
            if (! $row) {
                $item->delete();

                continue;
            }
            try {
                $result = $this->firebase->send($auth, Crypt::decryptString($row->device_token), PushAlerts::message($row));
            } catch (Throwable) {
                $result = 'retry';
            }
            if ($result === 'unregistered') {
                DB::table('push_devices')->where('id', $row->push_device_id)->delete();
            } elseif ($result === 'sent') {
                $item->delete();
            } else {
                $failed++;
                if ($row->attempts >= 4) {
                    $item->delete();
                } else {
                    $item->update(['attempts' => $row->attempts + 1, 'available_at' => now()->addMinutes(2 ** $row->attempts)]);
                }
            }
        }

        return $failed;
    }

    private function authorizedDelivery(int $id): ?object
    {
        $query = DB::table('push_deliveries as p')
            ->join('push_devices as d', 'd.id', '=', 'p.push_device_id')
            ->join('personal_access_tokens as t', 't.id', '=', 'd.personal_access_token_id')
            ->join('users as recipient', 'recipient.id', '=', 'd.user_id')
            ->join('users as subject', 'subject.id', '=', 'p.subject_id')
            ->leftJoin('employees as e', 'e.user_id', '=', 'subject.id')
            ->where('p.id', $id)->where('recipient.is_active', true)->where('subject.is_active', true)
            ->whereColumn('recipient.company_id', 'subject.company_id')
            ->whereColumn('t.tokenable_id', 'recipient.id')
            ->where(fn ($q) => $q->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()))
            ->where(fn ($q) => $q->whereColumn('recipient.id', 'subject.id')->orWhere(fn ($q) => $q->whereColumn('recipient.id', 'e.manager_id')->whereIn('recipient.role', ['manager', 'admin'])));
        if ($minutes = config('sanctum.expiration')) {
            $query->where('t.created_at', '>', now()->subMinutes($minutes));
        }

        $row = $query->select('p.*', 'd.device_token', 'd.user_id', 'recipient.custom_role_id', 'recipient.company_id')->first();
        if (! $row || ! $row->custom_role_id) {
            return $row;
        }

        $role = CustomRole::where('company_id', $row->company_id)->find($row->custom_role_id);
        $module = match (explode('.', $row->event)[0]) {
            'task' => 'tasks',
            'attendance' => 'attendance',
            'geofence' => 'locations',
            'expense' => 'expenses',
            'leave' => 'leaves',
            default => null,
        };

        return $module && $role?->allows('push', true) && $role->allows($module) ? $row : null;
    }
}
