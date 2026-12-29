<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengingat Draft Invoice Bulanan</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #0f172a; line-height: 1.6; margin: 0; padding: 24px; background-color: #f8fafc;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
        <p style="margin: 0 0 12px 0; font-size: 15px; font-weight: 700;">Halo,</p>

        <p style="margin: 0 0 16px 0; font-size: 14px; color: #334155;">
            Draft invoice bulanan <strong>{{ $invoice->invoice_number }}</strong> untuk
            <strong>{{ $clientName }}</strong> periode <strong>{{ $invoice->billing_month }}</strong>
            telah otomatis dibuat oleh sistem.
        </p>

        <p style="margin: 0 0 20px 0; font-size: 14px; color: #334155;">
            Silakan periksa kembali rincian item atau tambahkan add-on jika diperlukan sebelum menandai dan mengirim invoice tersebut ke klien.
        </p>

        <p style="margin: 0 0 20px 0;">
            <a href="{{ $editUrl }}" style="display: inline-block; background-color: #0f172a; color: #ffffff; text-decoration: none; font-size: 13px; font-weight: 600; padding: 10px 18px; border-radius: 8px;">
                Review & Edit Draft Invoice
            </a>
        </p>

        <p style="margin: 0; font-size: 12px; color: #64748b;">
            Atau buka tautan langsung: <a href="{{ $editUrl }}" style="color: #4f46e5;">{{ $editUrl }}</a>
        </p>
    </div>
</body>
</html>
