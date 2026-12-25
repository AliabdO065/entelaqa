<?php

namespace App\Support;

use App\Models\StudentProfile;
use App\Models\StudyCard;
use App\Models\StudyDay;
use App\Models\StudyItem;
use App\Models\StudyNote;
use App\Models\StudySession;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

/** Personal student study tools enabled per workspace by a platform administrator. */
final class StudyTools
{
    public const TOOLS = ['planner', 'focus', 'cards', 'notes', 'grades'];

    /** Per-student caps keep personal data bounded. */
    public const LIMITS = ['planner' => 300, 'cards' => 2000, 'notes' => 300, 'grades' => 500];

    /** Leitner review intervals in days for boxes 1..5. */
    public const INTERVALS = [1 => 1, 2 => 2, 3 => 4, 4 => 8, 5 => 16];

    /** @return list<string> */
    public static function enabled(?Tenant $tenant): array
    {
        $tools = $tenant?->study_tools;

        return is_array($tools) ? array_values(array_intersect(self::TOOLS, $tools)) : [];
    }

    /** @return list<string>|null */
    public static function normalize(mixed $tools): ?array
    {
        $list = is_array($tools) ? array_values(array_intersect(self::TOOLS, $tools)) : [];

        return $list ?: null;
    }

    public static function today(Tenant $tenant): CarbonImmutable
    {
        return CarbonImmutable::now($tenant->timezone ?: 'Africa/Cairo')->startOfDay();
    }

    public static function markDay(Tenant $tenant, StudentProfile $student): void
    {
        StudyDay::query()->insertOrIgnore(['tenant_id' => $tenant->id, 'student_profile_id' => $student->id,
            'day' => self::today($tenant)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Streak and achievement summary computed from the student's own records only. */
    public static function progress(Tenant $tenant, StudentProfile $student): array
    {
        $today = self::today($tenant);
        $days = StudyDay::forTenant($tenant)->where('student_profile_id', $student->id)->orderByDesc('day')->limit(400)->pluck('day')
            ->map(fn ($day) => CarbonImmutable::parse($day)->toDateString())->all();
        $set = array_flip($days);
        $current = 0;
        $cursor = isset($set[$today->toDateString()]) ? $today : $today->subDay();
        while (isset($set[$cursor->toDateString()])) {
            $current++;
            $cursor = $cursor->subDay();
        }
        $longest = 0;
        $run = 0;
        $previous = null;
        foreach (array_reverse($days) as $day) {
            $date = CarbonImmutable::parse($day);
            $run = $previous && $previous->addDay()->isSameDay($date) ? $run + 1 : 1;
            $longest = max($longest, $run);
            $previous = $date;
        }
        $minutes = (int) StudySession::forTenant($tenant)->where('student_profile_id', $student->id)->sum('minutes');
        $reviews = (int) StudyCard::forTenant($tenant)->where('student_profile_id', $student->id)->sum('reviews');
        $done = StudyItem::forTenant($tenant)->where('student_profile_id', $student->id)->whereNotNull('done_at')->count();
        $notes = StudyNote::forTenant($tenant)->where('student_profile_id', $student->id)->count();
        $badges = [
            'first_day' => count($days) >= 1,
            'streak_3' => $longest >= 3,
            'streak_7' => $longest >= 7,
            'streak_30' => $longest >= 30,
            'focus_1h' => $minutes >= 60,
            'focus_10h' => $minutes >= 600,
            'focus_50h' => $minutes >= 3000,
            'cards_50' => $reviews >= 50,
            'cards_500' => $reviews >= 500,
            'goals_10' => $done >= 10,
            'notes_10' => $notes >= 10,
        ];

        return ['streak' => $current, 'longest' => $longest, 'studied_today' => isset($set[$today->toDateString()]),
            'total_minutes' => $minutes, 'reviews' => $reviews, 'done' => $done,
            'badges' => collect($badges)->map(fn ($earned, $key) => ['key' => $key, 'earned' => $earned])->values()->all()];
    }
}
