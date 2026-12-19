<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CompanyProvisioner
{
    public function create(array $input): array
    {
        $data = Validator::make($input, [
            'company_name' => 'required|string|max:160',
            'admin_name' => 'required|string|max:160',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:12|max:72|confirmed',
            'company_id' => 'prohibited',
            'role' => 'prohibited',
        ])->validate();

        try {
            return DB::transaction(function () use ($data) {
                $company = ['name' => $data['company_name']];
                $company['id'] = DB::table('companies')->insertGetId($company + [
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $admin = new User([
                    'name' => $data['admin_name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => 'admin',
                    'is_active' => true,
                ]);
                $admin->company_id = $company['id'];
                $admin->save();

                return ['company' => $company, 'admin' => $admin->only('id', 'name', 'email', 'company_id', 'role')];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }
    }
}
