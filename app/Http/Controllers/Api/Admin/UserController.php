<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UploadAvatarRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AdminUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $users = User::query()
            ->with(['roles', 'directPermissions'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            })
            ->orderBy('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json($users);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request, AdminUserService $users, ActivityLogger $audit): JsonResponse
    {
        $user = $users->create($request->safe()->only([
            'name', 'email', 'password', 'active', 'roles', 'permissions',
        ]));
        $audit->log('user.created', $user, null, $user->only(['name', 'email', 'active']), $request);

        return response()->json(['data' => $user], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json(['data' => $user->load(['roles', 'directPermissions'])]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user, AdminUserService $users, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('update', $user);
        $old = $user->only(['name', 'email', 'active']);
        $user = $users->update($user, $request->safe()->only([
            'name', 'email', 'password', 'active', 'roles', 'permissions',
        ]));
        $audit->log('user.updated', $user, $old, $user->only(['name', 'email', 'active']), $request);

        return response()->json(['data' => $user]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, User $user, AdminUserService $users, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('delete', $user);
        $old = $user->only(['name', 'email', 'active']);
        $users->delete($request->user(), $user);
        $audit->log('user.deleted', null, $old, null, $request);

        return response()->json(status: 204);
    }

    public function avatar(UploadAvatarRequest $request, User $user, ActivityLogger $audit): JsonResponse
    {
        Gate::authorize('update', $user);

        $file = $request->file('avatar');
        $extension = strtolower($file->extension());
        $name = Str::random(40).'.'.$extension;
        $path = $file->storeAs('users/avatars', $name, 'public');

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => $path])->save();
        $audit->log('avatar.updated', $user, null, ['avatar_path' => $path], $request);

        return response()->json([
            'data' => [
                'avatar_path' => $path,
                'avatar_url' => '/storage/'.$path,
            ],
        ]);
    }
}
