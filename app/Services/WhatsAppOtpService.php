<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppOtpService
{
    public function send(string $phone, string $otp): bool
    {
        $instanceId = config('services.ultramsg.instance_id');
        $token = config('services.ultramsg.token');
        if (!$instanceId || !$token) {
            Log::error('UltraMsg OTP delivery failed because its credentials are not configured.');

            return false;
        }

        $explicitInternational = str_starts_with(trim($phone), '+') || str_starts_with(trim($phone), '00');
        $phoneNumber = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($phoneNumber, '00')) {
            $phoneNumber = substr($phoneNumber, 2);
        } elseif (str_starts_with($phoneNumber, '0')) {
            $phoneNumber = config('services.ultramsg.default_country_code') . substr($phoneNumber, 1);
        } elseif (!$explicitInternational && !str_starts_with($phoneNumber, config('services.ultramsg.default_country_code'))) {
            $phoneNumber = config('services.ultramsg.default_country_code') . $phoneNumber;
        }

        $message = "Your ECar Stations verification code is {$otp}. It expires in 10 minutes.";

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post("https://api.ultramsg.com/{$instanceId}/messages/chat", [
                    'token' => $token,
                    'to' => $phoneNumber,
                    'body' => $message,
                ]);
        } catch (ConnectionException $exception) {
            Log::error('UltraMsg OTP request could not connect.', [
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }

        $result = $response->json();
        $sent = is_array($result) && filter_var($result['sent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($response->successful() && $sent) {
            return true;
        }

        Log::error('UltraMsg rejected OTP delivery.', [
            'status' => $response->status(),
            'error' => is_array($result) && is_scalar($result['error'] ?? null)
                ? (string) $result['error']
                : null,
        ]);

        return false;
    }
}
