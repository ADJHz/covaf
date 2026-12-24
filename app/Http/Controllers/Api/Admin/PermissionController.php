<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePermissionRequest;
use App\Http\Requests\Admin\UpdatePermissionRequest;
use App\Models\Permission;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Permission::query()->orderBy('group')->paginate(20)]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePermissionRequest $request, ActivityLogger $audit): JsonResponse
    {
        $permission = Permission::create($request->safe()->only(['name', 'slug', 'group', 'description']));
        $audit->log('permission.created', $permission, null, $permission->only(['name', 'slug', 'group']), $request);

        return response()->json(['data' => $permission], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Permission $permission): JsonResponse
    {
        Gate::authorize('view', $permission);

        return response()->json(['data' => $permission]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePermissionRequest $request, Permission $permission, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('update', $permission);
        $old = $permission->only(['name', 'slug', 'group', 'description']);
        $permission->update($request->safe()->only(['name', 'slug', 'group', 'description']));
        $audit->log('permission.updated', $permission, $old, $permission->only(['name', 'slug', 'group', 'description']), $request);

        return response()->json(['data' => $permission]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Permission $permission, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('delete', $permission);
        $old = $permission->only(['name', 'slug', 'group', 'description']);
        $permission->delete();
        $audit->log('permission.deleted', null, $old, null, $request);

        return response()->json(status: 204);
    }
}
