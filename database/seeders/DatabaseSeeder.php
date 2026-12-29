<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([
            'institution_name' => 'COVAF',
            'timezone' => 'America/Mexico_City',
            'language' => 'es',
            'notifications_email' => 'true',
            'notifications_security' => 'true',
            'notifications_audit' => 'false',
        ] as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'type' => str_contains($key, 'notifications') ? 'boolean' : 'string'],
            );
        }
        $admin = Role::updateOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Administrator', 'description' => 'Full administrative access'],
        );
        $wildcard = Permission::updateOrCreate(
            ['slug' => '*'],
            ['name' => 'All permissions', 'group' => 'system'],
        );
        $admin->permissions()->syncWithoutDetaching([$wildcard->id]);

        $permissions = [
            'users' => ['users.view', 'users.create', 'users.update', 'users.disable', 'users.delete'],
            'roles' => ['roles.view', 'roles.create', 'roles.update', 'roles.delete'],
            'permissions' => ['permissions.view', 'permissions.create', 'permissions.update', 'permissions.assign'],
            'audit' => ['audit.view', 'audit.export'],
            'settings' => ['settings.view', 'settings.update'],
            'notifications' => ['notifications.view', 'notifications.manage', 'notifications.mark-read'],
            'billing' => [
                'billing.view',
                'billing.import',
                'billing.catalogs.manage',
                'billing.records.manage',
                'billing.documents.view',
                'billing.documents.generate',
            ],
        ];

        foreach ($permissions as $group => $slugs) {
            foreach ($slugs as $slug) {
                Permission::updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => str($slug)->replace('.', ': ')->replace('-', ' ')->headline()->toString(),
                        'group' => $group,
                    ],
                );
            }
        }

        $administrator = User::where('email', 'admin@covaf.local')->first()
            ?? User::where('active', true)->orderBy('id')->first();

        if ($administrator) {
            $administrator->roles()->syncWithoutDetaching([$admin->id]);
        }
    }
}
