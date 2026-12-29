<?php

use App\Http\Controllers\BankController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DropboxController;
use App\Http\Controllers\EntryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectNoteController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RecurringInvoiceController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimerController;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/overview');

    Route::get('/overview', OverviewController::class)->name('overview');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::get('/projects/{project:code}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project:code}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('/projects/{project:code}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::post('/projects/{project:code}/unarchive', [ProjectController::class, 'unarchive'])->name('projects.unarchive');
    Route::post('/projects/{project:code}/pin', [ProjectController::class, 'pin'])->name('projects.pin');
    Route::post('/projects/{project:code}/unpin', [ProjectController::class, 'unpin'])->name('projects.unpin');

    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/reorder', [TaskController::class, 'reorder'])->name('tasks.reorder');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');

    Route::post('/projects/{project:code}/notes', [ProjectNoteController::class, 'store'])->name('project-notes.store');
    Route::patch('/project-notes/{projectNote}', [ProjectNoteController::class, 'update'])->name('project-notes.update');
    Route::delete('/project-notes/{projectNote}', [ProjectNoteController::class, 'destroy'])->name('project-notes.destroy');

    Route::get('/timer', [TimerController::class, 'show'])->name('timer.show');
    Route::post('/timer/start', [TimerController::class, 'start'])->name('timer.start');
    Route::post('/timer/stop', [TimerController::class, 'stop'])->name('timer.stop');
    Route::post('/timer/switch', [TimerController::class, 'switch'])->name('timer.switch');
    Route::post('/timer/discard', [TimerController::class, 'discard'])->name('timer.discard');

    Route::post('/entries', [EntryController::class, 'store'])->name('entries.store');
    Route::patch('/entries/{entry}', [EntryController::class, 'update'])->name('entries.update');
    Route::delete('/entries/{entry}', [EntryController::class, 'destroy'])->name('entries.destroy');

    Route::resource('clients', ClientController::class);

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/new', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/export', [InvoiceController::class, 'exportPaid'])->name('invoices.export');

    Route::get('/invoices/{invoice:number}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice:number}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::get('/invoices/{invoice:number}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
    Route::get('/invoices/{invoice:number}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::patch('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    Route::post('/invoices/{invoice}/mark-sent', [InvoiceController::class, 'markSent'])->name('invoices.mark-sent');
    Route::post('/invoices/{invoice}/paid', [InvoiceController::class, 'markPaid'])->name('invoices.paid');
    Route::post('/invoices/{invoice}/reopen', [InvoiceController::class, 'reopen'])->name('invoices.reopen');
    Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::post('/invoices/{invoice}/pause-reminders', [InvoiceController::class, 'pauseReminders'])->name('invoices.pause-reminders');
    Route::post('/invoices/{invoice}/resume-reminders', [InvoiceController::class, 'resumeReminders'])->name('invoices.resume-reminders');
    Route::post('/invoices/{invoice}/remind', [InvoiceController::class, 'remind'])->name('invoices.remind');
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

    Route::get('/estimates', [EstimateController::class, 'index'])->name('estimates.index');
    Route::get('/estimates/new', [EstimateController::class, 'create'])->name('estimates.create');
    Route::post('/estimates/draft', [EstimateController::class, 'draft'])->name('estimates.draft');
    Route::post('/estimates', [EstimateController::class, 'store'])->name('estimates.store');

    Route::get('/estimates/{estimate:number}', [EstimateController::class, 'show'])->name('estimates.show');
    Route::get('/estimates/{estimate:number}/edit', [EstimateController::class, 'edit'])->name('estimates.edit');
    Route::get('/estimates/{estimate:number}/preview', [EstimateController::class, 'preview'])->name('estimates.preview');
    Route::get('/estimates/{estimate:number}/pdf', [EstimateController::class, 'pdf'])->name('estimates.pdf');
    Route::patch('/estimates/{estimate}', [EstimateController::class, 'update'])->name('estimates.update');
    Route::post('/estimates/{estimate}/send', [EstimateController::class, 'send'])->name('estimates.send');
    Route::post('/estimates/{estimate}/mark-sent', [EstimateController::class, 'markSent'])->name('estimates.mark-sent');
    Route::post('/estimates/{estimate}/accept', [EstimateController::class, 'accept'])->name('estimates.accept');
    Route::post('/estimates/{estimate}/decline', [EstimateController::class, 'decline'])->name('estimates.decline');
    Route::post('/estimates/{estimate}/reopen', [EstimateController::class, 'reopen'])->name('estimates.reopen');
    Route::post('/estimates/{estimate}/convert', [EstimateController::class, 'convert'])->name('estimates.convert');
    Route::delete('/estimates/{estimate}', [EstimateController::class, 'destroy'])->name('estimates.destroy');

    // Documents: free-form markdown documents for a client, downloaded as PDF.
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documents/new', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('/documents/preview', [DocumentController::class, 'previewDraft'])->name('documents.preview-draft');
    Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->whereNumber('document')->name('documents.show');
    Route::get('/documents/{document}/edit', [DocumentController::class, 'edit'])->whereNumber('document')->name('documents.edit');
    Route::get('/documents/{document}/preview', [DocumentController::class, 'preview'])->whereNumber('document')->name('documents.preview');
    Route::get('/documents/{document}/pdf', [DocumentController::class, 'pdf'])->whereNumber('document')->name('documents.pdf');
    Route::patch('/documents/{document}', [DocumentController::class, 'update'])->whereNumber('document')->name('documents.update');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->whereNumber('document')->name('documents.destroy');

    Route::get('/recurring-invoices', [RecurringInvoiceController::class, 'index'])->name('recurring.index');
    Route::get('/recurring-invoices/new', [RecurringInvoiceController::class, 'create'])->name('recurring.create');
    Route::post('/recurring-invoices', [RecurringInvoiceController::class, 'store'])->name('recurring.store');
    Route::get('/recurring-invoices/{recurringInvoice}/edit', [RecurringInvoiceController::class, 'edit'])->name('recurring.edit');
    Route::patch('/recurring-invoices/{recurringInvoice}', [RecurringInvoiceController::class, 'update'])->name('recurring.update');
    Route::post('/recurring-invoices/{recurringInvoice}/pause', [RecurringInvoiceController::class, 'pause'])->name('recurring.pause');
    Route::post('/recurring-invoices/{recurringInvoice}/resume', [RecurringInvoiceController::class, 'resume'])->name('recurring.resume');
    Route::post('/recurring-invoices/{recurringInvoice}/run', [RecurringInvoiceController::class, 'run'])->name('recurring.run');
    Route::delete('/recurring-invoices/{recurringInvoice}', [RecurringInvoiceController::class, 'destroy'])->name('recurring.destroy');

    Route::get('/bank', [BankController::class, 'index'])->name('bank.index');
    Route::post('/bank/statements', [BankController::class, 'upload'])->name('bank.upload');
    Route::post('/bank/match', [BankController::class, 'runMatching'])->name('bank.match');
    Route::post('/bank/lines/{line}/match', [BankController::class, 'match'])->name('bank.lines.match');
    Route::post('/bank/lines/{line}/unmatch', [BankController::class, 'unmatch'])->name('bank.lines.unmatch');
    Route::post('/bank/lines/{line}/ignore', [BankController::class, 'ignore'])->name('bank.lines.ignore');
    Route::patch('/bank/lines/{line}/note', [BankController::class, 'note'])->name('bank.lines.note');
    Route::post('/bank/lines/{line}/number', [BankController::class, 'numberLine'])->name('bank.lines.number');
    Route::post('/bank/lines/{line}/no-receipt', [BankController::class, 'noReceipt'])->name('bank.lines.no-receipt');
    Route::post('/bank/receipts/{receipt}/match', [BankController::class, 'matchReceipt'])->name('bank.receipts.match');
    Route::post('/bank/receipts/{receipt}/unmatch', [BankController::class, 'unmatchReceipt'])->name('bank.receipts.unmatch');
    Route::post('/bank/months/{month}/confirm', [BankController::class, 'confirmConfident'])->name('bank.months.confirm');
    Route::post('/bank/quarters/{quarter}/camt', [BankController::class, 'writeCamt'])->name('bank.quarters.camt');
    Route::post('/bank/months/{month}/list', [BankController::class, 'writeList'])->name('bank.months.list');
    Route::post('/bank/months/{month}/number', [BankController::class, 'numberMonth'])->name('bank.months.number');
    Route::post('/bank/receipts/{receipt}/number', [BankController::class, 'numberReceipt'])->name('bank.receipts.number');
    Route::post('/bank/receipts/{receipt}/unnumber', [BankController::class, 'unnumberReceipt'])->name('bank.receipts.unnumber');
    Route::post('/bank/bills/{statement}/dissolve', [BankController::class, 'dissolveBill'])->name('bank.bills.dissolve');

    Route::get('/vendor-logos/{domain}', [ReceiptController::class, 'logo'])->where('domain', '[a-z0-9.-]+')->name('vendor-logos.show');
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
    Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store');
    Route::post('/receipts/check-inbox', [ReceiptController::class, 'checkInbox'])->name('receipts.check-inbox');
    Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    Route::get('/receipts/{receipt}/file', [ReceiptController::class, 'file'])->name('receipts.file');
    Route::patch('/receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update');
    Route::post('/receipts/{receipt}/not-duplicate', [ReceiptController::class, 'notDuplicate'])->name('receipts.not-duplicate');
    Route::post('/receipts/{receipt}/extract', [ReceiptController::class, 'extract'])->name('receipts.extract');
    Route::post('/receipts/{receipt}/file', [ReceiptController::class, 'refile'])->name('receipts.refile');
    Route::delete('/receipts/{receipt}', [ReceiptController::class, 'destroy'])->name('receipts.destroy');

    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::patch('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');

    Route::get('/settings/dropbox/connect', [DropboxController::class, 'connect'])->name('settings.dropbox.connect');
    Route::get('/settings/dropbox/callback', [DropboxController::class, 'callback'])->name('settings.dropbox.callback');
    Route::post('/settings/dropbox/disconnect', [DropboxController::class, 'disconnect'])->name('settings.dropbox.disconnect');

    Route::post('/settings/standing-documents', [SettingsController::class, 'storeStandingDocument'])->name('settings.standing.store');
    Route::delete('/settings/standing-documents/{document}', [SettingsController::class, 'destroyStandingDocument'])->name('settings.standing.destroy');

    Route::get('/settings/vat-rates', [\App\Http\Controllers\VatRateController::class, 'index'])->name('vat-rates.index');
    Route::post('/settings/vat-rates', [\App\Http\Controllers\VatRateController::class, 'store'])->name('vat-rates.store');
    Route::patch('/settings/vat-rates/{vatRate}', [\App\Http\Controllers\VatRateController::class, 'update'])->name('vat-rates.update');
    Route::delete('/settings/vat-rates/{vatRate}', [\App\Http\Controllers\VatRateController::class, 'destroy'])->name('vat-rates.destroy');

    Route::get('/api/search', SearchController::class)->name('api.search');

    // The Breeze profile page is gone; account settings live on the Settings page.
    // GET only (Route::redirect would answer every verb, DELETE included).
    Route::get('/profile', RedirectController::class)
        ->defaults('destination', '/settings')->defaults('status', 302)
        ->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
