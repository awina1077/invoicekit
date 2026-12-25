<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        @page {
            size: A4;
            margin: 18mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            line-height: 1.5;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .muted {
            color: #6b7280;
        }

        .small {
            font-size: 10px;
        }

        .header-table {
            margin-bottom: 24px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 16px;
        }

        .header-table td {
            vertical-align: top;
        }

        .logo {
            max-height: 54px;
            max-width: 180px;
            margin-bottom: 8px;
        }

        .sender-name {
            font-size: 16px;
            font-weight: 700;
            color: #111827;
            margin: 0 0 4px 0;
        }

        .invoice-title {
            font-size: 24px;
            font-weight: 700;
            color: #111827;
            letter-spacing: 1px;
            margin: 0 0 6px 0;
        }

        .invoice-number {
            font-size: 12px;
            font-weight: 700;
            color: #374151;
            margin-bottom: 8px;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .badge-draft { background: #f3f4f6; color: #374151; }
        .badge-sent { background: #dbeafe; color: #1d4ed8; }
        .badge-paid { background: #d1fae5; color: #065f46; }
        .badge-overdue { background: #fee2e2; color: #991b1b; }
        .badge-cancelled { background: #fef3c7; color: #92400e; }

        .meta-table td {
            padding: 2px 0;
            font-size: 10.5px;
        }

        .meta-label {
            color: #6b7280;
            padding-right: 12px;
        }

        .bill-to-box {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 12px 14px;
            margin-bottom: 20px;
        }

        .section-label {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #6b7280;
            margin: 0 0 4px 0;
        }

        .client-name {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
            margin: 0 0 2px 0;
        }

        .items-table {
            margin-bottom: 20px;
        }

        .items-table thead th {
            background: #111827;
            color: #ffffff;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 9px 10px;
            text-align: left;
        }

        .items-table thead th.text-right {
            text-align: right;
        }

        .items-table thead th.text-center {
            text-align: center;
        }

        .items-table tbody td {
            padding: 9px 10px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
        }

        .items-table tbody tr:nth-child(even) {
            background: #f9fafb;
        }

        .item-title {
            font-weight: 700;
            color: #111827;
        }

        .item-desc {
            color: #4b5563;
            font-size: 10px;
            margin-top: 2px;
        }

        .bottom-table td {
            vertical-align: top;
        }

        .bank-box {
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 12px;
        }

        .notes-box {
            margin-top: 8px;
        }

        .summary-table td {
            padding: 5px 0;
        }

        .summary-total td {
            border-top: 2px solid #111827;
            padding-top: 8px;
            margin-top: 4px;
            font-size: 13px;
            font-weight: 700;
            color: #111827;
        }

        .signature-box {
            margin-top: 24px;
            text-align: right;
        }

        .signature-img {
            max-height: 60px;
            max-width: 160px;
            margin: 6px 0;
        }

        .signature-name {
            font-weight: 700;
            color: #111827;
            border-top: 1px solid #d1d5db;
            display: inline-block;
            padding-top: 4px;
            min-width: 140px;
            text-align: center;
        }
    </style>
</head>
<body>
@php
    $currency = $invoice->currency ?: 'IDR';
    $formatMoney = function ($value) use ($currency): string {
        $num = (float) $value;
        if ($currency === 'USD') {
            return '$' . number_format($num, 2, '.', ',');
        }
        return 'Rp ' . number_format($num, 0, ',', '.');
    };

    $statusLabels = [
        'draft' => 'Draft',
        'sent' => 'Terkirim',
        'paid' => 'Lunas',
        'overdue' => 'Jatuh Tempo',
        'cancelled' => 'Dibatalkan',
    ];
    $statusLabel = $statusLabels[$invoice->status] ?? strtoupper($invoice->status);
    $statusClass = 'badge-' . ($invoice->status ?: 'draft');
@endphp

<table class="header-table">
    <tr>
        <td style="width: 55%; padding-bottom: 14px;">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="Logo" class="logo">
            @endif
            <div class="sender-name">{{ $invoice->senderProfile?->name }}</div>
            @if($invoice->senderProfile?->address)
                <div class="muted small">{!! nl2br(e($invoice->senderProfile->address)) !!}</div>
            @endif
            @if($invoice->senderProfile?->email)
                <div class="muted small">Email: {{ $invoice->senderProfile->email }}</div>
            @endif
            @if($invoice->senderProfile?->phone)
                <div class="muted small">Telp/WA: {{ $invoice->senderProfile->phone }}</div>
            @endif
        </td>
        <td style="width: 45%; text-align: right; padding-bottom: 14px;">
            <div class="invoice-title">INVOICE</div>
            <div class="invoice-number">{{ $invoice->invoice_number }}</div>
            <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>

            <table class="meta-table">
                <tr>
                    <td class="meta-label text-right">Bulan Tagihan:</td>
                    <td class="text-right"><strong>{{ $invoice->billing_month }}</strong></td>
                </tr>
                <tr>
                    <td class="meta-label text-right">Tanggal Terbit:</td>
                    <td class="text-right">{{ $invoice->issue_date?->format('d M Y') }}</td>
                </tr>
                @if($invoice->due_date)
                    <tr>
                        <td class="meta-label text-right">Jatuh Tempo:</td>
                        <td class="text-right">{{ $invoice->due_date->format('d M Y') }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<div class="bill-to-box">
    <table style="width: 100%;">
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <div class="section-label">Ditagihkan Kepada</div>
                <div class="client-name">{{ $invoice->client?->name }}</div>
                @if($invoice->client?->pic_name)
                    <div class="small">Attn: {{ $invoice->client->pic_name }}</div>
                @endif
                @if($invoice->client?->email)
                    <div class="muted small">{{ $invoice->client->email }}</div>
                @endif
                @if($invoice->client?->address)
                    <div class="muted small">{!! nl2br(e($invoice->client->address)) !!}</div>
                @endif
            </td>
            <td style="width: 40%; vertical-align: top; text-align: right;">
                @if($invoice->project)
                    <div class="section-label">Proyek</div>
                    <div style="font-weight: 700; color: #111827;">{{ $invoice->project->name }}</div>
                @endif
                @if($invoice->parentInvoice)
                    <div class="section-label" style="margin-top: 8px;">Referensi DP</div>
                    <div class="small">{{ $invoice->parentInvoice->invoice_number }}</div>
                @endif
            </td>
        </tr>
    </table>
</div>

<table class="items-table">
    <thead>
        <tr>
            <th style="width: 5%;" class="text-center">#</th>
            <th style="width: 41%;">Deskripsi Item</th>
            <th style="width: 14%;">Periode</th>
            <th style="width: 10%;" class="text-center">Qty</th>
            <th style="width: 15%;" class="text-right">Harga Satuan</th>
            <th style="width: 15%;" class="text-right">Jumlah</th>
        </tr>
    </thead>
    <tbody>
        @forelse($invoice->items as $index => $item)
            <tr>
                <td class="text-center muted">{{ $index + 1 }}</td>
                <td>
                    <div class="item-title">{{ $item->title }}</div>
                    @if($item->description)
                        <div class="item-desc">{!! nl2br(e($item->description)) !!}</div>
                    @endif
                </td>
                <td class="small muted">{{ $item->period ?: '-' }}</td>
                <td class="text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                <td class="text-right">{{ $formatMoney($item->unit_price) }}</td>
                <td class="text-right"><strong>{{ $formatMoney($item->amount) }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="text-center muted">Tidak ada item.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<table class="bottom-table">
    <tr>
        <td style="width: 54%; padding-right: 20px;">
            @if($invoice->senderProfile?->bank_name || $invoice->senderProfile?->bank_account_number)
                <div class="bank-box">
                    <div class="section-label">Informasi Pembayaran</div>
                    @if($invoice->senderProfile->bank_name)
                        <div><strong>Bank:</strong> {{ $invoice->senderProfile->bank_name }}</div>
                    @endif
                    @if($invoice->senderProfile->bank_account_number)
                        <div><strong>No. Rekening:</strong> {{ $invoice->senderProfile->bank_account_number }}</div>
                    @endif
                    @if($invoice->senderProfile->bank_account_name)
                        <div><strong>Atas Nama:</strong> {{ $invoice->senderProfile->bank_account_name }}</div>
                    @endif
                </div>
            @endif

            @if($invoice->notes)
                <div class="notes-box">
                    <div class="section-label">Catatan</div>
                    <div class="small muted">{!! nl2br(e($invoice->notes)) !!}</div>
                </div>
            @endif
        </td>
        <td style="width: 46%;">
            <table class="summary-table">
                <tr>
                    <td class="muted">Subtotal</td>
                    <td class="text-right">{{ $formatMoney($invoice->subtotal) }}</td>
                </tr>
                @if((float) $invoice->dp_paid > 0)
                    <tr>
                        <td class="muted">DP Sudah Dibayar</td>
                        <td class="text-right">- {{ $formatMoney($invoice->dp_paid) }}</td>
                    </tr>
                @endif
                <tr class="summary-total">
                    <td>Total Tagihan</td>
                    <td class="text-right">{{ $formatMoney($invoice->total_amount) }}</td>
                </tr>
            </table>

            @if(!empty($signatureDataUri))
                <div class="signature-box">
                    <div class="small muted">Hormat kami,</div>
                    <div><img src="{{ $signatureDataUri }}" alt="Tanda Tangan" class="signature-img"></div>
                    <div class="signature-name">{{ $invoice->senderProfile?->name }}</div>
                </div>
            @endif
        </td>
    </tr>
</table>
</body>
</html>
