<?php

use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Receipt;
use App\Models\TimeEntry;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('overview is empty when nothing is waiting', function () {
    $this->get('/overview')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Overview')
        ->has('invoices', 0)->has('estimates', 0)->has('unbilled', 0)->has('receipts', 0)
        ->where('stats.unbilled_amount', 0)
        ->where('drafts', ['invoices' => 0, 'estimates' => 0])
        ->etc());
});

test('overview lists open invoices with overdue ones first', function () {
    Invoice::factory()->create(['status' => 'sent', 'number' => 'LATER', 'due_on' => today()->addDays(10)]);
    Invoice::factory()->create(['status' => 'sent', 'number' => 'LATE', 'due_on' => today()->subDays(3)]);
    Invoice::factory()->create(['status' => 'sent', 'number' => 'TODAY', 'due_on' => today()]);
    Invoice::factory()->create(['status' => 'paid', 'number' => 'PAID', 'due_on' => today()->subDays(9)]);
    Invoice::factory()->create(['status' => 'draft', 'number' => 'DRAFT', 'due_on' => today()]);

    $this->get('/overview')->assertInertia(fn (Assert $page) => $page
        ->has('invoices', 3)
        ->where('invoices.0.number', 'LATE')->where('invoices.0.days_left', -3)
        ->where('invoices.1.number', 'TODAY')->where('invoices.1.days_left', 0)
        ->where('invoices.2.number', 'LATER')->where('invoices.2.days_left', 10)
        ->where('stats.outstanding_count', 3)->where('stats.overdue_count', 1)
        ->where('drafts.invoices', 1)
        ->etc());
});

test('overview lists undecided estimates with expired ones first, at most six', function () {
    Estimate::factory()->create(['status' => 'accepted', 'valid_until' => today()->subDays(9)]);
    Estimate::factory()->count(6)->create(['status' => 'sent', 'valid_until' => today()->addDays(20)]);
    Estimate::factory()->create(['status' => 'sent', 'number' => 'OF-OLD', 'valid_until' => today()->subDay()]);

    $this->get('/overview')->assertInertia(fn (Assert $page) => $page
        ->has('estimates', 6)->where('estimates_count', 7)
        ->where('estimates.0.number', 'OF-OLD')->where('estimates.0.days_left', -1)
        ->etc());
});

test('overview sums unbilled time per project, longest waiting first', function () {
    $new = Project::factory()->create(['rate_rappen' => 10000]);
    $old = Project::factory()->create(['rate_rappen' => 15000]);
    $entry = fn (Project $p, $start, int $minutes, array $more = []) => TimeEntry::create($more + [
        'user_id' => $this->user->id, 'project_id' => $p->id, 'description' => '', 'billable' => true,
        'started_at' => $start, 'ended_at' => $start->copy()->addMinutes($minutes),
    ]);
    $entry($new, today()->subDays(2)->setHour(9), 60);
    $entry($old, today()->subDays(40)->setHour(9), 60);
    $entry($old, today()->subDays(5)->setHour(9), 30);
    // Not open: non-billable, already invoiced, still running.
    $entry($old, today()->subDays(50)->setHour(9), 60, ['billable' => false]);
    $entry($old, today()->subDays(60)->setHour(9), 60, ['invoice_id' => Invoice::factory()->create(['status' => 'paid'])->id]);
    $entry($new, now()->subHour(), 0, ['ended_at' => null]);

    $this->get('/overview')->assertInertia(fn (Assert $page) => $page
        ->has('unbilled', 2)
        ->where('unbilled.0.code', $old->code)
        ->where('unbilled.0.hours', 1.5)
        ->where('unbilled.0.amount', 225)
        ->where('unbilled.0.from', today()->subDays(40)->toDateString())
        ->where('unbilled.0.to', today()->subDays(5)->toDateString())
        ->where('unbilled.1.code', $new->code)
        ->where('stats.unbilled_amount', 325)
        ->etc());
});

test('overview says why a receipt needs a look', function () {
    Receipt::create([
        'original_name' => 'scan.pdf', 'content_hash' => str_repeat('a', 64), 'original_mime' => 'application/pdf',
        'size_bytes' => 1, 'extraction_status' => 'failed',
    ]);

    $this->get('/overview')->assertInertia(fn (Assert $page) => $page
        ->has('receipts', 1)->where('receipts_count', 1)
        ->where('receipts.0.label', 'scan.pdf')
        ->where('receipts.0.reason', 'could not be read')
        ->etc());
});
