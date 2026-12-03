<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectNote;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Support\Carbon;

class ProjectDetail
{
    public static function payload(Project $project): array
    {
        $project->load('client:id,name,short_code');

        $secs = (int) TimeEntry::query()
            ->where('project_id', $project->id)
            ->selectRaw('COALESCE(SUM('.EntryDuration::secondsSql().'), 0) AS s')
            ->value('s');
        $hours = round($secs / 3600, 2);
        $amount = (int) round($hours * (int) $project->rate_rappen);
        $pct = $project->budget_hours > 0 ? (int) round(($hours / $project->budget_hours) * 100) : 0;
        $band = $pct > 100 ? 'over' : ($pct >= 85 ? 'warn' : 'ok');

        // Unbilled = billable, not yet invoiced time, valued at the project's rate.
        $unbilledSecs = (int) TimeEntry::query()
            ->where('project_id', $project->id)
            ->whereNull('invoice_id')
            ->where('billable', true)
            ->selectRaw('COALESCE(SUM('.EntryDuration::secondsSql().'), 0) AS s')
            ->value('s');

        return [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'status' => $project->status,
                'is_pinned' => (bool) $project->pinned_at,
                'description' => $project->description,
                'billable' => (bool) $project->billable,
                'retainer' => (bool) $project->retainer,
                'rate' => round($project->rate_rappen / 100, 2),
                'budget_hours' => (int) $project->budget_hours,
                'budget_amount' => round($project->budget_amount_rappen / 100, 2),
                'spent_hours' => $hours,
                'spent_amount' => round($amount / 100, 2),
                'pct_hours' => $pct,
                'band' => $band,
                'unbilled_hours' => round($unbilledSecs / 3600, 1),
                'unbilled_amount' => round($unbilledSecs * (int) $project->rate_rappen / 3600 / 100, 2),
                'started_on' => $project->started_on?->toDateString(),
                'deadline_on' => $project->deadline_on?->toDateString(),
                'client' => [
                    'id' => $project->client->id,
                    'name' => $project->client->name,
                ],
            ],
            'tasks' => self::tasks($project),
            'recent_entries' => self::recentEntries($project, limit: 8),
            'notes' => self::notes($project),
            'invoices' => self::invoices($project, limit: 8),
            'documents' => DocumentRows::latest($project->documents()),
            'heatmap' => self::heatmap($project),
            'counts' => [
                'entries' => TimeEntry::where('project_id', $project->id)->count(),
                'tasks' => Task::where('project_id', $project->id)->count(),
                'notes' => ProjectNote::where('project_id', $project->id)->count(),
                'documents' => $project->documents()->count(),
            ],
        ];
    }

    private static function tasks(Project $project): array
    {
        $tasks = Task::where('project_id', $project->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $spent = TimeEntry::query()
            ->where('project_id', $project->id)
            ->whereNotNull('task_id')
            ->selectRaw('
                task_id,
                COALESCE(SUM('.EntryDuration::secondsSql().'), 0) AS s
            ')
            ->groupBy('task_id')
            ->pluck('s', 'task_id');

        return $tasks->map(fn (Task $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'done' => (bool) $t->done,
            'budget_hours' => (int) ($t->budget_hours ?? 0),
            'spent_hours' => round(((int) ($spent[$t->id] ?? 0)) / 3600, 2),
            'sort_order' => (int) $t->sort_order,
        ])->all();
    }

    private static function recentEntries(Project $project, int $limit): array
    {
        return TimeEntry::query()
            ->where('project_id', $project->id)
            ->with('task:id,name')
            ->orderByDesc('started_at')
            ->limit($limit)
            ->get()
            ->map(fn (TimeEntry $e) => [
                'id' => $e->id,
                'description' => $e->description,
                'task_name' => $e->task?->name,
                'started_at' => $e->started_at->toIso8601String(),
                'ended_at' => $e->ended_at?->toIso8601String(),
                'duration_seconds' => $e->duration_seconds,
                'billable' => (bool) $e->billable,
                'running' => $e->ended_at === null,
            ])
            ->all();
    }

    /**
     * Latest invoices that concern this project: created for it, or billing
     * some of its time (a client-wide invoice can cover several projects, so
     * hours and total are the whole invoice's).
     */
    private static function invoices(Project $project, int $limit): array
    {
        return Invoice::query()
            ->where(fn ($q) => $q
                ->where('project_id', $project->id)
                ->orWhereHas('timeEntries', fn ($e) => $e->where('project_id', $project->id)))
            ->with('lines:id,invoice_id,hours')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'status' => $invoice->status,
                'overdue' => $invoice->overdue,
                'issued_on' => $invoice->issued_on?->toDateString(),
                'due_on' => $invoice->due_on?->toDateString(),
                'hours' => round((float) $invoice->lines->sum('hours'), 1),
                'total' => round($invoice->total_rappen / 100, 2),
                'url' => "/invoices/{$invoice->number}",
            ])
            ->all();
    }

    private static function notes(Project $project): array
    {
        return $project->notes()
            ->get()
            ->map(fn (ProjectNote $n) => [
                'id' => $n->id,
                'body' => $n->body,
                'body_html' => Markdown::toHtml($n->body),
                'created_at' => $n->created_at->toIso8601String(),
                'edited' => $n->updated_at->gt($n->created_at),
            ])
            ->all();
    }

    /** 60 cells, hours/day, oldest → newest (today is the last cell). */
    private static function heatmap(Project $project): array
    {
        $start = Carbon::today()->subDays(59);

        $byDay = TimeEntry::query()
            ->where('project_id', $project->id)
            ->where('started_at', '>=', $start)
            ->selectRaw('
                DATE(started_at) AS day,
                SUM('.EntryDuration::secondsSql().') AS s
            ')
            ->groupBy('day')
            ->pluck('s', 'day');

        $cells = [];
        for ($i = 0; $i < 60; $i++) {
            $key = $start->copy()->addDays($i)->toDateString();
            $cells[] = round(((int) ($byDay[$key] ?? 0)) / 3600, 1);
        }

        return $cells;
    }
}
