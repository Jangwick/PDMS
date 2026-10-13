<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * ?archived=0|1|all on every list. Default 0: archived rows stay hidden.
 */
trait AppliesArchivedFilter
{
    protected function applyArchivedFilter(Builder $query, Request $request): Builder
    {
        return match ($request->query('archived', '0')) {
            '1' => $query->onlyArchived(),
            'all' => $query->withArchived(),
            default => $query,
        };
    }
}
