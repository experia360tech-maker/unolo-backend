<?php

namespace App\Http\Controllers\Api;

use App\Models\LocationPing;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskCompletionController
{
    public function issue(Request $r, int $id)
    {
        $actor = $r->user();
        abort_unless(in_array($actor->role, ['admin', 'manager'], true), 403);

        return DB::transaction(function () use ($actor, $id) {
            $task = Task::visibleTo($actor)->lockForUpdate()->findOrFail($id);
            abort_if($task->assigned_to === $actor->id, 403);
            abort_unless($task->require_otp && in_array($task->status, ['pending', 'in_progress'], true), 409, 'No code needed.');
            abort_if($task->scheduled_at?->isFuture(), 409, 'Task has not started yet.');
            abort_if($task->otp_expires_at?->gt(now()->addMinutes(9)), 429, 'Wait a minute before issuing another code.');
            $code = (string) random_int(100000, 999999);
            $task->otp_hash = Hash::make($code);
            $task->otp_expires_at = now()->addMinutes(10);
            $task->otp_attempts = 0;
            $task->save();

            return response()->json(['otp' => $code, 'expires_at' => $task->otp_expires_at])->header('Cache-Control', 'no-store');
        });
    }

    public function proof(Request $r, int $id)
    {
        $task = Task::visibleTo($r->user())->findOrFail($id);
        abort_unless($task->proof_path && Storage::disk('local')->exists($task->proof_path), 404);

        return Storage::disk('local')->download($task->proof_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function evidence(Request $r, Task $task): array
    {
        $rules = ['proof' => [$task->require_proof ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'latitude' => [$task->fence ? 'required' : 'nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => [$task->fence ? 'required' : 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'otp' => $task->require_otp ? 'required|digits:6' : 'prohibited',
            'answers' => 'sometimes|array'];
        $keys = [];
        foreach ($task->fields ?? [] as $field) {
            $keys[] = $field['key'];
            $rules['answers.'.$field['key']] = [($field['required'] ?? false) ? 'required' : 'nullable', ...match ($field['type']) {
                'text' => ['string', 'max:2000'],'number' => ['numeric'],'boolean' => ['boolean']
            }];
        }
        $d = $r->validate($rules);
        if (array_diff(array_keys($r->input('answers', [])), $keys)) {
            throw ValidationException::withMessages(['answers' => 'Unexpected form field.']);
        }
        if ($task->fence && (new LocationPing($d))->distanceTo((object) $task->fence) > $task->fence['radius_m']) {
            throw ValidationException::withMessages(['latitude' => 'Complete the task inside its assigned geofence.']);
        }

        return $d;
    }

    public function complete(Request $r, int $id)
    {
        $path = null;
        try {
            return DB::transaction(function () use ($r, $id, &$path) {
                $actor = $r->user();
                $task = Task::visibleTo($actor)->lockForUpdate()->findOrFail($id);
                $restricted = $task->require_otp || $task->require_proof || $task->fields || $task->fence;
                abort_unless($actor->id === $task->assigned_to || ($actor->role === 'admin' && ! $restricted), 403);
                abort_unless(in_array($task->status, ['pending', 'in_progress'], true), 409, 'Task already closed.');
                abort_if($task->scheduled_at?->isFuture(), 409, 'Task has not started yet.');
                $d = $this->evidence($r, $task);
                if ($task->require_otp) {
                    abort_unless($task->otp_hash && $task->otp_expires_at->isFuture(), 409, 'Request a fresh code.');
                    abort_if($task->otp_attempts >= 5, 429, 'Request a fresh code.');
                    if (! Hash::check((string) $d['otp'], $task->otp_hash)) {
                        $task->increment('otp_attempts');

                        return response()->json(['message' => 'Incorrect code.', 'errors' => ['otp' => ['Incorrect code.']]], 422);
                    }
                }
                if ($r->hasFile('proof')) {
                    $path = $r->file('proof')->store('task-proofs', 'local');
                    abort_unless($path, 500);
                    $task->proof_path = $path;
                }
                if (isset($d['latitude'],$d['longitude'])) {
                    $task->completion_location = ['latitude' => $d['latitude'], 'longitude' => $d['longitude']];
                }
                $task->answers = $d['answers'] ?? null;
                $task->status = 'completed';
                $task->completed_at = now();
                $task->clearOtp();
                $task->save();

                return $task;
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }
}
