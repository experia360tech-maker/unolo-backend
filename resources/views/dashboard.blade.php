@extends('layouts.app')
@section('heading','Overview')
@section('content')
<div class="welcome"><div><h1>Good day, {{ auth()->user()->name }}</h1><p>Here is your workforce snapshot.</p></div><span class="pill">● System overview</span></div>
<div class="stats">
<div class="stat"><small>Employees</small><strong>{{ $employees }}</strong><span>Active workforce</span></div>
<div class="stat"><small>Attendance today</small><strong>{{ $present }}</strong><span>Check-ins recorded</span></div>
<div class="stat"><small>Open tasks</small><strong>{{ $openTasks }}</strong><span>Pending or in progress</span></div>
<div class="stat"><small>Expense claims</small><strong>{{ $pendingExpenses }}</strong><span>Awaiting review</span></div>
<div class="stat"><small>Leave requests</small><strong>{{ $pendingLeaves }}</strong><span>Awaiting review</span></div>
</div>
<section class="panel"><div class="panel-head"><div><h3>Recent attendance</h3><p>Latest employee check-ins</p></div><a href="{{ route('employees.index') }}">Manage employees →</a></div>
<table><thead><tr><th>Employee</th><th>Check-in</th><th>Check-out</th><th>Status</th></tr></thead><tbody>@forelse($recentAttendance as $a)<tr><td>{{ $a->user->name }}</td><td>{{ $a->check_in_at->format('d M, H:i') }}</td><td>{{ $a->check_out_at?->format('d M, H:i') ?? '—' }}</td><td><span class="status">{{ $a->check_out_at?'Completed':'Working' }}</span></td></tr>@empty<tr><td colspan="4" class="empty">No attendance records yet.</td></tr>@endforelse</tbody></table></section>
@endsection