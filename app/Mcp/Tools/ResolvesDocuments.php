<?php

namespace App\Mcp\Tools;

use App\Models\Document;
use Laravel\Mcp\Response;

/** Shared lookup for the tools that act on a single document, by id. */
trait ResolvesDocuments
{
    protected function findDocument(mixed $id): ?Document
    {
        if (! is_numeric($id)) {
            return null;
        }

        return Document::with(['client', 'project'])->find((int) $id);
    }

    protected function documentNotFound(mixed $id): Response
    {
        return Response::error("No document found with id '{$id}'. Use list_documents to see what exists.");
    }
}
