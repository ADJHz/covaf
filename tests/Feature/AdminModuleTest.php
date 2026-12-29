<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function test_audit_user_filter_applies_across_the_full_dataset(): void
    {
        $admin = $this->createAdmin();
        $matchingUser = User::factory()->create(['name' => 'María Filtro', 'active' => true]);
        $otherUser = User::factory()->create(['name' => 'Usuario Ajeno', 'active' => true]);

        for ($index = 1; $index <= 12; $index++) {
            AuditLog::create([
                'user_id' => $matchingUser->id,
                'action' => 'user.updated',
            ]);
        }
        for ($index = 1; $index <= 12; $index++) {
            AuditLog::create([
                'user_id' => $otherUser->id,
                'action' => 'user.deleted',
            ]);
        }

        $this->actingAs($admin)
            ->getJson('/api/admin/audit-logs?user=María&per_page=5')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('per_page', 5)
            ->assertJsonCount(5, 'data')
            ->assertJsonMissing(['action' => 'user.deleted']);

        foreach ($this->actingAs($admin)
            ->getJson('/api/admin/audit-logs?user=María&per_page=5&page=3')
            ->json('data') as $record) {
            $this->assertSame('María Filtro', $record['user']['name']);
        }
    }

    public function test_audit_from_filter_applies_across_the_full_dataset(): void
    {
        $admin = $this->createAdmin();
        $user = User::factory()->create(['active' => true]);

        $older = AuditLog::create([
            'user_id' => $user->id,
            'action' => 'profile.updated',
        ]);
        $older->forceFill(['created_at' => '2026-01-10 10:00:00'])->save();

        for ($index = 1; $index <= 12; $index++) {
            $newer = AuditLog::create([
                'user_id' => $user->id,
                'action' => 'profile.updated',
            ]);
            $newer->forceFill(['created_at' => '2026-12-20 10:00:00'])->save();
        }

        $this->actingAs($admin)
            ->getJson('/api/admin/audit-logs?from=2026-12-01&per_page=5')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonCount(5, 'data')
            ->assertJsonMissing(['created_at' => '2026-01-10T10:00:00.000000Z']);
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

    public function test_notification_history_paginates_without_repeating_or_exposing_other_users_items(): void
    {
        $user = User::factory()->create(['active' => true]);
        $otherUser = User::factory()->create(['active' => true]);
        $notificationIds = [];

        for ($index = 1; $index <= 5; $index++) {
            $notificationIds[] = $this->createNotification($user, "Aviso {$index}", $index);
        }

        $otherNotificationId = $this->createNotification($otherUser, 'Aviso ajeno', 1);

        $firstPage = $this->actingAs($user)
            ->getJson('/admin/notifications?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('pagination.has_more_pages', true)
            ->assertJsonCount(2, 'notifications');
        $secondPage = $this->getJson('/admin/notifications?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonCount(2, 'notifications');

        $firstPageIds = array_column($firstPage->json('notifications'), 'id');
        $secondPageIds = array_column($secondPage->json('notifications'), 'id');

        $this->assertSame([$notificationIds[0], $notificationIds[1]], $firstPageIds);
        $this->assertCount(4, array_unique([...$firstPageIds, ...$secondPageIds]));
        $this->assertNotContains($otherNotificationId, [...$firstPageIds, ...$secondPageIds]);
    }

    public function test_notification_history_rejects_invalid_pagination_values(): void
    {
        $user = User::factory()->create(['active' => true]);

        $this->actingAs($user)
            ->getJson('/admin/notifications?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
        $this->getJson('/admin/notifications?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
        $this->getJson('/admin/notifications?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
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

    private function createNotification(User $user, string $title, int $minutesAgo): string
    {
        $id = (string) Str::uuid();
        $createdAt = now()->subMinutes($minutesAgo);

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => $title, 'message' => $title], JSON_THROW_ON_ERROR),
            'read_at' => null,
            'archived_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $id;
    }
}
