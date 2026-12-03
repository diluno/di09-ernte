# Documents (slice 1: core) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let the operator write a markdown document for a client (optionally a project), preview it live in the sheet design, and download it as a PDF, with an optional cover page, tables and `\newpage` page breaks.

**Architecture:** A `documents` table + `Document` model. `App\Support\DocumentBody` turns the markdown into HTML with page-break markers. The sheet template `documents/pdf.blade.php` is split into shared partials (styles, pagination script) that a new `documents/document.blade.php` reuses; the pagination script learns explicit page breaks, a cover page, and row-by-row splitting of tables inside markdown. `DocumentPdfRenderer` mirrors `EstimatePdfRenderer` (no cache). A resourceful `DocumentController` serves Index / Edit / Show Inertia pages, an HTML preview (saved and unsaved), and the PDF download.

**Tech Stack:** Laravel, Inertia v2, Vue 3, MariaDB (DDEV), Pest, Browsershot. Run tests with `ddev artisan test`; build assets with `ddev npm run build` (feature tests that assert an Inertia page need its `.vue` built into the manifest).

**Spec:** `docs/superpowers/specs/2026-12-03-documents-design.md`

**Branch:** `documents` off `main`.

**Slice 2 (separate plan, later):** client/project page blocks, ⌘K search, MCP tools.

---

## File Structure

- **Create** `database/migrations/2026_12_03_100000_create_documents.php`
- **Create** `app/Models/Document.php`, `database/factories/DocumentFactory.php`
- **Modify** `app/Models/Client.php`, `app/Models/Project.php` — `documents()` relations
- **Create** `app/Support/DocumentBody.php`
- **Create** `resources/views/partials/sheet-styles.blade.php`, `resources/views/partials/sheet-paginate.blade.php`
- **Modify** `resources/views/documents/pdf.blade.php` — use the partials; `data-chapters` on notes
- **Create** `resources/views/documents/document.blade.php`
- **Create** `app/Services/Documents/DocumentPdfRenderer.php`
- **Modify** `lang/de/documents.php`, `lang/en/documents.php` — `document`
- **Create** `app/Http/Requests/DocumentRequest.php`, `app/Http/Controllers/DocumentController.php`
- **Modify** `routes/web.php` — document routes after the estimate routes (~line 90)
- **Create** `resources/js/Pages/Documents/{Index,Edit,Show}.vue`, `resources/css/pages/documents.css`
- **Modify** `resources/css/app.css` (import), `resources/js/Components/Sidebar.vue`, `resources/js/Components/Icon.vue`
- **Tests:** `tests/Feature/Schema/DocumentTest.php`, `tests/Unit/DocumentBodyTest.php`, `tests/Feature/Services/SheetTemplateRegressionTest.php`, `tests/Feature/Services/DocumentPdfRendererTest.php`, `tests/Feature/Http/DocumentControllerTest.php`

---

## Task 1: Table, model, factory, relations

**Files:** migration, `app/Models/Document.php`, `database/factories/DocumentFactory.php`, `app/Models/Client.php`, `app/Models/Project.php`, `tests/Feature/Schema/DocumentTest.php`

- [ ] **Step 1: Failing test** — `tests/Feature/Schema/DocumentTest.php`:

```php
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
    expect($doc->cover)->toBeFalse();
    expect($doc->show_address)->toBeTrue();
});

test('client and project list their documents, last edited first', function () {
    $client = Client::factory()->create();
    $old = Document::factory()->create(['client_id' => $client->id, 'updated_at' => now()->subDay()]);
    $new = Document::factory()->create(['client_id' => $client->id]);

    expect($client->documents->pluck('id')->all())->toBe([$new->id, $old->id]);
});

test('deleting a project keeps its documents on the client', function () {
    $project = Project::factory()->create();
    $doc = Document::factory()->create(['client_id' => $project->client_id, 'project_id' => $project->id]);

    $project->delete();

    expect($doc->fresh()->project_id)->toBeNull();
});
```

- [ ] **Step 2: Run, expect failure** — `ddev artisan test --filter=DocumentTest`.

- [ ] **Step 3: Migration**

```php
public function up(): void
{
    Schema::create('documents', function (Blueprint $table) {
        $table->id();
        $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
        $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
        $table->string('title', 200);
        $table->string('subtitle', 200)->nullable();
        $table->longText('body');
        $table->date('dated_on');
        $table->boolean('cover')->default(false);
        $table->boolean('show_address')->default(true);
        $table->timestamps();

        $table->index(['client_id', 'updated_at']);
    });
}

public function down(): void
{
    Schema::dropIfExists('documents');
}
```

