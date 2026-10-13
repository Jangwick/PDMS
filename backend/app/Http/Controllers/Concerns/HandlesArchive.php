<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Shared Archive/Restore endpoints for flat resources. The controller sets
 * `$archiveModel` to the model class and `use`s this trait; routes point at
 * `archive` and `restore`. Archiving needs the same role deleting needed
 * (Admin); restoring is Admin-only too.
 */
trait HandlesArchive
{
    use AppliesArchivedFilter;

    public function archive(Request $request, int|string $id)
    {
        $this->requireManagerOrHigher($request);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $model = ($this->archiveModel)::findOrFail($id);
        $reason = $request->string('reason')->trim()->value() ?: null;
        $model->archive($request->user(), $reason);

        return response()->json([
            'message' => class_basename($model).' archived.',
            'data' => $model,
        ]);
    }

    public function restore(Request $request, int|string $id)
    {
        $this->requireManagerOrHigher($request);

        $model = ($this->archiveModel)::withArchived()->findOrFail($id);
        $model->restore();

        return response()->json([
            'message' => class_basename($model).' restored.',
            'data' => $model,
        ]);
    }
}
