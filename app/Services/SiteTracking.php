<?php

namespace App\Services;

use App\Models\LocationPing;
use Illuminate\Support\Facades\DB;

class SiteTracking
{
    // Called under the attendance lock in the location transaction.
    public function record(LocationPing $point, int $companyId): array
    {
        $zones = DB::table('geofences')->where('company_id', $companyId)->orderBy('id')->lockForUpdate()->get();
        $open = DB::table('site_stays')->where('attendance_id', $point->attendance_id)
            ->whereNull('end_reason')->lockForUpdate()->get()->keyBy('geofence_id');
        $events = [];
        $insideIds = [];
        foreach ($zones as $zone) {
            $inside = $point->distanceTo($zone) <= $zone->radius_m;
            $stay = $open->get($zone->id);
            if ($inside && $stay) {
                $insideIds[] = $stay->id;

                continue;
            }
            if (! $inside && ! $stay) {
                continue;
            }
            if ($inside) {
                DB::table('site_stays')->insert([
                    'attendance_id' => $point->attendance_id, 'geofence_id' => $zone->id,
                    'name' => $zone->name, 'site_type' => $zone->site_type, 'site_group' => $zone->site_group,
                    'entered_at' => $point->recorded_at, 'last_inside_at' => $point->recorded_at,
                ]);
            } else {
                DB::table('site_stays')->where('id', $stay->id)->update(['exited_at' => $point->recorded_at, 'end_reason' => 'exit']);
            }
            $events[] = ['geofence_id' => $zone->id, 'name' => $zone->name, 'type' => $inside ? 'entry' : 'exit'];
        }
        if ($insideIds) {
            DB::table('site_stays')->whereIn('id', $insideIds)->update(['last_inside_at' => $point->recorded_at]);
        }

        return $events;
    }

    public static function closeForSite(int $id, string $reason): void
    {
        DB::table('site_stays')->where('geofence_id', $id)->whereNull('end_reason')
            ->whereIn('attendance_id', DB::table('attendances')->select('id')->whereNull('check_out_at'))
            ->update(['end_reason' => $reason]);
    }
}
