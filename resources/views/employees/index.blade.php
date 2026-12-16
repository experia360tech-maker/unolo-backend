@extends('layouts.app')
@section('heading','Employees')
@section('content')
<div class="panel"><div class="panel-head"><div><h3>Employee directory</h3><p>Manage your field workforce</p></div><a class="primary link-btn" href="{{ route('employees.create') }}">+ Add employee</a></div>
<table><thead><tr><th>Name</th><th>Employee ID</th><th>Email</th><th>Department</th><th>Designation</th><th>Actions</th></tr></thead><tbody>
@forelse($employees as $e)<tr><td><b>{{ $e->name }}</b></td><td>{{ $e->employee?->employee_code ?? '—' }}</td><td>{{ $e->email }}</td><td>{{ $e->employee?->department ?? '—' }}</td><td>{{ $e->employee?->designation ?? '—' }}</td><td><a href="{{ route('employees.edit',$e) }}">Edit</a> <form class="inline" method="POST" action="{{ route('employees.destroy',$e) }}" onsubmit="return confirm('Delete this employee?')">@csrf @method('DELETE')<button class="text-danger">Delete</button></form></td></tr>@empty<tr><td colspan="6" class="empty">No employees added yet.</td></tr>@endforelse</tbody></table>{{ $employees->links() }}</div>
@endsection