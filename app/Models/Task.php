<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    protected $fillable = ['title', 'description', 'assigned_to', 'created_by', 'due_at', 'scheduled_at', 'priority', 'status', 'completed_at', 'fields', 'fence', 'require_proof', 'require_otp'];

    protected $casts = ['assigned_to' => 'integer', 'due_at' => 'datetime', 'scheduled_at' => 'datetime', 'completed_at' => 'datetime', 'fields' => 'array', 'answers' => 'array', 'fence' => 'array', 'completion_location' => 'array', 'require_proof' => 'boolean', 'require_otp' => 'boolean', 'otp_expires_at' => 'datetime'];

    protected $hidden = ['otp_hash', 'otp_attempts', 'otp_expires_at', 'proof_path'];

    protected $appends = ['has_proof', 'overdue'];

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function getHasProofAttribute(): bool
    {
        return (bool) $this->proof_path;
    }

    public function getOverdueAttribute(): bool
    {
        return in_array($this->status, ['pending', 'in_progress'], true) && $this->due_at?->isPast();
    }

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('assigned_to', $actor->visibleUsers()->select('id'));
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', ['pending', 'in_progress']);
    }

    public function clearOtp(): void
    {
        $this->otp_hash = null;
        $this->otp_expires_at = null;
        $this->otp_attempts = 0;
    }

    public function scopePerformance($query)
    {
        return $query->select('assigned_to')->selectRaw("COUNT(*) AS total,
 SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
 SUM(CASE WHEN status='in_progress' THEN 1 ELSE 0 END) AS in_progress,
 SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed,
 SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
 SUM(CASE WHEN status='completed' AND completed_at<=due_at THEN 1 ELSE 0 END) AS on_time,
 SUM(CASE WHEN status='completed' AND completed_at>due_at THEN 1 ELSE 0 END) AS completed_late,
 SUM(CASE WHEN status IN ('pending','in_progress') AND due_at<? THEN 1 ELSE 0 END) AS overdue_count", [now()])
            ->groupBy('assigned_to');
    }
}
