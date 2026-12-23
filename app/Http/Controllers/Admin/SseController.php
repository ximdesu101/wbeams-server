<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SseNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SseController extends Controller
{
    /**
     * Single-channel stream (legacy per-resource routes).
     */
    public function stream(Request $request, string $channel): StreamedResponse
    {
        abort_unless(in_array($channel, SseNotifier::CHANNELS, true), 404);

        $token = $request->user()?->currentAccessToken();

        return $this->streamChannels([$channel], $token instanceof PersonalAccessToken ? $token->id : null);
    }

    /**
     * Multiplexed admin bus — all admin channels on one connection.
     */
    public function adminStream(Request $request): StreamedResponse
    {
        $token = $request->user()?->currentAccessToken();

        return $this->streamChannels(SseNotifier::ADMIN_CHANNELS, $token instanceof PersonalAccessToken ? $token->id : null);
    }

    /**
     * Multiplexed operator bus.
     */
    public function operatorStream(Request $request): StreamedResponse
    {
        $token = $request->user()?->currentAccessToken();

        return $this->streamChannels(SseNotifier::OPERATOR_CHANNELS, $token instanceof PersonalAccessToken ? $token->id : null);
    }

    /**
     * Multiplexed recipient bus.
     */
    public function recipientStream(Request $request): StreamedResponse
    {
        $token = $request->user()?->currentAccessToken();

        return $this->streamChannels(SseNotifier::RECIPIENT_CHANNELS, $token instanceof PersonalAccessToken ? $token->id : null);
    }

    /**
     * @param  list<string>  $channels
     */
    private function streamChannels(array $channels, ?int $tokenId = null): StreamedResponse
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return response()->stream(function () use ($channels, $tokenId) {
            set_time_limit(0);

            @ini_set('max_execution_time', '0');
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');

            while (ob_get_level() > 0) {
                @ob_end_flush();
            }

            ob_implicit_flush(true);

            $lastSeen = array_fill_keys($channels, null);
            $secondsElapsed = 0;
            $pollIntervalSeconds = 2;
            $heartbeatIntervalSeconds = 5;
            $tokenCheckIntervalSeconds = 30;
            $nextHeartbeatAt = 0;
            $nextTokenCheckAt = $tokenCheckIntervalSeconds;
            // Recycle connections regularly to reduce long-held PHP workers.
            // Keep below nginx fastcgi_read_timeout (65s) to avoid upstream timeout noise.
            $maxSeconds = min(60, max(15, (int) config('sse.max_seconds', 30)));

            echo "retry: 5000\n\n";
            if (ob_get_level() > 0) {
                @ob_flush();
            }
            flush();

            try {
                while (true) {
                    if (connection_aborted()) {
                        break;
                    }

                    $timestamps = SseNotifier::lastUpdatedMany($channels);
                    $emitted = false;

                    foreach ($channels as $channel) {
                        $updatedAt = $timestamps[$channel] ?? null;

                        if ($updatedAt !== null && $updatedAt !== $lastSeen[$channel]) {
                            $lastSeen[$channel] = $updatedAt;

                            echo "event: updated\n";
                            echo 'data: '.json_encode([
                                'channel' => $channel,
                                'updated_at' => $updatedAt,
                            ])."\n\n";
                            $emitted = true;
                        }
                    }

                    if ($emitted) {
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }

                        flush();
                    }

                    if ($secondsElapsed >= $nextHeartbeatAt) {
                        echo ": heartbeat\n\n";

                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }

                        flush();
                        $nextHeartbeatAt = $secondsElapsed + $heartbeatIntervalSeconds;
                    }

                    if ($tokenId !== null && $secondsElapsed >= $nextTokenCheckAt) {
                        $token = PersonalAccessToken::query()->find($tokenId);
                        if (! $token || ($token->expires_at !== null && $token->expires_at->isPast())) {
                            break;
                        }
                        $nextTokenCheckAt = $secondsElapsed + $tokenCheckIntervalSeconds;
                    }

                    sleep($pollIntervalSeconds);
                    $secondsElapsed += $pollIntervalSeconds;

                    if ($secondsElapsed >= $maxSeconds) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::error('SSE Stream Error', [
                    'channels' => $channels,
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
