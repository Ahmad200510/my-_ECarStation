<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\Connector;
use App\Models\Reservation;
use App\Models\Station;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\ApprovedChargersAndConnectorsSeeder;
use Database\Seeders\ChargerSeeder;
use Database\Seeders\DashboardTranslationsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\TranslationLoader\TranslationLoaderManager;
use Tests\TestCase;

class ECarApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_station_list_uses_standard_json_envelope(): void
    {
        $this->getJson('/api/v1/stations')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 0);
    }

    public function test_registration_assigns_ev_role_and_sends_email_verification(): void
    {
        Notification::fake();
        Role::create(['name' => 'ev-user', 'guard_name' => 'admin']);

        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'EV Driver',
            'email' => 'driver@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'password_confirmation' => 'Correct-Horse-Battery-1',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $user = User::where('email', 'driver@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('ev-user', 'admin'));
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_admin_sign_in_returns_api_token_without_two_factor_challenge(): void
    {
        $role = Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $role->givePermissionTo(Permission::create(['name' => 'stations.view', 'guard_name' => 'admin']));
        $user = User::create([
            'full_name' => 'Platform Admin',
            'email' => 'admin@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole('super-admin');
        $this->assertTrue($user->fresh()->can('stations.view'));

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $user->email,
            'password' => 'Correct-Horse-Battery-1',
        ])->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonMissingPath('data.challenge_token');

        $adminToken = $response->json('data.access_token');
        $adminResponse = $this->withToken($adminToken)->getJson('/api/v1/admin/stations');
        $this->assertSame(200, $adminResponse->status(), $adminResponse->getContent());
        $adminResponse
            ->assertJsonPath('success', true);

        $refreshed = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/auth/refresh')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('data.access_token');

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/stations')
            ->assertForbidden();

        $this->withToken($refreshed)
            ->getJson('/api/v1/admin/stations')
            ->assertOk();

        $this->assertFalse(Route::has('api.v1.admin.auth.2fa.setup'));
    }

    public function test_dashboard_renders_station_map_data(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        config(['services.firebase.vapid_key' => 'test-vapid-public-key']);
        Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $user = User::create([
            'full_name' => 'Dashboard Admin',
            'email' => 'dashboard@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole('super-admin');

        User::create([
            'full_name' => 'EV Customer',
            'email' => 'ev-customer@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        Station::create([
            'name' => 'Central Station',
            'code' => 'STN-CENTRAL',
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);

        $this->actingAs($user, 'admin')
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Station locations')
            ->assertSee('Central Station')
            ->assertSee('Available Chargers')
            ->assertSee(asset('assets/img/ev-charging-logo.png.png'))
            ->assertSee('ECar Stations')
            ->assertSee('test-vapid-public-key')
            ->assertSee('navigator.serviceWorker.register')
            ->assertSee('fcm-notification-status')
            ->assertDontSee('ضع_مفتاح_VAPID_KEY_هنا')
            ->assertViewHas('cards', function ($cards): bool {
                $usersCard = collect($cards)->firstWhere('label', __('dashboard.users'));

                return $usersCard !== null && $usersCard['value'] === 2;
            });
    }

    public function test_admin_can_register_browser_fcm_token(): void
    {
        Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $user = User::create([
            'full_name' => 'FCM Admin',
            'email' => 'fcm-admin@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole('super-admin');

        $this->actingAs($user, 'admin')
            ->postJson(route('admin.fcm.save'), ['token' => 'test-browser-token'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'fcm_token' => 'test-browser-token',
        ]);
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'test-browser-token'),
        ]);
    }

    public function test_dashboard_locale_switch_uses_spatie_database_translations(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $user = User::create([
            'full_name' => 'Arabic Admin',
            'email' => 'arabic@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole('super-admin');

        $this->post('/locale', ['locale' => 'ar'])
            ->assertRedirect();

        $this->assertSame('ar', session('locale'));
        $this->actingAs($user, 'admin')
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('لوحة التحكم');

        $this->assertSame('لوحة التحكم', __('dashboard.title'));
        $this->assertInstanceOf(
            TranslationLoaderManager::class,
            app('translation.loader')
        );
    }

    public function test_super_admin_can_create_staff_and_station_from_dashboard(): void
    {
        Notification::fake();
        $this->seed(DashboardTranslationsSeeder::class);

        Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        Role::create(['name' => 'station-manager', 'guard_name' => 'admin']);
        Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);
        $superAdmin = User::create([
            'full_name' => 'Platform Owner',
            'email' => 'owner@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin, 'admin')
            ->get('/admin/team')
            ->assertOk()
            ->assertSee('Create staff account');

        $this->post('/admin/team', [
            'full_name' => 'Station Lead',
            'email' => 'lead@example.test',
            'phone' => '0501111111',
            'role' => 'station-manager',
            'password' => 'Correct-Horse-Battery-1',
            'password_confirmation' => 'Correct-Horse-Battery-1',
        ])->assertRedirect(route('admin.team.index'));

        $manager = User::where('email', 'lead@example.test')->firstOrFail();
        $this->assertTrue($manager->hasRole('station-manager', 'admin'));
        $this->assertTrue($manager->hasVerifiedEmail());
        Notification::assertNotSentTo($manager, VerifyEmail::class);

        $this->post('/admin/team', [
            'full_name' => 'Support Agent',
            'email' => 'agent@example.test',
            'role' => 'support-staff',
            'password' => 'Correct-Horse-Battery-1',
            'password_confirmation' => 'Correct-Horse-Battery-1',
        ])->assertRedirect(route('admin.team.index'));
        $this->assertTrue(User::where('email', 'agent@example.test')->firstOrFail()->hasRole('support-staff', 'admin'));

        $this->get('/admin/stations/create')
            ->assertOk()
            ->assertSee('stationLocationPicker');

        $this->post('/admin/stations', [
            'name' => 'North Charging Hub',
            'manager_id' => $manager->id,
            'address' => '10 North Road',
            'city' => 'Riyadh',
            'latitude' => '24.71360000',
            'longitude' => '46.67530000',
            'status' => 'active',
            'contact_phone' => '0502222222',
            'operating_hours' => '24/7',
        ])->assertRedirect(route('admin.stations.index'));

        $this->assertDatabaseHas('stations', [
            'name' => 'North Charging Hub',
            'manager_id' => $manager->id,
            'city' => 'Riyadh',
        ]);

        $this->post('/admin/stations', [
            'name' => 'Invalid Manager Station',
            'manager_id' => User::where('email', 'agent@example.test')->value('id'),
            'address' => '10 North Road',
            'city' => 'Riyadh',
            'latitude' => '24.71360000',
            'longitude' => '46.67530000',
            'status' => 'active',
        ])->assertSessionHasErrors('manager_id');
    }

    public function test_admin_api_creates_accounts_as_verified_without_sending_verification_email(): void
    {
        Notification::fake();
        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $superAdminRole->givePermissionTo(Permission::create([
            'name' => 'users.create',
            'guard_name' => 'admin',
        ]));
        Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);

        $superAdmin = User::create([
            'full_name' => 'Platform Owner',
            'email' => 'owner@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $superAdmin->assignRole('super-admin');
        $token = $superAdmin->createToken('admin-api', ['*'])->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/admin/users', [
            'full_name' => 'Support Agent',
            'email' => 'agent@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'role' => 'support-staff',
        ])->assertCreated()
            ->assertJsonPath('message', 'Admin account created and verified.');

        $newAdmin = User::where('email', 'agent@example.test')->firstOrFail();
        $this->assertTrue($newAdmin->hasVerifiedEmail());
        Notification::assertNotSentTo($newAdmin, VerifyEmail::class);
    }

    public function test_ev_user_can_select_a_supported_vehicle_before_reserving(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        Role::create(['name' => 'ev-user', 'guard_name' => 'admin']);
        $evUser = User::create([
            'full_name' => 'EV Driver',
            'email' => 'driver@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $evUser->assignRole('ev-user');

        $this->getJson('/api/v1/vehicle-types')
            ->assertOk()
            ->assertJsonPath('data.vehicle_types.0.value', 'SEDAN')
            ->assertJsonPath('data.vehicle_types.0.label', 'Sedan')
            ->assertJsonPath('data.connector_types.0.value', 'Type2');
        app()->setLocale('ar');
        $this->getJson('/api/v1/vehicle-types')
            ->assertOk()
            ->assertJsonPath('data.vehicle_types.0.label', 'سيدان');
        app()->setLocale('en');

        $this->actingAs($evUser, 'sanctum')
            ->postJson('/api/v1/reservations', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.vehicle_id.0', 'Select a vehicle before creating a reservation.');

        $this->actingAs($evUser, 'sanctum')->postJson('/api/v1/my-vehicles', [
            'vehicle_type' => 'SEDAN',
            'make' => 'EV Motors',
            'model' => 'Touring',
            'year' => now()->year,
            'battery_capacity_kwh' => 80,
            'max_ac_power_kw' => 11,
            'max_dc_power_kw' => 150,
            'connector_type' => 'Type2',
            'power_type' => 'AC',
        ])->assertCreated()
            ->assertJsonPath('data.vehicle_type', 'SEDAN')
            ->assertJsonPath('data.connector_type', 'Type2')
            ->assertJsonPath('data.power_type', 'AC');

        $vehicle = Vehicle::where('user_id', $evUser->id)->firstOrFail();
        $this->assertSame('SEDAN', $vehicle->vehicle_type->value);
        $this->assertSame('Type2', $vehicle->connector_type->value);

        $this->actingAs($evUser, 'sanctum')->postJson('/api/v1/my-vehicles', [
            'vehicle_type' => 'SUV',
            'make' => 'EV Motors',
            'model' => 'Trail',
            'year' => now()->year,
            'battery_capacity_kwh' => 90,
            'max_ac_power_kw' => 11,
            'max_dc_power_kw' => 150,
            'connector_type' => 'Type2',
            'power_type' => 'DC',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.power_type.0', 'The selected connector requires a different power type.');

        $this->actingAs($evUser, 'sanctum')
            ->getJson('/api/v1/my-vehicles')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $vehicle->id);
    }

    public function test_reservation_rejects_charger_that_does_not_match_vehicle_connector_and_power(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        Role::create(['name' => 'ev-user', 'guard_name' => 'admin']);
        $evUser = User::create([
            'full_name' => 'EV Driver',
            'email' => 'driver@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $evUser->assignRole('ev-user');
        $vehicle = Vehicle::create([
            'user_id' => $evUser->id,
            'vehicle_type' => 'SEDAN',
            'make' => 'EV Motors',
            'model' => 'Touring',
            'year' => now()->year,
            'battery_capacity_kwh' => 80,
            'max_ac_power_kw' => 11,
            'max_dc_power_kw' => 150,
            'connector_type' => 'Type2',
            'power_type' => 'AC',
        ]);
        $station = Station::create([
            'name' => 'DC Only Station',
            'code' => 'STN-DC-ONLY',
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);
        $charger = Charger::create([
            'station_id' => $station->id,
            'manufacturer' => 'ABB',
            'charger_code' => 'ABB-TEST-DC',
            'model' => 'Terra 54',
            'firmware_version' => '2.0.0',
            'power_type' => 'DC',
            'max_power_kw' => 50,
            'status' => 'available',
        ]);
        Connector::create([
            'charger_id' => $charger->id,
            'connector_number' => 1,
            'type' => 'CCS2',
            'max_power_kw' => 50,
            'tariff_per_kwh' => 0.4,
            'status' => 'available',
        ]);

        $this->actingAs($evUser, 'sanctum')->postJson('/api/v1/reservations', [
            'vehicle_id' => $vehicle->id,
            'station_id' => $station->id,
            'charger_id' => $charger->id,
            'current_soc' => 20,
            'target_soc' => 80,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The charger is unavailable or incompatible with your vehicle.');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_ev_user_can_create_reservation_and_load_its_station_relationship(): void
    {
        Notification::fake();
        $this->seed(DashboardTranslationsSeeder::class);
        Role::create(['name' => 'ev-user', 'guard_name' => 'admin']);
        $evUser = User::create([
            'full_name' => 'EV Driver',
            'email' => 'reservation-driver@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $evUser->assignRole('ev-user');
        $vehicle = Vehicle::create([
            'user_id' => $evUser->id,
            'vehicle_type' => 'SEDAN',
            'make' => 'EV Motors',
            'model' => 'Touring',
            'year' => now()->year,
            'battery_capacity_kwh' => 80,
            'max_ac_power_kw' => 11,
            'max_dc_power_kw' => 150,
            'connector_type' => 'Type2',
            'power_type' => 'AC',
        ]);
        $station = Station::create([
            'name' => 'Reservation Test Station',
            'code' => 'STN-RESERVATION-TEST',
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);
        $charger = Charger::create([
            'station_id' => $station->id,
            'manufacturer' => 'EV Motors',
            'charger_code' => 'AC-RESERVATION-TEST',
            'model' => 'AC Wallbox',
            'firmware_version' => '1.0.0',
            'power_type' => 'AC',
            'max_power_kw' => 22,
            'status' => 'available',
        ]);
        $connector = Connector::create([
            'charger_id' => $charger->id,
            'connector_number' => 1,
            'type' => 'Type2',
            'max_power_kw' => 11,
            'tariff_per_kwh' => 0.25,
            'status' => 'available',
        ]);

        $this->actingAs($evUser, 'sanctum')
            ->postJson('/api/v1/reservations', [
                'vehicle_id' => $vehicle->id,
                'station_id' => $station->id,
                'charger_id' => $charger->id,
                'current_soc' => 20,
                'target_soc' => 80,
            ])
            ->assertCreated()
            ->assertJsonPath('data.site.name', $station->name);

        $reservation = Reservation::query()->with('station')->firstOrFail();
        $this->assertSame($station->id, $reservation->station->id);
        $this->assertSame('reserved', $charger->fresh()->status);
        $this->assertSame('occupied', $connector->fresh()->status);
        $this->assertSame('Confirmed', $reservation->status);
    }

    public function test_station_configuration_and_manager_assignment_are_saved_safely(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $administratorRole = Role::create(['name' => 'Administrator', 'guard_name' => 'admin']);
        Role::create(['name' => 'station-manager', 'guard_name' => 'admin']);
        $stationUpdatePermission = Permission::create([
            'name' => 'stations.update',
            'guard_name' => 'admin',
        ]);
        $administratorRole->givePermissionTo($stationUpdatePermission);
        $superAdminRole->givePermissionTo($stationUpdatePermission);

        $manager = User::create([
            'full_name' => 'Primary Manager',
            'email' => 'primary-manager@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $manager->assignRole('station-manager');
        $otherManager = User::create([
            'full_name' => 'Other Manager',
            'email' => 'other-manager@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $otherManager->assignRole('station-manager');

        $superAdmin = User::create([
            'full_name' => 'Platform Owner',
            'email' => 'station-owner@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin, 'admin')->post('/admin/stations', [
            'name' => 'Configured Station',
            'manager_id' => $manager->id,
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => '24.71360000',
            'longitude' => '46.67530000',
            'status' => 'active',
            'chargers_present' => 1,
            'chargers' => [[
                'charging_type' => 'DC_50',
                'charger_code' => 'TEST-DC-050',
                'connectors' => [[
                    'type' => 'CCS2',
                    'connector_number' => 1,
                    'tariff_per_kwh' => 0.4,
                ]],
            ]],
        ])->assertRedirect(route('admin.stations.index'));

        $station = Station::where('name', 'Configured Station')->firstOrFail();
        $charger = $station->chargers()->with('connectors')->firstOrFail();
        $this->assertSame($manager->id, $station->manager_id);
        $this->assertSame('Terra 54', $charger->model);
        $this->assertSame('CCS2', $charger->connectors->first()->type->value);

        $this->get(route('admin.stations.edit', $station))
            ->assertOk()
            ->assertSee('TEST-DC-050')
            ->assertSee('Edit station');

        $connector = $charger->connectors->firstOrFail();
        $this->actingAs($superAdmin, 'admin')->put(route('admin.stations.update', $station), [
            'name' => 'Configured Station',
            'manager_id' => $manager->id,
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => '24.71360000',
            'longitude' => '46.67530000',
            'status' => 'active',
            'chargers_present' => 1,
            'chargers' => [[
                'id' => $charger->id,
                'charging_type' => 'DC_50',
                'charger_code' => 'TEST-DC-050',
                'connectors' => [[
                    'id' => $connector->id,
                    'type' => 'CCS2',
                    'connector_number' => 1,
                    'tariff_per_kwh' => 0.4,
                ]],
            ]],
        ])->assertRedirect(route('admin.stations.index'));
        $this->assertSame(1, $station->chargers()->count());
        $this->assertSame('TEST-DC-050', $station->chargers()->first()->charger_code);

        $administrator = User::create([
            'full_name' => 'Administrator',
            'email' => 'admin@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $administrator->assignRole('Administrator');
        $token = $administrator->createToken('admin-api', ['*'])->plainTextToken;
        Auth::forgetGuards();

        $response = $this->withToken($token)->putJson("/api/v1/admin/stations/{$station->id}", [
            'manager_id' => $otherManager->id,
        ]);
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame($manager->id, $station->fresh()->manager_id);

        $superAdminToken = $superAdmin->createToken('admin-api', ['*'])->plainTextToken;
        Auth::forgetGuards();
        $superAdminResponse = $this->withToken($superAdminToken)->putJson("/api/v1/admin/stations/{$station->id}", [
            'manager_id' => $otherManager->id,
        ]);
        $this->assertSame(200, $superAdminResponse->status(), $superAdminResponse->getContent());
        $this->assertSame($otherManager->id, $station->fresh()->manager_id);
    }

    public function test_approved_charger_seeder_is_idempotent(): void
    {
        $this->seed(ChargerSeeder::class);
        $this->seed(ApprovedChargersAndConnectorsSeeder::class);
        $this->seed(ApprovedChargersAndConnectorsSeeder::class);

        $this->assertSame(9, Charger::count());
        $this->assertSame(9, Connector::count());
        $this->assertDatabaseHas('chargers', [
            'charger_code' => 'ABB-AC-001',
            'station_id' => 1,
            'manufacturer' => 'ABB',
            'model' => 'AC Wallbox',
            'max_power_kw' => 7,
        ]);
        $this->assertDatabaseHas('connectors', [
            'connector_number' => 1,
            'type' => 'Type2',
            'status' => 'available',
        ]);
    }

    public function test_admin_api_accepts_only_approved_charger_compatible_connectors(): void
    {
        $this->seed(DashboardTranslationsSeeder::class);
        $role = Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        $role->givePermissionTo(Permission::create([
            'name' => 'chargers.update',
            'guard_name' => 'admin',
        ]));
        $station = Station::create([
            'name' => 'DC Station',
            'code' => 'STN-DC-API',
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);
        $charger = Charger::create([
            'station_id' => $station->id,
            'manufacturer' => 'ABB',
            'charger_code' => 'ABB-DC-API',
            'model' => 'Terra 54',
            'firmware_version' => '2.0.0',
            'power_type' => 'DC',
            'max_power_kw' => 50,
            'status' => 'available',
        ]);
        $superAdmin = User::create([
            'full_name' => 'Platform Owner',
            'email' => 'connector-owner@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $superAdmin->assignRole('super-admin');
        $token = $superAdmin->createToken('admin-api', ['*'])->plainTextToken;
        Auth::forgetGuards();

        $this->withToken($token)->postJson("/api/v1/admin/chargers/{$charger->id}/connectors", [
            'connector_number' => 1,
            'type' => 'GBT',
            'max_power_kw' => 50,
            'tariff_per_kwh' => 0.4,
            'status' => 'available',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'Select a supported connector type.');

        $this->withToken($token)->postJson("/api/v1/admin/chargers/{$charger->id}/connectors", [
            'connector_number' => 1,
            'type' => 'Type2',
            'max_power_kw' => 50,
            'tariff_per_kwh' => 0.4,
            'status' => 'available',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'Connector type and power rating must be compatible with the charger.');

        Auth::forgetGuards();
        $this->withToken($token)->postJson("/api/v1/admin/chargers/{$charger->id}/connectors", [
            'connector_number' => 1,
            'type' => 'CCS2',
            'max_power_kw' => 50,
            'tariff_per_kwh' => 0.4,
            'status' => 'available',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'CCS2');
    }

    public function test_non_super_admin_cannot_manage_staff_or_create_stations_from_dashboard(): void
    {
        Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);
        $supportStaff = User::create([
            'full_name' => 'Support Operator',
            'email' => 'support@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $supportStaff->assignRole('support-staff');

        $this->actingAs($supportStaff, 'admin')
            ->get('/admin/team')
            ->assertForbidden();

        $this->post('/admin/stations', [])
            ->assertForbidden();
    }
}
