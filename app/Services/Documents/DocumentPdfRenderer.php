<?php

namespace App\Services\Documents;

use App\Models\BusinessProfile;
use App\Models\Document;
use App\Support\DocumentLocale;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Traits\Localizable;
use Spatie\Browsershot\Browsershot;

/**
 * Renders a free-form document in the sheet design. Documents stay editable,
 * so the PDF is rendered fresh on every request and never cached.
 */
class DocumentPdfRenderer
{
    use Localizable;

    /** Render to HTML (the in-app preview and the PDF). Works for unsaved models too. */
    public function html(Document $document): string
    {
        if ($document->exists) {
            $document->loadMissing(['client', 'project']);
        }

        return $this->withLocale($document->client?->locale ?? DocumentLocale::DEFAULT, fn () => View::make('documents.document', [
            'doc' => $document,
            'profile' => BusinessProfile::current(),
        ])->render());
    }

    public function pdfBytes(Document $document): string
    {
        return $this->browsershot($document)->pdf();
    }

    // Same settings as EstimatePdfRenderer/InvoicePdfRenderer (see there for why).
    private function browsershot(Document $document): Browsershot
    {
        $shot = Browsershot::html($this->html($document))
            ->format('A4')
            ->showBackground()
            ->margins(0, 0, 0, 0)
            ->emulateMedia('print')
            ->setDelay(150)
            ->noSandbox();

        if ($path = config('services.browsershot.chrome_path')) {
            $shot->setChromePath($path);
        }

        return $shot;
    }
}
