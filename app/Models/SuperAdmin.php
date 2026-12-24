<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class SuperAdmin extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'password'];

    public function replacePassword(string $password, ?string $current = null): void
    {
        DB::transaction(function () use ($password, $current) {
            $account = self::lockForUpdate()->findOrFail($this->id);
            if ($current !== null && (strlen($current) > 72 || ! Hash::check($current, $account->password))) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if (mb_strlen(trim($password)) < 12 || strlen($password) > 72 || Hash::check($password, $account->password)) {
                throw ValidationException::withMessages(['password' => 'Choose a different password with at least 12 characters and no more than 72 bytes.']);
            }
            $account->password = Hash::make($password);
            $account->save();
            $account->tokens()->delete();
        });
    }

    protected $hidden = ['password'];

    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed'];
}
