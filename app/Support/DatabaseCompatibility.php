<?php

namespace App\Support;

final class DatabaseCompatibility
{
    public static function isMariaDb(string $version): bool
    {
        return str_contains(strtolower($version), 'mariadb');
    }

    public static function supported(string $version, bool $allowMariaDbTrial = false): bool
    {
        if (self::isMariaDb($version)) {
            preg_match('/(?:5\.5\.5-)?(\d+\.\d+\.\d+)-MariaDB/i', $version, $matches);

            return $allowMariaDbTrial && isset($matches[1]) && version_compare($matches[1], '11.4.0', '>=');
        }

        return preg_match('/^8\.\d+\.\d+/', $version) === 1 && version_compare($version, '8.0.16', '>=');
    }

    public static function checkDdl(string $sql, bool $mariaDb): string
    {
        return $mariaDb ? preg_replace('/\bDROP CHECK\b/', 'DROP CONSTRAINT', $sql) : $sql;
    }

    public static function checkExpression(string $expression, bool $mariaDb): string
    {
        if (! $mariaDb) {
            return $expression;
        }

        return preg_replace_callback(
            "/REGEXP_LIKE\\((CONVERT\\([a-z_]+ USING utf8mb4\\)|[a-z_]+), ('[^']*'), 'c'\\)/i",
            fn (array $match): string => '('.$match[1].' REGEXP BINARY '.$match[2].')',
            $expression,
        );
    }

    public static function usernameCheck(bool $mariaDb): string
    {
        return $mariaDb ? "username REGEXP BINARY '^[a-z][a-z0-9._-]{2,31}$'"
            : "REGEXP_LIKE(username, '^[a-z][a-z0-9._-]{2,31}$', 'c')";
    }
}
