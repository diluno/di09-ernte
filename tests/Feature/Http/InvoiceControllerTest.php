<?php

use App\Mail\InvoiceMail;
use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Invoicing\InvoiceBuilder;
use App\Services\Invoicing\InvoicePdfRenderer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    BusinessProfile::create(['name' => 'Ernte Test', 'country' => 'CH', 'default_currency' => 'CHF', 'default_vat_rate' => 8.10, 'iban' => 'CH9300762011623852957']);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->client = Client::factory()->create(['name' => 'Atlas Robotics', 'short_code' => 'AR']);
    $this->project = Project::factory()->create(['client_id' => $this->client->id, 'billable' => true, 'rate_rappen' => 14500]);
});

test('GET /invoices renders Invoices/Index with rows + stats + counts', function () {
    // Use non-round rappen/hours so JSON serialisation preserves float type
    $inv = Invoice::factory()->create(['client_id' => $this->client->id, 'number' => '2026-001',
        'status' => 'sent', 'due_on' => now()->addDays(10)->toDateString(), 'total_rappen' => 100_50]);
    InvoiceLine::factory()->create(['invoice_id' => $inv->id, 'hours' => 5.5]);

    $this->get('/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Index')
            ->where('invoices.total', 1)
            ->where('invoices.per_page', 50)
            ->has('invoices.data', 1, fn (Assert $r) => $r
                ->where('number', '2026-001')
                ->where('client.name', 'Atlas Robotics')
                ->where('total', 100.5)
                ->where('hours', 5.5)
                ->where('status', 'sent')
                ->where('overdue', false)
                ->etc())
            ->has('stats', fn (Assert $s) => $s
                ->where('outstanding', 100.5)
                ->has('overdue')->has('paid_ytd')->has('avg_days_to_pay')->etc())
            ->has('counts', fn (Assert $c) => $c
                ->where('all', 1)->has('draft')->has('sent')->has('overdue')->has('paid')->etc())
            ->where('filters.filter', 'all'));
});

test('GET /invoices passes an invoiceChart prop for the current year', function () {
    Invoice::factory()->create(['client_id' => $this->client->id, 'status' => 'paid',
        'issued_on' => now()->startOfYear()->toDateString(), 'total_rappen' => 12_000_00]);

    $this->get('/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Index')
            ->where('invoiceChart.year', (int) now()->year)
            ->where('invoiceChart.max_year', (int) now()->year)
            ->has('invoiceChart.months', 12)
            ->etc()
        );
});

test('GET /invoices?chart_year=2025 returns chart data for that year', function () {
    $this->get('/invoices?chart_year=2025')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Index')
            ->where('invoiceChart.year', 2025)
            ->etc()
        );
});

test('GET /invoices rows carry the year they sort under (issue date, else creation date)', function () {
    Invoice::factory()->create(['client_id' => $this->client->id, 'number' => '2025-009',
        'status' => 'paid', 'issued_on' => '2025-12-30']);
    $this->travelTo('2026-02-03 10:00:00');
    Invoice::factory()->create(['client_id' => $this->client->id, 'number' => '2026-001', 'status' => 'draft']);

    $this->get('/invoices')
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.data.0.number', '2026-001')
            ->where('invoices.data.0.year', 2026)
            ->where('invoices.data.1.number', '2025-009')
            ->where('invoices.data.1.year', 2025));
});

test('GET /invoices?filter=overdue narrows to past-due sent invoices', function () {
    Invoice::factory()->create(['client_id' => $this->client->id, 'status' => 'sent', 'due_on' => now()->subDay()->toDateString()]);
    Invoice::factory()->create(['client_id' => $this->client->id, 'status' => 'sent', 'due_on' => now()->addDay()->toDateString()]);

    $this->get('/invoices?filter=overdue')
        ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1));
});

test('GET /invoices paginates at 50 rows per page', function () {
    Invoice::factory()->count(51)->create(['client_id' => $this->client->id]);

    $this->get('/invoices')
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.total', 51)
            ->where('invoices.per_page', 50)
            ->where('invoices.current_page', 1)
            ->has('invoices.data', 50));

    $this->get('/invoices?page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.current_page', 2)
            ->has('invoices.data', 1));
});

