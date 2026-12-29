<!DOCTYPE html>
<html lang="{{ $invoice->lang === 'en' ? 'en' : 'id' }}">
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
            color: #0f172a;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .nowrap { white-space: nowrap; }
        .muted { color: #64748b; }
        .small { font-size: 10px; }

        .header-table {
            border-bottom: 2px solid #0f172a;
            margin-bottom: 22px;
        }

        .header-table td {
            vertical-align: top;
            padding-bottom: 16px;
        }

        .logo {
            max-height: 52px;
            max-width: 180px;
            margin-bottom: 8px;
        }

        .sender-name {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 3px 0;
        }

        .invoice-title {
            font-size: 26px;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: -0.5px;
            margin: 0 0 4px 0;
        }

        .invoice-number {
            font-size: 12.5px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }

        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .badge-draft { background: #f1f5f9; color: #334155; }
        .badge-sent { background: #dbeafe; color: #1d4ed8; }
        .badge-paid { background: #d1fae5; color: #065f46; }
        .badge-overdue { background: #fee2e2; color: #991b1b; }
        .badge-cancelled { background: #fef3c7; color: #92400e; }

        .section-label {
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #94a3b8;
            margin: 0 0 4px 0;
        }

        .meta-grid {
            margin-bottom: 22px;
        }

        .meta-grid td {
            vertical-align: top;
        }

        .client-name {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .items-table {
            margin-bottom: 20px;
        }

        .items-table thead th {
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #64748b;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 8px 8px;
            text-align: left;
        }

        .items-table thead th.text-right { text-align: right; }
        .items-table thead th.text-center { text-align: center; }

        .group-header td {
            padding: 12px 8px 4px 8px;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .group-retainer { color: #64748b; }
        .group-addon { color: #4f46e5; }

        .items-table tbody td.item-cell {
            padding: 9px 8px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }

        .item-title {
            font-weight: 700;
            color: #0f172a;
        }

        .item-desc {
            color: #64748b;
            font-size: 10px;
            margin-top: 2px;
        }

        .summary-wrap {
            margin-top: 16px;
        }

        .summary-table {
            width: 320px;
            margin-left: auto;
        }

        .summary-table td {
            padding: 4px 0;
        }

        .summary-table td.text-right {
            white-space: nowrap;
            padding-left: 16px;
        }

        .dp-row td {
            color: #047857;
            font-weight: 600;
        }

        .summary-total td {
            border-top: 2px solid #0f172a;
            padding-top: 8px;
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
        }

        .notes-box {
            margin-top: 22px;
            padding: 10px 14px;
            background: #f8fafc;
            border-left: 4px solid #0f172a;
            font-size: 10.5px;
            color: #475569;
        }

        .footer-table {
            margin-top: 32px;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }

        .footer-table td {
            vertical-align: top;
        }

        .signature-img {
            max-height: 58px;
            max-width: 180px;
        }

        .signature-space {
            height: 64px;
        }

        .signature-name {
            border-top: 1px solid #94a3b8;
            padding-top: 5px;
            font-weight: 700;
            color: #0f172a;
            text-align: center;
            white-space: nowrap;
        }

        @if(!empty($isBrowserPrint))
            body.browser-print {
                background: #0f172a;
                padding: 24px 16px 48px 16px;
            }
            .print-toolbar {
                width: 210mm;
                max-width: 100%;
                margin: 0 auto 16px auto;
                background: #1e293b;
                color: #ffffff;
                padding: 10px 16px;
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                font-size: 12px;
            }
            .print-toolbar-actions {
                display: flex;
                gap: 8px;
            }
            .btn-print {
                background: #4f46e5;
                color: #ffffff;
                border: none;
                padding: 7px 14px;
                border-radius: 8px;
                font-weight: 600;
                font-size: 12px;
                cursor: pointer;
                text-decoration: none;
            }
            .btn-download {
                background: rgba(255, 255, 255, 0.12);
                color: #ffffff;
                padding: 7px 14px;
                border-radius: 8px;
                font-weight: 600;
                font-size: 12px;
                text-decoration: none;
            }
            .a4-container {
                width: 210mm;
                max-width: 100%;
                min-height: 297mm;
                margin: 0 auto;
                background: #ffffff;
                padding: 18mm;
                border-radius: 6px;
                box-shadow: 0 20px 45px -12px rgba(0, 0, 0, 0.45);
            }
            @media print {
                body.browser-print {
                    background: #ffffff !important;
                    padding: 0 !important;
                }
                .no-print {
                    display: none !important;
                }
                .a4-container {
                    width: 100% !important;
                    min-height: auto !important;
                    padding: 0 !important;
                    box-shadow: none !important;
                    border-radius: 0 !important;
                }
            }
        @endif
    </style>
</head>
<body class="{{ !empty($isBrowserPrint) ? 'browser-print' : '' }}">
@if(!empty($isBrowserPrint))
    <div class="print-toolbar no-print">
        <div>
            <strong>{{ $invoice->invoice_number }}</strong>
            <span style="color: #94a3b8; margin-left: 8px;">Pratinjau Dokumen A4</span>
        </div>
        <div class="print-toolbar-actions">
            <button type="button" onclick="window.print()" class="btn-print">Print / Save PDF</button>
            <a href="{{ route('invoices.pdf.download', $invoice) }}" class="btn-download">Download PDF</a>
            <button type="button" id="btn-download-png" onclick="downloadInvoicePng()" class="btn-download" style="background: #10b981; color: #ffffff; border: none; cursor: pointer;">Download Image (PNG)</button>
        </div>
    </div>
    <div class="a4-container">
@endif
@php
    $isEn = $invoice->lang === 'en';
    $currency = $invoice->currency ?: 'IDR';
    $formatMoney = function ($value) use ($currency): string {
        $num = (float) $value;
        if ($currency === 'USD') {
            return '$' . number_format($num, 2, '.', ',');
        }

        return 'Rp ' . number_format($num, 0, ',', '.');
    };

    $statusLabels = $isEn
        ? ['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled']
        : ['draft' => 'Draft', 'sent' => 'Terkirim', 'paid' => 'Lunas', 'overdue' => 'Jatuh Tempo', 'cancelled' => 'Dibatalkan'];

    $statusLabel = $statusLabels[$invoice->status] ?? strtoupper($invoice->status);
    $statusClass = 'badge-' . ($invoice->status ?: 'draft');

    $templateType = $invoice->template_type ?: 'retainer_addon';
    $templateLabels = $isEn
        ? ['retainer_addon' => 'Retainer + Add-on', 'task_based' => 'Task-based', 'termin_dp' => 'Milestone / Settlement']
        : ['retainer_addon' => 'Retainer + Add-on', 'task_based' => 'Task-based', 'termin_dp' => 'Termin DP / Pelunasan'];
    $templateLabel = $templateLabels[$templateType] ?? $templateType;

    $addonItems = $invoice->items->filter(fn ($item): bool => in_array(strtolower((string) $item->category), ['addon', 'add_on'], true));
    $primaryItems = $invoice->items->filter(fn ($item): bool => in_array(strtolower((string) $item->category), ['retainer', 'main'], true) || blank($item->category));
    $retainerItems = $primaryItems;
@endphp

<table class="header-table">
    <tr>
        <td style="width: 58%;">
            @if(!empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="Logo" class="logo">
            @endif
            <div class="sender-name">{{ $invoice->senderProfile?->name }}</div>
            @if($invoice->senderProfile?->address)
                <div class="muted small">{!! nl2br(e($invoice->senderProfile->address)) !!}</div>
            @endif
            <div class="muted small">
                @if($invoice->senderProfile?->email)
                    {{ $invoice->senderProfile->email }}
                @endif
                @if($invoice->senderProfile?->email && $invoice->senderProfile?->phone)
                    •
                @endif
                @if($invoice->senderProfile?->phone)
                    {{ $invoice->senderProfile->phone }}
                @endif
            </div>
        </td>
        <td style="width: 42%; text-align: right;">
            <div class="invoice-title">INVOICE</div>
            <div class="invoice-number">{{ $invoice->invoice_number }}</div>
            <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
            <div class="muted small" style="margin-bottom: 2px;">{{ $templateLabel }}</div>
            <div class="muted small">
                {{ $isEn ? 'Date' : 'Tanggal' }}: {{ $invoice->issue_date?->format('d M Y') }}
            </div>
        </td>
    </tr>
</table>

<table class="meta-grid">
    <tr>
        <td style="width: 58%;">
            <div class="section-label">{{ $isEn ? 'Billed To' : 'Ditagihkan Kepada' }}</div>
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
        <td style="width: 42%; text-align: right;">
            <div class="section-label">{{ $isEn ? 'Details' : 'Rincian' }}</div>
            <div><span class="muted">{{ $isEn ? 'Billing Month' : 'Bulan Tagihan' }}:</span> <strong>{{ $invoice->billing_month }}</strong></div>
            @if($invoice->project)
                <div><span class="muted">{{ $isEn ? 'Project' : 'Proyek' }}:</span> <strong>{{ $invoice->project->name }}</strong></div>
            @endif
            @if($invoice->due_date)
                <div><span class="muted">{{ $isEn ? 'Due Date' : 'Jatuh Tempo' }}:</span> <strong>{{ $invoice->due_date->format('d M Y') }}</strong></div>
            @endif
            @if($invoice->parentInvoice)
                <div><span class="muted">{{ $isEn ? 'DP Reference' : 'Ref. DP' }}:</span> <strong>{{ $invoice->parentInvoice->invoice_number }}</strong></div>
            @endif
        </td>
    </tr>
</table>

<table class="items-table">
    <thead>
        <tr>
            @if($templateType === 'task_based')
                <th style="width: 6%;" class="text-center">#</th>
                <th style="width: 38%;">{{ $isEn ? 'Task / Description' : 'Tugas / Deskripsi' }}</th>
                <th style="width: 14%;">{{ $isEn ? 'Period' : 'Periode' }}</th>
                <th style="width: 8%;" class="text-center">Qty</th>
                <th style="width: 17%;" class="text-right nowrap">{{ $isEn ? 'Rate' : 'Harga' }}</th>
                <th style="width: 17%;" class="text-right nowrap">{{ $isEn ? 'Amount' : 'Jumlah' }}</th>
            @elseif($templateType === 'termin_dp')
                <th style="width: 54%;">{{ $isEn ? 'Milestone / Deliverable' : 'Termin / Deskripsi Pekerjaan' }}</th>
                <th style="width: 8%;" class="text-center">Qty</th>
                <th style="width: 19%;" class="text-right nowrap">{{ $isEn ? 'Rate' : 'Harga' }}</th>
                <th style="width: 19%;" class="text-right nowrap">{{ $isEn ? 'Amount' : 'Jumlah' }}</th>
            @else
                <th style="width: 44%;">{{ $isEn ? 'Description' : 'Deskripsi' }}</th>
                <th style="width: 14%;">{{ $isEn ? 'Period' : 'Periode' }}</th>
                <th style="width: 8%;" class="text-center">Qty</th>
                <th style="width: 17%;" class="text-right nowrap">{{ $isEn ? 'Rate' : 'Harga' }}</th>
                <th style="width: 17%;" class="text-right nowrap">{{ $isEn ? 'Amount' : 'Jumlah' }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @if($templateType === 'retainer_addon')
            @if($primaryItems->isNotEmpty())
                <tr class="group-header">
                    <td colspan="5" class="group-retainer">{{ $isEn ? 'Recurring Fees (Retainer)' : 'Biaya Rutin (Retainer)' }}</td>
                </tr>
                @foreach($primaryItems as $item)
                    <tr>
                        <td class="item-cell">
                            <div class="item-title">{{ $item->title }}</div>
                            @if($item->description)<div class="item-desc">{!! nl2br(e($item->description)) !!}</div>@endif
                        </td>
                        <td class="item-cell small muted">{{ $item->period ?: '-' }}</td>
                        <td class="item-cell text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                        <td class="item-cell text-right nowrap">{{ $formatMoney($item->unit_price) }}</td>
                        <td class="item-cell text-right nowrap"><strong>{{ $formatMoney($item->amount) }}</strong></td>
                    </tr>
                @endforeach
            @endif

            @if($addonItems->isNotEmpty())
                <tr class="group-header">
                    <td colspan="5" class="group-addon">{{ $isEn ? 'Additional Fees (Add-on)' : 'Biaya Tambahan (Add-on)' }}</td>
                </tr>
                @foreach($addonItems as $item)
                    <tr>
                        <td class="item-cell">
                            <div class="item-title">{{ $item->title }}</div>
                            @if($item->description)<div class="item-desc">{!! nl2br(e($item->description)) !!}</div>@endif
                        </td>
                        <td class="item-cell small muted">{{ $item->period ?: '-' }}</td>
                        <td class="item-cell text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                        <td class="item-cell text-right nowrap">{{ $formatMoney($item->unit_price) }}</td>
                        <td class="item-cell text-right nowrap"><strong>{{ $formatMoney($item->amount) }}</strong></td>
                    </tr>
                @endforeach
            @endif
        @elseif($templateType === 'termin_dp')
            @foreach($invoice->items->where('category', '!=', 'addon') as $item)
                <tr>
                    <td class="item-cell">
                        <div class="item-title">{{ $item->title }}</div>
                        @if($item->description)<div class="item-desc">{!! nl2br(e($item->description)) !!}</div>@endif
                    </td>
                    <td class="item-cell text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                    <td class="item-cell text-right nowrap">{{ $formatMoney($item->unit_price) }}</td>
                    <td class="item-cell text-right nowrap"><strong>{{ $formatMoney($item->amount) }}</strong></td>
                </tr>
            @endforeach

            @if($addonItems->isNotEmpty())
                <tr class="group-header">
                    <td colspan="4" class="group-addon">ADDITIONAL TASKS</td>
                </tr>
                @foreach($addonItems as $item)
                    <tr>
                        <td class="item-cell">
                            <div class="item-title">{{ $item->title }}</div>
                            @if($item->description)<div class="item-desc">{!! nl2br(e($item->description)) !!}</div>@endif
                        </td>
                        <td class="item-cell text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                        <td class="item-cell text-right nowrap">{{ $formatMoney($item->unit_price) }}</td>
                        <td class="item-cell text-right nowrap"><strong>{{ $formatMoney($item->amount) }}</strong></td>
                    </tr>
                @endforeach
            @endif
        @else
            @foreach($invoice->items as $idx => $item)
                <tr>
                    @if($templateType === 'task_based')
                        <td class="item-cell text-center muted">{{ $idx + 1 }}</td>
                    @endif
                    <td class="item-cell">
                        <div class="item-title">{{ $item->title }}</div>
                        @if($item->description)<div class="item-desc">{!! nl2br(e($item->description)) !!}</div>@endif
                    </td>
                    <td class="item-cell small muted">{{ $item->period ?: '-' }}</td>
                    <td class="item-cell text-center">{{ rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.') }}</td>
                    <td class="item-cell text-right nowrap">{{ $formatMoney($item->unit_price) }}</td>
                    <td class="item-cell text-right nowrap"><strong>{{ $formatMoney($item->amount) }}</strong></td>
                </tr>
            @endforeach
        @endif

        @if($invoice->items->isEmpty())
            <tr>
                <td colspan="{{ $templateType === 'task_based' ? 6 : ($templateType === 'termin_dp' ? 4 : 5) }}" class="item-cell text-center muted">{{ $isEn ? 'No items.' : 'Tidak ada item.' }}</td>
            </tr>
        @endif
    </tbody>
</table>

<div class="summary-wrap">
    <table class="summary-table">
        @if($templateType === 'termin_dp')
            @php
                $terminLabel = trim($invoice->term_label ?: 'DP 50%');
                $subtotalVal = (float) $invoice->subtotal;
                $dpPaidVal = (float) $invoice->dp_paid;
                $dueNowVal = (float) $invoice->total_amount;
                $remainingVal = max(0, $subtotalVal - $dpPaidVal - $dueNowVal);
            @endphp
            <tr>
                <td class="muted">{{ $isEn ? 'Subtotal' : 'Subtotal' }}</td>
                <td class="text-right nowrap">{{ $formatMoney($subtotalVal) }}</td>
            </tr>
            @if($dpPaidVal > 0)
                <tr class="dp-row">
                    <td>{{ $isEn ? 'Previously Paid' : 'Sudah Dibayar Sebelumnya' }}</td>
                    <td class="text-right nowrap">- {{ $formatMoney($dpPaidVal) }}</td>
                </tr>
            @endif
            <tr class="summary-total">
                <td><strong>{{ $terminLabel }} ({{ $isEn ? 'Due Now' : 'Tagihan Saat Ini' }})</strong></td>
                <td class="text-right nowrap"><strong>{{ $formatMoney($dueNowVal) }}</strong></td>
            </tr>
            <tr>
                <td class="muted" style="padding-top: 6px;">{{ $isEn ? 'Remaining Balance' : 'Sisa Tagihan' }}</td>
                <td class="text-right nowrap" style="padding-top: 6px;">{{ $formatMoney($remainingVal) }}</td>
            </tr>
        @else
            @if((float) $invoice->dp_paid > 0)
                <tr>
                    <td class="muted">Subtotal</td>
                    <td class="text-right nowrap">{{ $formatMoney($invoice->subtotal) }}</td>
                </tr>
                <tr class="dp-row">
                    <td>{{ $isEn ? 'Previously Paid' : 'Sudah Dibayar Sebelumnya' }}</td>
                    <td class="text-right nowrap">- {{ $formatMoney($invoice->dp_paid) }}</td>
                </tr>
            @endif
            <tr class="summary-total">
                <td>{{ $isEn ? 'Total Due' : 'Total Tagihan' }}</td>
                <td class="text-right nowrap">{{ $formatMoney($invoice->total_amount) }}</td>
            </tr>
        @endif
    </table>
</div>

@if($invoice->notes)
    <div class="notes-box">
        <strong>{{ $isEn ? 'Notes' : 'Catatan' }}:</strong> {!! nl2br(e($invoice->notes)) !!}
    </div>
@endif

<table class="footer-table">
    <tr>
        <td style="width: 48%; padding-right: 20px;">
            @if($invoice->senderProfile?->bank_name || $invoice->senderProfile?->bank_account_number)
                <div class="section-label">{{ $isEn ? 'Payment Information' : 'Informasi Pembayaran' }}</div>
                <div><strong>{{ $invoice->senderProfile->bank_name }}</strong></div>
                @if($invoice->senderProfile->bank_account_number)
                    <div>{{ $invoice->senderProfile->bank_account_number }}</div>
                @endif
                @if($invoice->senderProfile->bank_account_name)
                    <div class="muted">{{ $isEn ? 'a/c' : 'a/n' }} {{ $invoice->senderProfile->bank_account_name }}</div>
                @endif
            @endif
        </td>
        <td style="width: 52%; text-align: right;">
            <div style="width: 100%; text-align: center;">
                <div class="muted small">{{ $isEn ? 'Best regards,' : 'Hormat kami,' }}</div>
                <div class="signature-space" style="display: flex; align-items: center; justify-content: center;">
                    @if(!$invoice->privy_space && !empty($signatureDataUri))
                        <img src="{{ $signatureDataUri }}" alt="Signature" class="signature-img" style="margin-top: 4px;">
                    @endif
                </div>
                <div class="signature-name">{{ $invoice->senderProfile?->name }}</div>
            </div>
        </td>
    </tr>
</table>
@if(!empty($isBrowserPrint))
    </div>
    @php
        $pngClient = trim(str_replace(['/', '\\'], '-', $invoice->client?->name ?? 'Client'));
        $pngMonth = trim(str_replace(['/', '\\'], '-', $invoice->billing_month ?: now()->format('Y-m')));
        $pngNumber = trim(str_replace(['/', '\\'], '-', $invoice->invoice_number ?? 'INV'));
        $pngFilename = "Invoice - {$pngClient} - {$pngMonth} - {$pngNumber}.png";
    @endphp
    <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
    <script>
        async function downloadInvoicePng() {
            const btn = document.getElementById('btn-download-png');
            const target = document.querySelector('.a4-container');
            if (!target || typeof html2canvas === 'undefined') {
                return;
            }

            const originalText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Membuat PNG...';
            }

            try {
                const canvas = await html2canvas(target, {
                    scale: 2,
                    backgroundColor: '#ffffff',
                    useCORS: true,
                    logging: false,
                });

                const link = document.createElement('a');
                link.download = @js($pngFilename);
                link.href = canvas.toDataURL('image/png');
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = originalText;
                }
            }
        }

        window.addEventListener('load', () => {
            const params = new URLSearchParams(window.location.search);
            if (params.get('download') === 'png') {
                setTimeout(() => downloadInvoicePng(), 250);
            }
        });
    </script>
@endif
</body>
</html>
