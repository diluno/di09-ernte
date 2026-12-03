# Documents — design

**Date:** 2026-12-03
**Status:** Draft, awaiting review

## Problem

Everything ernte sends a client is an invoice or an estimate. Anything else —
a concept, a proposal letter, a briefing, a project summary, terms — gets
written elsewhere and laid out by hand, so it never looks like the invoices and
estimates and is detached from the client it belongs to.

## Decisions

- **What it is:** a free-form document, written in Markdown, rendered to a PDF
  in the same sheet design as invoices/estimates (letterhead, sender line,
  window address, page line, fonts, colours).
- **Belongs to:** a client (required), optionally one of that client's projects.
- **Delivery:** download the PDF and send it yourself. No email from ernte, no
  "sent" state.
- **Lifecycle:** none. Always editable, no number, no freezing. The PDF is
  rendered fresh on every download (nothing cached).
- **Cover page:** optional, per document.
- **Markdown:** CommonMark + tables (+ autolinks), via the existing
  `App\Support\Markdown`, plus an explicit page-break marker. No images in this
  round.
- **Language:** labels and date format follow the client's `locale` at render
  time (no snapshot — the document is always editable anyway).
- **Claude access:** MCP tools to list, read, create and update documents.
- **Out of scope:** images/attachments, emailing, numbering, versions/history,
  templates or duplication, iOS `/api` exposure.

## Data model

New table `documents`:

| column        | type                                                         |
|---------------|--------------------------------------------------------------|
| `id`          | bigint PK                                                    |
| `client_id`   | FK → `clients.id`, `restrictOnDelete` (as invoices/estimates)|
| `project_id`  | nullable FK → `projects.id`, `nullOnDelete`                  |
| `title`       | `string(200)`, not null                                      |
| `subtitle`    | `string(200)`, nullable — shown on the cover only            |
| `body`        | `longText`, not null (may be `''`)                           |
| `dated_on`    | `date`, not null — the date printed on the document; defaults to today on create |
| `cover`       | `boolean`, default `false`                                   |
| `show_address`| `boolean`, default `true` — recipient block in the letterhead (off for e.g. internal-looking papers) |
| timestamps    |                                                              |

Index on `(client_id, updated_at)`.

`App\Models\Document` with `client()`, `project()`; `Client::documents()`,
`Project::documents()` (`hasMany`, newest `updated_at` first).

Validation (`StoreDocumentRequest`/`UpdateDocumentRequest`, shared rules):
`client_id` required/exists; `project_id` nullable and must belong to
`client_id`; `title` required max 200; `subtitle` nullable max 200; `body`
nullable string max 200 000, coalesced to `''` (blank arrives as `null` via
`ConvertEmptyStringsToNull`); `dated_on` required date; `cover`,
`show_address` boolean.

## Markdown and page breaks

- Body is rendered by `App\Support\Markdown::toHtml()` (raw HTML escaped,
  single newlines kept, unsafe links blocked, tables on).
- **Page break:** a line containing only `\newpage` (the pandoc/LaTeX
  convention). A new `App\Support\DocumentBody::toHtml(string $md)` splits the
  body on `/^\s*\\newpage\s*$/m`, renders each part, and joins them with
  `<div class="pagebreak" data-pagebreak></div>`. A `\newpage` inside a fenced
  code block is not a concern (no code blocks expected); documented as a known
  limitation.
- **Headings:** `#` → chapter style (15pt, ink rule, as `.notes h1/h2` today),
  `##` → section (10.5pt with light rule), `###`+ → subsection. Unlike estimate
  notes, headings do **not** force a new page — breaks are only explicit — but
  a heading still never ends a page (glued to what follows, as today).