test('unauthenticated /invoices redirects to login', function () {
    auth()->logout();
    $this->get('/invoices')->assertRedirect('/login');
});

test('GET /invoices/new defaults to previous month and lists billable unbilled entries', function () {
    $prevMonth = now()->subMonthNoOverflow();
    // 2.5h (non-round) so JSON serialisation preserves the float type (see Index test)
    $inRange = TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'In range',
        'started_at' => $prevMonth->copy()->startOfMonth()->addDays(5)->setTime(9, 0),
        'ended_at' => $prevMonth->copy()->startOfMonth()->addDays(5)->setTime(11, 30),
        'billable' => true,
    ]);
    // out of range (this month) — excluded by default period
    TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'This month',
        'started_at' => now()->startOfMonth()->addDay(), 'ended_at' => now()->startOfMonth()->addDay()->addHour(),
        'billable' => true,
    ]);
    // non-billable — excluded
    TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'Internal',
        'started_at' => $prevMonth->copy()->startOfMonth()->addDays(6), 'ended_at' => $prevMonth->copy()->startOfMonth()->addDays(6)->addHour(),
        'billable' => false,
    ]);

    $this->get("/invoices/new?client={$this->client->id}&project={$this->project->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Create')
            ->where('client.id', $this->client->id)
            ->where('project.id', $this->project->id)
            ->has('period.start')->has('period.end')
            ->has('entries', 1, fn (Assert $e) => $e->where('description', 'In range')->etc())
            ->has('suggested_lines', 1, fn (Assert $l) => $l->where('description', 'In range')->where('hours', 2.5)->etc()));
});

test('GET /invoices/new preserves fractional project rates in entry and line props', function () {
    $this->project->update(['rate_rappen' => 14550]);
    $previousMonth = now()->subMonthNoOverflow()->startOfMonth();
    TimeEntry::factory()->create([
        'user_id' => $this->user->id,
        'project_id' => $this->project->id,
        'description' => 'Fractional rate',
        'started_at' => $previousMonth->copy()->addDay()->setTime(9, 0),
        'ended_at' => $previousMonth->copy()->addDay()->setTime(10, 0),
        'billable' => true,
    ]);

    $this->get("/invoices/new?client={$this->client->id}&project={$this->project->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.rate', 145.5)
            ->where('suggested_lines.0.rate', 145.5)
            ->etc());
});

test('POST /invoices creates a draft from submitted lines and redirects to its detail', function () {
    $entry = TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'Work',
        'started_at' => now()->subDays(20), 'ended_at' => now()->subDays(20)->addHours(2), 'billable' => true,
    ]);

    $res = $this->post('/invoices', [
        'client_id' => $this->client->id,
        'project_id' => $this->project->id,
        'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
        'period_end' => now()->subMonth()->endOfMonth()->toDateString(),
        'entry_ids' => [$entry->id],
        'lines' => [
            ['description' => 'Work', 'hours' => 2.0, 'rate_rappen' => 14500],
        ],
    ]);

    $invoice = Invoice::latest('id')->first();
    $res->assertRedirect("/invoices/{$invoice->number}");
    expect($invoice->lines)->toHaveCount(1);
    expect($invoice->total_rappen)->toBe(31350); // 29000 + 8.10% = 31349, rounded to nearest 5
    expect($entry->fresh()->invoice_id)->toBe($invoice->id);
});

test('POST /invoices requires at least one line', function () {
    $this->post('/invoices', [
        'client_id' => $this->client->id,
        'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
        'period_end' => now()->subMonth()->endOfMonth()->toDateString(),
        'entry_ids' => [],
        'lines' => [],
    ])->assertSessionHasErrors('lines');
});

