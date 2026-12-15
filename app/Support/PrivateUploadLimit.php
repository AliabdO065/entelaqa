<?php

namespace App\Support;

final class PrivateUploadLimit
{
    public static function bytes(): int
    {
        $bytes = static function (string $value): int {
            $value = trim($value);

            return (int) ((float) $value * match (strtoupper(substr($value, -1))) {
                'G' => 1073741824,'M' => 1048576,'K' => 1024,default => 1
            });
        };
        $post = $bytes(ini_get('post_max_size'));

        return max(0, min(5242880, $bytes(ini_get('upload_max_filesize')), $post > 0 ? max(0, $post - 65536) : 5242880));
    }
}
