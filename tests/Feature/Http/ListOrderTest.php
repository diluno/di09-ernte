<?php

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-06-15 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    // Each name says what the latest activity is.
    $make = function (string $name, string $added) {
        $client = Client::factory()->create(['name' => $name, 'created_at' => $added]);

        return Project::factory()->create(['client_id' => $client->id, 'name' => $name, 'status' => 'active', 'created_at' => $added]);
    };

    $time = $make('Time', '2026-01-01');
    TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $time->id,
        'started_at' => '2026-06-10 09:00:00', 'ended_at' => '2026-06-10 10:00:00',
    ]);
    $invoice = $make('Invoice', '2026-01-01');
    Invoice::factory()->create(['client_id' => $invoice->client_id, 'project_id' => $invoice->id, 'issued_on' => '2026-06-12']);
    $estimate = $make('Estimate', '2026-01-01');
    Estimate::factory()->create(['client_id' => $estimate->client_id, 'project_id' => $estimate->id, 'issued_on' => '2026-05-01']);
    $ahead = $make('Ahead', '2026-01-01');
    Invoice::factory()->create(['client_id' => $ahead->client_id, 'project_id' => $ahead->id, 'issued_on' => '2026-07-01']);
    $make('New', '2026-06-11');
    $make('Old B', '2026-01-01');
    $make('Old A', '2026-01-01');
});

afterEach(fn () => Carbon::setTestNow());

dataset('lists', ['/projects' => ['/projects', 'projects'], '/clients' => ['/clients', 'clients']]);

test('the list is ordered by the latest time entry, invoice or estimate', function (string $url, string $prop) {
    $rows = collect($this->get($url)->assertOk()->inertiaProps($prop));

    expect($rows->pluck('last_activity_on', 'name')->all())->toBe([
        'Ahead' => '2026-06-15', // dated ahead: counts as today
        'Invoice' => '2026-06-12',
        'New' => null,           // nothing yet: takes the place of the day it was added
        'Time' => '2026-06-10',
        'Estimate' => '2026-05-01',
        'Old A' => null,
        'Old B' => null,
    ]);
    expect($rows->firstWhere('name', 'New')['added_on'])->toBe('2026-06-11');
})->with('lists');