test('GET /invoices/new excludes running (in-progress) timers', function () {
    $prevMonth = now()->subMonthNoOverflow();
    // finished entry in range — should appear
    TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'Finished',
        'started_at' => $prevMonth->copy()->startOfMonth()->addDays(5)->setTime(9, 0),
        'ended_at' => $prevMonth->copy()->startOfMonth()->addDays(5)->setTime(11, 30),
        'billable' => true,
    ]);
    // running entry started in range (ended_at null) — must be excluded
    TimeEntry::factory()->create([
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'Running',
        'started_at' => $prevMonth->copy()->startOfMonth()->addDays(6)->setTime(9, 0),
        'ended_at' => null,
        'billable' => true,
    ]);

    $this->get("/invoices/new?client={$this->client->id}&project={$this->project->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Create')
            ->has('entries', 1, fn (Assert $e) => $e->where('description', 'Finished')->etc()));
});

test('GET /invoices/new reports unbilled entries outside the chosen period', function () {
    $entry = fn (string $start, array $attrs = []) => TimeEntry::factory()->create($attrs + [
        'user_id' => $this->user->id, 'project_id' => $this->project->id, 'description' => 'Work',
        'started_at' => $start, 'ended_at' => \Illuminate\Support\Carbon::parse($start)->addHour(), 'billable' => true,
    ]);
    $entry('2026-03-03 23:30:00'); // late evening wall-clock: still the 3rd
    $entry('2026-05-20 09:00:00');
    $entry('2026-04-10 09:00:00'); // inside the period
    $entry('2026-02-01 09:00:00', ['billable' => false]);
    $entry('2026-02-02 09:00:00', ['ended_at' => null]); // running
    $entry('2026-02-03 09:00:00', ['invoice_id' => makeDraftWithoutEntries()->id]);
    $otherProject = Project::factory()->create(['client_id' => $this->client->id, 'billable' => true, 'rate_rappen' => 10000]);
    $entry('2026-01-15 09:00:00', ['project_id' => $otherProject->id]);

    $this->get("/invoices/new?client={$this->client->id}&project={$this->project->id}&from=2026-04-01&to=2026-04-30")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Create')
            ->has('entries', 1)
            ->where('unbilled_outside_period', ['count' => 2, 'first_on' => '2026-03-03', 'last_on' => '2026-05-20']));

    // Without a project filter, the client's other projects count too.
    $this->get("/invoices/new?client={$this->client->id}&from=2026-04-01&to=2026-04-30")
        ->assertInertia(fn (Assert $page) => $page
            ->where('unbilled_outside_period', ['count' => 3, 'first_on' => '2026-01-15', 'last_on' => '2026-05-20']));

    // Nothing outside the period.
    $this->get("/invoices/new?client={$this->client->id}&from=2026-01-01&to=2026-12-31")
        ->assertInertia(fn (Assert $page) => $page
            ->where('unbilled_outside_period', ['count' => 0, 'first_on' => null, 'last_on' => null]));
});

function makeDraftWithoutEntries(): Invoice
{
    return app(InvoiceBuilder::class)->createDraft(
        client: test()->client, project: test()->project,
        periodStart: '2026-02-01', periodEnd: '2026-02-28',
        lines: [['description' => 'Fixed', 'hours' => 1.0, 'rate_rappen' => 14500]], entryIds: [],
    );
}

test('POST /invoices rejects a project belonging to a different client', function () {
    $otherClient = Client::factory()->create(['name' => 'Other Co', 'short_code' => 'OC']);
    $otherProject = Project::factory()->create(['client_id' => $otherClient->id, 'billable' => true, 'rate_rappen' => 10000]);

    $this->post('/invoices', [
        'client_id' => $this->client->id,
        'project_id' => $otherProject->id,
        'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
        'period_end' => now()->subMonth()->endOfMonth()->toDateString(),
        'entry_ids' => [],
        'lines' => [
            ['description' => 'Work', 'hours' => 1.0, 'rate_rappen' => 14500],
        ],
    ])->assertSessionHasErrors('project_id');
});

function makeDraft(): Invoice
{
    $start = now()->subDays(20);
    $entry = TimeEntry::factory()->create([
        'user_id' => test()->user->id, 'project_id' => test()->project->id, 'description' => 'Work',
        'started_at' => $start, 'ended_at' => (clone $start)->addHours(2), 'billable' => true,
    ]);

    return app(InvoiceBuilder::class)->buildDraftFromEntries(
        test()->client, test()->project, TimeEntry::all(),
        now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()
    );
}

