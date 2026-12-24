@extends('layouts.app')
@section('heading',$employee?'Edit employee':'Add employee')
@section('content')
<div class="panel form-panel"><form method="POST" action="{{ $employee?route('employees.update',$employee):route('employees.store') }}">@csrf @if($employee) @method('PUT') @endif
<div class="form-grid"><div><label>Full name</label><input name="name" value="{{ old('name',$employee?->name) }}" required></div><div><label>Email</label><input type="email" name="email" value="{{ old('email',$employee?->email) }}" required></div>
@if(!$employee)<div><label>Temporary password</label><input type="password" name="password" required minlength="8" maxlength="72"></div>@endif
<div><label>Employee code (optional)</label><input name="employee_code" value="{{ old('employee_code',$employee?->employee?->employee_code) }}" maxlength="50" placeholder="{{ $employee ? 'Keep current code' : 'Generate automatically' }}"></div><div><label>Phone</label><input name="phone" value="{{ old('phone',$employee?->employee?->phone) }}"></div><div><label>Department</label><input name="department" value="{{ old('department',$employee?->employee?->department) }}"></div><div><label>Designation</label><input name="designation" value="{{ old('designation',$employee?->employee?->designation) }}"></div></div>
@if($errors->any())<div class="error">{{ $errors->first() }}</div>@endif<button class="primary">Save employee</button> <a class="cancel" href="{{ route('employees.index') }}">Cancel</a></form></div>
@endsection