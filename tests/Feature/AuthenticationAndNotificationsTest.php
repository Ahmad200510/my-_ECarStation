<?php

namespace Tests\Feature;

use App\Models\User;
use App\Jobs\SendFcmNotification;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\PlatformEventNotification;
use App\Services\DeviceTokenService;
use App\Services\WhatsAppOtpService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ev_user_registers_verifies_phone_logs_in_and_revokes_the_token(): void
    {
        $this->createEvRole();
        $sentOtp = null;
        $whatsApp = Mockery::mock(WhatsAppOtpService::class);
        $whatsApp->shouldReceive('send')
            ->once()
            ->with('0501111111', Mockery::type('string'))
            ->andReturnUsing(function (string $phone, string $otp) use (&$sentOtp): bool {
                $sentOtp = $otp;

                return true;
            });
        $this->app->instance(WhatsAppOtpService::class, $whatsApp);

        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'EV Driver',
            'phone' => '0501111111',
            'password' => 'Correct-Horse-Battery-1',
            'password_confirmation' => 'Correct-Horse-Battery-1',
        ])->assertCreated()
            ->assertJsonPath('data.verification_required', true);

        $user = User::where('phone', '0501111111')->firstOrFail();
        $this->assertNotNull($sentOtp);
        $this->assertTrue(Hash::check($sentOtp, Cache::get("otp:phone-verification:{$user->id}")['hash']));
        $this->assertNull($user->phone_verified_at);

        $this->postJson('/api/v1/auth/verify-otp', [
            'phone' => $user->phone,
            'otp' => $sentOtp,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $token = $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'Correct-Horse-Battery-1',
        ])->assertOk()
            ->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.phone', $user->phone);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'mobile',
        ]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_unverified_ev_login_sends_an_otp_and_does_not_issue_a_token(): void
    {
        $this->createEvRole();
        $user = $this->createEvUser('0502222222');
        $whatsApp = Mockery::mock(WhatsAppOtpService::class);
        $whatsApp->shouldReceive('send')->once()->andReturnTrue();
        $this->app->instance(WhatsAppOtpService::class, $whatsApp);

        $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'Correct-Horse-Battery-1',
        ])->assertStatus(202)
            ->assertJsonPath('data.verification_required', true)
            ->assertJsonMissingPath('data.access_token');

        $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'incorrect',
        ])->assertUnauthorized();
    }

    public function test_ev_password_reset_uses_one_time_otp_and_revokes_existing_tokens(): void
    {
        $this->createEvRole();
        $user = $this->createEvUser('0503333333', now());
        $token = $user->createToken('mobile')->plainTextToken;
        $sentOtp = null;
        $whatsApp = Mockery::mock(WhatsAppOtpService::class);
        $whatsApp->shouldReceive('send')->once()
            ->andReturnUsing(function (string $phone, string $otp) use (&$sentOtp): bool {
                $sentOtp = $otp;

                return true;
            });
        $this->app->instance(WhatsAppOtpService::class, $whatsApp);

        $this->postJson('/api/v1/auth/forgot-password', ['phone' => $user->phone])
            ->assertAccepted();

        $this->postJson('/api/v1/auth/reset-password', [
            'phone' => $user->phone,
            'otp' => $sentOtp,
            'password' => 'Brand-New-Horse-Battery-2',
            'password_confirmation' => 'Brand-New-Horse-Battery-2',
        ])->assertOk();

        $this->assertTrue(Hash::check('Brand-New-Horse-Battery-2', $user->fresh()->password));
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_admin_password_reset_sends_email_and_accepts_only_a_valid_broker_token(): void
    {
        Notification::fake();
        $role = $this->createAdminRole('super-admin');
        $user = $this->createAdminUser('admin-reset@example.test', $role);

        $this->postJson('/api/v1/admin/auth/forgot-password', ['email' => $user->email])
            ->assertAccepted();
        Notification::assertSentTo($user, ResetPassword::class);
        $resetNotification = Notification::sent($user, ResetPassword::class)->first();

        $this->postJson('/api/v1/admin/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetNotification->token,
            'password' => 'Brand-New-Horse-Battery-2',
            'password_confirmation' => 'Brand-New-Horse-Battery-2',
        ])->assertOk();

        $this->assertTrue(Hash::check('Brand-New-Horse-Battery-2', $user->fresh()->password));

        $this->postJson('/api/v1/admin/auth/reset-password', [
            'email' => $user->email,
            'token' => 'invalid-token',
            'password' => 'Another-Password-123',
            'password_confirmation' => 'Another-Password-123',
        ])->assertUnprocessable();
    }

    public function test_each_admin_role_can_access_admin_api_but_ev_users_cannot(): void
    {
        Permission::firstOrCreate(['name' => 'stations.view', 'guard_name' => 'admin']);
        foreach ([
            'super-admin',
            'station-manager',
            'support-staff',
            'Administrator',
            'Station Manager',
            'Support Staff',
        ] as $index => $name) {
            $role = $this->createAdminRole($name);
            $role->givePermissionTo('stations.view');
            $user = $this->createAdminUser("role-{$index}@example.test", $role);
            $this->assertTrue($user->fresh()->hasAnyRole([
                'Administrator',
                'Station Manager',
                'Support Staff',
                'super-admin',
                'support-staff',
                'station-manager',
            ], 'admin'));
            Auth::forgetGuards();

            $token = $this->postJson('/api/v1/admin/auth/login', [
                'email' => $user->email,
                'password' => 'Correct-Horse-Battery-1',
            ])->assertOk()->json('data.access_token');
            Auth::forgetGuards();
            $response = $this->withToken($token)->getJson('/api/v1/admin/auth/me');
            $this->assertSame(200, $response->status(), "{$name}: {$response->getContent()}");
            $response->assertJsonPath('data.user.email', $user->email);
            Auth::forgetGuards();
            $this->withToken($token)->getJson('/api/v1/admin/stations')->assertOk();
            Auth::forgetGuards();
        }

        $this->createEvRole();
        $evUser = $this->createEvUser('0504444444', now());
        $evToken = $evUser->createToken('mobile')->plainTextToken;
        $this->withToken($evToken)->getJson('/api/v1/admin/stations')->assertForbidden();
    }

    public function test_notifications_are_readable_and_scoped_to_the_authenticated_user(): void
    {
        $this->createEvRole();
        $user = $this->createEvUser('0505555555', now());
        $otherUser = $this->createEvUser('0506666666', now());
        $user->notify(new PlatformEventNotification('Reservation confirmed', 'Ready.', 'ReservationConfirmed'));
        $otherUser->notify(new PlatformEventNotification('Charging started', 'Started.', 'ChargingStarted'));
        $otherNotification = $otherUser->notifications()->firstOrFail();
        $notification = $user->notifications()->firstOrFail();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.data.0.data.type', 'ReservationConfirmed')
            ->assertJsonPath('data.data.0.read_at', null);

        $this->withToken($token)->patchJson("/api/v1/notifications/{$notification->id}/read")->assertOk();
        $this->assertNotNull($notification->fresh()->read_at);
        $this->withToken($token)->patchJson("/api/v1/notifications/{$otherNotification->id}/read")->assertNotFound();
    }

    public function test_platform_push_notifications_are_copied_to_superadmins_with_registered_tokens(): void
    {
        $evUser = $this->createEvUser('0507777777', now());
        app(DeviceTokenService::class)->register($evUser, 'ev-device-token', 'test');
        $superAdmin = $this->createAdminUser(
            'super-admin@example.test',
            $this->createAdminRole('super-admin')
        );
        app(DeviceTokenService::class)->register($superAdmin, 'admin-device-token', 'test');
        Queue::fake();

        app(FcmChannel::class)->send(
            $evUser,
            new PlatformEventNotification('Reservation confirmed', 'Ready.', 'ReservationConfirmed')
        );

        Queue::assertPushedTimes(SendFcmNotification::class, 2);
        Queue::assertPushed(SendFcmNotification::class, fn (SendFcmNotification $job): bool => $job->userId === $evUser->id
            && $job->title === 'Reservation confirmed'
            && $job->body === 'Ready.'
            && $job->data === ['event' => 'ReservationConfirmed']
            && $job->afterCommit);
        Queue::assertPushed(SendFcmNotification::class, fn (SendFcmNotification $job): bool => $job->userId === $superAdmin->id
            && $job->title === 'Reservation confirmed'
            && $job->body === 'Ready.'
            && $job->data === ['event' => 'ReservationConfirmed']);
    }

    public function test_ultramsg_service_uses_configured_credentials_and_international_phone_format(): void
    {
        config([
            'services.ultramsg.instance_id' => 'instance-test',
            'services.ultramsg.token' => 'secret-test-token',
            'services.ultramsg.default_country_code' => '963',
        ]);
        Http::fake([
            'https://api.ultramsg.com/instance-test/messages/chat' => Http::response(['sent' => 'true'], 200),
        ]);

        $this->assertTrue(app(WhatsAppOtpService::class)->send('+14155550100', '123456'));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.ultramsg.com/instance-test/messages/chat'
            && $request['to'] === '14155550100'
            && $request['token'] === 'secret-test-token'
            && str_contains($request['body'], '123456'));
    }

    private function createEvRole(): Role
    {
        return Role::firstOrCreate(['name' => 'ev-user', 'guard_name' => 'admin']);
    }

    private function createEvUser(string $phone, mixed $phoneVerifiedAt = null): User
    {
        $user = User::create([
            'full_name' => 'EV Driver',
            'phone' => $phone,
            'password' => 'Correct-Horse-Battery-1',
            'status' => 'active',
            'phone_verified_at' => $phoneVerifiedAt,
        ]);
        $user->assignRole($this->createEvRole());

        return $user;
    }

    private function createAdminRole(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name, 'guard_name' => 'admin']);
    }

    private function createAdminUser(string $email, Role $role): User
    {
        $user = User::create([
            'full_name' => 'Administrator',
            'email' => $email,
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole($role);

        return $user;
    }
}
