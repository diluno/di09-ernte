# Documents (slice 2: reach) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make documents reachable where the operator already is — client and project pages, ⌘K — and let Claude draft them through the ernte MCP server.

**Spec:** `docs/superpowers/specs/2026-12-03-documents-design.md` · **Carryover:** `docs/superpowers/documents-carryover.md` · **Branch:** `documents-reach` off `main`.

---

## Task 1: Documents on the client and project pages

**Files:** `app/Support/DocumentRows.php` (new), `app/Support/ClientDetail.php`, `app/Support/ProjectDetail.php`, `resources/js/Components/DocumentsSection.vue` (new), `resources/js/Pages/Clients/Show.vue`, `resources/js/Pages/Projects/Show.vue`, tests in `ClientControllerTest` / `ProjectControllerTest`.

- [ ] Tests: `Clients/Show` payload has `documents` (latest 8, newest edited first, each `{id, title, dated_on, project, updated_at, url}`) and `documents_count`; `Projects/Show` payload has the project's documents only.
- [ ] `DocumentRows::of(Collection)` maps rows; `ClientDetail::payload()` / `ProjectDetail::payload()` add `documents` (limit 8) and `counts.documents` / `documents_count`.
- [ ] `DocumentsSection.vue` (`documents`, `newHref`, `showProject`, `total`): `detail-section` with "Documents" title + count, a small "+ New" link, a `table--docs` (title · project (client page only) · date · edited), empty state "No documents yet." Placed after the Invoices section on both pages; "New" links to `/documents/new?client={id}` / `?project={code}`; when there are more than shown, a "All N →" link to `/documents?client={id}`.
- [ ] Build, tests green, commit `feat(documents): list documents on client and project pages`.

## Task 2: ⌘K search

**Files:** `app/Http/Controllers/SearchController.php`, `resources/js/Components/CommandPalette.vue`, `tests/Feature/Http/SearchControllerTest.php`.

- [ ] Tests: a query matching a document title returns `{type: 'document', label: title, sublabel: client name (· project), url: /documents/{id}}`; documents also match on client name; like notes they join only typed, unfiltered searches and keep up to 2 rows when others would fill the 8; `type=document` returns only documents (up to 8).
- [ ] Implement `documents()` source, add `'document'` to the allowed types, reserve its rows like notes. Palette placeholder mentions documents.
- [ ] Commit `feat(search): find documents with ⌘K`.

## Task 3: MCP tools

**Files:** `app/Support/DocumentInputRules.php` (new, shared with `DocumentRequest`), `app/Support/DocumentProjection.php` (new), `app/Mcp/Tools/{ListDocuments,GetDocument,CreateDocument,UpdateDocument,ResolvesDocuments}.php`, `app/Mcp/Servers/ErnteServer.php`, `tests/Feature/Mcp/DocumentToolsTest.php`.

- [ ] Tests: tools are listed; `list_documents` filters by client id or short code and project code, omits bodies; `get_document` returns the body and absolute `url` / `pdf_url`, errors on an unknown id; `create_document` creates (body default `''`, date default today), rejects unknown clients and foreign projects without writing; `update_document` changes only given fields, can clear the project with `project_id: null`, rejects an empty update and a project of another client.
- [ ] `DocumentInputRules::create()` / `::update(int $clientId)` (`sometimes` variants); `DocumentRequest` uses `create()`.
- [ ] Tools + server registration + instructions paragraph (documents are free-form markdown, `\newpage`, cover; show the operator the text before `create_document`; documents are never sent, only downloaded).
- [ ] Commit `feat(mcp): list, read, create and update documents`.

## Done when
Full suite green; client page, project page and ⌘K checked in the browser; carryover updated.