test('GET /invoices/{number} renders Invoices/Show with invoice + lines + events', function () {
    $inv = makeDraft();

    $this->get("/invoices/{$inv->number}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Show')
            ->where('invoice.number', $inv->number)
            ->where('invoice.status', 'draft')
            ->where('invoice.title', $inv->title)
            ->has('invoice.lines', 1)
            ->has('events', 1, fn (Assert $e) => $e->where('kind', 'created')->etc())
            ->has('linked_entries')
            ->where('preview_url', "/invoices/{$inv->number}/preview"));
});

test('GET /invoices/{number} marks only drafts and never-sent void invoices as deletable', function () {
    $inv = makeDraft();
    $assertDeletable = fn (bool $expected) => $this->get("/invoices/{$inv->number}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoice.deletable', $expected));

    $assertDeletable(true);

    $inv->update(['status' => 'void']);
    $assertDeletable(true);

    $inv->update(['status' => 'void', 'sent_at' => now()]);
    $assertDeletable(false);

    $inv->update(['status' => 'sent', 'issued_on' => now(), 'due_on' => now()->addDays(30)]);
    $assertDeletable(false);

    $inv->update(['status' => 'paid', 'paid_at' => now()]);
    $assertDeletable(false);
});

test('GET /invoices/{number}/edit renders the draft invoice editor', function () {
    $this->withoutVite();

    $inv = makeDraft();
    $inv->lines()->first()->update(['rate_rappen' => 14550]);

    $this->get("/invoices/{$inv->number}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Edit')
            ->where('invoice.id', $inv->id)
            ->where('invoice.number', $inv->number)
            ->where('invoice.client.name', 'Atlas Robotics')
            ->where('invoice.period_start', $inv->period_start->toDateString())
            ->where('invoice.period_end', $inv->period_end->toDateString())
            ->has('invoice.lines', 1, fn (Assert $line) => $line
                ->where('description', 'Work')
                ->where('rate', 145.5)
                ->where('rate_rappen', 14550)
                ->etc()));
});

test('GET /invoices/{number}/edit redirects once the invoice is not a draft', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent']);

    $this->get("/invoices/{$inv->number}/edit")
        ->assertRedirect("/invoices/{$inv->number}")
        ->assertSessionHas('error', 'Only draft invoices can be edited.');
});

test('GET /invoices/{number}/preview returns raw HTML (not Inertia)', function () {
    $inv = makeDraft();
    $res = $this->get("/invoices/{$inv->number}/preview");
    $res->assertOk();
    expect($res->headers->get('content-type'))->toContain('text/html');
    $res->assertSee($inv->number, false);
});

test('GET /invoices/{number}/preview renders markdown notes (lists, rules, emphasis, line breaks)', function () {
    $inv = Invoice::factory()->create([
        'client_id' => $this->client->id,
        'notes' => "Liebe Aline\nBesten Dank.\n\n---\n\nLeistungen:\n\n- Setup\n- Betrieb\n\nStundensatz: **CHF 160.–**",
    ]);

    $res = $this->get("/invoices/{$inv->number}/preview");

    $res->assertOk();
    $res->assertSee('<hr', false);
    $res->assertSee('<li>Setup</li>', false);
    $res->assertSee('<strong>CHF 160.–</strong>', false);
    $res->assertSee('Liebe Aline<br>', false);
});

test('GET /invoices/{number}/pdf streams draft PDFs without caching on the invoice', function () {
    $inv = makeDraft();

    $this->mock(InvoicePdfRenderer::class, function ($mock) use ($inv) {
        $mock->shouldReceive('pdfBytes')
            ->once()
            ->with(Mockery::on(fn ($invoice) => $invoice->is($inv)))
            ->andReturn('%PDF-draft');
    });

    $this->get("/invoices/{$inv->number}/pdf")
        ->assertOk()
        ->assertStreamed()
        ->assertHeader('content-type', 'application/pdf')
        ->assertStreamedContent('%PDF-draft');

    expect($inv->fresh()->pdf_path)->toBeNull();
});

