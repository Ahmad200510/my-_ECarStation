<?php

namespace App\Http\Controllers;

use App\Models\ChargingSession;
use App\Models\Payment;
use App\Services\MockPaymentService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(private MockPaymentService $mockPaymentService)
    {
    }

    public function index(Request $request)
    {
        $payments = Payment::whereHas('chargingSession.reservation', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('chargingSession.reservation.site')
            ->latest()
            ->paginate(20);

        return $this->success($payments);
    }

    public function show(Request $request, Payment $payment)
    {
        abort_unless($payment->chargingSession->reservation->user_id === $request->user()->id, 404);

        return $this->success($payment->load('chargingSession.reservation.site'));
    }

    public function adminIndex(Request $request)
    {
        $payments = Payment::query();
        if ($request->user()->hasAnyRole(['Station Manager', 'station-manager'], 'admin')) {
            $payments->whereHas(
                'chargingSession.reservation.site',
                fn ($query) => $query->where('manager_id', $request->user()->id)
            );
        }

        return $this->success(
            $payments->with('chargingSession.reservation.user')
                ->latest()
                ->paginate($request->integer('per_page', 20))
        );
    }

    public function processPayment(Request $request, ChargingSession $session, PaymentService $paymentService)
    {
        abort_unless($session->reservation->user_id === $request->user()->id, 404);

        if (!$session->vacated_at) {
            return response()->json([
                'success' => false,
                'message' => 'Payment is available after departure has been confirmed.',
                'errors' => null,
            ], 422);
        }

        $result = $paymentService->createPaymentIntent($session);

        return response()->json([
            'success' => true,
            'message' => null,
            'data' => [
                'client_secret' => $result['client_secret'],
                'payment' => $result['payment'],
            ],
        ]);
    }

    public function createMockPayment(Request $request, ChargingSession $session)
    {
        $this->ensureMockPaymentsEnabled();
        abort_unless($session->reservation->user_id === $request->user()->id, 404);

        $result = $this->runMockOperation(
            fn () => $this->mockPaymentService->createPayment($session, $request->user()),
            'Mock payment creation failed.'
        );
        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'message' => 'Mock payment is pending.',
            'data' => ['payment' => $result['payment']],
            'errors' => null,
        ], $result['created'] ? 201 : 200);
    }

    public function simulateMockSuccess(Request $request, Payment $payment)
    {
        $this->ensureMockPaymentsEnabled();
        abort_unless($payment->chargingSession->reservation->user_id === $request->user()->id, 404);

        $payment = $this->runMockOperation(
            fn () => $this->mockPaymentService->confirmSuccess($payment, $request->user()),
            'Mock payment success simulation failed.'
        );
        if ($payment instanceof JsonResponse) {
            return $payment;
        }

        return response()->json([
            'success' => true,
            'message' => 'Mock payment confirmed successfully.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ]);
    }

    public function simulateMockFailure(Request $request, Payment $payment)
    {
        $this->ensureMockPaymentsEnabled();
        abort_unless($payment->chargingSession->reservation->user_id === $request->user()->id, 404);

        $payment = $this->runMockOperation(
            fn () => $this->mockPaymentService->confirmFailure($payment, $request->user()),
            'Mock payment failure simulation failed.'
        );
        if ($payment instanceof JsonResponse) {
            return $payment;
        }

        return response()->json([
            'success' => true,
            'message' => 'Mock payment marked as failed.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ]);
    }

    public function stripeWebhook(Request $request, PaymentService $paymentService)
    {
        $secret = config('services.stripe.webhook_secret');
        if (!$secret) {
            Log::error('Stripe webhook secret is not configured.');

            return response()->json(['success' => false, 'message' => 'Payment webhook is not configured.'], 503);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret
            );
        } catch (UnexpectedValueException|SignatureVerificationException $exception) {
            Log::warning('Rejected invalid Stripe webhook signature or payload.');

            return response()->json(['success' => false, 'message' => 'Invalid webhook request.'], 400);
        }

        if (in_array($event->type, ['payment_intent.succeeded', 'payment_intent.payment_failed'], true)) {
            $intent = $event->data->object;
            $payment = Payment::where('payment_intent_id', $intent->id)->first();
            if (
                ! $payment ||
                $payment->payment_method !== 'Stripe' ||
                $payment->payment_intent_id !== (string) $intent->id
            ) {
                Log::warning('Stripe webhook references an unknown payment intent.', ['intent_id' => $intent->id]);

                return response()->json(['success' => false, 'message' => 'Payment intent not found.'], 404);
            }

            if (
                $event->type === 'payment_intent.succeeded' &&
                (
                    (int) $intent->amount !== (int) round((float) $payment->total_amount * 100) ||
                    strtolower((string) $intent->currency) !== PaymentService::CURRENCY
                )
            ) {
                Log::error('Stripe payment amount or currency does not match the stored payment.', [
                    'payment_id' => $payment->id,
                    'currency' => $intent->currency,
                ]);

                return response()->json(['success' => false, 'message' => 'Payment amount or currency mismatch.'], 409);
            }

            if ($event->type === 'payment_intent.succeeded') {
                $paymentService->confirmPaymentSuccess($payment);
            } else {
                $paymentService->confirmPaymentFailed($payment);
            }
        }

        return response()->json(['success' => true, 'message' => 'Webhook processed.']);
    }

    private function success(mixed $data)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $data,
        ]);
    }

    private function ensureMockPaymentsEnabled(): void
    {
        abort_unless(
            app()->environment(['local', 'testing']) && config('services.mock_payments.enabled') === true,
            404
        );
    }

    private function runMockOperation(callable $operation, string $logMessage): mixed
    {
        try {
            return $operation();
        } catch (ValidationException|HttpExceptionInterface|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error($logMessage, ['exception' => $exception]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to process mock payment.',
                'data' => null,
                'errors' => null,
            ], 500);
        }
    }
}
