<?php

namespace App\Support;

use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\TimeEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The latest day anything happened for a project or client: time logged, or an invoice
 * or estimate issued (drafts count from the day they were created). Used to order the
 * web lists, since `updated_at` only moves when the record itself is edited.
 */
class LastActivity
{
    /** @return Collection<int, string> project id => Y-m-d */
    public static function byProject(): Collection
    {
        return self::latest(
            TimeEntry::query()->selectRaw('project_id AS id, DATE(MAX(started_at)) AS day')->groupBy('project_id'),
            self::documents(Invoice::query(), 'project_id'),
            self::documents(Estimate::query(), 'project_id'),
        );
    }

    /** @return Collection<int, string> client id => Y-m-d */
    public static function byClient(): Collection
    {
        return self::latest(
            TimeEntry::query()
                ->join('projects', 'projects.id', '=', 'time_entries.project_id')
                ->selectRaw('projects.client_id AS id, DATE(MAX(time_entries.started_at)) AS day')
                ->groupBy('projects.client_id'),
            self::documents(Invoice::query(), 'client_id'),
            self::documents(Estimate::query(), 'client_id'),
        );
    }

    /**
     * Adds `last_activity_on` and `added_on` to list rows and puts the most recent first.
     * A row without any activity takes the place of the day it was added; ties go by name.
     *
     * @param  Collection<int, array>  $rows
     * @param  Collection<int, string>  $activity
     * @param  Collection<int, mixed>  $createdAt  id => created_at
     */
    public static function order(Collection $rows, Collection $activity, Collection $createdAt): Collection
    {
        return $rows
            ->map(fn (array $row) => [
                ...$row,
                'last_activity_on' => $activity->get($row['id']),
                'added_on' => $createdAt->get($row['id']) ? Carbon::parse($createdAt->get($row['id']))->toDateString() : null,
            ])
            ->sort(fn (array $a, array $b) => [$b['last_activity_on'] ?? $b['added_on'] ?? '', mb_strtolower($a['name'])]
                <=> [$a['last_activity_on'] ?? $a['added_on'] ?? '', mb_strtolower($b['name'])])
            ->values();
    }

    private static function documents($query, string $key)
    {
        return $query->whereNotNull($key)
            ->selectRaw("{$key} AS id, MAX(COALESCE(issued_on, DATE(created_at))) AS day")
            ->groupBy($key);
    }

    private static function latest(...$queries): Collection
    {
        $today = Carbon::today()->toDateString();
        $latest = [];

        foreach ($queries as $query) {
            foreach ($query->toBase()->get() as $row) {
                // A document dated ahead was still worked on today at the latest.
                $latest[$row->id] = max($latest[$row->id] ?? '', min(substr((string) $row->day, 0, 10), $today));
            }
        }

        return collect($latest);
    }
}