test('PATCH /invoices/{id} edits a draft notes + lines and recomputes totals', function () {
    $inv = makeDraft();
    $this->patch("/invoices/{$inv->id}", [
        'title' => 'Projekt Aurora',
        'notes' => 'Thanks for your business.',
        'period_start' => '2026-04-01',
        'period_end' => '2026-04-30',
        'lines' => [['description' => 'Edited', 'hours' => 1.0, 'rate_rappen' => 10000]],
    ])->assertRedirect("/invoices/{$inv->number}");

    $inv->refresh();
    expect($inv->title)->toBe('Projekt Aurora');
    expect($inv->notes)->toBe('Thanks for your business.');
    expect($inv->period_start->toDateString())->toBe('2026-04-01');
    expect($inv->period_end->toDateString())->toBe('2026-04-30');
    expect($inv->lines)->toHaveCount(1);
    expect($inv->subtotal_rappen)->toBe(10000);
    expect($inv->total_rappen)->toBe(10810);
});

test('PATCH is rejected once the invoice is not a draft', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent']);
    $this->patch("/invoices/{$inv->id}", ['notes' => 'x'])->assertStatus(403);
});

test('POST /invoices/{id}/mark-sent issues a draft without emailing', function () {
    $inv = makeDraft();
    Mail::fake();

    $this->post("/invoices/{$inv->id}/mark-sent")->assertRedirect();

    expect($inv->fresh()->status)->toBe('sent');
    Mail::assertNothingSent();
});

test('POST /invoices/{id}/pause-reminders and resume-reminders toggle the pause flag and log events', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent']);

    $this->post("/invoices/{$inv->id}/pause-reminders")->assertRedirect();
    expect($inv->fresh()->reminders_paused_at)->not->toBeNull();
    expect($inv->events()->where('kind', 'reminders_paused')->count())->toBe(1);

    $this->post("/invoices/{$inv->id}/resume-reminders")->assertRedirect();
    expect($inv->fresh()->reminders_paused_at)->toBeNull();
    expect($inv->events()->where('kind', 'reminders_resumed')->count())->toBe(1);
});

test('POST /invoices/{id}/pause-reminders is rejected for non-sent invoices', function () {
    $inv = makeDraft();

    $this->post("/invoices/{$inv->id}/pause-reminders")->assertRedirect();

    expect($inv->fresh()->reminders_paused_at)->toBeNull();
});

test('POST /invoices/{id}/mark-sent is rejected once not a draft', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent']);

    $this->post("/invoices/{$inv->id}/mark-sent");

    expect($inv->fresh()->status)->toBe('sent'); // unchanged, no error 500
});

test('DELETE /invoices/{id} deletes it, cascades lines/events, and releases linked entries', function () {
    $inv = makeDraft();
    $entryId = TimeEntry::first()->id;
    expect(TimeEntry::find($entryId)->invoice_id)->toBe($inv->id);

    $this->delete("/invoices/{$inv->id}")->assertRedirect('/invoices');

    expect(Invoice::find($inv->id))->toBeNull();
    expect(InvoiceLine::where('invoice_id', $inv->id)->count())->toBe(0);
    expect(TimeEntry::find($entryId)->invoice_id)->toBeNull(); // back to unbilled
});

test('DELETE /invoices/{id} refuses issued invoices and keeps their billed time linked', function (array $state) {
    $inv = makeDraft();
    $entryId = TimeEntry::first()->id;
    $inv->update($state);

    $this->from("/invoices/{$inv->number}")
        ->delete("/invoices/{$inv->id}")
        ->assertRedirect("/invoices/{$inv->number}")
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'Void it instead'));

    expect(Invoice::find($inv->id))->not->toBeNull();
    expect(TimeEntry::find($entryId)->invoice_id)->toBe($inv->id);
})->with([
    'sent' => [['status' => 'sent', 'sent_at' => '2026-05-01 10:00:00']],
    'paid' => [['status' => 'paid', 'sent_at' => '2026-05-01 10:00:00', 'paid_at' => '2026-05-10 10:00:00']],
    'void after sending' => [['status' => 'void', 'sent_at' => '2026-05-01 10:00:00']],
]);

