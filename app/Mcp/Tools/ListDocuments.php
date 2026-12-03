<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\Document;
use App\Models\Project;
use App\Support\DocumentProjection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class ListDocuments extends Tool
{
    protected string $name = 'list_documents';

    protected string $description = 'List documents (free-form markdown papers such as concepts, proposals or briefings), last edited first. Bodies are left out; use get_document for one document in full.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Optional client id or short code.'),
            'project' => $schema->string()->description('Optional project code.'),
            'search' => $schema->string()->description('Optional title fragment.'),
        ];
    }

    public function handle(Request $request): ResponseFactory|Response
    {
        $query = Document::with(['client', 'project'])->latest('updated_at')->orderByDesc('id');

        if (filled($ref = $request->get('client'))) {
            $client = Client::where('short_code', $ref)->when(is_numeric($ref), fn ($q) => $q->orWhere('id', (int) $ref))->first();
            if (! $client) {
                return Response::error("No client '{$ref}'. Use list_clients to find its id or short code.");
            }
            $query->where('client_id', $client->id);
        }

        if (filled($code = $request->get('project'))) {
            $project = Project::where('code', $code)->first();
            if (! $project) {
                return Response::error("No project with code '{$code}'.");
            }
            $query->where('project_id', $project->id);
        }

        if (filled($search = $request->get('search'))) {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return Response::structured([
            'documents' => $query->limit(100)->get()->map(fn (Document $d) => DocumentProjection::summary($d))->all(),
        ]);
    }
}