- [ ] **Step 4: Model** — `app/Models/Document.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A free-form markdown document for a client, rendered to a PDF in the sheet design. */
class Document extends Model
{
    use HasFactory;

    protected $fillable = ['client_id', 'project_id', 'title', 'subtitle', 'body', 'dated_on', 'cover', 'show_address'];

    protected $casts = ['dated_on' => 'date', 'cover' => 'boolean', 'show_address' => 'boolean'];

    protected $attributes = ['body' => '', 'cover' => false, 'show_address' => true];

    public function client() { return $this->belongsTo(Client::class); }

    public function project() { return $this->belongsTo(Project::class); }

    /** "Diluno-GmbH-Konzept-Relaunch.pdf" — same business prefix as invoices/estimates. */
    public function pdfFilename(): string
    {
        $prefix = BusinessProfile::current()->filenameSlug();
        $title = Str::slug($this->title, '-', $this->client?->locale ?? 'de');
        $title = Str::of($title)->explode('-')->map(fn ($w) => Str::ucfirst($w))->implode('-') ?: 'Dokument';

        return ($prefix !== '' ? "{$prefix}-" : '')."{$title}.pdf";
    }
}
```

- [ ] **Step 5: Factory** — `DocumentFactory`: `client_id => Client::factory()`, `title => fake()->sentence(3)`, `body => "## Ausgangslage\n\n".fake()->paragraph()`, `dated_on => now()->toDateString()`.

- [ ] **Step 6: Relations** — `Client::documents()` and `Project::documents()`: `hasMany(Document::class)->latest('updated_at')`.

- [ ] **Step 7: Filename test** — append to `tests/Feature/PdfFilenameTest.php`:

```php
test('document pdf filename is the business prefix plus the slugged title', function () {
    pdfProfile('Diluno GmbH');
    $doc = \App\Models\Document::factory()->create(['title' => 'Konzept: Relaunch 2027']);

    expect($doc->pdfFilename())->toBe('Diluno-GmbH-Konzept-Relaunch-2027.pdf');
});
```

- [ ] **Step 8: Pass** — `ddev artisan test --filter='DocumentTest|PdfFilenameTest'`. Commit `feat(documents): documents table and model`.

---

## Task 2: `DocumentBody` — markdown with page breaks

