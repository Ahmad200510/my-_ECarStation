<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DeviceTokenService;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FcmDeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_register_multiple_devices_of_the_same_type_and_remove_one(): void
    {
        $user = $this->createEvUser('fcm-multi-device@example.test');
        $token = $user->createToken('mobile')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->postJson('/api/v1/fcm/register-token', [
            'token' => 'first-device-token',
            'device_type' => 'web',
        ], $headers)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.token');

        $this->postJson('/api/v1/fcm/register-token', [
            'token' => 'first-device-token',
            'device_type' => 'web',
        ], $headers)->assertOk();

        $this->postJson('/api/v1/fcm/register-token', [
            'token' => 'second-device-token',
            'device_type' => 'web',
        ], $headers)->assertOk();

        $this->assertDatabaseCount('device_tokens', 2);
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'second-device-token'),
            'device_type' => 'web',
        ]);

        $this->deleteJson('/api/v1/fcm/register-token', ['token' => 'first-device-token'], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'removed');

        $this->assertDatabaseCount('device_tokens', 1);
        $this->assertDatabaseMissing('device_tokens', [
            'token_hash' => hash('sha256', 'first-device-token'),
        ]);
    }

    public function test_duplicate_token_is_transferred_between_users_without_duplicate_rows(): void
    {
        $firstUser = $this->createEvUser('fcm-first-owner@example.test');
        $secondUser = $this->createEvUser('fcm-second-owner@example.test');
        app(DeviceTokenService::class)->register($firstUser, 'shared-device-token', 'web');

        $secondToken = $secondUser->createToken('mobile')->plainTextToken;
        $this->withToken($secondToken)
            ->postJson('/api/v1/fcm/register-token', [
                'token' => 'shared-device-token',
                'device_type' => 'web',
            ])
            ->assertOk();

        $this->assertDatabaseCount('device_tokens', 1);
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $secondUser->id,
            'token_hash' => hash('sha256', 'shared-device-token'),
        ]);
        $this->assertNull($firstUser->fresh()->fcm_token);

        Auth::forgetGuards();
        $this->actingAs($firstUser, 'sanctum')
            ->deleteJson('/api/v1/fcm/register-token', ['token' => 'shared-device-token'])
            ->assertOk()
            ->assertJsonPath('status', 'not_found');
        $this->assertDatabaseCount('device_tokens', 1);
    }

    public function test_legacy_auth_device_token_endpoint_registers_and_removes_the_mobile_device(): void
    {
        $user = $this->createEvUser('fcm-legacy-endpoint@example.test');
        $token = $user->createToken('mobile')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->putJson('/api/v1/auth/device-token', ['fcm_token' => 'legacy-mobile-token'], $headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'legacy-mobile-token'),
            'device_type' => 'mobile',
        ]);

        $this->putJson('/api/v1/auth/device-token', ['fcm_token' => null], $headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('device_tokens', [
            'token_hash' => hash('sha256', 'legacy-mobile-token'),
        ]);
    }

    public function test_multicast_removes_unknown_tokens_without_logging_or_returning_them(): void
    {
        $user = $this->createEvUser('fcm-cleanup@example.test');
        $tokenService = app(DeviceTokenService::class);
        $tokenService->register($user, 'valid-device-token', 'web');
        $tokenService->register($user, 'unknown-device-token', 'web');
        config(['services.firebase.credentials' => __FILE__]);

        $report = MulticastSendReport::withItems([
            SendReport::success(
                MessageTarget::with(MessageTarget::TOKEN, 'valid-device-token'),
                ['name' => 'projects/test/messages/1']
            ),
            SendReport::failure(
                MessageTarget::with(MessageTarget::TOKEN, 'unknown-device-token'),
                NotFound::becauseTokenNotFound('unknown-device-token')
            ),
        ]);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->withArgs(fn (CloudMessage $message, array $tokens): bool => $tokens === [
                'valid-device-token',
                'unknown-device-token',
            ])
            ->andReturn($report);
        Firebase::shouldReceive('messaging')->once()->andReturn($messaging);
        Log::shouldReceive('info')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'FCM multicast delivery completed.'
                && ! in_array('valid-device-token', $context, true)
                && ! in_array('unknown-device-token', $context, true)
        );

        $this->assertTrue(app(FcmService::class)->sendToUser($user, 'Test', 'Message'));

        $this->assertDatabaseHas('device_tokens', [
            'token_hash' => hash('sha256', 'valid-device-token'),
        ]);
        $this->assertDatabaseMissing('device_tokens', [
            'token_hash' => hash('sha256', 'unknown-device-token'),
        ]);
        $this->assertSame('valid-device-token', $user->fresh()->fcm_token);
    }

    private function createEvUser(string $email): User
    {
        $role = Role::firstOrCreate(['name' => 'ev-user', 'guard_name' => 'admin']);
        $user = User::create([
            'full_name' => 'FCM Test User',
            'email' => $email,
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole($role);

        return $user;
    }
}
