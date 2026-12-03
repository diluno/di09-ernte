<?php

namespace App\Mcp\Tools;

use App\Support\DocumentProjection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class GetDocument extends Tool
{
    use ResolvesDocuments;

    protected string $name = 'get_document';

    protected string $description = 'Fetch one document in full: its markdown body, layout options and links to the editor and the PDF.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The document id, from list_documents.'),
        ];
    }

    public function handle(Request $request): ResponseFactory|Response
    {
        $document = $this->findDocument($request->get('id'));

        return $document
            ? Response::structured(DocumentProjection::detail($document))
            : $this->documentNotFound($request->get('id'));
    }
}
