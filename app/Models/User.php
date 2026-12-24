<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->company_id ??= DB::table('companies')->min('id');
        });
    }

    public function hasCompanyAccess(): bool
    {
        if (! $this->is_active || ! $this->company_id) {
            return false;
        }

        $company = DB::table('companies')->find($this->company_id);

        // Keep tenant login available while the additive migration rolls out.
        return $company && ($company->status ?? 'active') === 'active';
    }

    public function scopeReportable($query)
    {
        return $query->where(fn ($q) => $q->where('role', '!=', 'admin')->orWhereHas('employee'));
    }

    public function visibleUsers()
    {
        $query = self::where('company_id', $this->company_id);
        if ($this->role !== 'admin') {
            $query->where(function ($q) {
                $q->whereKey($this->id);
                if ($this->role === 'manager') {
                    $q->orWhereHas('employee', fn ($e) => $e->where('manager_id', $this->id));
                }
            });
        }

        return $query;
    }

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }
}
