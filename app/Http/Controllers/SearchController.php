<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim($request->string('q')->toString());
        $type = $request->string('type')->toString();
        $allowed = ['project', 'client', 'invoice', 'document'];
        $type = in_array($type, $allowed, true) ? $type : null;

        $results = collect();

        if (! $type || $type === 'project') {
            $results = $results->merge($this->projects($query, $type ? 8 : 4));
        }

        if (! $type || $type === 'client') {
            $results = $results->merge($this->clients($query, $type ? 8 : 2));
        }

        if (! $type || $type === 'invoice') {
            $results = $results->merge($this->invoices($query, $type ? 8 : 4));
        }

        if ($type === 'document') {
            return response()->json($this->documents($query, 8));
        }

        // Notes and documents only join a typed, unfiltered search, and get room among the 8 rows.
        $notes = (! $type && $query !== '') ? $this->notes($query, 2) : [];
        $documents = (! $type && $query !== '') ? $this->documents($query, 2) : [];
        $reserved = count($notes) + count($documents);

        return response()->json($results->take(8 - $reserved)->merge($documents)->merge($notes)->values());
    }

    private function projects(string $query, int $limit): array
    {
        return Project::query()
            ->with('client:id,name')
            ->when($query !== '', fn ($q) => $q->where(function ($w) use ($query) {
                $w->where('projects.name', 'like', "%{$query}%")
                    ->orWhere('projects.code', 'like', "%{$query}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$query}%"));
            }))
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (Project $project) => [
                'type' => 'project',
                'id' => $project->id,
                'label' => $project->name,
                'sublabel' => "{$project->code} · {$project->client->name}",
                'url' => "/projects/{$project->code}",
            ])
            ->all();
    }

    private function clients(string $query, int $limit): array
    {
        return Client::query()
            ->with('contacts')
            ->when($query !== '', fn ($q) => $q->where(function ($w) use ($query) {
                $w->where('name', 'like', "%{$query}%")
                    ->orWhere('short_code', 'like', "%{$query}%")
                    ->orWhereHas('contacts', fn ($c) => $c->where('name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%"));
            }))
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(function (Client $client) {
                $contact = $client->defaultRecipients()[0] ?? null;

                return [
                    'type' => 'client',
                    'id' => $client->id,
                    'label' => $client->name,
                    'sublabel' => $contact ? trim(implode(' · ', array_filter([$contact['name'], $contact['email']]))) : '',
                    'url' => "/clients/{$client->id}",
                ];
            })
            ->all();
    }

    private function invoices(string $query, int $limit): array
    {
        return Invoice::query()
            ->with('client:id,name')
            ->when($query !== '', fn ($q) => $q->where(function ($w) use ($query) {
                $w->where('number', 'like', "%{$query}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$query}%"));
            }))
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'type' => 'invoice',
                'id' => $invoice->id,
                'label' => "#{$invoice->number}",
                'sublabel' => "{$invoice->client->name} · {$invoice->status}",
                'url' => "/invoices/{$invoice->number}",
            ])
            ->all();
    }

    private function documents(string $query, int $limit): array
    {
        return Document::query()
            ->with(['client:id,name', 'project:id,name'])
            ->when($query !== '', fn ($q) => $q->where(function ($w) use ($query) {
                $w->where('title', 'like', "%{$query}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$query}%"));
            }))
            ->latest('updated_at')->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Document $document) => [
                'type' => 'document',
                'id' => $document->id,
                'label' => $document->title,
                'sublabel' => implode(' · ', array_filter([$document->client->name, $document->project?->name])),
                'url' => "/documents/{$document->id}",
            ])
            ->all();
    }

    private function notes(string $query, int $limit): array
    {
        return ProjectNote::query()
            ->with('project:id,name,code')
            ->where('body', 'like', "%{$query}%")
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function (ProjectNote $note) use ($query) {
                $body = Str::squish($note->body);

                return [
                    'type' => 'note',
                    'id' => $note->id,
                    'label' => $note->project->name,
                    'sublabel' => Str::excerpt($body, $query, ['radius' => 40]) ?? Str::limit($body, 80),
                    'url' => "/projects/{$note->project->code}#note-{$note->id}",
                ];
            })
            ->all();
    }
}
