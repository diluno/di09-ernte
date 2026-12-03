<?php

namespace App\Mcp\Tools;

use App\Models\Document;
use App\Support\DocumentInputRules;
use App\Support\DocumentProjection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class CreateDocument extends Tool
{
    protected string $name = 'create_document';

    protected string $description = 'Create a document for a client: a markdown text rendered as a PDF in the studio design. Nothing is sent; the operator downloads the PDF. Markdown: # / ## chapters, ### sections, lists, **bold**, > quotes, pipe tables; a line with only \newpage starts a new page.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'client_id' => $schema->integer()->required()->description('Client the document is for (list_clients).'),
            'project_id' => $schema->integer()->description('Optional project of that client.'),
            'title' => $schema->string()->required()->max(200)->description('Document title, shown as the heading (or on the cover).'),
            'body' => $schema->string()->description('The text, in markdown. Do not repeat the title as a heading.'),
            'dated_on' => $schema->string()->description('Date printed on the document, YYYY-MM-DD. Defaults to today.'),
            'cover' => $schema->boolean()->description('Start with a cover page (title, subtitle, client, date). Default false: a letterhead with the address block.'),
            'subtitle' => $schema->string()->max(200)->description('Subtitle, shown on the cover only.'),
            'show_address' => $schema->boolean()->description('Show the client address in the letterhead (no cover). Default true.'),
        ];
    }

    public function handle(Request $request): ResponseFactory|Response
    {
        $request->merge(['dated_on' => $request->get('dated_on') ?? now()->toDateString()]);
        $data = $request->validate(DocumentInputRules::create($request->get('client_id')));
        $data['body'] ??= '';

        $document = Document::create($data)->load(['client', 'project']);

        return Response::structured(DocumentProjection::detail($document));
    }
}
