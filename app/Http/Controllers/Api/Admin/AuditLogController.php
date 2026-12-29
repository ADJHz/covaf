<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['sometimes', 'string', 'max:120'],
            'user' => ['sometimes', 'nullable', 'string', 'max:120'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $userSearch = trim($validated['user'] ?? '');
        $action = trim($validated['action'] ?? '');
        $from = $validated['from'] ?? null;

        $logs = AuditLog::query()->with('user:id,name')
            ->latest('id')
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($userSearch !== '', fn ($query) => $query->whereHas(
                'user',
                fn ($userQuery) => $userQuery->where('name', 'like', "%{$userSearch}%"),
            ))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->paginate($validated['per_page'] ?? 30);

        return response()->json($logs);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('view', $auditLog);

        return response()->json(['data' => $auditLog->load('user')]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
