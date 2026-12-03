<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create, update and preview a document (same fields everywhere). */
class DocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    } // single-user app

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('client_id', $this->input('client_id'))],
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:200000'],
            'dated_on' => ['required', 'date'],
            'cover' => ['boolean'],
            'show_address' => ['boolean'],
        ];
    }

    /** Validated attributes; a blank body arrives as null (ConvertEmptyStringsToNull) but the column is NOT NULL. */
    public function document(): array
    {
        $data = $this->validated();
        $data['body'] ??= '';

        return $data;
    }
}
