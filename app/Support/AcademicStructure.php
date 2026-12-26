<?php

namespace App\Support;

use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Subject;
use App\Models\Tenant;

/**
 * Per-workspace academic structure (owner request, 2026-12-25).
 *
 * A workspace picks a preset (school, levels academy, courses, private tutoring), can switch the optional
 * layers on or off and rename every layer. Groups stay the internal unit for lessons, attendance and reports,
 * so a disabled layer is filled with one hidden default record instead of changing the schema of history.
 */
final class AcademicStructure
{
    /** Layers a workspace may switch off. Groups always exist (they may be renamed). */
    public const OPTIONAL = ['school_years', 'terms', 'grade_levels', 'subjects'];

    public const LAYERS = [...self::OPTIONAL, 'groups'];

    /** Built-in school names, used when a layer has no custom name. */
    private const NAMES = [
        'school_years' => ['one' => ['ar' => 'العام الدراسي', 'en' => 'Academic year'], 'many' => ['ar' => 'الأعوام الدراسية', 'en' => 'Academic years']],
        'terms' => ['one' => ['ar' => 'الفصل الدراسي', 'en' => 'Term'], 'many' => ['ar' => 'الفصول الدراسية', 'en' => 'Terms']],
        'grade_levels' => ['one' => ['ar' => 'الصف الدراسي', 'en' => 'Grade level'], 'many' => ['ar' => 'الصفوف الدراسية', 'en' => 'Grade levels']],
        'subjects' => ['one' => ['ar' => 'المادة', 'en' => 'Subject'], 'many' => ['ar' => 'المواد', 'en' => 'Subjects']],
        'groups' => ['one' => ['ar' => 'المجموعة', 'en' => 'Group'], 'many' => ['ar' => 'المجموعات', 'en' => 'Groups']],
    ];

    /**
     * Quick-fill templates for the builder. Since 2026-12-26 a workspace starts empty ('custom': no optional
     * layer), and the owner switches on only the layers they need.
     */
    public const PRESETS = [
        'custom' => [
            'school_years' => ['on' => false], 'terms' => ['on' => false], 'grade_levels' => ['on' => false], 'subjects' => ['on' => false],
        ],
        'school' => [
            'school_years' => ['on' => true], 'terms' => ['on' => true], 'grade_levels' => ['on' => true], 'subjects' => ['on' => true],
        ],
        'levels' => [
            'school_years' => ['on' => false], 'terms' => ['on' => false],
            'grade_levels' => ['one' => ['ar' => 'المستوى', 'en' => 'Level'], 'many' => ['ar' => 'المستويات', 'en' => 'Levels']],
            'subjects' => ['one' => ['ar' => 'البرنامج', 'en' => 'Program'], 'many' => ['ar' => 'البرامج', 'en' => 'Programs']],
            'groups' => ['one' => ['ar' => 'الحلقة', 'en' => 'Class'], 'many' => ['ar' => 'الحلقات', 'en' => 'Classes']],
        ],
        'courses' => [
            'school_years' => ['on' => false], 'terms' => ['on' => false], 'grade_levels' => ['on' => false],
            'subjects' => ['one' => ['ar' => 'الكورس', 'en' => 'Course'], 'many' => ['ar' => 'الكورسات', 'en' => 'Courses']],
            'groups' => ['one' => ['ar' => 'الدفعة', 'en' => 'Cohort'], 'many' => ['ar' => 'الدفعات', 'en' => 'Cohorts']],
        ],
        'private' => [
            'school_years' => ['on' => false], 'terms' => ['on' => false],
            'grade_levels' => ['one' => ['ar' => 'المستوى', 'en' => 'Level'], 'many' => ['ar' => 'المستويات', 'en' => 'Levels']],
            'groups' => ['one' => ['ar' => 'الحصة الخاصة', 'en' => 'Private class'], 'many' => ['ar' => 'الحصص الخاصة', 'en' => 'Private classes']],
        ],
    ];

    /** Hidden default records that stand in for a disabled layer. */
    public const DEFAULT_CODE = '_default';

    public const DEFAULT_YEAR = ['2000-01-01', '2099-12-31'];

    /** Normalized structure: preset plus, for every layer, on/off and singular/plural names in both languages. */
    public static function for(Tenant $tenant): array
    {
        return self::normalize($tenant->academic_structure);
    }

    public static function normalize(?array $stored): array
    {
        $preset = array_key_exists($stored['preset'] ?? '', self::PRESETS) ? $stored['preset'] : 'custom';
        $layers = [];
        foreach (self::LAYERS as $layer) {
            $custom = $stored['layers'][$layer] ?? [];
            // Empty by default: an optional layer is used only when explicitly switched on.
            $on = $layer === 'groups' || (bool) ($custom['on'] ?? false);
            // Terms belong to academic years; without years they cannot exist.
            if ($layer === 'terms' && ! ($layers['school_years']['on'] ?? true)) {
                $on = false;
            }
            $names = [];
            foreach (['one', 'many'] as $form) {
                foreach (['ar', 'en'] as $locale) {
                    $value = trim((string) ($custom[$form][$locale] ?? ''));
                    $names[$form][$locale] = $value !== '' ? mb_substr($value, 0, 40) : self::NAMES[$layer][$form][$locale];
                }
            }
            $layers[$layer] = ['on' => $on, ...$names];
        }

        return ['preset' => $preset, 'layers' => $layers];
    }

