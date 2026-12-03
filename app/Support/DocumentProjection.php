<?php

namespace App\Support;

use App\Models\Document;

/** Document shapes for the MCP tools. */
final class DocumentProjection
{
    public static function summary(Document $d): array
    {
        return [
            'id' => $d->id,
            'title' => $d->title,
            'client' => ['id' => $d->client->id, 'name' => $d->client->name, 'short_code' => $d->client->short_code],
            'project' => $d->project ? ['id' => $d->project->id, 'name' => $d->project->name, 'code' => $d->project->code] : null,
            'dated_on' => $d->dated_on->toDateString(),
            'cover' => $d->cover,
            'updated_at' => $d->updated_at->toIso8601String(),
            'url' => url("/documents/{$d->id}"),
        ];
    }

    public static function detail(Document $d): array
    {
        return self::summary($d) + [
            'subtitle' => $d->subtitle,
            'show_address' => $d->show_address,
            'language' => $d->client->locale ?? DocumentLocale::DEFAULT,
            'body' => $d->body,
            'edit_url' => url("/documents/{$d->id}/edit"),
            'pdf_url' => url("/documents/{$d->id}/pdf"),
        ];
    }
}
