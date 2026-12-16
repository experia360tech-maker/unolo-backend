<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PushAlerts
{
    public const MESSAGES = [
        'task.assigned' => ['Task assigned', 'Open your task list to view the assignment.'],
        'attendance.check_in' => ['Attendance', 'Check-in recorded.'],
        'attendance.check_out' => ['Attendance', 'Checkout recorded.'],
        'leave.manager_approved' => ['Leave update', 'Manager approved. Final review is pending.'],
        'leave.approved' => ['Leave update', 'Your leave request was approved.'],
        'leave.rejected' => ['Leave update', 'Your leave request was rejected.'],
        'expense.manager_approved' => ['Expense update', 'Manager approved. Final review is pending.'],
        'expense.approved' => ['Expense update', 'Your expense claim was approved.'],
        'expense.rejected' => ['Expense update', 'Your expense claim was rejected.'],
        'geofence.entry' => ['Geofence entry', 'Entry recorded at a work location.'],
        'geofence.exit' => ['Geofence exit', 'Exit recorded at a work location.'],
    ];

    // Insert alongside the business change. Rollbacks must not generate notifications.
    public static function queue(int $subject, string $event, int $record, ?int $geofence = null): void
    {
        $recipients = [$subject];
        if (str_starts_with($event, 'attendance.') || str_starts_with($event, 'geofence.')) {
            $manager = DB::table('employees')->where('user_id', $subject)->value('manager_id');
            if ($manager) {
                $recipients[] = $manager;
            }
        }
        $devices = DB::table('push_devices')->whereIn('user_id', $recipients)->pluck('id');
        $rows = [];
        foreach ($devices as $id) {
            $rows[] = ['push_device_id' => $id, 'subject_id' => $subject, 'event' => $event, 'record_id' => $record, 'geofence_id' => $geofence, 'available_at' => now(), 'created_at' => now()];
        }
        if ($rows) {
            DB::table('push_deliveries')->insert($rows);
        }
    }

    public static function message(object $row): array
    {
        [$title,$body] = self::MESSAGES[$row->event];
        $data = ['event' => $row->event, 'record_id' => (string) $row->record_id, 'user_id' => (string) $row->subject_id, 'delivery_id' => (string) $row->id];
        if ($row->geofence_id) {
            $data['geofence_id'] = (string) $row->geofence_id;
        }
        if ($row->user_id != $row->subject_id) {
            $body = 'A direct report has a new '.(str_starts_with($row->event, 'attendance.') ? 'attendance' : 'geofence').' update. '.$body;
        }

        return ['notification' => ['title' => $title, 'body' => $body], 'data' => $data];
    }
}
