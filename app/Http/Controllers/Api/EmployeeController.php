<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\EmployeeDirectory;
use Illuminate\Http\Request;

class EmployeeController
{
    public function __construct(private EmployeeDirectory $directory) {}

    private function listing(User $actor)
    {
        return $actor->visibleUsers()->with(['employee' => function ($query) use ($actor) {
            $query->where('employees.company_id', $actor->company_id)
                ->leftJoin('teams', fn ($join) => $join->on('teams.id', 'employees.team_id')
                    ->on('teams.company_id', 'employees.company_id'))
                ->leftJoin('users as manager', fn ($join) => $join->on('manager.id', 'employees.manager_id')
                    ->on('manager.company_id', 'employees.company_id'))
                ->select('employees.*', 'teams.name as team_name', 'manager.name as manager_name');
        }]);
    }

    public function index(Request $r)
    {
        $data = $r->validate(['team_id' => 'sometimes|integer|min:1', 'manager_id' => 'sometimes|integer|min:1', 'department' => 'sometimes|string', 'designation' => 'sometimes|string']);
        $query = $this->listing($r->user());
        if ($data) {
            $query->whereHas('employee', fn ($q) => $q->where($data));
        }

        return $query->orderBy('id')->paginate(25);
    }

    public function show(Request $r, int $employee)
    {
        return $this->listing($r->user())->findOrFail($employee);
    }

    public function save(Request $r, ?int $employee = null)
    {
        $user = $this->directory->save($r->user(), $r->all(), $employee);

        return response()->json($user, $employee === null ? 201 : 200);
    }

    private function rows(Request $request): array
    {
        return $request->validate(['employees' => 'required|array|list|min:1|max:100'])['employees'];
    }

    public function validateImport(Request $request)
    {
        return $this->directory->preview($request->user(), $this->rows($request));
    }

    public function import(Request $request)
    {
        $rows = $this->rows($request);
        $users = $this->directory->import($request->user(), $rows);

        return response()->json([
            'message' => 'Employees imported successfully.',
            'total' => count($rows),
            'imported' => count($users),
            'ids' => array_column($users, 'id'),
            'employees' => array_map(fn (User $user) => [
                'id' => $user->id, 'employee_code' => $user->employee->employee_code, 'name' => $user->name,
            ], $users),
        ], 201);
    }
}
