<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TextBeeSms
{
    public static function normalizeMobile(?string $number): ?string
    {
        $number = preg_replace('/[\s().-]+/', '', trim($number ?? ''));

        return preg_match('/\A(?:\+?63|0)?(9[0-9]{9})\z/', $number, $matches)
            ? '+63'.$matches[1]
            : null;
    }

    public function send(string $recipient, string $message): bool
    {
        $key = trim((string) config('services.textbee.key'));
        $baseUrl = rtrim((string) config('services.textbee.base_url'), '/');
        if ($key === '' || ! filter_var($baseUrl, FILTER_VALIDATE_URL) || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            Log::warning('TextBee SMS configuration is unavailable.');

            return false;
        }

        $payload = ['recipients' => [$recipient], 'message' => $message];
        $device = trim((string) config('services.textbee.device_id'));
        if ($device !== '') {
            $payload['deviceId'] = $device;
        }

        try {
            $response = Http::acceptJson()->withHeader('x-api-key', $key)
                ->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->post($baseUrl.'/gateway/send-sms', $payload);
        } catch (ConnectionException) {
            Log::warning('TextBee SMS connection failed.');

            return false;
        }

        if (! $response->successful()) {
            Log::warning('TextBee SMS request failed.', ['status' => $response->status()]);

            return false;
        }

        return true;
    }
}
