<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomRole extends Model
{
    protected $casts = ['permissions' => 'array'];

    public const MODULES = [
        'directory', 'attendance', 'locations', 'tasks', 'leaves', 'expenses',
        'crm', 'beats', 'sales', 'targets', 'reports', 'push', 'payroll', 'inventory', 'leads', 'travel', 'helpdesk',
    ];

    public function allows(string $module, bool $write = false): bool
    {
        return in_array($module.'.write', $this->permissions, true)
            || (! $write && in_array($module.'.read', $this->permissions, true));
    }

    public static function forUser(User $user): ?self
    {
        if ($user->role === 'admin' || $user->custom_role_id === null) {
            return null;
        }

        return self::where('company_id', $user->company_id)->findOrFail($user->custom_role_id);
    }
}
