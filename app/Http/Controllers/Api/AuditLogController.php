<?php

namespace App\Http\Controllers\Api;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AuditLogController
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'actor_id' => 'sometimes|integer|min:1',
            'resource' => 'sometimes|string|max:60',
            'record_id' => 'sometimes|integer|min:1',
            'event' => 'sometimes|in:login,login_failed,logout,registration,write,write_failed',
            'method' => 'sometimes|in:POST,PUT,PATCH,DELETE',
            'http_status' => 'sometimes|integer|between:100,599',
            'from' => 'required_with:to|date_format:Y-m-d',
            'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from',
        ]);
        $query = AuditLog::where('company_id', $request->user()->company_id);
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'], 'UTC'))
                ->where('created_at', '<', Carbon::parse($filters['to'], 'UTC')->addDay());
            unset($filters['from'], $filters['to']);
        }

        return $query->where($filters)->orderByDesc('id')->paginate(50)->withQueryString();
    }

    public function show(Request $request, int $id)
    {
        return AuditLog::where('company_id', $request->user()->company_id)->findOrFail($id);
    }
}
