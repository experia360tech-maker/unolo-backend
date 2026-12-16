<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\LocationPing;
use App\Models\User;
use App\Services\PushAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttendanceController
{
    public function checkIn(Request $r)
    {
        return $this->punch($r, true);
    }

    public function checkOut(Request $r)
    {
        return $this->punch($r, false);
    }

    private function punch(Request $r, bool $in)
    {
        $data = $r->validate(['latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180', 'note' => 'nullable|string|max:1000', 'photo' => 'nullable|file|image|mimes:jpeg,png|max:2048']);
        $path = null;
        try {
            return DB::transaction(function () use ($r, $in, $data, &$path) {
                $id = $r->user()->id;
                User::whereKey($id)->lockForUpdate()->firstOrFail();
                $open = Attendance::where('user_id', $id)->whereNull('check_out_at')->lockForUpdate()->first();
                if ($in && $open) {
                    return response()->json(['message' => 'Already checked in', 'attendance' => $open], 409);
                }
                if (! $in && ! $open) {
                    return response()->json(['message' => 'No open attendance session'], 422);
                }
                $now = now()->startOfSecond();
                $shift = $in ? AttendanceShift::where('user_id', $id)->where(function ($q) use ($now) {
                    $q->where('work_date', $now->copy()->tz(AttendanceShift::ZONE)->toDateString())
                        ->orWhere(fn ($q) => $q->where('starts_at', '<=', $now)->where('ends_at', '>', $now));
                })->orderBy('starts_at')->first() : $open->shift;
                if ($shift?->require_photo && ! $r->hasFile('photo')) {
                    throw ValidationException::withMessages(['photo' => 'This shift requires a photo.']);
                }
                if ($shift?->fence) {
                    $zone = (object) $shift->fence;
                    if (! isset($data['latitude'],$data['longitude']) || (new LocationPing($data))->distanceTo($zone) > $zone->radius_m) {
                        throw ValidationException::withMessages(['latitude' => 'Punch within the assigned geofence.']);
                    }
                }
                $session = $open ?? new Attendance;
                $session->user_id = $id;
                $session->attendance_shift_id = $shift?->id;
                $key = $in ? 'check_in' : 'check_out';
                $session->{$key.'_at'} = $now;
                $session->{$key.'_lat'} = $data['latitude'] ?? null;
                $session->{$key.'_lng'} = $data['longitude'] ?? null;
                $session->{$key.'_note'} = $data['note'] ?? null;
                if ($r->hasFile('photo')) {
                    $path = $r->file('photo')->store('attendance', 'local');
                    abort_unless($path, 500);
                    $session->{$key.'_photo'} = $path;
                }
                $session->save();
                PushAlerts::queue($id, 'attendance.'.$key, $session->id);

                return response()->json(['attendance' => $session], $in ? 201 : 200);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function photo(Request $r, int $id, string $side)
    {
        $session = Attendance::whereIn('user_id', $r->user()->visibleUsers()->select('id'))->findOrFail($id);
        $path = $session->{$side.'_photo'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function index(Request $r)
    {
        $data = $r->validate(['user_id' => 'sometimes|integer|min:1']);
        $user = $r->user()->visibleUsers()->findOrFail($data['user_id'] ?? $r->user()->id);

        return Attendance::where('user_id', $user->id)->latest('check_in_at')->latest('id')->paginate(20);
    }
}
