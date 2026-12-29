# InvoiceKit

Aplikasi manajemen invoice, klien, jadwal tagihan berulang (recurring), dan pengeluaran internal berbasis **Laravel 12 + Filament v3**.

---

## 1. Overview & Tech Stack

| Komponen | Teknologi |
|---|---|
| Framework | Laravel 12 (PHP 8.3+) |
| Admin Panel | Filament v3 (`brandName: InvoiceKit`, font `Inter`, palet Indigo/Slate) |
| Database | SQLite (`database/database.sqlite`) |
| Export PDF | `barryvdh/laravel-dompdf` (template A4 Blade di `resources/views/pdf/invoice.blade.php`) |
| Export PNG | `html2canvas` v1.4.1 (client-side di route print A4, `scale: 2`, background putih — tanpa dependency Docker tambahan) |
| Export Excel | `pxlrbt/filament-excel` (format angka native Excel `"Rp "#,##0`) |
| Deployment | Docker Compose (dikelola melalui `/Users/test/Documents/ServerData/pusat-server`) |

---

## 2. Fitur Utama & Aturan Bisnis

### Penomoran Invoice (`INV-YYYYMM-NNN`)
- Format nomor invoice otomatis: `INV-{YYYYMM}-{NNN}` (contoh: `INV-202612-140`, bulan berikutnya `INV-202701-141`).
- Urutan angka di belakang tanda `-` terakhir bersifat **global berkelanjutan** (tidak reset tiap bulan), di-pad 3 digit.
- Pada halaman **Create**, mengubah **Tanggal Terbit (`issue_date`)** otomatis memperbarui prefix `YYYYMM` pada `invoice_number`. Nomor invoice lama pada halaman **Edit** tidak diubah otomatis.

### Bulan Tagihan Otomatis (`billing_month`)
- `billing_month` (`YYYY-MM`) diturunkan otomatis dari `issue_date` baik secara live di form (`DatePicker::make('issue_date')->live()`) maupun pada hook `Invoice::saving()`.
- Field di form bersifat read-only & dehydrated sehingga tidak perlu diketik manual.

### Format Mata Uang
- Seluruh tampilan IDR diseragamkan ke format **`Rp 4.000.000`** (pemisah ribuan titik, tanpa desimal `,00` atau `.00`).
- Input uang bermasking menggunakan `RawJs::make('$money($input, \',\', \'.\', 0)')`, `->stripCharacters('.')`, `->formatStateUsing(...)`, dan `->dehydrateStateUsing(...)` melalui `InvoiceResource::parseMoney()` untuk mencegah bug pengalian `× 100`.
- Export Excel menyimpan angka numerik mentah dengan format `"Rp "#,##0` agar rumus `SUM()` langsung berfungsi.

### Tipe Template Invoice (`template_type`)
1. **`retainer_addon` (Retainer + Add-on):** mengelompokkan item utama/retainer di bagian atas dan item `addon` di bawah header *Biaya Tambahan (Add-on)*.
2. **`task_based` (Task-based):** tabel daftar tugas bernomor urut (`#`).
3. **`termin_dp` (Termin DP/Pelunasan):**
   - Menyembunyikan kolom `Periode` di PDF agar kolom harga/jumlah (`white-space: nowrap`) lebih lega.
   - Menampilkan section **Pengaturan Termin** (`Label Termin`, `Persentase (%)`, `Sudah Dibayar / Potongan DP`).
   - Pilihan **Invoice DP Sebelumnya (`parent_invoice_id`)** hanya tampil pada mode `termin_dp`, memuat akumulasi pembayaran rantai invoice sebelumnya (`getAccumulatedPaidInChain()`), dan menyalin seluruh item dari invoice sebelumnya.
   - Action **`+ Pelunasan`** hanya tampil jika `template_type === 'termin_dp'` **dan** `status === 'paid'`.
   - Ringkasan PDF menyesuaikan bahasa dokumen (`id` / `en`):
     - ID: `Subtotal`, `Sudah Dibayar Sebelumnya`, `[Label Termin] (Tagihan Saat Ini)`, `Sisa Tagihan`
     - EN: `Subtotal`, `Previously Paid`, `[Label Termin] (Due Now)`, `Remaining Balance`

