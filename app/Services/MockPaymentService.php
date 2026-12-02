<?php

namespace App\Services;

use App\Models\ChargingSession;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PlatformEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MockPaymentService
{
    public function __construct(private ChargingCalculationService $calculationService)
    {
    }

    /**
     * @return array{payment: Payment, created: bool}
     */
    public function createPayment(ChargingSession $session, User $user): array
    {
        $this->ensureMockPaymentsEnabled();

        return DB::transaction(function () use ($session, $user): array {
            $session = ChargingSession::query()
                ->with('reservation.charger', 'reservation.connector')
                ->lockForUpdate()
                ->findOrFail($session->id);

            abort_unless($session->reservation->user_id === $user->id, 404);

            if (! $session->vacated_at) {
                $this->reject('Payment is available after departure has been confirmed.');
            }

            $payment = Payment::query()
                ->where('session_id', $session->id)
                ->lockForUpdate()
                ->first();

            if ($payment) {
                if ($payment->payment_method === 'Mock' && $payment->mock_transaction_reference) {
                    if ($payment->status === 'Pending') {
                        return ['payment' => $payment, 'created' => false];
                    }

                    $this->reject('A finalized payment cannot be replaced.');
                }

                if (
                    $payment->status !== 'Pending' ||
                    ($payment->payment_method !== null && $payment->payment_method !== 'Mock') ||
                    $payment->payment_intent_id !== null ||
                    $payment->mock_transaction_reference !== null
                ) {
                    $this->reject('This payment cannot be converted to a mock payment.');
                }
            }

            $amounts = $this->calculationService->calculatePaymentAmounts($session);
            if ($amounts['total_amount'] <= 0) {
                $this->reject('Session payment amount must be greater than zero.');
            }

            if (! $payment) {
                $payment = new Payment(['session_id' => $session->id]);
            }

            $payment->fill($amounts + [
                'payment_method' => 'Mock',
                'status' => 'Pending',
                'paid_at' => null,
                'mock_transaction_reference' => 'mock_'.Str::uuid(),
            ]);
            $payment->save();

            return ['payment' => $payment, 'created' => $payment->wasRecentlyCreated];
        });
    }

    public function confirmSuccess(Payment $payment, User $user): Payment
    {
        $this->ensureMockPaymentsEnabled();

        $shouldNotify = false;

        $payment = DB::transaction(function () use ($payment, $user, &$shouldNotify): Payment {
            $payment = Payment::query()
                ->with('chargingSession.reservation.user', 'chargingSession.reservation.charger', 'chargingSession.reservation.connector')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless($payment->chargingSession->reservation->user_id === $user->id, 404);
            $this->assertMockPayment($payment);

            if ($payment->status === 'Paid') {
                return $payment;
            }

            if ($payment->status !== 'Pending') {
                $this->reject('Only a pending mock payment can be confirmed as successful.');
            }

            $payment->update([
                'status' => 'Paid',
                'paid_at' => now(),
            ]);

            $reservation = $payment->chargingSession->reservation;
            $reservation->update(['status' => 'Completed']);
            $reservation->charger->update(['status' => 'available']);
            $reservation->connector->update(['status' => 'available']);
            $reservation->user->update(['no_show_count' => 0]);
            $shouldNotify = true;

            return $payment->refresh();
        });

        if ($shouldNotify) {
            $this->notifyPaymentEvent($payment, 'Paid');
        }

        return $payment;
    }

    public function confirmFailure(Payment $payment, User $user): Payment
    {
        $this->ensureMockPaymentsEnabled();

        $shouldNotify = false;

        $payment = DB::transaction(function () use ($payment, $user, &$shouldNotify): Payment {
            $payment = Payment::query()
                ->with('chargingSession.reservation.user')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless($payment->chargingSession->reservation->user_id === $user->id, 404);
            $this->assertMockPayment($payment);

            if ($payment->status === 'Failed') {
                return $payment;
            }

            if ($payment->status !== 'Pending') {
                $this->reject('Only a pending mock payment can be marked as failed.');
            }

            $payment->update(['status' => 'Failed']);
            $shouldNotify = true;

            return $payment->refresh();
        });

        if ($shouldNotify) {
            $this->notifyPaymentEvent($payment, 'Failed');
        }

        return $payment;
    }

    private function assertMockPayment(Payment $payment): void
    {
        if ($payment->payment_method !== 'Mock' || ! $payment->mock_transaction_reference) {
            $this->reject('This operation is only available for mock payments.');
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payment' => [$message]]);
    }

    private function ensureMockPaymentsEnabled(): void
    {
        abort_unless(
            app()->environment(['local', 'testing']) && config('services.mock_payments.enabled') === true,
            404
        );
    }

    private function notifyPaymentEvent(Payment $payment, string $status): void
    {
        $succeeded = $status === 'Paid';

        try {
            $payment->chargingSession->reservation->user->notify(new PlatformEventNotification(
                $succeeded ? 'Payment successful' : 'Payment failed',
                $succeeded
                    ? 'Your charging session payment was successful.'
                    : 'Your charging session payment could not be completed. Please try again.',
                $succeeded ? 'PaymentSuccessful' : 'PaymentFailed',
                ['payment_id' => (string) $payment->id]
            ));
        } catch (Throwable $exception) {
            Log::error('Mock payment notification failed after the payment state was committed.', [
                'payment_id' => $payment->id,
                'status' => $status,
                'exception' => $exception,
            ]);
        }
    }
}
