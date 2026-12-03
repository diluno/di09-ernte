<?php

namespace App\Http\Requests;

use App\Support\DocumentInputRules;
use Illuminate\Foundation\Http\FormRequest;

/** Create, update and preview a document (same fields everywhere). */
class DocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    } // single-user app

    public function rules(): array
    {
        return DocumentInputRules::create($this->input('client_id'));
    }

    /** Validated attributes; a blank body arrives as null (ConvertEmptyStringsToNull) but the column is NOT NULL. */
    public function document(): array
    {
        $data = $this->validated();
        $data['body'] ??= '';

        return $data;
    }
}
