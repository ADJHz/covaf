<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Models\Role;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Role::with('permissions')->paginate(20)]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreRoleRequest $request, ActivityLogger $audit): JsonResponse
    {
        $role = Role::create($request->safe()->only(['name', 'slug', 'description']));
        $role->permissions()->sync($request->safe()->only('permissions')['permissions'] ?? []);
        $audit->log('role.created', $role, null, $role->only(['name', 'slug']), $request);

        return response()->json(['data' => $role->load('permissions')], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role): JsonResponse
    {
        Gate::authorize('view', $role);

        return response()->json(['data' => $role->load('permissions')]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRoleRequest $request, Role $role, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('update', $role);
        $old = $role->only(['name', 'slug', 'description']);
        $role->update($request->safe()->only(['name', 'slug', 'description']));
        if ($request->has('permissions')) {
            $role->permissions()->sync($request->validated('permissions'));
        }
        $audit->log('role.updated', $role, $old, $role->only(['name', 'slug', 'description']), $request);

        return response()->json(['data' => $role->load('permissions')]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Role $role, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('delete', $role);
        if ($role->slug === 'admin' && $role->users()->count() > 0) {
            throw ValidationException::withMessages(['role' => 'The administrator role cannot be deleted while assigned.']);
        }
        $old = $role->only(['name', 'slug', 'description']);
        $role->delete();
        $audit->log('role.deleted', null, $old, null, $request);

        return response()->json(status: 204);
    }
}
