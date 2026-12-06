<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class DirectorySearch
{
    public const FIELDS = ['all', 'mobile', 'username', 'slug'];

    public static function ascii(string $value): bool
    {
        return preg_match('/\A[\x00-\x7F]*\z/D', $value) === 1;
    }

    /** Columns are server-owned allowlists. Never convert indexed identifier columns to Unicode. */
    public static function text(Builder $query, string $search, array $names = ['name_ar', 'name_en'], array $identifiers = ['mobile', 'username']): Builder
    {
        $columns = [...$names, ...(self::ascii($search) ? $identifiers : [])];
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $query->where(function (Builder $q) use ($columns, $like): void {
            if ($columns === []) {
                $q->whereRaw('1 = 0');

                return;
            }
            foreach ($columns as $i => $column) {
                $i === 0 ? $q->where($column, 'like', $like) : $q->orWhere($column, 'like', $like);
            }
        });
    }

    /** Explicit identifier searches avoid contains-name scans; existing broad search stays available. */
    public static function identifiers(Builder $query, string $search, string $field, string $accountRelation): bool
    {
        if ($field === 'all') {
            return false;
        }
        if (in_array($field, ['username', 'slug'], true) && ! self::ascii($search)) {
            $query->whereRaw('1 = 0');

            return true;
        }
        if ($field === 'mobile') {
            $mobile = PhoneNumber::normalize($search);
            $query->whereHas($accountRelation, fn ($q) => $mobile === null ? $q->whereRaw('1 = 0') : $q->where('mobile', $mobile));
        } elseif ($field === 'username') {
            $prefix = addcslashes(strtolower(trim($search)), '%_\\').'%';
            $query->whereHas($accountRelation, fn ($q) => $q->where('username', 'like', $prefix));
        } else {
            $query->where('slug', 'like', addcslashes(strtolower(trim($search)), '%_\\').'%');
        }

        return true;
    }
}