test('DELETE /invoices/{id} deletes a draft that was voided without ever being sent', function () {
    $inv = makeDraft();
    app(\App\Services\Invoicing\InvoiceLifecycle::class)->void($inv);

    $this->delete("/invoices/{$inv->id}")->assertRedirect('/invoices');

    expect(Invoice::find($inv->id))->toBeNull();
});

test('GET /invoices/{number}/preview explains a missing IBAN instead of rendering a slip', function () {
    BusinessProfile::current()->update(['iban' => null, 'qr_iban' => null]);
    $inv = makeDraft();

    $this->get("/invoices/{$inv->number}/preview")
        ->assertStatus(422)
        ->assertSee('No IBAN is configured');
});

test('GET /invoices/{number}/pdf serves the PDF frozen at send time for an issued invoice', function () {
    Storage::fake('local');
    $inv = makeDraft();
    Storage::disk('local')->put("invoices/{$inv->number}.pdf", 'FROZEN-PDF');
    $inv->update(['status' => 'sent', 'sent_at' => now(), 'pdf_path' => "invoices/{$inv->number}.pdf"]);

    // Would fail if the controller rendered: there is no Chromium behind this mock.
    $this->mock(InvoicePdfRenderer::class)->shouldNotReceive('pdfBytes');

    $res = $this->get("/invoices/{$inv->number}/pdf")->assertOk();

    expect($res->streamedContent())->toBe('FROZEN-PDF');
    expect($res->headers->get('content-disposition'))->toContain($inv->pdfFilename());
});

test('GET /invoices/{number}/pdf renders live for a draft even if a stale file exists', function () {
    Storage::fake('local');
    $inv = makeDraft();
    Storage::disk('local')->put("invoices/{$inv->number}.pdf", 'STALE');
    $inv->update(['pdf_path' => "invoices/{$inv->number}.pdf"]);

    $this->mock(InvoicePdfRenderer::class)->shouldReceive('pdfBytes')->once()->andReturn('LIVE-PDF');

    expect($this->get("/invoices/{$inv->number}/pdf")->assertOk()->streamedContent())->toBe('LIVE-PDF');
});

test('GET /invoices/{number}/pdf renders live when an issued invoice has no stored file', function () {
    Storage::fake('local');
    $inv = makeDraft();
    $inv->update(['status' => 'sent', 'sent_at' => now(), 'pdf_path' => 'invoices/missing.pdf']);

    $this->mock(InvoicePdfRenderer::class)->shouldReceive('pdfBytes')->once()->andReturn('LIVE-PDF');

    expect($this->get("/invoices/{$inv->number}/pdf")->assertOk()->streamedContent())->toBe('LIVE-PDF');
});

test('POST /invoices rejects entry ids that may not be billed on this invoice', function (Closure $makeEntry) {
    $entry = $makeEntry();
    $invoices = Invoice::count();

    $this->from('/invoices/new')->post('/invoices', [
        'client_id' => $this->client->id,
        'lines' => [['description' => 'Work', 'hours' => 1, 'rate_rappen' => 14500]],
        'entry_ids' => [$entry->id],
    ])->assertSessionHasErrors('entry_ids.0');

    expect(Invoice::count())->toBe($invoices);
    expect($entry->fresh()->invoice_id)->toBe($entry->invoice_id);
})->with([
    'another client\'s entry' => [fn () => TimeEntry::factory()->create(['user_id' => test()->user->id])],
    'a running entry' => [fn () => TimeEntry::factory()->running()->create(['user_id' => test()->user->id, 'project_id' => test()->project->id])],
    'a non-billable entry' => [fn () => TimeEntry::factory()->create(['user_id' => test()->user->id, 'project_id' => test()->project->id, 'billable' => false])],
    'an already invoiced entry' => [fn () => TimeEntry::factory()->create([
        'user_id' => test()->user->id, 'project_id' => test()->project->id,
        'invoice_id' => Invoice::factory()->create(['client_id' => test()->client->id])->id,
    ])],
]);