### Tabel, Tab Status, Preview Modal & Export PNG/PDF
- **Tab status cepat** di atas tabel invoice (`ListInvoices`): **Semua**, **Draft**, **Terkirim**, **Lunas** (lengkap dengan badge jumlah).
- **Row actions ringkas** agar tidak scroll horizontal:
  - Inline: **Preview** (modal Filament `5xl` berisi `<iframe>` inline PDF + tombol **Print A4**, **Download Image (PNG)**, dan **Download PDF**) dan **Edit**.
  - Menu 3-titik (`ActionGroup`): **Print A4**, **Download PDF**, **Download Image (PNG)**, **Tandai Lunas / Batal Lunas**, **+ Pelunasan**, **Buat Jadwal Recurring**, **Duplikat**, **Delete**.
- Kolom **Jatuh Tempo (`due_date`)** disembunyikan secara default (`toggleable(isToggledHiddenByDefault: true)`).
- Nama file export:
  - PDF: `Invoice - {Client Name} - {Billing Month} - {Issue Date d-m-Y}.pdf`
  - PNG: `Invoice - {Client Name} - {Billing Month} - {Invoice Number}.png`

### Form Create vs Edit Invoice
- **Create:** dropdown `Status` disembunyikan; status dikontrol oleh tombol **Simpan Draft** atau **Simpan & Tandai Sent**.
- **Edit:** menampilkan tombol utama **Simpan Perubahan** (menghormati pilihan dropdown `Status`), **Simpan & Download PDF**, dan **Batal** yang ditumpuk vertikal penuh.

### Insight Klien (`ClientResource`)
- Tabel klien menampilkan **Jumlah Invoice** (`invoices_count`), **Total Lunas** (`paid_sum`), dan **Belum Lunas** (`sent_sum`) — semuanya sortable dalam format `Rp`.
- Kolom `PIC`, `Email`, dan `WhatsApp` disembunyikan secara default (`toggleable(isToggledHiddenByDefault: true)`).
- Halaman **Edit Klien** dilengkapi widget `ClientStatsOverview` (**Total Invoice**, **Total Lunas**, **Total Belum Lunas**) dan `InvoicesRelationManager` dengan aksi cepat **Preview** & **Edit**.

### Dashboard Keuangan & Filter Periode
- Dilengkapi filter **Bulan (`01`–`12`)** dan **Tahun** (dinamis dari data DB).
- Kartu statistik: **Total Pemasukan**, **Outstanding (Sent)** *(beserta jumlah tagihan belum lunas)*, **Draft Invoices**, dan **Net Profit Bulanan**.
- Grafik **Bulanan** & **Tahunan** otomatis menyembunyikan seri **Pengeluaran** dan **Net Profit** saat total pengeluaran `0`, serta menampilkan **Outstanding (Sent)** di grafik bulanan.

---

## 3. Alur Kerja Jadwal Recurring

1. **Buat Jadwal dari Invoice (`source_invoice_id`):**
   - Pada form **Jadwal Recurring**, pilih **Ambil dari Invoice (Opsional)** (memprioritaskan `is_recurring = true`) untuk mengisi otomatis pengirim, klien, tipe template, mata uang, catatan, dan seluruh item default.
   - Bisa juga lewat menu 3-titik **Buat Jadwal Recurring** pada baris tabel invoice.
2. **Generate Draft Otomatis / Manual:**
   - Lewat tombol **Generate Draft** pada widget **Pengingat Tagihan Terdekat** di Dashboard, atau via Artisan command:
     ```bash
     php artisan invoices:generate-recurring
     # Opsi paksa generate walau bukan tanggal billing_day:
     php artisan invoices:generate-recurring --force
     ```
   - Setiap draft baru yang dibuat akan menaikkan `completed_cycles` dan otomatis menonaktifkan jadwal `fixed` jika mencapai `total_cycles`.