- Tables: existing `.notes table` styling (right-aligned columns in mono).
  Long tables split across pages row by row with the header repeated. Today
  the pagination script only does that for top-level tables, not for tables
  inside the markdown container, so the script is extended (see "PDF
  template").
- Also styled: blockquote (left rule, ink-2), inline `code` (mono), `hr`.

## PDF template

New view `resources/views/documents/document.blade.php`, using the same
tokens, fonts (`partials.pdf-fonts`) and geometry as `documents/pdf.blade.php`.

**Shared pieces are extracted, not copied:**

- `partials/sheet-styles.blade.php` — `:root` tokens, page/sheet/foot rules,
  logo, sender line, window, h1, the markdown (`.notes`) typography.
- `partials/sheet-paginate.blade.php` — the pagination script, parameterised
  by the footer label. Extended with: an atom carrying `data-pagebreak` forces
  a new page (and takes no height); tables inside a `[data-split]` container
  are paginated row-by-row with the repeated header (needed for long markdown
  tables); the `chapter` rule (`##` starts a page) moves from the `.notes`
  class to a `data-chapters` attribute that only the estimate notes carry, so
  documents can reuse the `.notes` typography without it.
- `documents/pdf.blade.php` switches to the partials. Its rendered output for
  invoices/estimates must not change — verified by rendering a fixture
  invoice and estimate before/after and comparing the HTML (and a visual check
  of both PDFs).

**Page 1 without cover:** logo (generative, seeded with `crc32('doc-'.$id)`),
sender line, window zone with the recipient address (if `show_address`) on the
left and meta on the right (`kind` label "Dokument"/"Document", date, project
if set, UID), the title as `h1`, then the body.

**With cover:** page 1 is a cover — large generative logo, title, subtitle,
then at the bottom: client name, project, date, and the sender line. No page
foot on the cover. The body starts on page 2 with a compact header (logo +
sender line, no window, no h1). Page numbers count the cover ("Seite 2 / 5")
— simplest and matches what a reader sees in the PDF viewer.

**Page foot:** `{title}` left, `Seite n / m` right.

**Renderer:** `App\Services\Documents\DocumentPdfRenderer` with `html()` and
`pdfBytes()`, mirroring `EstimatePdfRenderer` (same Browsershot settings,
`withLocale($client->locale)`). No `pdf_path` column, no cache.

New lang keys in `lang/{de,en}/documents.php`: `document` ("Dokument" /
"Document").

## Routes (web, `auth` group)

| method | path                           | action                                  |
|--------|--------------------------------|-----------------------------------------|
| GET    | `/documents`                   | index                                   |
| GET    | `/documents/new`               | create (`?client=`/`?project=` preselect)|
| POST   | `/documents`                   | store → redirect to edit                |
| GET    | `/documents/{document}`        | show                                    |
| GET    | `/documents/{document}/edit`   | edit                                    |
| PATCH  | `/documents/{document}`        | update                                  |
| DELETE | `/documents/{document}`        | destroy (confirm in UI)                 |
| GET    | `/documents/{document}/preview`| HTML preview (iframe)                   |
| POST   | `/documents/preview`           | HTML preview of unsaved form state      |
| GET    | `/documents/{document}/pdf`    | PDF download                            |

Bound by id (no number). Download filename follows the existing
`BusinessProfile` prefix convention: `{business slug}-{title slug}.pdf`, e.g.
`Diluno-GmbH-Konzept-Relaunch.pdf`.

## UI (ledger design)

- **Sidebar:** "Documents" entry after Estimates.
- **Index:** one list, newest edited first, columns title · client · project ·
  date · edited. Filter by client. Empty state with "New document".
- **Edit (also used for create):** two columns. Left: client + project
  pickers, title, subtitle (shown only when cover is on), date, toggles
  *Cover page* and *Address block*, then a tall monospace markdown textarea
  with a one-line hint (`# Kapitel  ## Abschnitt  | Tabelle |  \newpage`).
  Right: the sheet preview iframe, re-rendered from the unsaved form via
  `POST /documents/preview`, debounced ~600 ms. Save with ⌘S and a button;
  leave-page guard on unsaved changes.
- **Show:** preview iframe with actions Edit · Download PDF · Delete, meta
  sidebar (client, project, date, edited).
- **Client page / project page:** a "Documents" block listing the client's or
  project's documents, with a "New document" link preselecting them.
- **⌘K search:** documents searchable by title (and client name), opening the
  show page.

## MCP tools

Added to `ErnteServer`:

- `list_documents` — filters `client` (id or short code), `project` (code);
  returns id, title, client, project, dated_on, updated_at.
- `get_document` — by id; full fields incl. body.
- `create_document` — client, optional project, title, subtitle, body,
  dated_on (default today), cover, show_address. Server instructions: show the
  operator the text before creating, as with estimates.
- `update_document` — by id; any subset of the create fields.

Results include the document's web URL and PDF URL. No delete tool.

## Testing

Feature tests (Pest, in DDEV): CRUD + validation (project must belong to
client; blank body stored as `''`), preview returns HTML containing rendered
markdown, `\newpage` produces a page-break marker, PDF route returns
`application/pdf` with the expected filename (Browsershot faked/mocked as in
the estimate tests), locale follows the client, index/client/project payloads,
search hit, MCP tools. Unit test for `DocumentBody`. Regression check that
invoice/estimate HTML is unchanged after the template extraction.
Remember the Inertia manifest gotcha: new `.vue` pages must be built before
feature tests that assert them.

## Delivery

Two shippable slices:

1. **Core:** migration/model, `DocumentBody`, template extraction +
   `document.blade.php` (incl. cover), renderer, routes/controller, Index /
   Edit / Show pages, sidebar.
2. **Reach:** client and project page blocks, ⌘K search, MCP tools.
