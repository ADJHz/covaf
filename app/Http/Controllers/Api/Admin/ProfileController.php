<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePasswordRequest;
use App\Http\Requests\Admin\UpdateProfileRequest;
use App\Http\Requests\Admin\UploadAvatarRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->load(['roles', 'directPermissions'])]);
    }

    public function update(UpdateProfileRequest $request, ActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        $old = $user->only(['name', 'email']);
        $user->update($request->safe()->only(['name', 'email']));
        $audit->log('profile.updated', $user, $old, $user->only(['name', 'email']), $request);

        return response()->json(['data' => $user]);
    }

    public function password(UpdatePasswordRequest $request, ActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => Hash::make($request->validated('password'))])->save();
        $audit->log('password.changed', $user, null, null, $request);

        return response()->json(['message' => 'Password updated.']);
    }

    public function avatar(UploadAvatarRequest $request, ActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        $file = $request->file('avatar');
        $extension = strtolower($file->extension());
        $name = Str::random(40).'.'.$extension;
        $path = $file->storeAs('users/avatars', $name, 'public');

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => $path])->save();
        $audit->log('avatar.updated', $user, null, ['avatar_path' => $path], $request);

        return response()->json(['data' => ['avatar_path' => $path]]);
    }

    public function removeAvatar(Request $request, ActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
            $audit->log('avatar.deleted', $user, null, null, $request);
        }

        return response()->json(['data' => ['avatar_path' => null]]);
    }
}
