# InvoiceKit — Project Specification

## 1. Tech Stack & Conventions
- **Framework:** Laravel 12 + **Filament v3** (STRICT: use Filament v3 syntax only, not v2).
- **Database:** SQLite (`database/database.sqlite`).
- **PDF Generator:** `barryvdh/laravel-dompdf` (Blade templates).
- **Excel Export:** `pxlrbt/filament-excel`.
- **Language:** UI labels in Indonesian / clear business English where appropriate.
- **Currency default:** `IDR` (also support `USD`).

## 2. Database Schema (7 Core Tables)

### 1. `sender_profiles`
- `id`
- `name` (string) — e.g. Personal / The Three Labs
- `address` (text, nullable)
- `email` (string, nullable)
- `phone` (string, nullable)
- `bank_name` (string, nullable)
- `bank_account_number` (string, nullable)
- `bank_account_name` (string, nullable)
- `logo_path` (string, nullable)
- `signature_path` (string, nullable)
- `is_default` (boolean, default false)
- `timestamps`

### 2. `clients`
- `id`
- `name` (string) — Business / client name
- `pic_name` (string, nullable) — Attn name
- `email` (string, nullable)
- `whatsapp` (string, nullable)
- `address` (text, nullable)
- `default_currency` (string, default 'IDR')
- `notes` (text, nullable)
- `timestamps`

### 3. `projects`
- `id`
- `client_id` (foreignId -> clients.id, cascadeOnDelete)
- `name` (string)
- `type` (enum/string: `one_off`, `recurring`)
- `contract_value` (decimal 15,2, nullable)
- `status` (enum/string: `active`, `completed`, `archived`, default 'active')
- `timestamps`

### 4. `recurring_schedules`
- `id`
- `sender_profile_id` (foreignId -> sender_profiles.id)
- `client_id` (foreignId -> clients.id, cascadeOnDelete)
- `project_id` (foreignId -> projects.id, nullable, nullOnDelete)
- `billing_day` (unsignedTinyInteger) — 1..28/31
- `duration_type` (enum/string: `fixed`, `indefinite`, default 'indefinite')
- `total_cycles` (unsignedInteger, nullable)
- `completed_cycles` (unsignedInteger, default 0)
- `default_items` (json) — array of default invoice items
- `is_active` (boolean, default true)
- `timestamps`

### 5. `invoices`
- `id`
- `invoice_number` (string, unique)
- `sender_profile_id` (foreignId -> sender_profiles.id)
- `client_id` (foreignId -> clients.id)
- `project_id` (foreignId -> projects.id, nullable, nullOnDelete)
- `parent_invoice_id` (foreignId -> invoices.id, nullable, nullOnDelete) — links DP invoice to final settlement invoice
- `billing_month` (string) — format `YYYY-MM` or display `November 2026`
- `issue_date` (date)
- `due_date` (date, nullable)
- `currency` (string, default 'IDR')
- `subtotal` (decimal 15,2, default 0)
- `dp_paid` (decimal 15,2, default 0)
- `total_amount` (decimal 15,2, default 0)
- `status` (enum/string: `draft`, `sent`, `paid`, `overdue`, `cancelled`, default 'draft')
- `notes` (text, nullable)
- `pdf_path` (string, nullable) — optional archived PDF from Canva
- `timestamps`

### 6. `invoice_items`
- `id`
- `invoice_id` (foreignId -> invoices.id, cascadeOnDelete)
- `category` (enum/string: `retainer`, `addon`, `main`, default 'main')
- `title` (string)
- `description` (text, nullable)
- `period` (string, nullable)
- `qty` (decimal 10,2, default 1)
- `unit_price` (decimal 15,2, default 0)
- `amount` (decimal 15,2, default 0)
- `timestamps`

### 7. `expenses`
Tracks monthly fixed employee salary + optional additions, and general/project expenses.
- `id`
- `category` (enum/string: `salary`, `freelance`, `vendor`, `operational`, default 'salary')
- `recipient_name` (string)
- `project_id` (foreignId -> projects.id, nullable, nullOnDelete)
- `invoice_id` (foreignId -> invoices.id, nullable, nullOnDelete)
- `billing_month` (string) — format `YYYY-MM`
- `base_salary` (decimal 15,2, default 0)
- `additional_amount` (decimal 15,2, default 0)
- `total_amount` (decimal 15,2, default 0) — `base_salary + additional_amount`
- `paid_at` (date, nullable)
- `status` (enum/string: `pending`, `paid`, default 'pending')
- `notes` (text, nullable)
- `proof_path` (string, nullable)
- `is_recurring` (boolean, default false)
- `timestamps`

## 3. Core Business Logic
1. **Dynamic PDF Filename:**
   When downloading PDF, automatically generate:
   `Invoice - {Client Name} - {Billing Month} - {Issue Date d-m-Y}.pdf`
2. **DP → Final Settlement Link:**
   Use `parent_invoice_id` on `invoices` to link a settlement invoice back to its DP invoice and subtract `dp_paid` from `total_amount`.
3. **Duplicate Invoice Action:**
   Provide a Duplicate action on invoices (optionally copying all items or `retainer` items only) and bumping `billing_month`.
4. **Monthly Export Excel:**
   Support filtering/exporting invoices & expenses by `billing_month` range (this month, next month, custom range A to B).
5. **Net Profit Calculation (Monthly):**
   `Net Profit = SUM(paid invoices in billing_month) - SUM(paid expenses in billing_month)`.