    /** The stored value for a preset, optionally adjusted by the owner. */
    public static function fromInput(string $preset, array $layers): array
    {
        $base = self::PRESETS[$preset];
        $stored = ['preset' => $preset, 'layers' => []];
        foreach (self::LAYERS as $layer) {
            $input = $layers[$layer] ?? [];
            $row = ['on' => $layer === 'groups' ? true : (bool) ($input['on'] ?? ($base[$layer]['on'] ?? false))];
            foreach (['one', 'many'] as $form) {
                foreach (['ar', 'en'] as $locale) {
                    $value = trim((string) ($input[$form][$locale] ?? ($base[$layer][$form][$locale] ?? '')));
                    if ($value !== '' && $value !== self::NAMES[$layer][$form][$locale]) {
                        $row[$form][$locale] = mb_substr($value, 0, 40);
                    }
                }
            }
            $stored['layers'][$layer] = $row;
        }

        return self::normalize($stored) === self::normalize(null) ? [] : $stored;
    }

    /** A template, normalized for the builder's quick-fill buttons. */
    public static function preset(string $name): array
    {
        return self::normalize(['preset' => $name, 'layers' => self::PRESETS[$name]]);
    }

    public static function enabled(Tenant $tenant, string $layer): bool
    {
        return self::for($tenant)['layers'][$layer]['on'];
    }

    /**
     * Translation overrides for the shared UI: only keys whose layer was renamed.
     * Arabic names are expected with their article (المستوى), so composite phrases read naturally.
     */
    public static function overrides(Tenant $tenant): array
    {
        $layers = self::for($tenant)['layers'];
        $map = [];
        $set = function (string $key, string $ar, string $en) use (&$map): void {
            $map[$key] = ['ar' => $ar, 'en' => $en];
        };
        foreach ($layers as $layer => $names) {
            if ($names['one'] === self::NAMES[$layer]['one'] && $names['many'] === self::NAMES[$layer]['many']) {
                continue;
            }
            [$one, $many] = [$names['one'], $names['many']];
            $lower = fn (string $value) => lcfirst($value);
            match ($layer) {
                'school_years' => [$set('acYear', $one['ar'], $one['en']), $set('acYears', $many['ar'], $many['en'])],
                'terms' => [$set('acTerm', $one['ar'], $one['en']), $set('acTerms', $many['ar'], $many['en'])],
                'grade_levels' => [$set('acLevel', $one['ar'], $one['en']), $set('stGrade', $one['ar'], $one['en']), $set('acLevels', $many['ar'], $many['en']),
                    $set('allGrades', 'كل '.$many['ar'], 'All '.$lower($many['en']))],
                'subjects' => [$set('acSubject', $one['ar'], $one['en']), $set('acSubjects', $many['ar'], $many['en'])],
                'groups' => [
                    $set('acGroup', $one['ar'], $one['en']), $set('group', $one['ar'], $one['en']), $set('axGroup', $one['ar'], $one['en']),
                    $set('groups', $many['ar'], $many['en']), $set('stGroups', $many['ar'], $many['en']),
                    $set('allGroups', 'كل '.$many['ar'], 'All '.$lower($many['en'])),
                    $set('acCreateGroup', 'إضافة '.$one['ar'], 'Create '.$lower($one['en'])),
                    $set('acBack', 'العودة إلى '.$many['ar'], 'Back to '.$lower($many['en'])),
                    $set('acRoster', 'طلاب '.$one['ar'], $one['en'].' students'),
                    $set('acRemove', 'إزالة من '.$one['ar'], 'Remove from '.$lower($one['en'])),
                    $set('axNoGroup', 'بدون', 'None'),
                    $set('axGroups', 'إسناد إلى '.$many['ar'], 'Assign '.$lower($many['en'])),
                    $set('atPrintCards', 'طباعة كروت '.$one['ar'], 'Print '.$lower($one['en']).' cards'),
                    $set('stBulkGroups', 'استبدال '.$many['ar'], 'Replace '.$lower($many['en'])),
                ],
            };
        }

        return $map;
    }

    /** Hidden default record for a disabled layer; call inside the tenant-locked transaction. */
    public static function defaultId(Tenant $tenant, string $layer): int
    {
        if ($layer === 'school_years') {
            $row = SchoolYear::withTrashed()->forTenant($tenant)->whereDate('starts_on', self::DEFAULT_YEAR[0])->first()
                ?? (new SchoolYear)->forceFill(['tenant_id' => $tenant->id, 'name_ar' => 'مستمر', 'name_en' => 'Ongoing', 'starts_on' => self::DEFAULT_YEAR[0], 'ends_on' => self::DEFAULT_YEAR[1]]);
        } else {
            $class = $layer === 'grade_levels' ? GradeLevel::class : Subject::class;
            $row = $class::withTrashed()->forTenant($tenant)->where('code', self::DEFAULT_CODE)->first()
                ?? (new $class)->forceFill(['tenant_id' => $tenant->id, 'name_ar' => 'عام', 'name_en' => 'General', 'code' => self::DEFAULT_CODE, 'position' => 0]);
        }
        if ($row->exists && $row->trashed()) {
            $row->restore();
        }
        if (! $row->exists) {
            $row->save();
        }

        return $row->id;
    }
}
