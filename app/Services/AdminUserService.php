<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminUserService
{
    public function create(array $data): User
    {
        $user = new User;
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'active' => $data['active'] ?? true,
        ]);
        $user->save();
        $this->syncAssignments($user, $data);

        return $user->load(['roles', 'directPermissions']);
    }

    public function update(User $user, array $data): User
    {
        if (array_key_exists('roles', $data) && $user->roles()->where('slug', 'admin')->exists()) {
            $adminRole = Role::where('slug', 'admin')->first();
            if ($adminRole && ! in_array($adminRole->id, array_map('intval', $data['roles']), true)) {
                $this->guardLastAdmin($user);
            }
        }
        if (array_key_exists('active', $data) && ! $data['active']) {
            $this->guardSelfDisable($user);
            $this->guardLastAdmin($user);
        }

        $attributes = array_intersect_key($data, array_flip(['name', 'email', 'active']));
        if (! empty($data['password'])) {
            $attributes['password'] = Hash::make($data['password']);
        }
        $user->fill($attributes);
        $user->save();
        $this->syncAssignments($user, $data);

        return $user->load(['roles', 'directPermissions']);
    }

    public function delete(User $actingUser, User $user): void
    {
        $this->guardLastAdmin($user);
        $user->delete();
    }

    private function syncAssignments(User $user, array $data): void
    {
        if (array_key_exists('roles', $data)) {
            $user->roles()->sync($data['roles']);
        }
        if (array_key_exists('permissions', $data)) {
            $user->directPermissions()->sync($data['permissions']);
        }
    }

    private function guardSelfDisable(User $user): void
    {
        if (auth()->id() === $user->id) {
            throw ValidationException::withMessages(['active' => 'You cannot disable your own account.']);
        }
    }

    private function guardLastAdmin(User $user): void
    {
        if (! $user->hasPermission('*') && ! $user->roles()->where('slug', 'admin')->exists()) {
            return;
        }

        $adminCount = User::where('active', true)
            ->whereHas('roles', fn ($query) => $query->where('slug', 'admin'))
            ->count();

        if ($adminCount <= 1) {
            throw ValidationException::withMessages(['active' => 'The last administrator cannot be disabled or deleted.']);
        }
    }
}
