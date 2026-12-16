<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index()
    {
        return view('employees.index', ['employees' => User::where('company_id', auth()->user()->company_id)->where('role', 'employee')->with('employee')->latest()->paginate(15)]);
    }

    public function create()
    {
        return view('employees.form', ['employee' => null]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:160', 'email' => 'required|email|unique:users', 'password' => 'required|string|min:8', 'phone' => 'nullable|string|max:30', 'department' => 'nullable|string|max:100', 'designation' => 'nullable|string|max:100', 'employee_code' => 'required|string|max:50|unique:employees']);
        $u = new User(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'], 'role' => 'employee', 'is_active' => true]);
        $u->company_id = $r->user()->company_id;
        $u->save();
        Employee::create(['user_id' => $u->id, 'phone' => $d['phone'] ?? null, 'department' => $d['department'] ?? null, 'designation' => $d['designation'] ?? null, 'employee_code' => $d['employee_code']]);

        return redirect()->route('employees.index')->with('success', 'Employee created');
    }

    public function edit(User $employee)
    {
        abort_unless($employee->company_id === auth()->user()->company_id && $employee->role === 'employee', 404);

        return view('employees.form', ['employee' => $employee->load('employee')]);
    }

    public function update(Request $r, User $employee)
    {
        abort_unless($employee->company_id === auth()->user()->company_id && $employee->role === 'employee', 404);
        $d = $r->validate(['name' => 'required|string|max:160', 'email' => 'required|email|unique:users,email,'.$employee->id, 'phone' => 'nullable|string|max:30', 'department' => 'nullable|string|max:100', 'designation' => 'nullable|string|max:100', 'employee_code' => 'required|string|max:50|unique:employees,employee_code,'.$employee->employee?->id]);
        $employee->update(['name' => $d['name'], 'email' => $d['email']]);
        $employee->employee()->updateOrCreate([], ['phone' => $d['phone'] ?? null, 'department' => $d['department'] ?? null, 'designation' => $d['designation'] ?? null, 'employee_code' => $d['employee_code']]);

        return redirect()->route('employees.index')->with('success', 'Employee updated');
    }

    public function destroy(User $employee)
    {
        abort_unless($employee->company_id === auth()->user()->company_id && $employee->role === 'employee', 404);
        $employee->delete();

        return redirect()->route('employees.index')->with('success','Employee deleted');
    }
}
