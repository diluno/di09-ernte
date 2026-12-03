<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Support\DocumentInputRules;
use App\Support\DocumentProjection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class UpdateDocument extends Tool
{
    use ResolvesDocuments;

    protected string $name = 'update_document';

    protected string $description = 'Edit a document. Only the fields you pass change; `body` replaces the whole text, so send it complete. Pass project_id null to detach the project.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The document id.'),
            'client_id' => $schema->integer()->description('Move the document to another client.'),
            'project_id' => $schema->integer()->description('Project of the (new) client, or null for none.'),
            'title' => $schema->string()->max(200),
            'body' => $schema->string()->description('Replaces the whole markdown text.'),
            'dated_on' => $schema->string()->description('YYYY-MM-DD.'),
            'cover' => $schema->boolean(),
            'subtitle' => $schema->string()->max(200),
            'show_address' => $schema->boolean(),
        ];
    }

    public function handle(Request $request): ResponseFactory|Response
    {
        $document = $this->findDocument($request->get('id'));
        if (! $document) {
            return $this->documentNotFound($request->get('id'));
        }

        $clientId = $request->get('client_id') ?? $document->client_id;
        $data = $request->validate(DocumentInputRules::update($clientId));

        if ($data === []) {
            return Response::error('Nothing to update: pass at least one field besides id.');
        }

        // A kept project must still belong to the (possibly new) client.
        $projectId = array_key_exists('project_id', $data) ? $data['project_id'] : $document->project_id;
        if ($projectId && ! Project::whereKey($projectId)->where('client_id', $clientId)->exists()) {
            return Response::error("Project {$projectId} does not belong to client {$clientId}. Pass a project of that client, or project_id null.");
        }

        if (array_key_exists('body', $data)) {
            $data['body'] ??= '';
        }

        $document->update($data);

        return Response::structured(DocumentProjection::detail($document->fresh(['client', 'project'])));
    }
}
