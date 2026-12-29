<?php

namespace App\Http\Controllers;

use App\Http\Requests\DraftEstimateRequest;
use App\Http\Requests\StoreEstimateRequest;
use App\Http\Requests\UpdateEstimateRequest;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Models\Project;
use App\Models\VatRate;
use App\Services\Estimating\EstimateBuilder;
use App\Services\Estimating\EstimateDrafter;
use App\Services\Estimating\EstimateLifecycle;
use App\Services\Estimating\EstimatePdfRenderer;
use App\Support\EstimateProjections;
use App\Support\EstimateScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class EstimateController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->string('filter', 'all')->toString();
        $search = $request->string('q')->toString() ?: null;

        return Inertia::render('Estimates/Index', [
            'estimates' => EstimateProjections::index($filter, $search),
            'stats' => EstimateProjections::stats(),
            'counts' => [
                'all' => Estimate::count(),
                'draft' => Estimate::where('status', 'draft')->count(),
                'sent' => Estimate::where('status', 'sent')->count(),
                'accepted' => Estimate::where('status', 'accepted')->count(),
                'declined' => Estimate::where('status', 'declined')->count(),
                'expired' => Estimate::where('status', 'sent')->whereDate('valid_until', '<', now()->toDateString())->count(),
            ],
            'filters' => ['filter' => $filter, 'q' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Estimates/Create', [
            'clients' => Client::active()->with('contacts')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Client $c) => [
                    'id' => $c->id, 'name' => $c->name,
                    'contacts' => $c->contacts->map(fn (Contact $ct) => [
                        'id' => $ct->id, 'name' => $ct->name, 'email' => $ct->email,
                        'role' => $ct->role, 'is_default' => $ct->is_default,
                    ])->values(),
                ])->values(),
            'projects' => Project::active()->orderBy('name')->get(['id', 'name', 'client_id', 'rate_rappen'])
                ->map(fn (Project $p) => [
                    'id' => $p->id, 'name' => $p->name, 'client_id' => $p->client_id,
                    'rate' => round(($p->rate_rappen ?? 0) / 100, 2),
                ])->values(),
            'vat_rates' => VatRate::catalogForFrontend(),
        ]);
    }

    /**
     * Draft line items from a prose brief. Returns a proposal for the create
     * form to fill in — nothing is persisted until the user saves.
     */
    public function draft(DraftEstimateRequest $request, EstimateDrafter $drafter): JsonResponse
    {
        $data = $request->validated();

        try {
            $draft = $drafter->draft(
                brief: $data['brief'],
                client: Client::findOrFail($data['client_id']),
                project: isset($data['project_id']) ? Project::find($data['project_id']) : null,
            );
        } catch (\Throwable $e) {
            Log::error('Estimate drafting failed', ['exception' => $e]);

            return response()->json(['message' => 'Could not draft this estimate: '.$e->getMessage()], 422);
        }

        return response()->json($draft);
    }

    public function store(StoreEstimateRequest $request, EstimateBuilder $builder): RedirectResponse
    {
        $data = $request->validated();
        $client = Client::findOrFail($data['client_id']);
        $project = isset($data['project_id']) ? Project::find($data['project_id']) : null;

        $estimate = $builder->createDraft(
            client: $client,
            project: $project,
            lines: $data['lines'] ?? [],
            notes: $data['notes'] ?? null,
            title: $data['title'] ?? null,
            recipients: $data['recipients'] ?? null,
            sections: $data['sections'] ?? null,
            assumptions: $data['assumptions'] ?? null,
        );

        return redirect("/estimates/{$estimate->number}")->with('success', "Draft {$estimate->number} created.");
    }

    public function show(Estimate $estimate): Response
    {
        $estimate->load([
            'client', 'project',
            'lines' => fn ($q) => $q->orderBy('sort_order'),
            'events' => fn ($q) => $q->orderByDesc('occurred_at'),
            'convertedInvoice:id,number',
        ]);

        return Inertia::render('Estimates/Show', [
            'estimate' => EstimateProjections::detail($estimate),
            'events' => $estimate->events->map(fn ($e) => [
                'kind' => $e->kind,
                'occurred_at' => $e->occurred_at->toIso8601String(),
                'payload' => $e->payload,
            ]),
            'preview_url' => "/estimates/{$estimate->number}/preview",
            'pdf_url' => "/estimates/{$estimate->number}/pdf",
        ]);
    }

    public function edit(Estimate $estimate): RedirectResponse|Response
    {
        if ($estimate->status !== 'draft') {
            return redirect("/estimates/{$estimate->number}")->with('error', 'Only draft estimates can be edited.');
        }

        $estimate->load(['sections', 'lines' => fn ($q) => $q->orderBy('sort_order')]);

        return Inertia::render('Estimates/Edit', [
            'estimate' => [
                'id' => $estimate->id,
                'number' => $estimate->number,
                'client_id' => $estimate->client_id,
                'project_id' => $estimate->project_id,
                'title' => $estimate->title,
                'locale' => $estimate->locale,
                'notes' => $estimate->notes,
                'assumptions' => $estimate->assumptions ?? [],
                'tax_date' => ($estimate->issued_on ?? $estimate->created_at)?->toDateString(),
                'recipients' => $estimate->recipients ?? [],
                'sections' => collect(EstimateScope::groups($estimate))->map(fn (array $g) => [
                    'label' => $g['section']?->label,
                    'title' => $g['section']?->title,
                    'lines' => $g['lines']->map(fn (EstimateLine $l) => [
                        'title' => $l->title,
                        'description' => $l->description,
                        'hours' => (float) $l->hours,
                        'rate' => round($l->rate_rappen / 100, 2),
                    ])->values(),
                ])->values(),
            ],
            'clients' => Client::active()->with('contacts')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Client $c) => [
                    'id' => $c->id, 'name' => $c->name,
                    'contacts' => $c->contacts->map(fn (Contact $ct) => [
                        'id' => $ct->id, 'name' => $ct->name, 'email' => $ct->email,
                        'role' => $ct->role, 'is_default' => $ct->is_default,
                    ])->values(),
                ])->values(),
            'projects' => Project::active()->orderBy('name')->get(['id', 'name', 'client_id', 'rate_rappen'])
                ->map(fn (Project $p) => [
                    'id' => $p->id, 'name' => $p->name, 'client_id' => $p->client_id,
                    'rate' => round(($p->rate_rappen ?? 0) / 100, 2),
                ])->values(),
            'vat_rates' => VatRate::catalogForFrontend(),
        ]);
    }

    public function preview(Estimate $estimate, EstimatePdfRenderer $renderer): HttpResponse
    {
        return response($renderer->html($estimate))->header('Content-Type', 'text/html');
    }

    public function update(UpdateEstimateRequest $request, Estimate $estimate, EstimateBuilder $builder): RedirectResponse
    {
        $builder->updateDraft($estimate, $request->validated());

        return redirect("/estimates/{$estimate->number}")->with('success', 'Draft updated.');
    }

    public function send(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->send($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            return back()->with('error', "Could not send estimate {$estimate->number}: {$e->getMessage()}");
        } catch (\Throwable $e) {
            Log::error('Estimate send failed.', ['estimate_id' => $estimate->id, 'exception' => $e]);

            return back()->with('error', "Could not email estimate {$estimate->number}. Please check mail settings and try again.");
        }

        return back()->with('success', "Estimate {$estimate->number} sent.");
    }

    public function destroy(Estimate $estimate): RedirectResponse
    {
        if (! $estimate->isDeletable()) {
            return back()->with('error', "Estimate {$estimate->number} was accepted and cannot be deleted.");
        }

        $number = $estimate->number;

        if ($estimate->pdf_path && Storage::disk('local')->exists($estimate->pdf_path)) {
            Storage::disk('local')->delete($estimate->pdf_path);
        }

        // Lines/events cascade; a linked converted invoice is untouched (link clears via FK).
        $estimate->delete();

        return redirect('/estimates')->with('success', "Estimate {$number} deleted.");
    }

    public function markSent(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->markSent($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Estimate {$estimate->number} marked as sent.");
    }

    public function accept(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->accept($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Estimate {$estimate->number} accepted.");
    }

    public function decline(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->decline($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Estimate {$estimate->number} declined.");
    }

    public function reopen(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->reopen($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Estimate {$estimate->number} reopened.");
    }

    public function convert(Estimate $estimate, EstimateLifecycle $lifecycle): RedirectResponse
    {
        try {
            $invoice = $lifecycle->convertToInvoice($estimate);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect("/invoices/{$invoice->number}")
            ->with('success', "Invoice {$invoice->number} created from estimate {$estimate->number}.");
    }

    public function pdf(Estimate $estimate, EstimatePdfRenderer $renderer): \Symfony\Component\HttpFoundation\Response
    {
        $headers = ['Content-Type' => 'application/pdf'];

        // A sent estimate is the document the client received: serve the PDF frozen
        // at send time. Drafts (and estimates marked sent by hand) render live.
        if ($estimate->status !== 'draft' && $estimate->pdf_path && Storage::disk('local')->exists($estimate->pdf_path)) {
            return Storage::disk('local')->download($estimate->pdf_path, $estimate->pdfFilename(), $headers);
        }

        return response()->streamDownload(
            function () use ($estimate, $renderer) {
                echo $renderer->pdfBytes($estimate);
            },
            $estimate->pdfFilename(),
            $headers,
        );
    }
}
