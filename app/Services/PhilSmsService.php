<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PhilSmsService
{
    /**
     * @return array<string, mixed>
     */
    public function send(string $recipient, string $message): array
    {
        $apiKey = config('services.textbee.api_key');
        $endpoint = config('services.textbee.endpoint');

        if (blank($apiKey)) {
            throw new RuntimeException('Textbee is not configured. Set TEXTBEE_API_KEY.');
        }

        // Normalize to E.164 format with leading + sign for Textbee.
        $digits = preg_replace('/\D+/', '', (string) $recipient);

        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = '63'.substr($digits, 1);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '63'.$digits;
        }

        if (! str_starts_with($digits, '63') || strlen($digits) !== 12) {
            throw new RuntimeException("Invalid recipient format: {$recipient}");
        }

        $normalized = '+'.$digits;

        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey])
                ->acceptJson()
                ->asJson()
                ->post($endpoint, [
                    'recipients' => [$normalized],
                    'message' => $message,
                ])
                ->throw();

            $payload = $response->json();

            Log::debug('Textbee raw response', [
                'status_code' => $response->status(),
                'payload' => $payload,
            ]);

            if (! is_array($payload) || ! ($payload['data']['success'] ?? false)) {
                $errorMessage = is_array($payload)
                    ? (string) ($payload['message'] ?? 'Unknown Textbee error.')
                    : 'Unknown Textbee error.';

                throw new RuntimeException($errorMessage);
            }

            Log::info('Textbee message sent', [
                'recipient' => $normalized,
                'response' => $payload,
            ]);

            return $payload;
        } catch (RequestException $exception) {
            Log::error('Textbee HTTP error', [
                'recipient' => $normalized ?? $recipient,
                'status' => $exception->response?->status(),
                'body' => $exception->response?->json() ?? $exception->response?->body(),
            ]);

            throw new RuntimeException('Failed to send SMS via Textbee.', previous: $exception);
        }
    }
}
