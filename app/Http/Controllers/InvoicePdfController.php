<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class InvoicePdfController extends Controller
{
    public function download(Invoice $invoice): Response
    {
        [$pdf, $filename] = $this->buildPdf($invoice);

        return $pdf->download($filename);
    }

    public function stream(Invoice $invoice): Response
    {
        [$pdf, $filename] = $this->buildPdf($invoice);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    public function printView(Invoice $invoice): View
    {
        $invoice->load(['senderProfile', 'client', 'project', 'parentInvoice', 'items']);

        return view('pdf.invoice', [
            'invoice' => $invoice,
            'logoDataUri' => $this->toDataUri($invoice->senderProfile?->logo_path),
            'signatureDataUri' => $this->toDataUri($invoice->senderProfile?->signature_path),
            'isBrowserPrint' => true,
        ]);
    }

    /**
     * @return array{0: \Barryvdh\DomPDF\PDF, 1: string}
     */
    protected function buildPdf(Invoice $invoice): array
    {
        $invoice->load(['senderProfile', 'client', 'project', 'parentInvoice', 'items']);

        $logoDataUri = $this->toDataUri($invoice->senderProfile?->logo_path);
        $signatureDataUri = $this->toDataUri($invoice->senderProfile?->signature_path);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'logoDataUri' => $logoDataUri,
            'signatureDataUri' => $signatureDataUri,
        ])->setPaper('a4');

        return [$pdf, $this->buildFilename($invoice)];
    }

    protected function buildFilename(Invoice $invoice): string
    {
        $clientName = $this->sanitizeSegment($invoice->client?->name ?? 'Client');
        $billingMonth = $this->sanitizeSegment($invoice->billing_month ?: now()->format('Y-m'));
        $issueDate = $invoice->issue_date?->format('d-m-Y') ?? now()->format('d-m-Y');

        return "Invoice - {$clientName} - {$billingMonth} - {$issueDate}.pdf";
    }

    protected function sanitizeSegment(string $value): string
    {
        return trim(str_replace(['/', '\\'], '-', $value));
    }

    protected function toDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $contents = Storage::disk('public')->get($path);
        $mimeType = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
    }
}
