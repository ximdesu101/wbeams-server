<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class ProfilePhoto
{
    public const DISK = 'local';

    public static function store(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::DISK);
    }

    public static function delete(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        // Clean up from both disks for backward compatibility.
        Storage::disk(self::DISK)->delete($path);
        Storage::disk('public')->delete($path);
    }

    public static function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $disk = Storage::disk(self::DISK)->exists($path) ? self::DISK : 'public';

        return URL::temporarySignedRoute('media.show', now()->addMinutes(60), [
            'path' => $path,
            'disk' => $disk,
        ]);
    }
}
