<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class LessonTime
{
    /** Reject both nonexistent and repeated wall times at DST transitions. */
    public static function utc(string $date, string $time, string $timezone): CarbonImmutable
    {
        $local = $date.' '.substr($time, 0, 5);
        $wall = CarbonImmutable::createFromFormat('!Y-m-d H:i', $local, 'UTC')->timestamp;
        $zone = new DateTimeZone($timezone);
        $transitions = $zone->getTransitions($wall - 86400, $wall + 86400);
        $offsets = $transitions ? array_unique(array_column($transitions, 'offset')) : [$zone->getOffset(CarbonImmutable::createFromTimestampUTC($wall))];
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = CarbonImmutable::createFromTimestampUTC($wall - $offset);
            if ($candidate->setTimezone($timezone)->format('Y-m-d H:i') === $local) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw ValidationException::withMessages(['time' => __('academic.dst')]);
        }

        return $matches[0];
    }
}
