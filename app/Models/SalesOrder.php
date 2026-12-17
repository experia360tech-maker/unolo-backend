<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrder extends Model
{
    protected $fillable = ['client_id', 'user_id', 'booked_by', 'reference', 'items', 'subtotal_paise', 'discount_paise', 'total_paise'];

    protected $casts = ['items' => 'array'];

    protected $appends = ['balance_paise', 'payment_status'];

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('client_id', Client::visibleTo($actor)->select('id'))
            ->whereIn('user_id', $actor->visibleUsers()->select('id'));
    }

    public function getBalancePaiseAttribute(): int
    {
        return $this->total_paise - $this->paid_paise;
    }

    public function getPaymentStatusAttribute(): string
    {
        return $this->balance_paise === 0 ? 'paid' : ($this->paid_paise ? 'partial' : 'unpaid');
    }
}
