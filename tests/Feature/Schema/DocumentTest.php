<?php

use App\Models\Client;
use App\Models\Document;
use App\Models\Project;

test('a document belongs to a client and optionally a project', function () {
    $project = Project::factory()->create();
    $doc = Document::factory()->create(['client_id' => $project->client_id, 'project_id' => $project->id]);

    expect($doc->client->is($project->client))->toBeTrue();
    expect($doc->project->is($project))->toBeTrue();
    expect($doc->dated_on)->toBeInstanceOf(\Carbon\CarbonInterface::class);

    $fresh = $doc->fresh();
    expect($fresh->cover)->toBeFalse();
    expect($fresh->show_address)->toBeTrue();
});

test('client and project list their documents, last edited first', function () {
    $project = Project::factory()->create();
    $client = $project->client;
    $old = Document::factory()->create(['client_id' => $client->id, 'project_id' => $project->id, 'updated_at' => now()->subDay()]);
    $new = Document::factory()->create(['client_id' => $client->id, 'project_id' => $project->id]);

    expect($client->documents->pluck('id')->all())->toBe([$new->id, $old->id]);
    expect($project->documents->pluck('id')->all())->toBe([$new->id, $old->id]);
});

test('deleting a project keeps its documents on the client', function () {
    $project = Project::factory()->create();
    $doc = Document::factory()->create(['client_id' => $project->client_id, 'project_id' => $project->id]);

    $project->delete();

    expect($doc->fresh()->project_id)->toBeNull();
});

test('a blank body is stored as an empty string', function () {
    $doc = Document::factory()->create(['body' => '']);

    expect($doc->fresh()->body)->toBe('');
});
