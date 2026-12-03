<?php

namespace App\Support;

use App\Models\Document;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Short document rows for the "Documents" block on the client and project pages. */
final class DocumentRows
{
    public const LIMIT = 8;

    public static function latest(HasMany $documents): array
    {
        return $documents
            ->with('project:id,name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'project' => $d->project?->name,
                'dated_on' => $d->dated_on->toDateString(),
                'updated_at' => $d->updated_at->toIso8601String(),
                'url' => "/documents/{$d->id}",
            ])
            ->all();
    }
}
