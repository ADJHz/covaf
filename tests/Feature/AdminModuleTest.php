<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unprivileged_user_cannot_list_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_privileged_user_can_create_and_disable_a_regular_user(): void
    {
        $admin = $this->createAdmin();

        $create = $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'a-very-secure-password',
            'password_confirmation' => 'a-very-secure-password',
            'active' => true,
        ]);

        $create->assertCreated();

        $created = User::where('email', 'new@example.com')->firstOrFail();
        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$created->id}", ['active' => false])
            ->assertOk();

        $this->assertFalse($created->fresh()->active);
    }

    public function test_user_cannot_disable_self(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$admin->id}", ['active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('active');

        $this->assertTrue($admin->fresh()->active);
    }

    public function test_last_admin_cannot_be_deleted(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('active');
    }

    public function test_avatar_must_be_a_supported_image_and_is_stored_publicly(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/admin/profile/avatar', [
                'avatar' => UploadedFile::fake()->create('avatar.txt', 10, 'text/plain'),
            ])
            ->assertUnprocessable();

        $response = $this->actingAs($user)->post('/api/admin/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.png', 100, 100),
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $path = $response->json('data.avatar_path');
        Storage::disk('public')->assertExists($path);
    }

    public function test_administrator_can_upload_avatar_for_selected_user(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();
        $target = User::factory()->create(['active' => true]);

        $this->actingAs($admin)
            ->postJson("/api/admin/users/{$target->id}/avatar", [
                'avatar' => UploadedFile::fake()->image('selected.png', 120, 120),
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['avatar_path', 'avatar_url']]);

        $target->refresh();
        $this->assertNotNull($target->avatar_path);
        Storage::disk('public')->assertExists($target->avatar_path);
    }

    public function test_notification_preferences_are_persisted_as_boolean_values(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->putJson('/api/admin/settings', [
                'settings' => [
                    ['key' => 'notifications_email', 'value' => false, 'type' => 'boolean'],
                    ['key' => 'notifications_security', 'value' => true, 'type' => 'boolean'],
                    ['key' => 'notifications_audit', 'value' => false, 'type' => 'boolean'],
                ],
            ])
            ->assertOk();

        $this->assertSame('false', Setting::where('key', 'notifications_email')->value('value'));
        $this->assertSame('true', Setting::where('key', 'notifications_security')->value('value'));
        $this->assertSame('false', Setting::where('key', 'notifications_audit')->value('value'));
    }

    private function createAdmin(): User
    {
        $role = Role::create([
            'name' => 'Administrator',
            'slug' => 'admin',
        ]);
        $role->permissions()->create([
            'name' => 'All permissions',
            'slug' => '*',
        ]);

        $user = User::factory()->create(['active' => true]);
        $user->roles()->attach($role);

        return $user;
    }
}
