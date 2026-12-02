<?php

namespace Tests\Feature;

use App\Models\Charger;
use App\Models\ChargingSession;
use App\Models\Connector;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Station;
use App\Models\User;
use App\Models\Vehicle;
use App\Jobs\SendFcmNotification;
use App\Notifications\PlatformEventNotification;
use App\Services\DeviceTokenService;
use App\Services\FcmService;
use App\Services\MockPaymentService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;
use Mockery;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class MockPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_mock_payment_can_be_created_confirmed_once_without_resolving_stripe_service(): void
    {
        $this->enableMockPayments();
        $this->app->bind(PaymentService::class, function () {
            throw new RuntimeException('The Stripe payment service must not be resolved.');
        });

        $user = $this->createEvUser('mock-success@example.test');
        $this->expectFcmNotification($user, 'Payment successful', 'PaymentSuccessful');
        $session = $this->createVacatedSession($user);

        $created = $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.payment.status', 'Pending')
            ->assertJsonPath('data.payment.payment_method', 'Mock')
            ->assertJsonPath('data.payment.energy_cost', '3.00')
            ->assertJsonPath('data.payment.overstay_fee', '2.00')
            ->assertJsonPath('data.payment.total_amount', '5.00');

        $paymentId = $created->json('data.payment.id');
        $reference = $created->json('data.payment.mock_transaction_reference');
        $this->assertStringStartsWith('mock_', $reference);

        $repeatedCreate = $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertOk();
        $this->assertSame($paymentId, $repeatedCreate->json('data.payment.id'));
        $this->assertSame($reference, $repeatedCreate->json('data.payment.mock_transaction_reference'));

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/success")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'Paid');
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/fail")
            ->assertUnprocessable();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/success")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'Paid');

        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'status' => 'Paid',
            'payment_method' => 'Mock',
            'mock_transaction_reference' => $reference,
        ]);
        $this->assertNotNull(Payment::findOrFail($paymentId)->paid_at);
        $this->assertDatabaseHas('reservations', ['id' => $session->reservation_id, 'status' => 'Completed']);
        $this->assertDatabaseHas('chargers', ['id' => $session->reservation->charger_id, 'status' => 'available']);
        $this->assertDatabaseHas('connectors', ['id' => $session->reservation->connector_id, 'status' => 'available']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'no_show_count' => 0]);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertFcmNotificationQueued($user, 'Payment successful', 'PaymentSuccessful');
    }

    public function test_mock_payment_failure_only_transitions_once_and_preserves_resource_states(): void
    {
        $this->enableMockPayments();

        $user = $this->createEvUser('mock-failure@example.test', 4);
        $this->expectFcmNotification($user, 'Payment failed', 'PaymentFailed');
        $session = $this->createVacatedSession($user);
        $chargerStatus = $session->reservation->charger->status;
        $connectorStatus = $session->reservation->connector->status;

        $paymentId = $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertCreated()
            ->json('data.payment.id');

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/fail")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'Failed');
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/success")
            ->assertUnprocessable();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$paymentId}/fail")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'Failed');

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'Failed']);
        $this->assertDatabaseHas('reservations', ['id' => $session->reservation_id, 'status' => 'WaitingPayment']);
        $this->assertDatabaseHas('chargers', ['id' => $session->reservation->charger_id, 'status' => $chargerStatus]);
        $this->assertDatabaseHas('connectors', ['id' => $session->reservation->connector_id, 'status' => $connectorStatus]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'no_show_count' => 4]);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertFcmNotificationQueued($user, 'Payment failed', 'PaymentFailed');
    }

    public function test_mock_creation_updates_departure_payment_but_does_not_replace_a_stripe_payment(): void
    {
        $this->enableMockPayments();
        $user = $this->createEvUser('mock-pending-row@example.test');
        $session = $this->createVacatedSession($user);
        $departurePayment = Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'status' => 'Pending',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertOk()
            ->assertJsonPath('data.payment.id', $departurePayment->id)
            ->assertJsonPath('data.payment.payment_method', 'Mock')
            ->assertJsonPath('data.payment.status', 'Pending');

        $stripeUser = $this->createEvUser('mock-stripe-row@example.test');
        $stripeSession = $this->createVacatedSession($stripeUser);
        $stripePayment = Payment::create([
            'session_id' => $stripeSession->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_intent_id' => 'pi_mock_test_existing',
            'payment_method' => 'Stripe',
            'status' => 'Pending',
        ]);

        $this->actingAs($stripeUser, 'sanctum')
            ->postJson("/api/mock/sessions/{$stripeSession->id}/payment")
            ->assertUnprocessable();

        $this->assertDatabaseHas('payments', [
            'id' => $stripePayment->id,
            'payment_method' => 'Stripe',
            'payment_intent_id' => 'pi_mock_test_existing',
            'mock_transaction_reference' => null,
        ]);
    }

    public function test_mock_payment_routes_reject_resources_owned_by_another_user_without_changes(): void
    {
        Notification::fake();
        $this->enableMockPayments();

        $user = $this->createEvUser('mock-owner@example.test');
        $otherUser = $this->createEvUser('mock-other@example.test');
        $session = $this->createVacatedSession($otherUser);
        $payment = Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_method' => 'Mock',
            'mock_transaction_reference' => 'mock_'.Str::uuid(),
            'status' => 'Pending',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertNotFound();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$payment->id}/success")
            ->assertNotFound();
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$payment->id}/fail")
            ->assertNotFound();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Pending']);
        $this->assertDatabaseHas('reservations', ['id' => $session->reservation_id, 'status' => 'WaitingPayment']);
        Notification::assertNothingSent();
    }

    public function test_mock_payment_endpoints_are_disabled_in_production_and_when_flag_is_off(): void
    {
        $this->enableMockPayments();
        $user = $this->createEvUser('mock-disabled@example.test');
        $session = $this->createVacatedSession($user);
        $payment = Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_method' => 'Mock',
            'mock_transaction_reference' => 'mock_'.Str::uuid(),
            'status' => 'Pending',
        ]);

        app()->detectEnvironment(fn () => 'production');
        config([
            'services.mock_payments.enabled' => true,
        ]);
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertNotFound();
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$payment->id}/success")
            ->assertNotFound();
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/payments/{$payment->id}/fail")
            ->assertNotFound();

        app()->detectEnvironment(fn () => 'local');
        config([
            'services.mock_payments.enabled' => false,
        ]);
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertNotFound();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Pending']);
    }

    public function test_mock_payment_requires_a_vacated_session(): void
    {
        $this->enableMockPayments();
        $user = $this->createEvUser('mock-not-vacated@example.test');
        $session = $this->createVacatedSession($user);
        $session->update(['vacated_at' => null]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mock/sessions/{$session->id}/payment")
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_mock_service_is_also_disabled_in_production(): void
    {
        $this->enableMockPayments();
        $user = $this->createEvUser('mock-service-production@example.test');
        $session = $this->createVacatedSession($user);
        app()->detectEnvironment(fn () => 'production');
        config(['services.mock_payments.enabled' => true]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        app(MockPaymentService::class)->createPayment($session, $user);
    }

    public function test_fcm_delivery_reports_when_the_user_has_no_device_token(): void
    {
        $user = User::create([
            'full_name' => 'No FCM Token',
            'email' => 'no-fcm-token@example.test',
            'password' => 'Correct-Horse-Battery-1',
            'status' => 'active',
        ]);
        Log::shouldReceive('warning')
            ->once()
            ->with('FCM delivery skipped because the user has no registered devices.', ['user_id' => $user->id]);

        $this->assertFalse(app(FcmService::class)->sendToUser($user, 'Test', 'Test message'));
    }

    public function test_stripe_creation_uses_reserved_connector_tariff_and_reuses_its_intent(): void
    {
        $this->enableMockPayments();
        config(['services.stripe.secret' => 'sk_test_local_only']);
        $user = $this->createEvUser('stripe-create@example.test');
        $session = $this->createVacatedSession($user);
        $httpClient = $this->stripeHttpClient([
            [
                'id' => 'pi_local_test',
                'object' => 'payment_intent',
                'amount' => 500,
                'currency' => 'usd',
                'client_secret' => 'pi_local_test_secret',
            ],
            [
                'id' => 'pi_local_test',
                'object' => 'payment_intent',
                'amount' => 500,
                'currency' => 'usd',
                'client_secret' => 'pi_local_test_secret',
            ],
        ]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            $service = app(PaymentService::class);
            $firstResult = $service->createPaymentIntent($session);
            $secondResult = $service->createPaymentIntent($session);

            $this->assertSame('pi_local_test_secret', $firstResult['client_secret']);
            $this->assertSame($firstResult['payment']->id, $secondResult['payment']->id);
            $this->assertSame('Stripe', $secondResult['payment']->payment_method);
            $this->assertSame('pi_local_test', $secondResult['payment']->payment_intent_id);
            $this->assertSame('3.00', $secondResult['payment']->energy_cost);
            $this->assertSame('5.00', $secondResult['payment']->total_amount);
            $this->assertCount(2, $httpClient->requests);
            $this->assertSame('post', $httpClient->requests[0]['method']);
            $this->assertSame(500, $httpClient->requests[0]['params']['amount']);
            $this->assertSame('usd', $httpClient->requests[0]['params']['currency']);
            $this->assertSame('get', $httpClient->requests[1]['method']);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_stripe_service_rejects_mock_payments_before_making_a_stripe_request(): void
    {
        $this->enableMockPayments();
        config(['services.stripe.secret' => 'sk_test_local_only']);
        $user = $this->createEvUser('stripe-mock-conflict@example.test');
        $session = $this->createVacatedSession($user);
        Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_method' => 'Mock',
            'mock_transaction_reference' => 'mock_'.Str::uuid(),
            'status' => 'Pending',
        ]);
        $httpClient = $this->stripeHttpClient([]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            $this->actingAs($user, 'sanctum')
                ->postJson("/api/v1/sessions/{$session->id}/payment-intent")
                ->assertUnprocessable();
            $this->assertSame([], $httpClient->requests);
            $this->assertDatabaseHas('payments', [
                'session_id' => $session->id,
                'payment_method' => 'Mock',
            ]);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_finalized_payments_cannot_be_replaced_by_another_payment_method(): void
    {
        $this->enableMockPayments();
        config(['services.stripe.secret' => 'sk_test_local_only']);
        $httpClient = $this->stripeHttpClient([]);
        ApiRequestor::setHttpClient($httpClient);

        try {
            foreach (['Paid', 'Failed'] as $status) {
                $user = $this->createEvUser('finalized-'.$status.'@example.test');
                $session = $this->createVacatedSession($user);
                $payment = Payment::create([
                    'session_id' => $session->id,
                    'energy_cost' => 3,
                    'overstay_fee' => 2,
                    'total_amount' => 5,
                    'payment_intent_id' => 'pi_finalized_'.$status,
                    'payment_method' => 'Stripe',
                    'status' => $status,
                    'paid_at' => $status === 'Paid' ? now() : null,
                ]);

                $this->actingAs($user, 'sanctum')
                    ->postJson("/api/v1/sessions/{$session->id}/payment-intent")
                    ->assertUnprocessable();
                $this->actingAs($user, 'sanctum')
                    ->postJson("/api/mock/sessions/{$session->id}/payment")
                    ->assertUnprocessable();

                $this->assertDatabaseHas('payments', [
                    'id' => $payment->id,
                    'status' => $status,
                    'payment_method' => 'Stripe',
                    'payment_intent_id' => 'pi_finalized_'.$status,
                ]);
            }

            $this->assertSame([], $httpClient->requests);
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_stripe_webhook_rejects_mock_payment_intents(): void
    {
        Notification::fake();
        $this->enableMockPayments();
        config(['services.stripe.webhook_secret' => 'whsec_local_test']);
        $user = $this->createEvUser('stripe-webhook-mock@example.test');
        $session = $this->createVacatedSession($user);
        $payment = Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_intent_id' => 'pi_mock_not_stripe',
            'payment_method' => 'Mock',
            'mock_transaction_reference' => 'mock_'.Str::uuid(),
            'status' => 'Pending',
        ]);

        $this->postStripeWebhook('payment_intent.succeeded', 'pi_mock_not_stripe')
            ->assertNotFound();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Pending']);
        Notification::assertNothingSent();
    }

    public function test_stripe_webhook_state_changes_are_idempotent_and_enforce_transition_direction(): void
    {
        Notification::fake();
        $this->enableMockPayments();
        config(['services.stripe.webhook_secret' => 'whsec_local_test']);
        $user = $this->createEvUser('stripe-webhook-state@example.test');
        $session = $this->createVacatedSession($user);
        $payment = $this->createStripePayment($session, 'pi_state_test');

        $this->postStripeWebhook('payment_intent.payment_failed', 'pi_state_test')
            ->assertOk();
        $this->postStripeWebhook('payment_intent.payment_failed', 'pi_state_test')
            ->assertOk();
        $this->postStripeWebhook('payment_intent.succeeded', 'pi_state_test')
            ->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Failed']);
        $this->assertDatabaseHas('reservations', ['id' => $session->reservation_id, 'status' => 'WaitingPayment']);
        Notification::assertSentToTimes($user, PlatformEventNotification::class, 1);
    }

    public function test_duplicate_stripe_success_webhooks_notify_once(): void
    {
        Notification::fake();
        $this->enableMockPayments();
        config(['services.stripe.webhook_secret' => 'whsec_local_test']);
        $user = $this->createEvUser('stripe-webhook-success@example.test');
        $session = $this->createVacatedSession($user);
        $payment = $this->createStripePayment($session, 'pi_success_test');

        $this->postStripeWebhook('payment_intent.succeeded', 'pi_success_test')->assertOk();
        $this->postStripeWebhook('payment_intent.succeeded', 'pi_success_test')->assertOk();
        $this->postStripeWebhook('payment_intent.payment_failed', 'pi_success_test')->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Paid']);
        $this->assertDatabaseHas('reservations', ['id' => $session->reservation_id, 'status' => 'Completed']);
        $this->assertDatabaseHas('chargers', ['id' => $session->reservation->charger_id, 'status' => 'available']);
        $this->assertDatabaseHas('connectors', ['id' => $session->reservation->connector_id, 'status' => 'available']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'no_show_count' => 0]);
        Notification::assertSentToTimes($user, PlatformEventNotification::class, 1);
    }

    public function test_stripe_success_webhook_validates_amount_and_currency(): void
    {
        Notification::fake();
        $this->enableMockPayments();
        config(['services.stripe.webhook_secret' => 'whsec_local_test']);
        $user = $this->createEvUser('stripe-webhook-validation@example.test');
        $session = $this->createVacatedSession($user);
        $payment = $this->createStripePayment($session, 'pi_validation_test');

        $this->postStripeWebhook('payment_intent.succeeded', 'pi_validation_test', 499, 'usd')
            ->assertStatus(409);
        $this->postStripeWebhook('payment_intent.succeeded', 'pi_validation_test', 500, 'eur')
            ->assertStatus(409);

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'Pending']);
        Notification::assertNothingSent();
    }

    public function test_stripe_webhook_signature_is_still_required(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_local_test']);

        $this->postJson('/api/webhooks/stripe', [
            'id' => 'evt_invalid_signature',
            'object' => 'event',
            'type' => 'payment_intent.succeeded',
        ], ['Stripe-Signature' => 'invalid'])
            ->assertBadRequest();
    }

    private function enableMockPayments(): void
    {
        config([
            'app.env' => 'testing',
            'services.mock_payments.enabled' => true,
        ]);
        Role::firstOrCreate(['name' => 'ev-user', 'guard_name' => 'admin']);
    }

    private function createEvUser(string $email, int $noShowCount = 0): User
    {
        $user = User::create([
            'full_name' => 'Mock EV Driver',
            'email' => $email,
            'password' => 'Correct-Horse-Battery-1',
            'email_verified_at' => now(),
            'status' => 'active',
            'no_show_count' => $noShowCount,
        ]);
        $user->assignRole(Role::findByName('ev-user', 'admin'));

        return $user;
    }

    private function createVacatedSession(User $user): ChargingSession
    {
        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'vehicle_type' => 'SEDAN',
            'make' => 'EV Motors',
            'model' => 'Test',
            'year' => now()->year,
            'battery_capacity_kwh' => 80,
            'max_ac_power_kw' => 11,
            'max_dc_power_kw' => 150,
            'connector_type' => 'Type2',
            'power_type' => 'AC',
        ]);
        $station = Station::create([
            'name' => 'Mock Payment Station',
            'code' => 'MOCK-STATION-'.$user->id,
            'address' => '1 Main Street',
            'city' => 'Riyadh',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'status' => 'active',
        ]);
        $charger = Charger::create([
            'station_id' => $station->id,
            'manufacturer' => 'EV Motors',
            'charger_code' => 'MOCK-CHARGER-'.$user->id,
            'model' => 'Test Charger',
            'firmware_version' => '1.0',
            'power_type' => 'AC',
            'max_power_kw' => 22,
            'status' => 'charging',
        ]);
        Connector::create([
            'charger_id' => $charger->id,
            'connector_number' => 1,
            'type' => 'Type2',
            'max_power_kw' => 11,
            'tariff_per_kwh' => 0.9,
            'status' => 'available',
        ]);
        $connector = Connector::create([
            'charger_id' => $charger->id,
            'connector_number' => 2,
            'type' => 'Type2',
            'max_power_kw' => 11,
            'tariff_per_kwh' => 0.3,
            'status' => 'occupied',
        ]);
        $reservation = Reservation::create([
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'site_id' => $station->id,
            'charger_id' => $charger->id,
            'connector_id' => $connector->id,
            'date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'arrival_deadline' => '10:15:00',
            'current_soc_at_booking' => 20,
            'target_soc' => 80,
            'energy_required_kwh' => 48,
            'estimated_duration_min' => 120,
            'status' => 'WaitingPayment',
        ]);

        return ChargingSession::create([
            'reservation_id' => $reservation->id,
            'actual_start_time' => now()->subHour(),
            'actual_end_time' => now()->subMinutes(20),
            'current_soc' => 20,
            'target_soc' => 80,
            'energy_delivered_kwh' => 10,
            'actual_power_kw' => 11,
            'charging_status' => 'Completed',
            'overstay_fee_accrued' => 2,
            'vacated_at' => now(),
            'final_cost' => 5,
        ]);
    }

    private function createStripePayment(ChargingSession $session, string $paymentIntentId): Payment
    {
        return Payment::create([
            'session_id' => $session->id,
            'energy_cost' => 3,
            'overstay_fee' => 2,
            'total_amount' => 5,
            'payment_intent_id' => $paymentIntentId,
            'payment_method' => 'Stripe',
            'status' => 'Pending',
        ]);
    }

    private function expectFcmNotification(User $user, string $title, string $event): void
    {
        app(DeviceTokenService::class)->register($user, 'test-device-token-'.$user->id, 'test');
        Queue::fake();
    }

    private function assertFcmNotificationQueued(User $user, string $title, string $event): void
    {
        Queue::assertPushed(SendFcmNotification::class, function (SendFcmNotification $job) use ($user, $title, $event): bool {
            return $job->userId === $user->id
                && $job->title === $title
                && $job->data['event'] === $event
                && (string) $job->data['payment_id'] !== '';
        });
    }

    private function postStripeWebhook(
        string $type,
        string $paymentIntentId,
        int $amount = 500,
        string $currency = 'usd'
    ) {
        $payload = json_encode([
            'id' => 'evt_'.Str::uuid(),
            'object' => 'event',
            'api_version' => '2025-03-31.basil',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => $paymentIntentId,
                    'object' => 'payment_intent',
                    'amount' => $amount,
                    'currency' => $currency,
                ],
            ],
            'livemode' => false,
            'type' => $type,
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_local_test');

        return $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }

    private function stripeHttpClient(array $responses): ClientInterface
    {
        return new class($responses) implements ClientInterface
        {
            public array $requests = [];

            public function __construct(private array $responses)
            {
            }

            public function request(
                $method,
                $absUrl,
                $headers,
                $params,
                $hasFile,
                $apiMode = 'v1',
                $maxNetworkRetries = null
            ) {
                $this->requests[] = [
                    'method' => $method,
                    'url' => $absUrl,
                    'headers' => $headers,
                    'params' => $params,
                ];

                if ($this->responses === []) {
                    throw new RuntimeException('Unexpected Stripe HTTP request in test.');
                }

                return [
                    json_encode(array_shift($this->responses), JSON_THROW_ON_ERROR),
                    200,
                    ['Content-Type' => 'application/json'],
                ];
            }
        };
    }
}
