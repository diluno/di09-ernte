# Documents — carryover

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

## Shipped in slice 2 (plan `plans/2026-12-03-documents-reach.md`)
- "Documents" block on client and project pages (`DocumentsSection.vue`,
  `DocumentRows`), latest 8 with "+ New" (preselects client/project).
- ⌘K: documents match on title or client name; like notes they get up to 2 of
  the 8 rows in typed searches, and `type=document` searches only documents.
- MCP: `list_documents`, `get_document`, `create_document`, `update_document`
  (no delete). Validation shared with the web form via `DocumentInputRules`.

## Notes / deferred
- Behaviour change: tables in estimate/invoice *notes* now also split across pages
  row by row (before, a notes table moved as one block).
- Fixed after slice 2: estimates could run into the page foot when page 1 ended
  near the bottom, because the detail table's column header (it starts after the
  glued "Leistungen im Detail" caption) was left out of the page-height budget.
- Browsershot settings are duplicated in three renderers (invoice, estimate,
  document); worth one shared factory.
- No images, no duplicate/template action, no `/api` (iOS) exposure.
