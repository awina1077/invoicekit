<?php

namespace App\Mail;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RecurringInvoiceDraftReminder extends Mailable
{
    use Queueable, SerializesModels;

    public string $clientName;

    public string $editUrl;

    public function __construct(public Invoice $invoice)
    {
        $this->invoice->loadMissing(['client', 'senderProfile']);
        $this->clientName = $this->invoice->client?->name ?? 'Klien';
        $this->editUrl = InvoiceResource::getUrl('edit', ['record' => $this->invoice]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pengingat: Draft Invoice Bulanan — {$this->clientName} ({$this->invoice->billing_month})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.recurring-draft-reminder',
        );
    }
}
