<?php

namespace App\Http\Controllers;

use App\Http\Requests\DocumentRequest;
use App\Models\Client;
use App\Models\Document;
use App\Models\Project;
use App\Services\Documents\DocumentPdfRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $client = $request->integer('client') ?: null;

        $documents = Document::with(['client:id,name', 'project:id,name,code'])
            ->when($client, fn ($q) => $q->where('client_id', $client))
            ->latest('updated_at')->orderByDesc('id')
            ->get()
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'client' => ['id' => $d->client->id, 'name' => $d->client->name],
                'project' => $d->project ? ['name' => $d->project->name, 'code' => $d->project->code] : null,
                'dated_on' => $d->dated_on->toDateString(),
                'cover' => $d->cover,
                'updated_at' => $d->updated_at->toIso8601String(),
            ]);

        return Inertia::render('Documents/Index', [
            'documents' => $documents,
            'clients' => Client::whereIn('id', Document::select('client_id'))->orderBy('name')->get(['id', 'name']),
            'filters' => ['client' => $client],
        ]);
    }

    public function create(Request $request): Response
    {
        $project = $request->filled('project') ? Project::where('code', $request->string('project'))->first() : null;
        $clientId = $project?->client_id ?? (Client::whereKey($request->integer('client'))->value('id'));

        return $this->editor(new Document([
            'client_id' => $clientId,
            'project_id' => $project?->id,
            'title' => '',
            'body' => '',
            'dated_on' => now()->toDateString(),
            'cover' => false,
            'show_address' => true,
        ]));
    }

    public function store(DocumentRequest $request): RedirectResponse
    {
        $document = Document::create($request->document());

        return redirect("/documents/{$document->id}/edit")->with('success', 'Document created.');
    }

    public function show(Document $document): Response
    {
        $document->load(['client:id,name', 'project:id,name,code']);

        return Inertia::render('Documents/Show', [
            'document' => [
                'id' => $document->id,
                'title' => $document->title,
                'subtitle' => $document->subtitle,
                'client' => ['id' => $document->client->id, 'name' => $document->client->name],
                'project' => $document->project ? ['name' => $document->project->name, 'code' => $document->project->code] : null,
                'dated_on' => $document->dated_on->toDateString(),
                'cover' => $document->cover,
                'show_address' => $document->show_address,
                'updated_at' => $document->updated_at->toIso8601String(),
            ],
            'preview_url' => "/documents/{$document->id}/preview",
            'pdf_url' => "/documents/{$document->id}/pdf",
        ]);
    }

    public function edit(Document $document): Response
    {
        return $this->editor($document);
    }

    public function update(DocumentRequest $request, Document $document): RedirectResponse
    {
        $document->update($request->document());

        return redirect("/documents/{$document->id}/edit")->with('success', 'Saved.');
    }

    public function destroy(Document $document): RedirectResponse
    {
        $title = $document->title;
        $document->delete();

        return redirect('/documents')->with('success', "Deleted “{$title}”.");
    }

    public function preview(Document $document, DocumentPdfRenderer $renderer): HttpResponse
    {
        return response($renderer->html($document))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** Preview the editor's unsaved form state; nothing is persisted. */
    public function previewDraft(DocumentRequest $request, DocumentPdfRenderer $renderer): HttpResponse
    {
        $data = $request->document();
        $document = new Document($data);
        $document->setRelation('client', Client::find($data['client_id']));
        $document->setRelation('project', isset($data['project_id']) ? Project::find($data['project_id']) : null);

        return response($renderer->html($document))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** Documents stay editable, so the PDF is always rendered from the saved state. */
    public function pdf(Document $document, DocumentPdfRenderer $renderer): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($document, $renderer) {
                echo $renderer->pdfBytes($document);
            },
            $document->pdfFilename(),
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function editor(Document $document): Response
    {
        return Inertia::render('Documents/Edit', [
            'document' => [
                'id' => $document->id,
                'client_id' => $document->client_id,
                'project_id' => $document->project_id,
                'title' => $document->title,
                'subtitle' => $document->subtitle,
                'body' => $document->body ?? '',
                'dated_on' => $document->dated_on?->toDateString(),
                'cover' => (bool) $document->cover,
                'show_address' => (bool) $document->show_address,
            ],
            'clients' => Client::query()
                ->where(fn ($q) => $q->whereNull('archived_at')->orWhere('id', $document->client_id))
                ->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()
                ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $document->project_id))
                ->orderBy('name')->get(['id', 'name', 'code', 'client_id']),
            'pdf_url' => $document->exists ? "/documents/{$document->id}/pdf" : null,
        ]);
    }
}
