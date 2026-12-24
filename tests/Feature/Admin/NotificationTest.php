<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_and_read_their_notifications(): void
    {
        $user = User::factory()->create();
        $notificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\AdminNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'title' => 'Acceso registrado',
                'message' => 'Inicio de sesión detectado',
                'type' => 'info',
                'url' => '/admin/audit',
            ]),
            'read_at' => null,
            'archived_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.id', $notificationId)
            ->assertJsonPath('notifications.0.title', 'Acceso registrado');

        $this->actingAs($user)
            ->patchJson("/admin/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('notification.id', $notificationId)
            ->assertJsonPath('notification.read_at', fn ($value) => $value !== null);

        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'notifiable_id' => $user->id,
        ]);
        $this->assertNotNull(DB::table('notifications')->where('id', $notificationId)->value('read_at'));
    }

    public function test_user_cannot_read_or_archive_another_users_notification(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $notificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\AdminNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'data' => json_encode(['title' => 'Privada', 'message' => 'No visible']),
            'read_at' => null,
            'archived_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($other)
            ->patchJson("/admin/notifications/{$notificationId}/read")
            ->assertNotFound();

        $this->actingAs($other)
            ->postJson("/admin/notifications/{$notificationId}/archive")
            ->assertNotFound();
    }

    public function test_user_can_mark_all_read_and_archive_notification(): void
    {
        $user = User::factory()->create();
        $notificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'App\\Notifications\\AdminNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Aviso', 'message' => 'Mensaje']),
            'read_at' => null,
            'archived_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->patchJson('/admin/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($user)
            ->postJson("/admin/notifications/{$notificationId}/archive")
            ->assertNoContent();

        $this->assertNotNull(DB::table('notifications')->where('id', $notificationId)->value('archived_at'));

        $this->actingAs($user)
            ->getJson('/admin/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'notifications');
    }

    public function test_private_user_channel_authorizes_only_the_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $channel = "private-App.Models.User.{$owner->id}";

        $this->actingAs($owner)
            ->postJson('/broadcasting/auth', [
                'channel_name' => $channel,
                'socket_id' => '1234.5678',
            ])
            ->assertOk();

        $broadcaster = app(BroadcastManager::class)->connection();
        $reflection = new \ReflectionObject($broadcaster);
        $property = $reflection->getProperty('channels');
        $property->setAccessible(true);
        $channels = $property->getValue($broadcaster);
        $callback = $channels['App.Models.User.{id}'];

        $this->assertTrue($callback($owner, (string) $owner->id));
        $this->assertFalse($callback($other, (string) $owner->id));
    }
}
