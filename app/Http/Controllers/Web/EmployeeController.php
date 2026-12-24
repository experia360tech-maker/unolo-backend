<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmployeeDirectory;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    private const FIELDS = ['name', 'email', 'employee_code', 'phone', 'department', 'designation'];

    public function __construct(private EmployeeDirectory $directory) {}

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
        $this->directory->save($r->user(), $r->only([...self::FIELDS, 'password']));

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
        $r->validate(['name' => 'required', 'email' => 'required']);
        $this->directory->save($r->user(), $r->only(self::FIELDS), $employee->id, true);

        return redirect()->route('employees.index')->with('success', 'Employee updated');
    }

    public function destroy(User $employee)
    {
        abort_unless($employee->company_id === auth()->user()->company_id && $employee->role === 'employee', 404);
        $employee->delete();

        return redirect()->route('employees.index')->with('success', 'Employee deleted');
    }
}
