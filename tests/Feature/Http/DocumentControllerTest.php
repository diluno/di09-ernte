<?php

use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Services\Documents\DocumentPdfRenderer;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    BusinessProfile::create(['name' => 'Diluno GmbH', 'country' => 'CH', 'default_currency' => 'CHF', 'default_vat_rate' => 8.10]);
    $this->actingAs(User::factory()->create());
    $this->client = Client::factory()->create(['name' => 'Atlas Robotics']);
    $this->project = Project::factory()->create(['client_id' => $this->client->id, 'name' => 'Relaunch', 'code' => 'ATL-01']);
});

function documentPayload(array $overrides = []): array
{
    return array_merge([
        'client_id' => test()->client->id,
        'project_id' => test()->project->id,
        'title' => 'Konzept Relaunch',
        'subtitle' => null,
        'body' => "## Ausgangslage\n\nText",
        'dated_on' => '2026-12-03',
        'cover' => false,
        'show_address' => true,
    ], $overrides);
}

test('index lists documents, newest edited first', function () {
    $old = Document::factory()->create(['client_id' => $this->client->id, 'title' => 'Alt', 'updated_at' => now()->subDay()]);
    $new = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id, 'title' => 'Neu']);

    $this->get('/documents')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Documents/Index')
        ->has('documents', 2)
        ->where('documents.0.id', $new->id)
        ->where('documents.0.client.name', 'Atlas Robotics')
        ->where('documents.0.project.code', 'ATL-01')
        ->where('documents.1.id', $old->id)
        ->where('documents.1.project', null)
        ->has('clients'));
});

test('index filters by client', function () {
    $other = Client::factory()->create();
    Document::factory()->create(['client_id' => $this->client->id]);
    $mine = Document::factory()->create(['client_id' => $other->id]);

    $this->get("/documents?client={$other->id}")->assertInertia(fn (Assert $page) => $page
        ->has('documents', 1)
        ->where('documents.0.id', $mine->id)
        ->where('filters.client', $other->id));
});

test('create preselects the client and project of a project code', function () {
    $this->get('/documents/new?project=ATL-01')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Documents/Edit')
        ->where('document.id', null)
        ->where('document.client_id', $this->client->id)
        ->where('document.project_id', $this->project->id)
        ->where('document.dated_on', now()->toDateString())
        ->where('document.show_address', true)
        ->has('clients')
        ->has('projects'));
});

test('create preselects a client', function () {
    $this->get("/documents/new?client={$this->client->id}")->assertInertia(fn (Assert $page) => $page
        ->where('document.client_id', $this->client->id)
        ->where('document.project_id', null));
});

test('store creates a document and redirects to its editor', function () {
    $res = $this->post('/documents', documentPayload(['body' => '']));

    $doc = Document::sole();
    $res->assertRedirect("/documents/{$doc->id}/edit");
    expect($doc->title)->toBe('Konzept Relaunch');
    expect($doc->body)->toBe('');
    expect($doc->project_id)->toBe($this->project->id);
});

test('store rejects a project of another client', function () {
    $foreign = Project::factory()->create();

    $this->post('/documents', documentPayload(['project_id' => $foreign->id]))->assertSessionHasErrors('project_id');
    expect(Document::count())->toBe(0);
});

test('store requires client, title and date', function () {
    $this->post('/documents', documentPayload(['client_id' => null, 'title' => '', 'dated_on' => null]))
        ->assertSessionHasErrors(['client_id', 'title', 'dated_on']);
});

test('edit renders the editor with the document', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'dated_on' => '2026-12-01']);

    $this->get("/documents/{$doc->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Documents/Edit')
        ->where('document.id', $doc->id)
        ->where('document.dated_on', '2026-12-01')
        ->where('pdf_url', "/documents/{$doc->id}/pdf"));
});

test('update saves and redirects back to the editor', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id]);

    $this->patch("/documents/{$doc->id}", documentPayload(['title' => 'Neu', 'cover' => true, 'subtitle' => 'Untertitel']))
        ->assertRedirect("/documents/{$doc->id}/edit");

    $doc->refresh();
    expect($doc->title)->toBe('Neu');
    expect($doc->cover)->toBeTrue();
    expect($doc->subtitle)->toBe('Untertitel');
});

test('show renders the preview and pdf urls', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'project_id' => $this->project->id]);

    $this->get("/documents/{$doc->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Documents/Show')
        ->where('document.id', $doc->id)
        ->where('document.client.name', 'Atlas Robotics')
        ->where('document.project.code', 'ATL-01')
        ->where('preview_url', "/documents/{$doc->id}/preview")
        ->where('pdf_url', "/documents/{$doc->id}/pdf"));
});

test('preview returns the rendered html', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'title' => 'Vorschau-Titel']);

    $this->get("/documents/{$doc->id}/preview")
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8')
        ->assertSee('Vorschau-Titel');
});

test('posting form state previews it without saving', function () {
    $this->postJson('/documents/preview', documentPayload(['title' => 'Ungespeichert']))
        ->assertOk()
        ->assertSee('Ungespeichert')
        ->assertSee('Atlas Robotics');

    expect(Document::count())->toBe(0);
});

test('preview of invalid form state answers 422', function () {
    $this->postJson('/documents/preview', documentPayload(['title' => '']))->assertStatus(422);
});

test('pdf streams a fresh pdf named after the document', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id, 'title' => 'Konzept Relaunch']);

    $this->mock(DocumentPdfRenderer::class, function ($mock) use ($doc) {
        $mock->shouldReceive('pdfBytes')->once()
            ->with(Mockery::on(fn ($d) => $d->is($doc)))
            ->andReturn('%PDF-doc');
    });

    $res = $this->get("/documents/{$doc->id}/pdf")
        ->assertOk()
        ->assertStreamed()
        ->assertHeader('content-type', 'application/pdf')
        ->assertStreamedContent('%PDF-doc');

    expect($res->headers->get('content-disposition'))->toContain('Diluno-GmbH-Konzept-Relaunch.pdf');
});

test('destroy deletes and returns to the index', function () {
    $doc = Document::factory()->create(['client_id' => $this->client->id]);

    $this->delete("/documents/{$doc->id}")->assertRedirect('/documents');
    expect(Document::count())->toBe(0);
});

test('guests are redirected to login', function () {
    auth()->logout();

    $this->get('/documents')->assertRedirect('/login');
});
