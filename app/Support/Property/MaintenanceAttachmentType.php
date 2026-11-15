<?php

namespace App\Support\Property;

use Illuminate\Http\UploadedFile;

final class MaintenanceAttachmentType
{
    /** @var array<string, array{mime:string, detected:list<string>}> */
    private const TYPES = [
        'jpg' => ['mime' => 'image/jpeg', 'detected' => ['image/jpeg']],
        'jpeg' => ['mime' => 'image/jpeg', 'detected' => ['image/jpeg']],
        'png' => ['mime' => 'image/png', 'detected' => ['image/png']],
        'gif' => ['mime' => 'image/gif', 'detected' => ['image/gif']],
        'webp' => ['mime' => 'image/webp', 'detected' => ['image/webp']],
        'heic' => ['mime' => 'image/heic', 'detected' => ['image/heic', 'image/heif']],
        'heif' => ['mime' => 'image/heif', 'detected' => ['image/heic', 'image/heif']],
        'bmp' => ['mime' => 'image/bmp', 'detected' => ['image/bmp', 'image/x-ms-bmp']],
        'mp4' => ['mime' => 'video/mp4', 'detected' => ['video/mp4']],
        'm4v' => ['mime' => 'video/x-m4v', 'detected' => ['video/x-m4v', 'video/mp4']],
        'mov' => ['mime' => 'video/quicktime', 'detected' => ['video/quicktime']],
        'webm' => ['mime' => 'video/webm', 'detected' => ['video/webm']],
        'mkv' => ['mime' => 'video/x-matroska', 'detected' => ['video/x-matroska']],
        'avi' => ['mime' => 'video/x-msvideo', 'detected' => ['video/x-msvideo']],
        '3gp' => ['mime' => 'video/3gpp', 'detected' => ['video/3gpp']],
        'mpeg' => ['mime' => 'video/mpeg', 'detected' => ['video/mpeg']],
        'mpg' => ['mime' => 'video/mpeg', 'detected' => ['video/mpeg']],
    ];

    public static function uploadedMime(UploadedFile $file): ?string
    {
        $type = self::TYPES[strtolower($file->getClientOriginalExtension())] ?? null;
        if ($type === null) {
            return null;
        }

        $detected = strtolower(trim((string) $file->getMimeType()));
        if ($detected === '' || $detected === 'application/octet-stream') {
            // Some valid HEIC/video files are not recognized by the host's
            // fileinfo database. The extension still maps only to passive
            // image/video content types, and downloads use nosniff headers.
            return $type['mime'];
        }

        return in_array($detected, $type['detected'], true) ? $type['mime'] : null;
    }

    public static function isSafeStoredMime(?string $mime): bool
    {
        if (! is_string($mime)) {
            return false;
        }

        foreach (self::TYPES as $type) {
            if ($mime === $type['mime']) {
                return true;
            }
        }

        return false;
    }
}
