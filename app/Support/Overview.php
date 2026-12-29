<?php

namespace App\Support;

use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;

/** The start page: what is waiting for the operator, most pressing first. */
class Overview
{
    /** Rows per section; the section links to the full list when there are more. */
    private const LIMIT = 6;

    public static function payload(User $user): array
    {
        $stats = DashboardProjections::stats($user);
        $invoices = InvoiceProjections::stats();
        $unbilled = self::unbilled();

        return [
            'stats' => [
                'week_hours' => $stats['week_hours'],
                'unbilled_amount' => round(array_sum(array_column($unbilled, 'amount')), 2),
                'unbilled_hours' => round(array_sum(array_column($unbilled, 'hours')), 1),
                'outstanding_amount' => $invoices['outstanding'],
                'outstanding_count' => $stats['outstanding_count'],
                'overdue_amount' => $invoices['overdue'],
                'overdue_count' => $invoices['overdue_count'],
            ],
            'invoices' => self::openInvoices(),
            'estimates' => self::openEstimates(),
            'estimates_count' => Estimate::open()->count(),
            'unbilled' => array_slice($unbilled, 0, self::LIMIT),
            'unbilled_count' => count($unbilled),
            'receipts' => self::receipts(),
            'receipts_count' => Receipt::needsAttention()->count(),
            'drafts' => [
                'invoices' => Invoice::where('status', 'draft')->count(),
                'estimates' => Estimate::where('status', 'draft')->count(),
            ],
        ];
    }

    /** Sent and unpaid, by due date, so overdue ones come first. */
    private static function openInvoices(): array
    {
        return Invoice::outstanding()
            ->with('client:id,name')
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'title' => $i->title,
                'client' => $i->client->name,
                'total' => round($i->total_rappen / 100, 2),
                'date' => $i->due_on?->toDateString(),
                'days_left' => self::daysLeft($i->due_on),
            ])->all();
    }

    /** Sent and undecided, by validity, so expired ones come first. */
    private static function openEstimates(): array
    {
        return Estimate::open()
            ->with('client:id,name')
            ->orderByRaw('valid_until IS NULL')->orderBy('valid_until')->orderBy('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Estimate $e) => [
                'id' => $e->id,
                'number' => $e->number,
                'title' => $e->title,
                'client' => $e->client->name,
                'total' => round($e->total_rappen / 100, 2),
                'date' => $e->valid_until?->toDateString(),
                'days_left' => self::daysLeft($e->valid_until),
            ])->all();
    }

    /** Billable time without an invoice, per project, longest waiting first. */
    private static function unbilled(): array
    {
        return TimeEntry::query()
            ->whereNull('time_entries.invoice_id')
            ->where('time_entries.billable', true)
            ->whereNotNull('time_entries.ended_at')
            ->join('projects', 'projects.id', '=', 'time_entries.project_id')
            ->join('clients', 'clients.id', '=', 'projects.client_id')
            ->groupBy('projects.id', 'projects.code', 'projects.name', 'projects.rate_rappen', 'projects.client_id', 'clients.name')
            ->selectRaw('
                projects.id, projects.code, projects.name, projects.rate_rappen, projects.client_id,
                clients.name AS client_name,
                SUM('.EntryDuration::secondsSql('time_entries').') AS secs,
                MIN(time_entries.started_at) AS first_at,
                MAX(time_entries.started_at) AS last_at
            ')
            ->orderBy('first_at')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'project_id' => (int) $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'client_id' => (int) $r->client_id,
                'client' => $r->client_name,
                'hours' => round((int) $r->secs / 3600, 2),
                'amount' => round((int) $r->secs * (int) $r->rate_rappen / 3600 / 100, 2),
                'from' => Carbon::parse($r->first_at)->toDateString(),
                'to' => Carbon::parse($r->last_at)->toDateString(),
            ])->all();
    }

    private static function receipts(): array
    {
        return Receipt::needsAttention()
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Receipt $r) => [
                'id' => $r->id,
                'label' => $r->vendor ?: $r->original_name,
                'reason' => match (true) {
                    $r->extraction_status === 'failed' => 'could not be read',
                    in_array($r->filing_status, ['failed', 'missing'], true) => 'not filed in Dropbox',
                    $r->document_date === null => 'no date found',
                    default => 'check what was read',
                },
            ])->all();
    }

    /** Whole days until $date: 0 on the last day, negative once it has passed. */
    private static function daysLeft(?Carbon $date): ?int
    {
        return $date ? (int) Carbon::today()->diffInDays($date->copy()->startOfDay(), false) : null;
    }
}