3. **Email Pengingat Internal (Bukan Auto-Send ke Klien):**
   - Sistem mengirim email pengingat sederhana (`RecurringInvoiceDraftReminder`) ke email **Profil Pengirim** (fallback: `wibhinatih@gmail.com`) berisi nomor invoice, klien, periode, dan tautan langsung ke `/admin/invoices/{id}/edit`.
   - Pengiriman dibungkus `try/catch` + `Log::warning` sehingga kegagalan/ketiadaan SMTP tidak menghentikan pembuatan draft.

### Utilitas Pembersihan Data Recurring Lama
```bash
php artisan invoices:cleanup-recurring --before=2026-11
```
Menonaktifkan flag `is_recurring = false` untuk invoice arsip lama sebelum periode yang ditentukan tanpa menyentuh nominal atau item.

---

## 4. Import CSV Multi-Baris

Tombol **Import CSV** di halaman daftar invoice mendukung format **1 baris = 1 item** (dikelompokkan berdasarkan `invoice_number`):
- **Kolom invoice:** `invoice_number`, `client_name`, `template_type`, `billing_month`, `issue_date`, `due_date`, `currency`, `status`, `is_recurring`, `dp_paid`, `term_label`, `term_percentage`, `parent_invoice_number`, `notes`.
- **Kolom item (opsional):** `item_category` (`main` | `retainer` | `addon`), `item_title`, `item_description`, `item_period`, `item_qty`, `item_unit_price`.
- `parent_invoice_number` diselesaikan otomatis menjadi `parent_invoice_id` dalam pass kedua di dalam transaksi DB.
- Mendukung format angka polos (`2000000`) maupun Indonesia (`Rp 2.000.000`).

---

## 5. Environment Variables (`.env`)

Gunakan placeholder di bawah dan **jangan pernah commit `.env`** ke Git:

```env
APP_NAME=InvoiceKit
APP_ENV=production
APP_KEY=base64:YOUR_APP_KEY_HERE
APP_DEBUG=false
APP_URL=https://invoicekit.example.com

DB_CONNECTION=sqlite
DB_DATABASE=/var/www/html/database/database.sqlite

# Gmail SMTP untuk email pengingat internal (gunakan App Password Gmail)
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=wibhinatih@gmail.com
MAIL_PASSWORD=YOUR_GMAIL_APP_PASSWORD
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=wibhinatih@gmail.com
MAIL_FROM_NAME="${APP_NAME}"

GMAIL_DEFAULT_FROM=wibhinatih@gmail.com
```

---

## 6. Panduan Deployment & Maintenance

### A. Commit & Push dari MacBook Lokal
```bash
cd ~/Projects/invoicekit
git status
git add .
git commit -m "deskripsi perubahan singkat"
git push
```

### B. Pull Perubahan di Server
```bash
cd /Users/test/Documents/ServerData/invoicekit
git pull
```

### C. Rebuild, Restart & Clear Cache dari `pusat-server`
```bash
cd /Users/test/Documents/ServerData/pusat-server
docker compose up -d --build
docker compose exec invoicekit php artisan migrate --force
docker compose exec invoicekit php artisan optimize:clear
docker compose exec invoicekit php artisan config:cache
docker compose exec invoicekit php artisan route:cache
docker compose exec invoicekit php artisan view:cache
```

### D. Perintah Maintenance Berguna
```bash
# Cek jadwal recurring manual (tanpa menunggu billing_day)
docker compose exec invoicekit php artisan invoices:generate-recurring --force

# Bersihkan flag is_recurring pada arsip lama
docker compose exec invoicekit php artisan invoices:cleanup-recurring --before=2026-11

# Cek log aplikasi
docker compose logs -f invoicekit
```
