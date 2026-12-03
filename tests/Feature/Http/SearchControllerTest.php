<?php

use App\Models\Client;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectNote;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('unauthenticated search redirects to login', function () {
    $this->get('/api/search?q=atlas')->assertRedirect('/login');
});

test('empty search returns at most eight mixed defaults', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics']);
    Project::factory()->count(5)->create(['client_id' => $client->id]);
    Invoice::factory()->count(5)->create(['client_id' => $client->id]);

    $results = $this->actingAs($this->user)->getJson('/api/search')->assertOk()->json();

    expect($results)->toHaveCount(8);
    expect(collect($results)->pluck('type')->unique()->values()->all())->toContain('project', 'client', 'invoice');
});

test('search finds projects by name, code, and client name', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics']);
    $project = Project::factory()->create([
        'client_id' => $client->id,
        'name' => 'Fleet Dashboard',
        'code' => 'ATLS-FLT',
    ]);

    $byName = collect($this->actingAs($this->user)->getJson('/api/search?q=Fleet')->json());
    $byCode = collect($this->actingAs($this->user)->getJson('/api/search?q=ATLS')->json());
    $byClient = collect($this->actingAs($this->user)->getJson('/api/search?q=Atlas')->json());

    foreach ([$byName, $byCode, $byClient] as $results) {
        $row = $results->firstWhere('type', 'project');
        expect($row['id'])->toBe($project->id);
        expect($row['url'])->toBe('/projects/ATLS-FLT');
    }
});

test('search finds clients by name contact and email', function () {
    $client = Client::factory()->create(['name' => 'Northlit Press']);
    Contact::factory()->for($client)->create([
        'name' => 'Annie Park',
        'email' => 'annie@northlit.test',
        'is_default' => true,
    ]);

    foreach (['Northlit', 'Annie', 'northlit.test'] as $term) {
        $results = collect($this->actingAs($this->user)->getJson("/api/search?q={$term}")->json());
        $row = $results->firstWhere('type', 'client');
        expect($row['id'])->toBe($client->id);
        expect($row['url'])->toBe("/clients/{$client->id}");
    }
});

test('search finds invoices by number and client name', function () {
    $client = Client::factory()->create(['name' => 'Kelp Forest Co.']);
    $invoice = Invoice::factory()->create([
        'client_id' => $client->id,
        'number' => '2026-042',
        'status' => 'sent',
    ]);

    $byNumber = collect($this->actingAs($this->user)->getJson('/api/search?q=2026-042')->json());
    $byClient = collect($this->actingAs($this->user)->getJson('/api/search?q=Kelp')->json());

    foreach ([$byNumber, $byClient] as $results) {
        $row = $results->firstWhere('type', 'invoice');
        expect($row['id'])->toBe($invoice->id);
        expect($row['url'])->toBe('/invoices/2026-042');
    }
});

test('type filter narrows search results', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics']);
    Project::factory()->create(['client_id' => $client->id, 'name' => 'Atlas Project']);
    Invoice::factory()->create(['client_id' => $client->id, 'number' => '2026-777']);

    $results = $this->actingAs($this->user)->getJson('/api/search?q=Atlas&type=project')->assertOk()->json();

    expect($results)->not->toBeEmpty();
    expect(collect($results)->pluck('type')->unique()->all())->toBe(['project']);
});

test('search finds a project note by its text and links to it', function () {
    $project = Project::factory()->create(['name' => 'Fleet Dashboard', 'code' => 'ATLS-FLT']);
    $note = ProjectNote::factory()->create([
        'project_id' => $project->id,
        'body' => "Staging login lives in the vault.\nAsk Mara for the **kumquat** token before go-live.",
    ]);

    $hit = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat')->assertOk()->json())
        ->firstWhere('type', 'note');

    expect($hit['id'])->toBe($note->id);
    expect($hit['label'])->toBe('Fleet Dashboard');
    expect($hit['url'])->toBe("/projects/ATLS-FLT#note-{$note->id}");
    expect($hit['sublabel'])->toContain('kumquat')->not->toContain("\n");
});

test('notes stay visible when other results would fill the list', function () {
    $client = Client::factory()->create(['name' => 'Kumquat AG']);
    Project::factory()->count(5)->create(['client_id' => $client->id]);
    Invoice::factory()->count(5)->create(['client_id' => $client->id]);
    ProjectNote::factory()->create(['body' => 'kumquat follow-up']);

    $results = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat')->json());

    expect($results)->toHaveCount(8);
    expect($results->where('type', 'note'))->toHaveCount(1);
});

test('notes are left out of empty and type-filtered searches', function () {
    ProjectNote::factory()->create(['body' => 'kumquat']);

    $empty = collect($this->actingAs($this->user)->getJson('/api/search')->json());
    $typed = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat&type=project')->json());

    expect($empty->where('type', 'note'))->toBeEmpty();
    expect($typed->where('type', 'note'))->toBeEmpty();
});

test('search finds a document by its title and links to it', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics']);
    $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'Relaunch']);
    $doc = \App\Models\Document::factory()->create(['client_id' => $client->id, 'project_id' => $project->id, 'title' => 'Konzept Kumquat']);

    $hit = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat')->assertOk()->json())
        ->firstWhere('type', 'document');

    expect($hit['id'])->toBe($doc->id);
    expect($hit['label'])->toBe('Konzept Kumquat');
    expect($hit['sublabel'])->toBe('Atlas Robotics · Relaunch');
    expect($hit['url'])->toBe("/documents/{$doc->id}");
});

test('search finds documents by client name', function () {
    $client = Client::factory()->create(['name' => 'Kumquat AG']);
    $doc = \App\Models\Document::factory()->create(['client_id' => $client->id, 'title' => 'Briefing']);

    $results = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat')->json());

    expect($results->where('type', 'document')->pluck('id')->all())->toBe([$doc->id]);
});

test('documents stay visible when other results would fill the list', function () {
    $client = Client::factory()->create(['name' => 'Kumquat AG']);
    Project::factory()->count(5)->create(['client_id' => $client->id]);
    Invoice::factory()->count(5)->create(['client_id' => $client->id]);
    ProjectNote::factory()->create(['body' => 'kumquat follow-up']);
    \App\Models\Document::factory()->count(3)->create(['client_id' => $client->id]);

    $results = collect($this->actingAs($this->user)->getJson('/api/search?q=kumquat')->json());

    expect($results)->toHaveCount(8);
    expect($results->where('type', 'document'))->toHaveCount(2);
    expect($results->where('type', 'note'))->toHaveCount(1);
});

test('documents are left out of empty searches but can be searched on their own', function () {
    \App\Models\Document::factory()->count(3)->create(['title' => 'Konzept']);

    $empty = collect($this->actingAs($this->user)->getJson('/api/search')->json());
    $typed = collect($this->actingAs($this->user)->getJson('/api/search?q=konzept&type=document')->json());

    expect($empty->where('type', 'document'))->toBeEmpty();
    expect($typed)->toHaveCount(3);
    expect($typed->pluck('type')->unique()->all())->toBe(['document']);
});
