<?php

use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\Document;
use App\Models\Project;
use App\Services\Documents\DocumentPdfRenderer;

beforeEach(function () {
    BusinessProfile::create([
        'name' => 'Ernte Test', 'country' => 'CH',
        'default_currency' => 'CHF', 'default_vat_rate' => 8.10,
        'address_line_1' => 'Bahnhofstrasse 1', 'postal_code' => '8001', 'city' => 'Zürich',
    ]);
});

function renderDoc(Document $doc): string
{
    return app(DocumentPdfRenderer::class)->html($doc);
}

test('renders title, client address, date, project and markdown body', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics', 'address_line_1' => 'Hafenweg 3', 'locale' => 'de']);
    $project = Project::factory()->create(['client_id' => $client->id, 'name' => 'Relaunch Web']);
    $doc = Document::factory()->create([
        'client_id' => $client->id, 'project_id' => $project->id, 'title' => 'Konzept Relaunch', 'dated_on' => '2026-12-03',
        'body' => "## Ausgangslage\n\n| Phase | Wochen |\n|---|--:|\n| Design | 4 |",
    ]);

    expect(renderDoc($doc))
        ->toContain('Konzept Relaunch')->toContain('Atlas Robotics')->toContain('Hafenweg 3')
        ->toContain('03.12.2026')->toContain('Dokument')->toContain('Relaunch Web')
        ->toContain('<h2>Ausgangslage</h2>')->toContain('<table>')
        ->toContain('lang="de"');
});

test('the body container does not start a page at each chapter', function () {
    $doc = Document::factory()->create(['body' => "## Eins\n\nText"]);

    expect(renderDoc($doc))->toContain('<div class="notes" data-split>')->not->toContain('data-split data-chapters');
});

test('the address block can be hidden', function () {
    $client = Client::factory()->create(['address_line_1' => 'Hafenweg 3']);
    $doc = Document::factory()->create(['client_id' => $client->id, 'show_address' => false]);

    expect(renderDoc($doc))->not->toContain('Hafenweg 3');
});

test('cover page renders title, subtitle and client, and drops the window', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics']);
    $doc = Document::factory()->create(['client_id' => $client->id, 'cover' => true, 'title' => 'Konzept', 'subtitle' => 'Relaunch 2027']);

    expect(renderDoc($doc))
        ->toContain('data-cover')->toContain('Relaunch 2027')->toContain('Atlas Robotics')
        ->not->toContain('class="window"');
});

test('subtitle is only shown on the cover', function () {
    $doc = Document::factory()->create(['cover' => false, 'subtitle' => 'Relaunch 2027']);

    expect(renderDoc($doc))->not->toContain('Relaunch 2027');
});

test('page breaks reach the template', function () {
    $doc = Document::factory()->create(['body' => "Eins\n\n\\newpage\n\nZwei"]);

    expect(renderDoc($doc))->toContain('data-pagebreak');
});

test('labels follow the client locale', function () {
    $client = Client::factory()->create(['locale' => 'en']);
    $doc = Document::factory()->create(['client_id' => $client->id]);

    expect(renderDoc($doc))->toContain('Document')->toContain('lang="en"')->not->toContain('Dokument');
});

test('the title is escaped', function () {
    $doc = Document::factory()->create(['title' => '<b>Fett</b>']);

    expect(renderDoc($doc))->toContain('&lt;b&gt;Fett&lt;/b&gt;');
});

test('html can render an unsaved document', function () {
    $client = Client::factory()->create();
    $doc = new Document(['client_id' => $client->id, 'title' => 'Entwurf ohne Speichern', 'dated_on' => '2026-12-03', 'body' => 'Hallo']);

    expect(renderDoc($doc))->toContain('Entwurf ohne Speichern')->toContain('Hallo');
    expect(Document::count())->toBe(0);
});