test('POST /invoices/{id}/remind refuses a second reminder within a minute', function () {
    Mail::fake();
    Contact::factory()->for($this->client)->create(['is_default' => true]);
    $inv = makeDraft();
    $inv->update(['status' => 'sent', 'sent_at' => now()->subDays(40), 'due_on' => now()->subDays(10)->toDateString()]);

    $this->post("/invoices/{$inv->id}/remind")->assertSessionHas('success');
    $this->post("/invoices/{$inv->id}/remind")->assertSessionHas('error');

    expect($inv->events()->where('kind', 'reminded')->count())->toBe(1);
    Mail::assertSent(\App\Mail\InvoiceReminderMail::class, 1);
});

test('POST /invoices/{id}/paid marks a sent invoice paid', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent', 'issued_on' => now()->subDay(), 'due_on' => now()->addDays(29)]);
    $this->post("/invoices/{$inv->id}/paid")->assertRedirect();
    expect($inv->fresh()->status)->toBe('paid');
});

test('POST /invoices/{id}/paid takes the payment date, but not a future one', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'sent', 'issued_on' => now()->subDays(9), 'due_on' => now()->addDays(21)]);

    $this->post("/invoices/{$inv->id}/paid", ['paid_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('paid_on');
    expect($inv->fresh()->status)->toBe('sent');

    $day = now()->subDays(3)->toDateString();
    $this->post("/invoices/{$inv->id}/paid", ['paid_on' => $day])->assertSessionHasNoErrors();
    expect($inv->fresh()->status)->toBe('paid');
    expect($inv->fresh()->paid_at->toDateString())->toBe($day);
});

test('POST /invoices/{id}/reopen puts a paid invoice back to sent', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'paid', 'issued_on' => now()->subDay(), 'due_on' => now()->addDays(29), 'paid_at' => now()]);

    $this->post("/invoices/{$inv->id}/reopen")->assertRedirect()->assertSessionHas('success');
    expect($inv->events()->where('kind', 'reopened')->first()->payload)->toBe(['manual' => true]);

    expect($inv->fresh()->status)->toBe('sent');
    expect($inv->fresh()->paid_at)->toBeNull();
});

test('an invoice with a linked bank payment is not reopened by hand', function () {
    $inv = makeDraft();
    $inv->update(['status' => 'paid', 'paid_at' => now()]);
    $statement = \App\Models\Statement::create([
        'source' => 'zkb', 'account_iban' => 'CH9300762011623852957', 'message_id' => 'm', 'statement_ref' => 's',
        'sequence_number' => 1, 'from_date' => '2026-08-01', 'to_date' => '2026-08-31', 'original_filename' => 'x.xml',
    ]);
    \App\Models\StatementLine::create([
        'statement_id' => $statement->id, 'source' => 'zkb', 'bank_ref' => 'R1', 'entry_index' => 1, 'booked_on' => '2026-08-10',
        'is_credit' => true, 'amount_rappen' => 100, 'currency' => 'CHF', 'match_state' => 'matched', 'invoice_id' => $inv->id,
    ]);

    $this->post("/invoices/{$inv->id}/reopen")->assertSessionHas('error');
    expect($inv->fresh()->status)->toBe('paid');
});

test('POST /invoices/{id}/void voids and releases entries', function () {
    $inv = makeDraft();
    $this->post("/invoices/{$inv->id}/void")->assertRedirect();
    expect($inv->fresh()->status)->toBe('void');
    expect(TimeEntry::unbilled()->billable()->count())->toBe(1);
});

test('POST /invoices/{id}/send issues the draft', function () {
    BusinessProfile::current()->update(['qr_iban' => 'CH4431999123000889012', 'address_line_1' => 'Bahnhofstrasse 1', 'postal_code' => '8001', 'city' => 'Zürich']);
    $this->client->update(['address_line_1' => 'Friedrichstrasse 47', 'postal_code' => '8004', 'city' => 'Zürich', 'country' => 'CH']);
    Contact::factory()->for($this->client)->create(['is_default' => true]);
    Mail::fake();
    $inv = makeDraft();
    $this->post("/invoices/{$inv->id}/send")
        ->assertRedirect()
        ->assertSessionMissing('error')
        ->assertSessionHasNoErrors();
    expect($inv->fresh()->status)->toBe('sent');
    Mail::assertSent(InvoiceMail::class);
})->group('browsershot');

