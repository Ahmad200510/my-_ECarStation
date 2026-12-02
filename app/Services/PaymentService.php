<?php

namespace App\Services;

use App\Models\ChargingSession;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PlatformEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Stripe\Stripe;
use Throwable;

class PaymentService
{
    public const CURRENCY = 'usd';

    public function __construct(private ChargingCalculationService $calculationService)
    {
        Stripe::setApiKey(config('services.stripe.secret'));
    }

    /**
     * Create a Stripe PaymentIntent for a charging session.
     *
     * @return array{client_secret: string, payment: Payment}
     */
    public function createPaymentIntent(ChargingSession $session): array
    {
        $payment = DB::transaction(function () use ($session): Payment {
            $session = ChargingSession::query()
                ->with('reservation.connector')
                ->lockForUpdate()
                ->findOrFail($session->id);

            $payment = Payment::query()
                ->where('session_id', $session->id)
                ->lockForUpdate()
                ->first();

            if ($payment) {
                if ($payment->status !== 'Pending') {
                    $this->reject('A finalized payment cannot be replaced.');
                }

                if (
                    $payment->payment_method === 'Mock' ||
                    $payment->mock_transaction_reference !== null ||
                    ($payment->payment_method !== null && $payment->payment_method !== 'Stripe') ||
                    ($payment->payment_intent_id !== null && $payment->payment_method !== 'Stripe')
                ) {
                    $this->reject('This session already has a payment for another payment method.');
                }

                if ($payment->payment_method === 'Stripe' && $payment->payment_intent_id !== null) {
                    return $payment;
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
                'payment_method' => 'Stripe',
                'status' => 'Pending',
                'paid_at' => null,
            ]);
            $payment->save();

            return $payment;
        });

        try {
            $intent = $payment->payment_intent_id
                ? PaymentIntent::retrieve($payment->payment_intent_id)
                : PaymentIntent::create([
                    'amount' => (int) round((float) $payment->total_amount * 100),
                    'currency' => self::CURRENCY,
                    'metadata' => [
                        'session_id' => $payment->session_id,
                        'reservation_id' => $payment->chargingSession->reservation_id,
                        'user_id' => $payment->chargingSession->reservation->user_id,
                    ],
                ], [
                    'idempotency_key' => 'ecar-session-'.$payment->session_id,
                ]);
        } catch (ApiErrorException $exception) {
            Log::error('Stripe API Error', [
                'message' => $exception->getMessage(),
                'status' => $exception->getHttpStatus(),
                'stripe_code' => $exception->getStripeCode(),
                'request_id' => $exception->getRequestId(),
                'error_body' => $exception->getJsonBody(),
            ]);

            throw $exception;
        }

        $this->assertPaymentIntentMatches($intent, $payment);
        if (! $intent->client_secret) {
            throw new RuntimeException('Stripe did not return a client secret for the payment intent.');
        }

        if (! $payment->payment_intent_id) {
            DB::transaction(function () use ($payment, $intent): void {
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                if (
                    $lockedPayment->payment_method !== 'Stripe' ||
                    $lockedPayment->status !== 'Pending' ||
                    ($lockedPayment->payment_intent_id !== null && $lockedPayment->payment_intent_id !== $intent->id)
                ) {
                    $this->reject('The payment changed while creating its Stripe intent.');
                }

                if ($lockedPayment->payment_intent_id === null) {
                    $lockedPayment->update(['payment_intent_id' => $intent->id]);
                }
            });
        }

        return [
            'client_secret' => $intent->client_secret,
            'payment' => $payment->fresh(),
        ];
    }

    public function confirmPaymentSuccess(Payment $payment): bool
    {
        return $this->transitionPayment($payment, 'Paid');
    }

    public function confirmPaymentFailed(Payment $payment): bool
    {
        return $this->transitionPayment($payment, 'Failed');
    }

    private function transitionPayment(Payment $payment, string $nextStatus): bool
    {
        $user = null;
        $transitioned = DB::transaction(function () use ($payment, $nextStatus, &$user): bool {
            $payment = Payment::query()
                ->with('chargingSession.reservation.user', 'chargingSession.reservation.charger', 'chargingSession.reservation.connector')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if (
                $payment->payment_method !== 'Stripe' ||
                ! $payment->payment_intent_id ||
                $payment->status !== 'Pending'
            ) {
                return false;
            }

            $payment->update([
                'status' => $nextStatus,
                'paid_at' => $nextStatus === 'Paid' ? now() : null,
            ]);

            if ($nextStatus === 'Paid') {
                $reservation = $payment->chargingSession->reservation;
                $reservation->update(['status' => 'Completed']);
                $reservation->charger->update(['status' => 'available']);
                $reservation->connector->update(['status' => 'available']);
                $reservation->user->update(['no_show_count' => 0]);
            }

            $user = $payment->chargingSession->reservation->user;

            return true;
        });

        if ($transitioned && $user) {
            $this->notifyPaymentEvent($payment, $user, $nextStatus);
        }

        return $transitioned;
    }

    private function assertPaymentIntentMatches(PaymentIntent $intent, Payment $payment): void
    {
        if (
            ($payment->payment_intent_id !== null && $intent->id !== $payment->payment_intent_id) ||
            (int) $intent->amount !== (int) round((float) $payment->total_amount * 100) ||
            strtolower((string) $intent->currency) !== self::CURRENCY
        ) {
            throw new RuntimeException('Stripe payment intent does not match the stored payment.');
        }
    }

    private function notifyPaymentEvent(Payment $payment, User $user, string $status): void
    {
        $succeeded = $status === 'Paid';

        try {
            $user->notify(new PlatformEventNotification(
                $succeeded ? 'Payment successful' : 'Payment failed',
                $succeeded
                    ? 'Your charging session payment was successful.'
                    : 'Your charging session payment could not be completed. Please try again.',
                $succeeded ? 'PaymentSuccessful' : 'PaymentFailed',
                ['payment_id' => (string) $payment->id]
            ));
        } catch (Throwable $exception) {
            Log::error('Payment notification failed after the payment state was committed.', [
                'payment_id' => $payment->id,
                'status' => $status,
                'exception' => $exception,
            ]);
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payment' => [$message]]);
    }
}
