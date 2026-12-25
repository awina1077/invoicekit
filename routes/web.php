<?php

use App\Http\Controllers\InvoicePdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/invoices/{invoice}/pdf/download', [InvoicePdfController::class, 'download'])->name('invoices.pdf.download');
    Route::get('/invoices/{invoice}/pdf/preview', [InvoicePdfController::class, 'stream'])->name('invoices.pdf.preview');
    Route::get('/invoices/{invoice}/print', [InvoicePdfController::class, 'printView'])->name('invoices.print');
});
