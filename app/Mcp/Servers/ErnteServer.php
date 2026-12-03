<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AcceptEstimate;
use App\Mcp\Tools\ConvertEstimateToInvoice;
use App\Mcp\Tools\CreateDocument;
use App\Mcp\Tools\CreateEstimate;
use App\Mcp\Tools\CreateInvoice;
use App\Mcp\Tools\CreateRecurringInvoice;
use App\Mcp\Tools\DeclineEstimate;
use App\Mcp\Tools\DraftEstimateLines;
use App\Mcp\Tools\GetDocument;
use App\Mcp\Tools\GetEstimate;
use App\Mcp\Tools\GetInvoice;
use App\Mcp\Tools\GetRecurringInvoice;
use App\Mcp\Tools\ListClients;
use App\Mcp\Tools\ListDocuments;
use App\Mcp\Tools\ListEstimates;
use App\Mcp\Tools\ListInvoices;
use App\Mcp\Tools\ListRecurringInvoices;
use App\Mcp\Tools\PauseRecurringInvoice;
use App\Mcp\Tools\ResumeRecurringInvoice;
use App\Mcp\Tools\RunRecurringInvoice;
use App\Mcp\Tools\SendEstimate;
use App\Mcp\Tools\SendInvoice;
use App\Mcp\Tools\UpdateDocument;
use App\Mcp\Tools\UpdateEstimate;
use App\Mcp\Tools\UpdateRecurringInvoice;
use Laravel\Mcp\Server;

class ErnteServer extends Server
{
    protected string $name = 'ernte';

    protected string $version = '1.0.0';

    // List every tool on one page: some clients never follow the tools/list cursor.
    public int $defaultPaginationLength = 50;

    protected string $instructions = <<<'TEXT'
    ernte is a single-operator studio admin app for a Swiss design and development
    studio. This server exposes its estimates ("Offerten"), invoices and documents.

    A typical flow: list_clients to find the client, draft_estimate_lines to turn a
    prose brief into proposed line items, then create_estimate to save it as a draft.
    Show the drafted lines and totals to the operator and get their agreement before
    calling create_estimate — drafting is free, a created estimate is a real record.

    Rates are in Swiss francs per hour and may include centimes; the app computes
    subtotals, VAT and rounding itself, so never try to supply totals.

    send_estimate emails the client and stamps the validity date. It is not
    reversible. Only call it when the operator has asked for that specific estimate
    to be sent, by number.

    Invoices: create_invoice saves a draft, either from explicit lines or from the
    client's unbilled time in a period (from_time_entries). Confirm lines and totals
    with the operator first, as with estimates. send_invoice emails the invoice with
    its QR bill and is not reversible — only call it when the operator asked for that
    specific invoice, by number.

    Recurring invoices are schedules that generate the same lines every period
    (list/get/create/update/pause/resume_recurring_invoice). Creating or editing a
    schedule generates nothing by itself; the daily job generates on the run date.
    Confirm lines, cadence and the first run date with the operator before
    create_recurring_invoice. If auto_send is on, each generated invoice is emailed
    to the client automatically, so only turn it on when the operator asks.
    run_recurring_invoice generates the next invoice immediately (and emails it when
    auto_send is on) — only call it when the operator asked for that schedule to run.

    Documents are free-form texts for a client (concepts, proposals, briefings),
    written in markdown and rendered as a PDF in the studio design; the operator
    downloads and sends them, nothing is emailed. Write in the client's language
    (get_document reports it). A line with only \newpage starts a new page; cover
    adds a title page. Show the operator the text and get their agreement before
    create_document; update_document replaces the body as a whole.
    TEXT;

    protected function boot(): void
    {
        $this->tools[] = new ListClients;
        $this->tools[] = new ListEstimates;
        $this->tools[] = new GetEstimate;
        $this->tools[] = new DraftEstimateLines;
        $this->tools[] = new CreateEstimate;
        $this->tools[] = new UpdateEstimate;
        $this->tools[] = new SendEstimate;
        $this->tools[] = new AcceptEstimate;
        $this->tools[] = new DeclineEstimate;
        $this->tools[] = new ConvertEstimateToInvoice;
        $this->tools[] = new ListInvoices;
        $this->tools[] = new GetInvoice;
        $this->tools[] = new CreateInvoice;
        $this->tools[] = new SendInvoice;
        $this->tools[] = new ListRecurringInvoices;
        $this->tools[] = new GetRecurringInvoice;
        $this->tools[] = new CreateRecurringInvoice;
        $this->tools[] = new UpdateRecurringInvoice;
        $this->tools[] = new PauseRecurringInvoice;
        $this->tools[] = new ResumeRecurringInvoice;
        $this->tools[] = new RunRecurringInvoice;
        $this->tools[] = new ListDocuments;
        $this->tools[] = new GetDocument;
        $this->tools[] = new CreateDocument;
        $this->tools[] = new UpdateDocument;
    }
}
