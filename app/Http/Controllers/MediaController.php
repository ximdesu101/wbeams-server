<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    /**
     * Serve a private media file via a signed URL.
     */
    public function show(Request $request): StreamedResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Invalid or expired media link.');
        }

        $path = (string) $request->query('path', '');
        $disk = (string) $request->query('disk', 'local');

        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            abort(404);
        }

        $allowedPrefixes = ['profiles/', 'reports/videos/', 'reports/voices/'];
        $isAllowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $isAllowed = true;
                break;
            }
        }
        if (! $isAllowed) {
            abort(404);
        }

        if (! in_array($disk, ['local', 'public'], true)) {
            abort(404);
        }

        $storage = Storage::disk($disk);
        if (! $storage->exists($path)) {
            // Backward compatibility: older files may still be on the public disk.
            if ($disk !== 'public' && Storage::disk('public')->exists($path)) {
                $storage = Storage::disk('public');
            } else {
                abort(404);
            }
        }

        return $storage->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