**Files:** `app/Support/DocumentBody.php`, `tests/Unit/DocumentBodyTest.php` (put it under `tests/Feature/Support/` instead if Unit tests can't boot the app helpers used by `Markdown`)

- [ ] **Step 1: Failing test**

```php
<?php

use App\Support\DocumentBody;

test('renders markdown with tables', function () {
    $html = DocumentBody::toHtml("# Titel\n\n| A | B |\n|---|--:|\n| x | 1 |");

    expect($html)->toContain('<h1>Titel</h1>')->toContain('<table>')->toContain('<td align="right">1</td>');
});

test('a line with only \newpage becomes a page-break marker', function () {
    $html = DocumentBody::toHtml("Eins\n\n\\newpage\n\nZwei");

    expect(substr_count($html, 'data-pagebreak'))->toBe(1);
    expect(strpos($html, 'Eins'))->toBeLessThan(strpos($html, 'data-pagebreak'));
    expect(strpos($html, 'data-pagebreak'))->toBeLessThan(strpos($html, 'Zwei'));
    expect($html)->not->toContain('newpage');
});

test('\newpage tolerates surrounding whitespace and CRLF', function () {
    expect(DocumentBody::toHtml("Eins\r\n  \\newpage  \r\nZwei"))->toContain('data-pagebreak');
});

test('\newpage inside a sentence is left alone', function () {
    expect(DocumentBody::toHtml('Use \newpage for breaks'))->not->toContain('data-pagebreak');
});

test('leading, trailing and doubled breaks produce no empty pages', function () {
    expect(substr_count(DocumentBody::toHtml("\\newpage\nEins\n\\newpage\n\\newpage\nZwei\n\\newpage"), 'data-pagebreak'))->toBe(1);
});

test('raw html is escaped', function () {
    expect(DocumentBody::toHtml('<script>x</script>'))->not->toContain('<script>');
});
```

- [ ] **Step 2: Run, expect failure.**

- [ ] **Step 3: Implement**

```php
<?php

namespace App\Support;

/** Renders a document body: markdown parts separated by `\newpage` lines, joined by page-break markers. */
final class DocumentBody
{
    public const BREAK = '<div class="pagebreak" data-pagebreak></div>';

    public static function toHtml(?string $markdown): string
    {
        $parts = preg_split('/^[ \t]*\\\\newpage[ \t]*\r?$/m', str_replace("\r\n", "\n", (string) $markdown));

        $rendered = array_filter(
            array_map(fn ($part) => Markdown::toHtml($part), $parts),
            fn ($html) => trim($html) !== '',
        );

        return implode(self::BREAK, $rendered);
    }
}
```

- [ ] **Step 4: Pass, commit** `feat(documents): render markdown bodies with \newpage breaks`.

---

## Task 3: Extract the shared sheet partials (no output change)

**Files:** `resources/views/partials/sheet-styles.blade.php`, `resources/views/partials/sheet-paginate.blade.php`, `resources/views/documents/pdf.blade.php`, `tests/Feature/Services/SheetTemplateRegressionTest.php`

The invoice/estimate HTML must stay byte-identical except for the one intended attribute (`data-chapters`).

- [ ] **Step 1: Capture the before-state.** Write `tests/Feature/Services/SheetTemplateRegressionTest.php` that builds a deterministic invoice (with lines, notes containing `## Kapitel` and a table, a project) and estimate (sections, assumptions, notes), freezes time (`$this->travelTo('2026-12-03 10:00')`), renders both with `InvoicePdfRenderer::html()` (QR bill included) / `EstimatePdfRenderer::html()`, and compares against fixtures in `tests/fixtures/sheet/{invoice,estimate}.html`. If a fixture is missing the test writes it and is marked incomplete. Use fixed numbers/names (no faker randomness for anything rendered). Run once on unmodified code to create the fixtures, run again to see it pass, commit the fixtures.

- [ ] **Step 2: Move the styles.** Cut from `pdf.blade.php` into `partials/sheet-styles.blade.php` everything generic: `:root` tokens, `*`, `html, body`, `body`, `@page`, `.sheet`, `.body`, `.page*`, `.page-foot`, `@media screen`, header (`.logo`, `.sender`), window (`.window`, `.address`, `.meta*`), `.doc h1`, the generic `.doc table/thead/tbody` rules, and the whole `.notes` block. Leave invoice/estimate-only rules (`.line-desc`, totals, summary, overview, sections, assumptions, qr, `.is-estimate`) in `pdf.blade.php`. In `pdf.blade.php`: `<style>@include('partials.sheet-styles') …remaining rules… </style>` — keep the order of rules identical (generic first matches the current order closely; where a moved rule sat between two kept rules, keep cascade semantics: none of the moved selectors overlap the kept ones in specificity conflicts except `.doc table`/`.notes table`, which are both moved, so order is preserved).

- [ ] **Step 3: Move the script.** Cut the whole `<script>…</script>` into `partials/sheet-paginate.blade.php`, replacing `@json($label.' '.$doc->number)` with `@json($footLabel)`. In `pdf.blade.php`: `@include('partials.sheet-paginate', ['footLabel' => $label.' '.$doc->number])`.

- [ ] **Step 4: Chapter attribute.** In the script, change the chapter test from `el.classList.contains('notes')` to `el.hasAttribute('data-chapters')`; in `pdf.blade.php` the notes div becomes `<div class="notes" data-split data-chapters>`.

- [ ] **Step 5: Regression.** Update the two fixtures *only* for the `data-chapters` attribute and the script line (inspect the diff with `git diff tests/fixtures` — whitespace from the include is acceptable only if it is outside `<pre>`/text content; otherwise trim the partials so the output matches). Run `ddev artisan test --filter='SheetTemplateRegression|PdfRenderer|DocumentLocale'` → green.

- [ ] **Step 6: Visual check.** Download one real invoice and one estimate PDF in the dev app (`https://ernte.ddev.site/invoices/{n}/pdf`, `/estimates/{n}/pdf`) before and after (keep the "before" PDFs from step 1 in the scratchpad) and compare page by page. Commit `refactor(pdf): share sheet styles and pagination between templates`.

---

## Task 4: Pagination — page breaks, cover, tables inside markdown

**Files:** `resources/views/partials/sheet-paginate.blade.php`; tests come with Task 5 (layout is verified in the browser, the HTML structure by the renderer tests).

- [ ] **Step 1: Atoms.** In the `[data-split]` branch, per child `c`:
  - `c.hasAttribute('data-pagebreak')` → push `{ el: c, kind: 'break', top: rect(c).top }`.
  - `c.tagName === 'TABLE'` with body rows → push one `row` atom per row exactly like the top-level table branch, but with `parent: c, container: el`, and set `c.theadH`. The first row's `startTop` is the table top (or the container top when the table is the first child).
  - otherwise unchanged.
  Before the loop over `body.children`, an element with `data-cover` pushes `{ el, kind: 'cover', top }`.

- [ ] **Step 2: Units.** `break` and `cover` atoms always form a unit of their own (end the current unit before them, never glue).

- [ ] **Step 3: Containers in placement.** Track `openContainer`/`openContainerBox` alongside `openParent`/`openBox`; reset all four in `newPage()` and when placing a top-level block:

```js
function containerBox(c) {
  if (openContainer !== c) { openContainerBox = c.cloneNode(false); cur.content.appendChild(openContainerBox); openContainer = c; }
  return openContainerBox;
}
function open(parent, kind, container) {
  if (openParent === parent) return;
  if (kind === 'child') { openBox = containerBox(parent); openParent = parent; return; }
  openBox = parent.cloneNode(false);
  if (kind === 'row') { openBox.appendChild(parent.tHead.cloneNode(true)); openBox.appendChild(document.createElement('tbody')); }
  (container ? containerBox(container) : cur.content).appendChild(openBox);
  if (!container) { openContainer = null; openContainerBox = null; }
  openParent = parent;
}
function place(a) {
  if (!a.parent) { cur.content.appendChild(a.el); openParent = openBox = openContainer = openContainerBox = null; return; }
  open(a.parent, a.kind, a.container);
  (a.kind === 'row' ? openBox.tBodies[0] : openBox).appendChild(a.el);
}
```

  This keeps a table inside `.notes` wrapped in a `.notes` clone, so its styles still apply, and a paragraph after the table lands in the same container box. (Check: existing estimate/invoice paths call `open(a.parent, a.kind)` with no container → behaviour unchanged; re-run the Task 3 regression test — the script text changes, so refresh only the script portion of the fixtures.)

- [ ] **Step 4: Placement of `break` / `cover`.** In the `units.forEach`:

```js
var a0 = unit.atoms[0];
if (a0.kind === 'break') { if (y > pageStart) newPage(); return; }
if (a0.kind === 'cover') { cur.content.appendChild(a0.el); cur.cover = true; newPage(); return; }
```

  The break element itself is dropped. A page following a cover gets `pageStart = TOP` as usual.

- [ ] **Step 5: Foot.** Skip the foot on cover pages: `if (p.slip || p.cover) return;` Page numbers still count every page.

- [ ] **Step 6:** Regression test green; commit `feat(pdf): page breaks, cover page and split tables in the sheet paginator`.

---

## Task 5: Document template, renderer, lang

**Files:** `resources/views/documents/document.blade.php`, `app/Services/Documents/DocumentPdfRenderer.php`, `lang/{de,en}/documents.php`, `tests/Feature/Services/DocumentPdfRendererTest.php`

- [ ] **Step 1: Failing tests** (BusinessProfile set up in `beforeEach` as in `EstimatePdfRendererTest`):

```php
test('renders title, client address, date and markdown body', function () {
    $client = Client::factory()->create(['name' => 'Atlas Robotics', 'address_line_1' => 'Hafenweg 3', 'locale' => 'de']);
    $doc = Document::factory()->create([
        'client_id' => $client->id, 'title' => 'Konzept Relaunch', 'dated_on' => '2026-12-03',
        'body' => "## Ausgangslage\n\n| Phase | Wochen |\n|---|--:|\n| Design | 4 |",
    ]);

    $html = app(DocumentPdfRenderer::class)->html($doc);

    expect($html)->toContain('Konzept Relaunch')->toContain('Atlas Robotics')->toContain('Hafenweg 3')
        ->toContain('03.12.2026')->toContain('Dokument')->toContain('<h2>Ausgangslage</h2>')->toContain('<table>');
});

test('the address block can be hidden', function () {
    $doc = Document::factory()->create(['show_address' => false]);
    $doc->client->update(['address_line_1' => 'Hafenweg 3']);

    expect(app(DocumentPdfRenderer::class)->html($doc->fresh()))->not->toContain('Hafenweg 3');
});

test('cover page renders title, subtitle and client, and drops the window', function () {
    $doc = Document::factory()->create(['cover' => true, 'title' => 'Konzept', 'subtitle' => 'Relaunch 2027']);

    $html = app(DocumentPdfRenderer::class)->html($doc);

    expect($html)->toContain('data-cover')->toContain('Relaunch 2027')->not->toContain('class="window"');
});

test('subtitle is only shown on the cover', function () {
    $doc = Document::factory()->create(['cover' => false, 'subtitle' => 'Relaunch 2027']);

    expect(app(DocumentPdfRenderer::class)->html($doc))->not->toContain('Relaunch 2027');
});

test('page breaks reach the template', function () {
    $doc = Document::factory()->create(['body' => "Eins\n\n\\newpage\n\nZwei"]);

    expect(app(DocumentPdfRenderer::class)->html($doc))->toContain('data-pagebreak');
});

test('labels follow the client locale', function () {
    $doc = Document::factory()->create();
    $doc->client->update(['locale' => 'en']);

    expect(app(DocumentPdfRenderer::class)->html($doc->fresh()))->toContain('Document')->toContain('lang="en"');
});

test('html can render unsaved attributes', function () {
    $doc = Document::factory()->make(['title' => 'Entwurf ohne Speichern']);

    expect(app(DocumentPdfRenderer::class)->html($doc))->toContain('Entwurf ohne Speichern');
});
```

- [ ] **Step 2: Lang.** `lang/de/documents.php`: `'document' => 'Dokument'`; `lang/en/documents.php`: `'document' => 'Document'`. Update the header comment to mention `document.blade.php`.

- [ ] **Step 3: Renderer** — `app/Services/Documents/DocumentPdfRenderer.php`, same shape as `EstimatePdfRenderer` minus `pdf()`:

```php
public function html(Document $document): string
{
    $document->loadMissing(['client', 'project']);

    return $this->withLocale($document->client?->locale ?? DocumentLocale::DEFAULT, fn () => View::make('documents.document', [
        'doc' => $document,
        'profile' => BusinessProfile::current(),
    ])->render());
}

public function pdfBytes(Document $document): string { return $this->browsershot($document)->pdf(); }
```

  `browsershot()` copied verbatim from `EstimatePdfRenderer` (A4, showBackground, zero margins, print media, `setDelay(150)`, `noSandbox`, chrome path). Note the duplication in a one-line comment; don't extract a base class in this slice.

- [ ] **Step 4: Template** — `documents/document.blade.php`:

```blade
@php
  $label = __('documents.document');
  $client = $doc->client;
  $date = $doc->dated_on?->format('d.m.Y') ?? '';
  $senderLine = implode(' · ', array_filter([$profile->name, $profile->address_line_1, trim(($profile->postal_code ?? '').' '.($profile->city ?? ''))]));
  $logo = \App\Support\GenerativeLogo::inlineSvg(crc32('doc-'.($doc->id ?? $doc->title)), color: '#141210');
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <title>{{ $doc->title }}</title>
  @include('partials.pdf-fonts')
  <style>
    @include('partials.sheet-styles')
    /* ── Document body ── */
    .notes { margin-top: 6mm; }
    .is-cover-doc .logo { height: 20mm; padding-top: 10mm; }
    .is-cover-doc .logo svg { height: 10mm; }
    .notes blockquote { margin: 0 0 3mm; padding-left: 4mm; border-left: 2px solid var(--border-strong); color: var(--ink-2); }
    .notes code { font-family: var(--mono); font-size: 9pt; }
    /* ── Cover: fills page 1 ── */
    .cover { height: 297mm; display: flex; flex-direction: column; padding: 20mm 0 18mm; }
    .cover .cover-logo svg { display: block; height: 32mm; width: 100%; }
    .cover .cover-title { margin-top: auto; font-size: 34pt; font-weight: 600; letter-spacing: -0.025em; line-height: 1.05; }
    .cover .cover-sub { font-size: 14pt; color: var(--ink-2); margin-top: 4mm; }
    .cover .cover-meta { margin-top: 18mm; padding-top: 4mm; border-top: 1px solid var(--ink); display: grid; grid-template-columns: max-content 1fr; gap: 1mm 6mm; font-family: var(--mono); font-size: 8.5pt; color: var(--ink-3); }
    .cover .cover-meta b { color: var(--ink); font-weight: 600; }
    .cover .cover-sender { margin-top: 6mm; font-family: var(--mono); font-size: 7.5pt; color: var(--ink-3); }
  </style>
</head>
<body>
<div @class(['sheet', 'is-cover-doc' => $doc->cover])>
  <div class="body doc">
    @if ($doc->cover)
      <section class="cover" data-cover>
        <div class="cover-logo">{!! $logo !!}</div>
        <div class="cover-title">{{ $doc->title }}</div>
        @if (filled($doc->subtitle))<div class="cover-sub">{{ $doc->subtitle }}</div>@endif
        <div class="cover-meta">
          <span>{{ __('documents.client') }}</span><b>{{ $client->name }}</b>
          @if ($doc->project)<span>{{ __('documents.project') }}</span><b>{{ $doc->project->name }}</b>@endif
          <span>{{ __('documents.date') }}</span><b>{{ $date }}</b>
        </div>
        <div class="cover-sender">{{ $senderLine }}</div>
      </section>
      <div class="logo">{!! $logo !!}</div>
      <div class="sender">{{ $senderLine }}</div>
    @else
      <div class="logo">{!! $logo !!}</div>
      <div class="sender">{{ $senderLine }}</div>
      <div class="window">
        <div class="address">
          @if ($doc->show_address)
            <div class="name">{{ $client->name }}</div>
            @if ($client->address_line_1)<div>{{ $client->address_line_1 }}</div>@endif
            @if ($client->address_line_2)<div>{{ $client->address_line_2 }}</div>@endif
            <div>{{ trim(($client->postal_code ?? '').' '.($client->city ?? '')) }}</div>
          @endif
        </div>
        <div class="meta">
          <span class="kind">{{ $label }}</span>
          <span>{{ __('documents.date') }}</span><b>{{ $date }}</b>
          @if ($doc->project)<span>{{ __('documents.project') }}</span><span>{{ $doc->project->name }}</span>@endif
          @if ($profile->uid)<span>{{ __('documents.uid') }}</span><span>{{ $profile->uid }}</span>@endif
        </div>
      </div>
      <h1>{{ $doc->title }}</h1>
    @endif

    @if (trim((string) $doc->body) !== '')
      <div class="notes" data-split>{!! \App\Support\DocumentBody::toHtml($doc->body) !!}</div>
    @endif
  </div>
</div>
@include('partials.sheet-paginate', ['footLabel' => $doc->title])
</body>
</html>
```

  Notes: add `'client' => 'Kunde'` / `'Client'` to the lang files. Logo size is CSS-driven (the SVG scales to the container height). The pagination head list (`.logo, .sender, .window, h1`) works for both variants because it only checks direct children. `@include` of the paginate partial sits after `.sheet`, as in `pdf.blade.php`. With `show_address` off the window zone still renders (empty left column) so the meta column keeps its place.

- [ ] **Step 5: Pass** — `ddev artisan test --filter=DocumentPdfRenderer`. Commit `feat(documents): sheet template and PDF renderer`.

---

## Task 6: Controller, request, routes

**Files:** `app/Http/Requests/DocumentRequest.php`, `app/Http/Controllers/DocumentController.php`, `routes/web.php`, `tests/Feature/Http/DocumentControllerTest.php`

- [ ] **Step 1: Failing tests** (authenticated user as in `EstimateControllerTest`; mock the renderer for PDF):

```php
test('index lists documents, newest edited first, filterable by client', …);         // assertInertia component Documents/Index, documents[0].id, filters.client
test('create preselects client and project from the query', …);                     // GET /documents/new?project={code} → Documents/Edit with document.client_id/project_id set, document.id null
test('store creates a document and redirects to edit', …);                          // POST /documents → redirect /documents/{id}/edit; body '' when sent empty
test('store rejects a project of another client', …);                               // assertSessionHasErrors('project_id')
test('store requires client, title and date', …);
test('update saves changes and redirects back to edit', …);
test('show renders the preview and pdf urls', …);                                   // preview_url /documents/{id}/preview, pdf_url /documents/{id}/pdf
test('GET preview returns the html', …);                                            // assertHeader content-type text/html; assertSee title
test('POST preview renders unsaved form state without persisting', …);              // Document::count() unchanged; response contains posted title
test('pdf streams a fresh pdf with the document filename', …);                      // mock pdfBytes → '%PDF-doc'; assertStreamedContent; content-disposition contains pdfFilename()
test('destroy deletes and redirects to the index', …);
```

  Write them out in full in the test file, following the patterns in `EstimateControllerTest` (`$this->mock(...)`, `assertInertia(fn (Assert $page) => …)`).

- [ ] **Step 2: Request** — `DocumentRequest`:

```php
public function rules(): array
{
    return [
        'client_id' => ['required', 'integer', 'exists:clients,id'],
        'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('client_id', $this->input('client_id'))],
        'title' => ['required', 'string', 'max:200'],
        'subtitle' => ['nullable', 'string', 'max:200'],
        'body' => ['nullable', 'string', 'max:200000'],
        'dated_on' => ['required', 'date'],
        'cover' => ['boolean'],
        'show_address' => ['boolean'],
    ];
}

/** Blank body arrives as null (ConvertEmptyStringsToNull); the column is NOT NULL. */
public function document(): array
{
    return ['body' => ''] + array_filter($this->validated(), fn ($v, $k) => ! ($k === 'body' && $v === null), ARRAY_FILTER_USE_BOTH);
}
```

  (Simpler equivalent is fine: `$data = $this->validated(); $data['body'] ??= ''; return $data;`.)

- [ ] **Step 3: Controller** — `DocumentController`:
  - `index(Request)`: `Document::with('client:id,name', 'project:id,name,code')->when($client, fn ($q) => $q->where('client_id', $client))->latest('updated_at')->get()` mapped to `{id, title, client{id,name}, project{name,code}|null, dated_on, updated_at}`; plus `clients` (active, id/name) for the filter and `filters`.
  - `create(Request)`: renders `Documents/Edit` with `document` = defaults (`id` null, `client_id` from `?client=` id or the `?project=` code's client, `project_id`, `title` '', `subtitle` null, `body` '', `dated_on` today, `cover` false, `show_address` true) plus `clients`/`projects` pickers (active, same shape as `EstimateController::create` minus contacts/rates).
  - `store(DocumentRequest)`: create → `redirect("/documents/{$doc->id}/edit")->with('success', 'Document created.')`.
  - `show(Document)`: `Documents/Show` with `document` (fields + client/project names + `updated_at`), `preview_url`, `pdf_url`.
  - `edit(Document)`: `Documents/Edit` with `document` (all fields, `dated_on` as `Y-m-d`), pickers.
  - `update(DocumentRequest, Document)`: update → `redirect("/documents/{$document->id}/edit")->with('success', 'Saved.')`.
  - `destroy(Document)`: delete → `redirect('/documents')`.
  - `preview(Document, DocumentPdfRenderer)`: `response($renderer->html($document))->header('Content-Type', 'text/html')`.
  - `previewDraft(DocumentRequest, DocumentPdfRenderer)`: `new Document($request->document())`, `setRelation('client', Client::find(...))`, `setRelation('project', …)`; respond as above. Validation errors on this route: return 422 JSON (axios) — the default for `expectsJson()` requests, nothing to do.
  - `pdf(Document, DocumentPdfRenderer)`: `response()->streamDownload(fn () => print($renderer->pdfBytes($document)), $document->pdfFilename(), ['Content-Type' => 'application/pdf'])`.

- [ ] **Step 4: Routes** — after the estimate routes:

```php
Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
Route::get('/documents/new', [DocumentController::class, 'create'])->name('documents.create');
Route::post('/documents/preview', [DocumentController::class, 'previewDraft'])->name('documents.preview-draft');
Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
Route::get('/documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
Route::get('/documents/{document}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
Route::get('/documents/{document}/pdf', [DocumentController::class, 'pdf'])->name('documents.pdf');
Route::patch('/documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
```

  `/documents/new` and `POST /documents/preview` must be registered before `{document}` routes. Add `->whereNumber('document')` to the `{document}` routes.

- [ ] **Step 5:** Tests need the pages in the manifest — create placeholder `Documents/{Index,Edit,Show}.vue` (a bare `<template><div /></template>`) now and `ddev npm run build`; Task 7 fills them in. Pass, commit `feat(documents): controller, routes and preview`.

---

## Task 7: Pages, styles, sidebar

**Files:** `resources/js/Pages/Documents/{Index,Edit,Show}.vue`, `resources/css/pages/documents.css`, `resources/css/app.css`, `resources/js/Components/Sidebar.vue`

Follow the ledger building blocks (`design/ledger/components.md`) and the existing list/detail pages; reuse classes (`page-head`, `crumb`, `page-title`, `page-actions`, `btn`, `invoice-page`, `invoice-doc-wrap`, `invoice-sheet`, `invoice-side`, `side-row`, `section-title`) before adding new ones.

- [ ] **Step 1: Sidebar** — add a `file` icon to `Icon.vue` (page outline with folded corner, same stroke style as `note`), then after estimates: `{ id: 'documents', href: '/documents', label: 'Documents', icon: 'file', count: null }`.

- [ ] **Step 2: Index.vue** — page head "Documents" with "New document" primary button (`/documents/new`, plus `?client=` when filtered); client filter `<select>` that `router.get('/documents', { client }, { preserveState: true })`; table rows (title · client · project · date `fmtDateShort` · edited `fmtDateTime(…, {short:true})`) linking to `/documents/{id}` via `useRowLink`; empty state.

- [ ] **Step 3: Edit.vue** (create + edit):
  - `useForm` with the document fields; `useUnsavedGuard(form)`.
  - Left column (`.document-form`): client `<select>` (changing it clears a project of another client), project `<select>` filtered by client (optional, "— none —"), title, date, checkboxes *Cover page* / *Address block* (address hidden when cover on), subtitle (only when cover on), then `<textarea class="document-md">` (monospace, `min-height: 60vh`, `spellcheck`), hint line `# Kapitel · ## Abschnitt · | Tabelle | · \newpage`.
  - Right column: `<iframe class="invoice-sheet" :srcdoc="previewHtml">`. A `watch(() => form.data(), debounce(refresh, 600), { deep: true })` + initial `refresh()`: `axios.post('/documents/preview', form.data(), { responseType: 'text' })` → `previewHtml.value = res.data`; on 422 keep the last preview and show a muted "Preview needs client, title and date". Ignore out-of-order responses (request counter).
  - Save: `form.post('/documents')` when `id` is null else `form.patch('/documents/{id}')`; ⌘S / Ctrl+S handler (preventDefault) calls save; button label "Create document" / "Save". Secondary link "View" to `/documents/{id}` when saved, and "Download PDF" (`/documents/{id}/pdf`) — disabled with a tooltip while `form.isDirty`, since the PDF renders the saved state.
  - Field errors via the existing form-error pattern used in `Clients/Edit.vue`.

- [ ] **Step 4: Show.vue** — head: crumb `Documents / {client}`, title, actions `Download PDF` (`<a :href="pdf_url">`), `Edit` (primary, Link), `ActionMenu` with "Delete…" (confirm, `usePendingAction` delete). Body: `invoice-page` with the iframe (`:src="preview_url"`) and an `invoice-side` showing client (link `/clients/{id}`), project (link `/projects/{code}`), date, cover yes/no, last edited.

- [ ] **Step 5: CSS** — `resources/css/pages/documents.css` (imported in `app.css` next to `estimates.css`): two-column edit layout (`grid-template-columns: minmax(340px, 1fr) 660px`, stacking under ~1100px like `.invoice-page`), `.document-md` (mono font var, 13px/1.55, full width), the preview column sticky at the top so it stays in view while scrolling the textarea.

- [ ] **Step 6: Build and check** — `ddev npm run build`; `ddev artisan test --filter=Document` green. In the browser (dev app): create a document for a client with a cover, two chapters, a 40-row table, and `\newpage`; confirm the live preview updates, the table splits across pages with a repeated header, the break lands where placed, the cover has no page foot, page numbers read "Seite 2 / n" on the first body page, and the downloaded PDF matches the preview. Switch the client to an English client → labels change. Toggle the address block off → window shows meta only.

- [ ] **Step 7:** Full suite `ddev artisan test` green. Commit `feat(documents): index, editor with live preview, and detail page`.

---

## Done when

- All Document tests and the full suite pass; invoice/estimate fixtures unchanged except the intended `data-chapters`/script lines.
- A real document with cover, tables and `\newpage` downloads as a correct PDF.
- Write `docs/superpowers/documents-carryover.md` for slice 2 (client/project blocks, ⌘K, MCP tools) noting anything deferred, e.g. the duplicated Browsershot config across three renderers.
