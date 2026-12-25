<?php

namespace App\Support;

final class PrivateUploadLimit
{
    /** Configured per-file maximum in bytes, before host PHP limits. */
    public static function configured(): int
    {
        return (int) config('uploads.max_file_mb', 10) * 1048576;
    }

    /** Combined library + report allowance per workspace, in bytes. */
    public static function quota(): int
    {
        return (int) config('uploads.workspace_quota_mb', 500) * 1048576;
    }

    public static function bytes(): int
    {
        $bytes = static function (string $value): int {
            $value = trim($value);

            return (int) ((float) $value * match (strtoupper(substr($value, -1))) {
                'G' => 1073741824,'M' => 1048576,'K' => 1024,default => 1
            });
        };
        $configured = self::configured();
        $post = $bytes(ini_get('post_max_size'));

        return max(0, min($configured, $bytes(ini_get('upload_max_filesize')), $post > 0 ? max(0, $post - 65536) : $configured));
    }
}
