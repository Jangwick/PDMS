<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Archive replaces delete (panel items 5 and 7): a global scope hides
 * archived rows from every query — lists, show bindings, counts,
 * reports and the AI features — until they are restored.
 */
trait Archivable
{
    public static function bootArchivable(): void
    {
        static::addGlobalScope('not_archived', function (Builder $builder) {
            $builder->whereNull($builder->getModel()->getTable().'.archived_at');
        });
    }

    public function initializeArchivable(): void
    {
        $this->mergeCasts(['archived_at' => 'datetime']);
    }

    public function archive(User $by, ?string $reason = null): bool
    {
        return $this->forceFill([
            'archived_at' => now(),
            'archived_by' => $by->id,
            'archive_reason' => $reason,
        ])->save();
    }

    public function restore(): bool
    {
        return $this->forceFill([
            'archived_at' => null,
            'archived_by' => null,
            'archive_reason' => null,
        ])->save();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeWithArchived(Builder $query): Builder
    {
        return $query->withoutGlobalScope('not_archived');
    }

    public function scopeOnlyArchived(Builder $query): Builder
    {
        return $query->withoutGlobalScope('not_archived')
            ->whereNotNull($this->getTable().'.archived_at');
    }
}
