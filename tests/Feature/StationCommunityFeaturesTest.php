<?php

namespace Tests\Feature;

use App\Models\Station;
use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Connector;
use App\Models\Reservation;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StationCommunityFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_ev_user_can_toggle_favorites_submit_reviews_and_open_private_tickets(): void
    {
        $driver = $this->createUser('driver@example.test', 'ev-user');
        $otherDriver = $this->createUser('other-driver@example.test', 'ev-user');
        $station = $this->createStation();
        $token = $driver->createToken('test')->plainTextToken;
        $otherToken = $otherDriver->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson("/api/v1/stations/{$station->id}/favorite")
            ->assertCreated()
            ->assertJsonPath('data.is_favorite', true);
        $this->withToken($token)->getJson("/api/v1/stations/{$station->id}/favorite")
            ->assertOk()
            ->assertJsonPath('data.is_favorite', true);
        $this->withToken($token)->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
        $this->withToken($token)->postJson("/api/v1/stations/{$station->id}/favorite")
            ->assertOk()
            ->assertJsonPath('data.is_favorite', false);

        $this->withToken($token)->postJson("/api/v1/stations/{$station->id}/reviews", [
            'rating' => 5,
            'comment' => 'Excellent charging location.',
        ])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->postJson("/api/v1/stations/{$station->id}/reviews", [
            'rating' => 3,
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $otherDriver->id);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/stations/{$station->id}/reviews")
            ->assertOk()
            ->assertJsonPath('data.rating_average', 4)
            ->assertJsonPath('data.rating_count', 2);

        $ticketResponse = $this->withToken($token)->postJson('/api/v1/support-tickets', [
            'station_id' => $station->id,
            'subject' => 'Charger issue',
            'message' => 'The display is not responding.',
            'priority' => 'High',
        ])->assertCreated();
        $ticketId = $ticketResponse->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson("/api/v1/support-tickets/{$ticketId}")
            ->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/support-tickets/{$ticketId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'Open');
    }

    public function test_assigned_support_staff_can_manage_station_tickets_and_view_operations(): void
    {
        $permissions = collect([
            'reservations.update',
            'sessions.view',
            'sessions.update',
            'tickets.view',
            'tickets.update',
        ])->map(fn (string $name) => Permission::create(['name' => $name, 'guard_name' => 'admin']));
        $supportRole = Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);
        $supportRole->syncPermissions($permissions);

        $staff = User::create([
            'full_name' => 'Support Agent',
            'email' => 'staff@example.test',
            'password' => 'Strong-Password-123',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $staff->assignRole($supportRole);
        $station = $this->createStation();
        $station->supportStaff()->attach($staff);
        $customer = $this->createUser('customer@example.test', 'ev-user');
        $ticket = SupportTicket::create([
            'user_id' => $customer->id,
            'station_id' => $station->id,
            'subject' => 'Payment question',
            'message' => 'Please check the pending payment.',
            'priority' => 'Normal',
        ]);

        $this->actingAs($staff, 'admin')->get('/admin/staff')
            ->assertOk()
            ->assertSee($station->name)
            ->assertSee('Payment question');
        $this->actingAs($staff, 'admin')->get('/admin/support-tickets')
            ->assertOk()
            ->assertSee('Payment question');
        $this->actingAs($staff, 'admin')->get("/admin/support-tickets/{$ticket->id}")
            ->assertOk()
            ->assertSee('Payment question');
        $this->actingAs($staff, 'admin')->post("/admin/support-tickets/{$ticket->id}/replies", [
            'message' => 'We are checking this for you.',
        ])->assertRedirect(route('admin.support-tickets.show', $ticket));

        $this->assertDatabaseHas('support_ticket_replies', [
            'support_ticket_id' => $ticket->id,
            'user_id' => $staff->id,
            'message' => 'We are checking this for you.',
        ]);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'assigned_to' => $staff->id,
            'status' => 'InProgress',
        ]);
        $this->assertSame(
            'TicketUpdated',
            $customer->notifications()->firstOrFail()->data['type']
        );
    }

    public function test_super_admin_can_assign_active_support_staff_to_a_station_from_blade(): void
    {
        Role::create(['name' => 'super-admin', 'guard_name' => 'admin']);
        Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);
        $admin = User::create([
            'full_name' => 'Platform Admin',
            'email' => 'admin-assign@example.test',
            'password' => 'Strong-Password-123',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $admin->assignRole('super-admin');

        $staff = $this->createUser('assigned-staff@example.test', 'support-staff');
        $otherStaff = $this->createUser('other-staff@example.test', 'support-staff');
        $station = $this->createStation();
        $otherStation = $this->createStation();

        $this->actingAs($admin, 'admin')
            ->get("/admin/stations/{$station->id}/support-staff")
            ->assertOk()
            ->assertSee($staff->full_name);

        $this->put("/admin/stations/{$station->id}/support-staff", [
            'support_staff_ids' => [$staff->id],
        ])->assertRedirect(route('admin.stations.support-staff.edit', $station));

        $this->assertDatabaseHas('station_staff', [
            'station_id' => $station->id,
            'user_id' => $staff->id,
        ]);

        $this->put("/admin/stations/{$station->id}/support-staff", [
            'support_staff_ids' => [$staff->id, $otherStaff->id],
        ])->assertRedirect(route('admin.stations.support-staff.edit', $station));

        $this->put("/admin/stations/{$otherStation->id}/support-staff", [
            'support_staff_ids' => [$staff->id],
        ])->assertRedirect(route('admin.stations.support-staff.edit', $otherStation));

        $this->assertDatabaseHas('station_staff', [
            'station_id' => $otherStation->id,
            'user_id' => $staff->id,
        ]);
        $this->assertDatabaseMissing('station_staff', [
            'station_id' => $station->id,
            'user_id' => $staff->id,
        ]);
        $this->assertDatabaseHas('station_staff', [
            'station_id' => $station->id,
            'user_id' => $otherStaff->id,
        ]);
        $this->assertSame(1, DB::table('station_staff')->where('user_id', $staff->id)->count());
    }

    public function test_connector_is_released_after_departure_and_can_be_reserved_again(): void
    {
        Notification::fake();
        $permission = Permission::create(['name' => 'sessions.update', 'guard_name' => 'admin']);
        $supportRole = Role::create(['name' => 'support-staff', 'guard_name' => 'admin']);
        $supportRole->givePermissionTo($permission);
        $supportStaff = $this->createUser('station-staff@example.test', 'support-staff');
        $station = $this->createStation();
        $station->supportStaff()->attach($supportStaff);

        $driver = $this->createUser('charging-driver@example.test', 'ev-user');
        $driverVehicle = $this->createVehicle($driver);
        $nextDriver = $this->createUser('next-driver@example.test', 'ev-user');
        $nextDriverVehicle = $this->createVehicle($nextDriver);

        $charger = Charger::create([
            'station_id' => $station->id,
            'manufacturer' => 'EV Motors',
            'charger_code' => 'TEST-RELEASE-1',
            'model' => 'AC Charger',
            'firmware_version' => '1.0',
            'power_type' => 'AC',
            'max_power_kw' => 22,
            'status' => 'charging',
        ]);
        $connector = Connector::create([
            'charger_id' => $charger->id,
            'connector_number' => 1,
            'type' => 'Type2',
            'max_power_kw' => 11,
            'tariff_per_kwh' => 0.25,
            'status' => 'occupied',
        ]);
        $reservation = Reservation::create([
            'user_id' => $driver->id,
            'vehicle_id' => $driverVehicle->id,
            'site_id' => $station->id,
            'charger_id' => $charger->id,
            'connector_id' => $connector->id,
            'date' => today(),
            'start_time' => '10:00:00',
            'arrival_deadline' => '10:15:00',
            'current_soc_at_booking' => 20,
            'target_soc' => 80,
            'energy_required_kwh' => 48,
            'estimated_duration_min' => 120,
            'status' => 'Charging',
        ]);
        $session = ChargingSession::create([
            'reservation_id' => $reservation->id,
            'actual_start_time' => now()->subMinutes(30),
            'current_soc' => 20,
            'target_soc' => 80,
            'energy_delivered_kwh' => 5,
            'actual_power_kw' => 11,
            'charging_status' => 'InProgress',
        ]);

        $this->actingAs($supportStaff, 'admin')
            ->post("/admin/staff/sessions/{$session->id}/stop")
            ->assertRedirect();

        $this->assertSame('occupied', $connector->fresh()->status);
        $this->assertSame('reserved', $charger->fresh()->status);

        $this->post("/admin/staff/sessions/{$session->id}/depart")
            ->assertRedirect();

        $this->assertNotNull($session->fresh()->vacated_at);
        $this->assertSame('available', $connector->fresh()->status);
        $this->assertSame('available', $charger->fresh()->status);

        $this->actingAs($nextDriver, 'sanctum')
            ->postJson('/api/v1/reservations', [
                'vehicle_id' => $nextDriverVehicle->id,
                'station_id' => $station->id,
                'charger_id' => $charger->id,
                'current_soc' => 20,
                'target_soc' => 80,
            ])
            ->assertCreated();
    }

    private function createUser(string $email, string $role): User
    {
        $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'admin']);
        $user = User::create([
            'full_name' => 'EV Driver',
            'email' => $email,
            'password' => 'Strong-Password-123',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
        $user->assignRole($roleModel);

        return $user;
    }

    private function createVehicle(User $user): Vehicle
    {
        return Vehicle::create([
            'user_id' => $user->id,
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
    }

    private function createStation(): Station
    {
        return Station::create([
            'name' => 'Test Station',
            'code' => 'STN-TEST-'.str()->random(8),
            'address' => '1 Charging Road',
            'city' => 'Test City',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);
    }
}
