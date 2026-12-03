# Documents — carryover to slice 2

Slice 1 (core) is on branch `documents`: plan `plans/2026-12-03-documents-core.md`,
spec `specs/2026-12-03-documents-design.md`.

## Shipped in slice 1
- `documents` table, `Document` model, `Client::documents()`, `Project::documents()`.
- `App\Support\DocumentBody` (markdown + `\newpage` → `[data-pagebreak]`).
- Sheet template split into `partials/sheet-styles`, `partials/sheet-markdown-styles`,
  `partials/sheet-paginate`; invoice/estimate HTML verified byte-identical apart from
  the chapter rule now keyed on `[data-chapters]`.
- Paginator: `[data-pagebreak]`, `[data-cover]` (no page foot, counted in page numbers),
  tables inside `[data-split]` containers split row by row with a repeated header.
  Page-foot label is set via `textContent` (titles are user input).
- `documents/document.blade.php` + `DocumentPdfRenderer` (no cache), routes,
  `DocumentController`, `Documents/{Index,Edit,Show}.vue`, sidebar entry, `file` icon.
- Editor: live preview of unsaved form state (`POST /documents/preview`, two
  iframes swapped after pagination, scroll position kept), ⌘S save.

## For slice 2
- Client page + project page "Documents" blocks with "New document" links
  (`/documents/new?client={id}` / `?project={code}` already preselect).
- ⌘K search over document titles (`SearchController` + `CommandPalette.vue`).
- MCP tools `list_documents`, `get_document`, `create_document`, `update_document`
  (spec "MCP tools"); add server-instruction text: show text before creating.

## Notes / deferred
- Behaviour change: tables in estimate/invoice *notes* now also split across pages
  row by row (before, a notes table moved as one block).
- Pre-existing bug, not fixed: on an estimate whose page 1 ends with a section
  subtotal, the subtotal's ink rule (7mm bottom padding) can run through the page
  foot. Same output before and after the template split.
- Browsershot settings are duplicated in three renderers (invoice, estimate,
  document); worth one shared factory.
- No images, no duplicate/template action, no ⌘K yet.