test('POST /invoices/{id}/send keeps draft when client email is missing', function () {
    $this->client->update(['email' => null]);
    $inv = makeDraft();

    $this->post("/invoices/{$inv->id}/send")
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($inv->fresh()->status)->toBe('draft');
    expect($inv->events()->where('kind', 'sent')->count())->toBe(0);
});

test('GET /invoices/new without a client renders the client picker (not a 404)', function () {
    Client::factory()->create(['name' => 'Pickable Co']);

    $this->get('/invoices/new')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Create')
            ->where('client', null)
            ->has('clients'));
});

test('GET /invoices/{number} exposes Ledger detail data for a sent, overdue invoice', function () {
    Contact::factory()->for($this->client)->create(['name' => 'Nina', 'email' => 'nina@example.test', 'is_default' => true]);
    $inv = makeDraft();
    $inv->update([
        'status' => 'sent',
        'issued_on' => now()->subDays(40)->toDateString(),
        'due_on' => now()->subDays(10)->toDateString(),
        'recipients' => null,
    ]);
    $inv->events()->create(['kind' => 'sent', 'occurred_at' => now()->subDays(40), 'payload' => ['manual' => true]]);
    $inv->events()->create(['kind' => 'reminded', 'occurred_at' => now()->subDays(3), 'payload' => []]);

    $this->get("/invoices/{$inv->number}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/Show')
            ->where('invoice.recipients.0.email', 'nina@example.test')
            ->where('invoice.terms_days', 30)
            ->where('invoice.days_late', 10)
            ->where('invoice.avg_rate', 145)
            ->where('invoice.issued_channel', 'manual')
            ->where('linked_entries.count', 1)
            ->where('linked_entries.project.name', $this->project->name)
            ->where('linked_entries.from', now()->subDays(20)->toDateString())
            ->where('linked_entries.to', now()->subDays(20)->toDateString())
            // last reminder 3 days ago + default 7-day cadence
            ->where('next_reminder_on', now()->addDays(4)->toDateString()));
});

test('GET /invoices/{number} keeps detail extras null on a draft', function () {
    $inv = makeDraft();

    $this->get("/invoices/{$inv->number}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoice.terms_days', null)
            ->where('invoice.days_late', 0)
            ->where('invoice.issued_channel', null)
            ->where('next_reminder_on', null));
});

test('POST /invoices/{id}/remind queues a forced reminder for a sent invoice', function () {
    \Illuminate\Support\Facades\Queue::fake();
    Contact::factory()->for($this->client)->create(['email' => 'nina@example.test', 'is_default' => true]);
    $inv = makeDraft();
    $inv->update(['status' => 'sent', 'reminders_paused_at' => now()]);

    $this->post("/invoices/{$inv->id}/remind")
        ->assertRedirect()
        ->assertSessionHas('success');

    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendInvoiceReminderMail::class,
        fn ($job) => $job->invoiceId === $inv->id && $job->force === true);
});

test('POST /invoices/{id}/remind refuses drafts', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $inv = makeDraft();

    $this->post("/invoices/{$inv->id}/remind")->assertSessionHas('error');
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});

test('POST /invoices/{id}/send fails with a flash error when no IBAN is configured', function () {
    BusinessProfile::current()->update(['iban' => null, 'qr_iban' => null]);
    Contact::factory()->for($this->client)->create(['is_default' => true]);
    Mail::fake();
    $inv = makeDraft();

    $this->from("/invoices/{$inv->number}")
        ->post("/invoices/{$inv->id}/send")
        ->assertRedirect("/invoices/{$inv->number}")
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'No IBAN is configured'));

    expect($inv->fresh()->status)->toBe('draft');
    Mail::assertNothingSent();
});
