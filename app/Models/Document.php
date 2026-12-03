<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A free-form markdown document for a client, rendered to a PDF in the sheet design. */
class Document extends Model
{
    use HasFactory;

    protected $fillable = ['client_id', 'project_id', 'title', 'subtitle', 'body', 'dated_on', 'cover', 'show_address'];

    protected $casts = [
        'dated_on' => 'date',
        'cover' => 'boolean',
        'show_address' => 'boolean',
    ];

    protected $attributes = ['body' => '', 'cover' => false, 'show_address' => true];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** "Diluno-GmbH-Konzept-Relaunch.pdf": same business prefix as invoices/estimates. */
    public function pdfFilename(): string
    {
        $prefix = BusinessProfile::current()->filenameSlug();
        $title = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii((string) $this->title, 'de')), '-') ?: 'Dokument';

        return ($prefix !== '' ? "{$prefix}-" : '')."{$title}.pdf";
    }
}
