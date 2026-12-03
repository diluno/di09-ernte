<?php

use App\Mcp\Servers\ErnteServer;
use App\Mcp\Tools\CreateDocument;
use App\Mcp\Tools\GetDocument;
use App\Mcp\Tools\ListDocuments;
use App\Mcp\Tools\UpdateDocument;
use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    BusinessProfile::create(['name' => 'Ernte Test', 'country' => 'CH', 'default_currency' => 'CHF', 'default_vat_rate' => 8.10]);
    $this->user = User::factory()->create();
    $this->client = Client::factory()->create(['name' => 'Atlas Robotics', 'short_code' => 'AR']);
    $this->project = Project::factory()->create(['client_id' => $this->client->id, 'name' => 'Relaunch', 'code' => 'AR-01']);
});

test('the document tools are listed', function () {
    Sanctum::actingAs($this->user, ['mcp']);

    $names = collect($this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
        ->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain('list_documents', 'get_document', 'create_document', 'update_document');
    expect($names)->not->toContain('delete_document');
});

test('list_documents filters by client short code and project code, without bodies', function () {
    $mine = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id, 'title' => 'Konzept Atlas', 'body' => 'SECRET-BODY']);
    Document::factory()->create(['title' => 'Fremdes Dokument']);

    ErnteServer::actingAs($this->user)->tool(ListDocuments::class, ['client' => 'AR'])
        ->assertOk()->assertSee('Konzept Atlas')->assertDontSee('Fremdes Dokument')->assertDontSee('SECRET-BODY');

    ErnteServer::actingAs($this->user)->tool(ListDocuments::class, ['project' => 'AR-01'])
        ->assertOk()->assertSee('Konzept Atlas')->assertDontSee('Fremdes Dokument');

    ErnteServer::actingAs($this->user)->tool(ListDocuments::class, ['client' => (string) $this->client->id])
        ->assertOk()->assertSee('Konzept Atlas');
});

test('list_documents reports an unknown client instead of listing everything', function () {
    ErnteServer::actingAs($this->user)->tool(ListDocuments::class, ['client' => 'NOPE'])->assertHasErrors();
});

test('get_document returns the body and links', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'body' => "## Ausgangslage\n\nText"]);

    ErnteServer::actingAs($this->user)->tool(GetDocument::class, ['id' => $doc->id])
        ->assertOk()
        ->assertSee('## Ausgangslage')
        ->assertSee(url("/documents/{$doc->id}/pdf"))
        ->assertSee('Atlas Robotics');
});

test('get_document errors on an unknown id', function () {
    ErnteServer::actingAs($this->user)->tool(GetDocument::class, ['id' => 99999])->assertHasErrors();
});

test('create_document saves a document with defaults', function () {
    $this->travelTo('2026-12-03 10:00');

    ErnteServer::actingAs($this->user)->tool(CreateDocument::class, [
        'client_id' => $this->client->id,
        'project_id' => $this->project->id,
        'title' => 'Konzept Relaunch',
        'body' => "## Ziele\n\n- schnell",
        'cover' => true,
        'subtitle' => 'Grundlage',
    ])->assertOk()->assertSee('Konzept Relaunch');

    $doc = Document::sole();
    expect($doc->dated_on->toDateString())->toBe('2026-12-03');
    expect($doc->cover)->toBeTrue();
    expect($doc->show_address)->toBeTrue();
    expect($doc->project_id)->toBe($this->project->id);
});

test('create_document without a body stores an empty one', function () {
    ErnteServer::actingAs($this->user)->tool(CreateDocument::class, ['client_id' => $this->client->id, 'title' => 'Leer'])->assertOk();

    expect(Document::sole()->body)->toBe('');
});

test('create_document rejects an unknown client and a foreign project without writing', function () {
    ErnteServer::actingAs($this->user)->tool(CreateDocument::class, ['client_id' => 99999, 'title' => 'x'])->assertHasErrors();
    ErnteServer::actingAs($this->user)->tool(CreateDocument::class, [
        'client_id' => $this->client->id, 'project_id' => Project::factory()->create()->id, 'title' => 'x',
    ])->assertHasErrors();

    expect(Document::count())->toBe(0);
});

test('update_document changes only the given fields', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id, 'title' => 'Alt', 'body' => 'Bleibt']);

    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id, 'title' => 'Neu'])->assertOk();

    $doc->refresh();
    expect($doc->title)->toBe('Neu');
    expect($doc->body)->toBe('Bleibt');
    expect($doc->project_id)->toBe($this->project->id);
});

test('update_document can clear the project', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id]);

    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id, 'project_id' => null])->assertOk();

    expect($doc->fresh()->project_id)->toBeNull();
});

test('update_document rejects an empty update and a project of another client', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'title' => 'Alt']);

    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id])->assertHasErrors();
    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id, 'project_id' => Project::factory()->create()->id])->assertHasErrors();
    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => 99999, 'title' => 'x'])->assertHasErrors();

    expect($doc->fresh()->title)->toBe('Alt');
});

test('update_document moving to another client checks the project against the new client', function () {
    $other = Client::factory()->create();
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id]);

    // Keeping the old project while switching clients would leave a mismatch.
    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id, 'client_id' => $other->id])->assertHasErrors();

    ErnteServer::actingAs($this->user)->tool(UpdateDocument::class, ['id' => $doc->id, 'client_id' => $other->id, 'project_id' => null])->assertOk();
    expect($doc->fresh()->client_id)->toBe($other->id);
});
