<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** Validation for document fields, shared by the web form and the MCP tools. */
final class DocumentInputRules
{
    /** All fields; the project must belong to the given client. */
    public static function create(mixed $clientId): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('client_id', $clientId)],
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:200000'],
            'dated_on' => ['required', 'date'],
            'cover' => ['boolean'],
            'show_address' => ['boolean'],
        ];
    }

    /** Any subset of the fields; present ones follow the create rules. */
    public static function update(mixed $clientId): array
    {
        return array_map(
            fn (array $rules) => ['sometimes', ...array_values(array_diff($rules, ['required']))],
            self::create($clientId),
        );
    }
}
