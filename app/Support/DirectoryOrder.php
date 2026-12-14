<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DirectoryOrder
{
    /** Column names and expressions are exclusively server-owned. */
    public static function apply(Builder $query, Request $request, array $columns, string $fallback = 'id'): Builder
    {
        $input = $request->validate(['sort' => ['nullable', Rule::in(array_keys($columns))], 'direction' => ['nullable', Rule::in(['asc', 'desc'])]]);
        $sort = $input['sort'] ?? null;
        $direction = $input['direction'] ?? 'desc';
        if (! $sort) {
            return $query->orderByDesc($query->getModel()->qualifyColumn($fallback));
        }

        return $query->orderBy($columns[$sort], $direction)->orderByDesc($query->getModel()->qualifyColumn($fallback));
    }
}
