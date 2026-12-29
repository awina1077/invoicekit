<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\SenderProfile;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Penagihan';

    protected static ?string $navigationLabel = 'Invoice';

    protected static ?string $modelLabel = 'Invoice';

    protected static ?string $pluralModelLabel = 'Invoice';

    protected static ?int $navigationSort = 0;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Grid::make(['default' => 1, 'lg' => 12])
                    ->schema([
                        Forms\Components\Group::make()
                            ->columnSpan(['lg' => 8])
                            ->schema([
                                Forms\Components\Section::make('Informasi Dokumen')
                                    ->columns(2)
                                    ->schema([
                                        Forms\Components\TextInput::make('invoice_number')
                                            ->label('Nomor Invoice')
                                            ->default(fn (): string => self::generateInvoiceNumber())
                                            ->unique(ignoreRecord: true)
                                            ->required()
                                            ->maxLength(255),
                                        Forms\Components\Select::make('sender_profile_id')
                                            ->label('Profil Pengirim')
                                            ->relationship('senderProfile', 'name')
                                            ->default(fn (): ?int => SenderProfile::query()->where('is_default', true)->value('id'))
                                            ->searchable()
                                            ->preload()
                                            ->required(),
                                        Forms\Components\Select::make('client_id')
                                            ->label('Klien')
                                            ->relationship('client', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                                $set('parent_invoice_id', null);

                                                if ($state && ($client = Client::find($state))) {
                                                    $set('currency', $client->default_currency ?: 'IDR');
                                                }
                                            })
                                            ->required(),
                                        Forms\Components\Select::make('parent_invoice_id')
                                            ->label('Invoice DP Sebelumnya (Opsional)')
                                            ->helperText('Tautkan ke invoice DP/termin sebelumnya untuk melanjutkan pembayaran.')
                                            ->visible(fn (Forms\Get $get): bool => $get('template_type') === 'termin_dp')
                                            ->options(fn (Forms\Get $get, ?Invoice $record): array => self::getParentInvoiceOptions(
                                                clientId: $get('client_id'),
                                                excludeId: $record?->getKey(),
                                            ))
                                            ->getSearchResultsUsing(fn (string $search, Forms\Get $get, ?Invoice $record): array => self::getParentInvoiceOptions(
                                                clientId: $get('client_id'),
                                                excludeId: $record?->getKey(),
                                                search: $search,
                                            ))
                                            ->getOptionLabelUsing(function ($value): ?string {
                                                if (! $value) {
                                                    return null;
                                                }

                                                $invoice = Invoice::query()->with('client')->find($value);

                                                return $invoice?->formatParentOptionLabel();
                                            })
                                            ->searchable()
                                            ->live()
                                            ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state): void {
                                                if ($state && ($parent = Invoice::query()->with('items')->find($state))) {
                                                    if (! $get('client_id') && $parent->client_id) {
                                                        $set('client_id', $parent->client_id);
                                                    }

                                                    if ($parent->currency) {
                                                        $set('currency', $parent->currency);
                                                    }

                                                    if ($get('template_type') !== 'termin_dp') {
                                                        $set('template_type', 'termin_dp');
                                                    }

                                                    if (! $get('term_label')) {
                                                        $set('term_label', 'Pelunasan');
                                                    }

                                                    if ($get('term_percentage') === null || $get('term_percentage') === '') {
                                                        $set('term_percentage', 100);
                                                    }

                                                    if ($parent->items->isNotEmpty()) {
                                                        $copiedItems = [];

                                                        foreach ($parent->items as $item) {
                                                            $qty = (float) $item->qty;
                                                            $unitPrice = (float) $item->unit_price;
                                                            $amount = $qty * $unitPrice;

                                                            $copiedItems[(string) Str::uuid()] = [
                                                                'category' => $item->category === 'addon' ? 'addon' : 'main',
                                                                'title' => $item->title,
                                                                'description' => $item->description,
                                                                'period' => $item->period,
                                                                'qty' => rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'),
                                                                'unit_price' => (string) (int) round($unitPrice),
                                                                'amount' => number_format($amount, 2, '.', ''),
                                                            ];
                                                        }

                                                        $set('items', $copiedItems);
                                                    }

                                                    $accumulatedPaid = $parent->getAccumulatedPaidInChain();
                                                    $set('dp_paid', (string) (int) round($accumulatedPaid));
                                                } else {
                                                    $set('dp_paid', '0');
                                                }

                                                self::recalculateInvoiceTotals($set, $get);
                                            })
                                            ->nullable(),
                                        Forms\Components\DatePicker::make('issue_date')
                                            ->label('Tanggal Terbit')
                                            ->default(fn () => now())
                                            ->live()
                                            ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state, string $operation): void {
                                                if (! $state) {
                                                    return;
                                                }

                                                $parsed = Carbon::parse($state);
                                                $set('billing_month', $parsed->format('Y-m'));

                                                if ($operation === 'create') {
                                                    $ym = $parsed->format('Ym');
                                                    $current = (string) ($get('invoice_number') ?? '');

                                                    if (preg_match('/^INV-\d{6}-(\d+)$/', $current)) {
                                                        $set('invoice_number', preg_replace('/^INV-\d{6}-/', "INV-{$ym}-", $current));
                                                    } else {
                                                        $set('invoice_number', self::generateInvoiceNumber($parsed));
                                                    }
                                                }
                                            })
                                            ->required(),
                                        Forms\Components\TextInput::make('billing_month')
                                            ->label('Bulan Tagihan (Otomatis)')
                                            ->helperText('Otomatis mengikuti Tanggal Terbit (YYYY-MM).')
                                            ->default(fn (): string => now()->format('Y-m'))
                                            ->readOnly()
                                            ->dehydrated()
                                            ->required()
                                            ->maxLength(255),
                                        Forms\Components\DatePicker::make('due_date')
                                            ->label('Jatuh Tempo')
                                            ->nullable(),
                                        Forms\Components\Select::make('currency')
                                            ->label('Mata Uang')
                                            ->options([
                                                'IDR' => 'IDR (Rupiah)',
                                                'USD' => 'USD (Dolar AS)',
                                            ])
                                            ->default('IDR')
                                            ->live()
                                            ->required(),
                                        Forms\Components\Select::make('lang')
                                            ->label('Bahasa Dokumen')
                                            ->options([
                                                'id' => 'Indonesia (ID)',
                                                'en' => 'English (EN)',
                                            ])
                                            ->default('id')
                                            ->required(),
                                        Forms\Components\Select::make('template_type')
                                            ->label('Tipe Template')
                                            ->options([
                                                'retainer_addon' => 'Retainer + Add-on',
                                                'task_based' => 'Task-based',
                                                'termin_dp' => 'Termin DP/Pelunasan',
                                            ])
                                            ->default('retainer_addon')
                                            ->live()
                                            ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state): void {
                                                $items = $get('items') ?? [];

                                                if (is_array($items) && $items !== []) {
                                                    $defaultCategory = $state === 'retainer_addon' ? 'retainer' : 'main';

                                                    foreach ($items as $key => $item) {
                                                        if ($state === 'task_based') {
                                                            $items[$key]['category'] = 'main';
                                                        } elseif ($state === 'termin_dp') {
                                                            if (! in_array($item['category'] ?? '', ['main', 'addon'], true)) {
                                                                $items[$key]['category'] = 'main';
                                                            }
                                                        } elseif (! in_array($item['category'] ?? '', ['retainer', 'addon', 'main'], true)) {
                                                            $items[$key]['category'] = $defaultCategory;
                                                        }
                                                    }

                                                    $set('items', $items);
                                                }

                                                if ($state === 'termin_dp') {
                                                    if (! $get('term_label')) {
                                                        $set('term_label', 'DP 50%');
                                                    }
                                                    if ($get('term_percentage') === null || $get('term_percentage') === '') {
                                                        $set('term_percentage', 50);
                                                    }
                                                }

                                                self::recalculateInvoiceTotals($set, $get);
                                            })
                                            ->required(),
                                        Forms\Components\Select::make('status')
                                            ->label('Status')
                                            ->options([
                                                'draft' => 'Draft',
                                                'sent' => 'Terkirim',
                                                'paid' => 'Lunas',
                                                'overdue' => 'Jatuh Tempo',
                                                'cancelled' => 'Dibatalkan',
                                            ])
                                            ->default('draft')
                                            ->hidden(fn (string $operation): bool => $operation === 'create')
                                            ->required(),
                                        Forms\Components\Toggle::make('is_recurring')
                                            ->label('Invoice Recurring')
                                            ->default(false)
                                            ->inline(false),
                                        Forms\Components\Toggle::make('privy_space')
                                            ->label('Kosongkan ruang TTD untuk Privy')
                                            ->default(false)
                                            ->inline(false)
                                            ->columnSpanFull(),
                                    ]),

                                Forms\Components\Section::make(fn (Forms\Get $get): string => match ($get('template_type')) {
                                    'task_based' => 'Rincian Tugas',
                                    'termin_dp' => 'Rincian Termin / Deliverable',
                                    default => 'Rincian Item (Retainer & Add-on)',
                                })
                                    ->schema([
                                        Forms\Components\Repeater::make('items')
                                            ->label(fn (Forms\Get $get): string => match ($get('../../template_type') ?? $get('template_type')) {
                                                'task_based' => 'Daftar Tugas',
                                                'termin_dp' => 'Rincian Item / Paket',
                                                default => 'Daftar Item',
                                            })
                                            ->addActionLabel(fn (Forms\Get $get): string => match ($get('template_type')) {
                                                'task_based' => 'Tambah Tugas',
                                                'termin_dp' => 'Tambah Item',
                                                default => 'Tambah Item',
                                            })
                                            ->relationship()
                                            ->defaultItems(1)
                                            ->columns(3)
                                            ->live()
                                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get))
                                            ->deleteAction(
                                                fn (Forms\Components\Actions\Action $action) => $action->after(
                                                    fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get)
                                                )
                                            )
                                            ->schema([
                                                Forms\Components\Select::make('category')
                                                    ->label('Kategori')
                                                    ->options(fn (Forms\Get $get): array => match ($get('../../template_type')) {
                                                        'termin_dp' => [
                                                            'main' => 'Paket Utama / Project',
                                                            'addon' => 'Additional Task (Opsional)',
                                                        ],
                                                        default => [
                                                            'retainer' => 'Retainer',
                                                            'addon' => 'Add-on',
                                                            'main' => 'Utama (Main)',
                                                        ],
                                                    })
                                                    ->default(fn (Forms\Get $get): string => ($get('../../template_type') ?? 'retainer_addon') === 'retainer_addon' ? 'retainer' : 'main')
                                                    ->hidden(fn (Forms\Get $get): bool => ($get('../../template_type') ?? 'retainer_addon') === 'task_based')
                                                    ->dehydrated()
                                                    ->live()
                                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get, '../../'))
                                                    ->required(fn (Forms\Get $get): bool => ($get('../../template_type') ?? 'retainer_addon') !== 'task_based'),
                                                Forms\Components\TextInput::make('title')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Nama Tugas / Task',
                                                        'termin_dp' => 'Judul Paket / Deskripsi',
                                                        default => 'Judul Item',
                                                    })
                                                    ->placeholder(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Contoh: Perbaikan Bug Checkout',
                                                        'termin_dp' => 'Contoh: Paket Website Company Profile',
                                                        default => 'Contoh: Maintenance Website & Server',
                                                    })
                                                    ->columnSpan(fn (Forms\Get $get): int => in_array($get('../../template_type') ?? 'retainer_addon', ['task_based', 'termin_dp'], true) ? 2 : 1)
                                                    ->required()
                                                    ->maxLength(255),
                                                Forms\Components\TextInput::make('period')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Tanggal / Sprint',
                                                        default => 'Periode',
                                                    })
                                                    ->placeholder(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Contoh: 25 Des 2026',
                                                        default => 'Contoh: Des 2026',
                                                    })
                                                    ->hidden(fn (Forms\Get $get): bool => ($get('../../template_type') ?? 'retainer_addon') === 'termin_dp')
                                                    ->maxLength(255)
                                                    ->nullable(),
                                                Forms\Components\Textarea::make('description')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Detail Tugas',
                                                        'termin_dp' => 'Rincian Deliverable',
                                                        default => 'Deskripsi',
                                                    })
                                                    ->placeholder(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Jelaskan output atau pengerjaan tugas...',
                                                        'termin_dp' => 'Lingkup pekerjaan pada termin ini...',
                                                        default => 'Rincian layanan rutin atau tambahan...',
                                                    })
                                                    ->rows(2)
                                                    ->columnSpanFull(),
                                                Forms\Components\TextInput::make('qty')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Qty / Jam',
                                                        default => 'Qty',
                                                    })
                                                    ->numeric()
                                                    ->default(1)
                                                    ->required()
                                                    ->live(debounce: 300)
                                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAndInvoiceTotals($set, $get)),
                                                Forms\Components\TextInput::make('unit_price')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Tarif / Harga',
                                                        'termin_dp' => 'Harga Satuan',
                                                        default => 'Harga Satuan',
                                                    })
                                                    ->formatStateUsing(fn ($state): ?string => filled($state) ? (string) (int) round((float) $state) : null)
                                                    ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                                    ->stripCharacters('.')
                                                    ->dehydrateStateUsing(fn ($state): float => filled($state) ? self::parseMoney($state) : 0.0)
                                                    ->inputMode('numeric')
                                                    ->prefix(fn (Forms\Get $get): string => ($get('../../currency') ?? 'IDR') === 'USD' ? '$' : 'Rp')
                                                    ->default(0)
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAndInvoiceTotals($set, $get)),
                                                Forms\Components\Placeholder::make('amount_display')
                                                    ->label(fn (Forms\Get $get): string => match ($get('../../template_type')) {
                                                        'task_based' => 'Total Tugas',
                                                        'termin_dp' => 'Subtotal',
                                                        default => 'Jumlah',
                                                    })
                                                    ->content(function (Forms\Get $get): string {
                                                        $qty = self::parseMoney($get('qty') ?? 0);
                                                        $unitPrice = self::parseMoney($get('unit_price') ?? 0);

                                                        return self::formatCurrencyForExport($qty * $unitPrice, $get('../../currency') ?? 'IDR');
                                                    }),
                                                Forms\Components\Hidden::make('amount')
                                                    ->default(0)
                                                    ->dehydrated(),
                                            ]),
                                    ]),

                                Forms\Components\Section::make('Pengaturan Termin')
                                    ->columns(3)
                                    ->visible(fn (Forms\Get $get): bool => $get('template_type') === 'termin_dp')
                                    ->schema([
                                        Forms\Components\TextInput::make('term_label')
                                            ->label('Label Termin')
                                            ->placeholder('Contoh: DP 50%')
                                            ->default('DP 50%')
                                            ->live(debounce: 300)
                                            ->maxLength(100),
                                        Forms\Components\TextInput::make('term_percentage')
                                            ->label('Persentase (%)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->suffix('%')
                                            ->default(50)
                                            ->live(debounce: 300)
                                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get)),
                                        Forms\Components\TextInput::make('dp_paid')
                                            ->label('Sudah Dibayar / Potongan DP')
                                            ->helperText('Opsional untuk pelunasan.')
                                            ->formatStateUsing(fn ($state): ?string => filled($state) ? (string) (int) round((float) $state) : null)
                                            ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                            ->stripCharacters('.')
                                            ->dehydrateStateUsing(fn ($state): float => filled($state) ? self::parseMoney($state) : 0.0)
                                            ->inputMode('numeric')
                                            ->prefix(fn (Forms\Get $get): string => $get('currency') === 'USD' ? '$' : 'Rp')
                                            ->default(0)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get)),
                                    ]),

                                Forms\Components\Section::make('Catatan & Arsip')
                                    ->schema([
                                        Forms\Components\Textarea::make('notes')
                                            ->label('Catatan Kaki / Scope')
                                            ->rows(3),
                                        Forms\Components\FileUpload::make('pdf_path')
                                            ->label('Arsip PDF (Opsional)')
                                            ->disk('public')
                                            ->directory('invoice-archives')
                                            ->acceptedFileTypes(['application/pdf']),
                                    ]),
                            ]),

                        Forms\Components\Group::make()
                            ->columnSpan(['lg' => 4])
                            ->schema([
                                Forms\Components\Section::make('Ringkasan Tagihan')
                                    ->schema([
                                        Forms\Components\Placeholder::make('retainer_subtotal')
                                            ->label('Subtotal Retainer')
                                            ->visible(fn (Forms\Get $get): bool => ($get('template_type') ?? 'retainer_addon') === 'retainer_addon')
                                            ->content(fn (Forms\Get $get): string => self::formatCurrencyForExport(self::sumCategory($get, 'retainer'), $get('currency'))),
                                        Forms\Components\Placeholder::make('addon_subtotal')
                                            ->label('Subtotal Add-on')
                                            ->visible(fn (Forms\Get $get): bool => in_array($get('template_type') ?? 'retainer_addon', ['retainer_addon', 'termin_dp'], true))
                                            ->content(fn (Forms\Get $get): string => self::formatCurrencyForExport(self::sumCategory($get, 'addon'), $get('currency'))),
                                        Forms\Components\Placeholder::make('main_subtotal')
                                            ->label('Subtotal Utama')
                                            ->visible(fn (Forms\Get $get): bool => ($get('template_type') ?? 'retainer_addon') !== 'retainer_addon')
                                            ->content(fn (Forms\Get $get): string => self::formatCurrencyForExport(self::sumCategory($get, 'main'), $get('currency'))),
                                        Forms\Components\Placeholder::make('subtotal_display')
                                            ->label('Subtotal Keseluruhan')
                                            ->content(fn (Forms\Get $get): string => self::formatCurrencyForExport(self::parseMoney($get('subtotal')), $get('currency'))),
                                        Forms\Components\Hidden::make('subtotal')
                                            ->default(0)
                                            ->dehydrated(),
                                        Forms\Components\Placeholder::make('dp_paid_display')
                                            ->label('Sudah Dibayar / Potongan DP')
                                            ->visible(fn (Forms\Get $get): bool => $get('template_type') === 'termin_dp' || self::parseMoney($get('dp_paid')) > 0)
                                            ->content(fn (Forms\Get $get): string => '- ' . self::formatCurrencyForExport(self::parseMoney($get('dp_paid')), $get('currency'))),
                                        Forms\Components\Placeholder::make('total_amount_display')
                                            ->label(fn (Forms\Get $get): string => $get('template_type') === 'termin_dp'
                                                ? trim(($get('term_label') ?: 'Termin') . ' (DUE NOW)')
                                                : 'TOTAL TAGIHAN')
                                            ->content(fn (Forms\Get $get): string => self::formatCurrencyForExport(self::parseMoney($get('total_amount')), $get('currency'))),
                                        Forms\Components\Hidden::make('total_amount')
                                            ->default(0)
                                            ->dehydrated(),
                                        Forms\Components\Placeholder::make('remaining_balance_display')
                                            ->label('REMAINING BALANCE')
                                            ->visible(fn (Forms\Get $get): bool => $get('template_type') === 'termin_dp')
                                            ->content(function (Forms\Get $get): string {
                                                $subtotal = self::parseMoney($get('subtotal'));
                                                $dpPaid = self::parseMoney($get('dp_paid'));
                                                $dueNow = self::parseMoney($get('total_amount'));
                                                $remaining = max(0, $subtotal - $dpPaid - $dueNow);

                                                return self::formatCurrencyForExport($remaining, $get('currency'));
                                            }),
                                        Forms\Components\Actions::make([
                                            Forms\Components\Actions\Action::make('save_changes')
                                                ->label('Simpan Perubahan')
                                                ->icon('heroicon-o-check')
                                                ->color('primary')
                                                ->visible(fn (string $operation): bool => $operation === 'edit')
                                                ->action(fn ($livewire) => $livewire->saveChanges(false)),
                                            Forms\Components\Actions\Action::make('save_draft')
                                                ->label('Simpan Draft')
                                                ->icon('heroicon-o-document-check')
                                                ->color('gray')
                                                ->visible(fn (string $operation): bool => $operation === 'create')
                                                ->action(fn ($livewire) => $livewire->saveWithStatus('draft', false)),
                                            Forms\Components\Actions\Action::make('save_sent')
                                                ->label('Simpan & Tandai Sent')
                                                ->icon('heroicon-o-paper-airplane')
                                                ->color('info')
                                                ->visible(fn (string $operation): bool => $operation === 'create')
                                                ->action(fn ($livewire) => $livewire->saveWithStatus('sent', false)),
                                            Forms\Components\Actions\Action::make('save_pdf')
                                                ->label('Simpan & Download PDF')
                                                ->icon('heroicon-o-arrow-down-tray')
                                                ->color(fn (string $operation): string => $operation === 'edit' ? 'success' : 'primary')
                                                ->action(fn ($livewire, string $operation) => $operation === 'edit'
                                                    ? $livewire->saveChanges(true)
                                                    : $livewire->saveWithStatus('draft', true)),
                                            Forms\Components\Actions\Action::make('cancel')
                                                ->label('Batal')
                                                ->color('gray')
                                                ->outlined()
                                                ->url(fn (): string => static::getUrl('index')),
                                        ])->extraAttributes(['class' => 'invoice-summary-actions']),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    protected static function sumCategory(Forms\Get $get, string $category): float
    {
        $items = $get('items') ?? [];
        $sum = 0.0;

        foreach ($items as $item) {
            if (($item['category'] ?? 'main') === $category) {
                $sum += self::parseMoney($item['qty'] ?? 0) * self::parseMoney($item['unit_price'] ?? 0);
            }
        }

        return $sum;
    }

    protected static function updateItemAndInvoiceTotals(Forms\Set $set, Forms\Get $get): void
    {
        $qty = self::parseMoney($get('qty') ?? 0);
        $unitPrice = self::parseMoney($get('unit_price') ?? 0);
        $set('amount', number_format($qty * $unitPrice, 2, '.', ''));

        self::recalculateInvoiceTotals($set, $get, '../../');
    }

    public static function parseMoney(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        $cleaned = str_replace(['Rp', '$', ' '], '', $str);
        if (str_contains($cleaned, '.') && str_contains($cleaned, ',')) {
            $cleaned = str_replace('.', '', $cleaned);
            $cleaned = str_replace(',', '.', $cleaned);
        } elseif (str_contains($cleaned, '.') && preg_match('/\.\d{3}(\.|$)/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
        } elseif (str_contains($cleaned, ',')) {
            $cleaned = str_replace(',', '.', $cleaned);
        }

        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }

    protected static function getParentInvoiceOptions(mixed $clientId = null, mixed $excludeId = null, ?string $search = null): array
    {
        $query = Invoice::query()
            ->with('client')
            ->where('template_type', 'termin_dp')
            ->when($clientId, fn (Builder $q, $id): Builder => $q->where('client_id', $id))
            ->when($excludeId, fn (Builder $q, $id): Builder => $q->whereKeyNot($id))
            ->when($search, function (Builder $q, string $term): Builder {
                return $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('invoice_number', 'like', "%{$term}%")
                        ->orWhereHas('client', fn (Builder $cq): Builder => $cq->where('name', 'like', "%{$term}%"));
                });
            })
            ->orderByDesc('issue_date');

        return $query
            ->get()
            ->filter(fn (Invoice $inv): bool => $inv->getProjectRemainingBalance() > 0)
            ->mapWithKeys(fn (Invoice $inv): array => [
                $inv->id => $inv->formatParentOptionLabel(),
            ])
            ->toArray();
    }

    protected static function recalculateInvoiceTotals(Forms\Set $set, Forms\Get $get, string $prefix = ''): void
    {
        $items = $get("{$prefix}items") ?? [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            $qty = self::parseMoney($item['qty'] ?? 0);
            $unitPrice = self::parseMoney($item['unit_price'] ?? 0);
            $subtotal += $qty * $unitPrice;
        }

        $dpPaid = self::parseMoney($get("{$prefix}dp_paid") ?? 0);
        $netBase = max(0, $subtotal - $dpPaid);

        $templateType = $get("{$prefix}template_type") ?? 'retainer_addon';
        if ($templateType === 'termin_dp') {
            $rawPct = $get("{$prefix}term_percentage");
            $pct = ($rawPct !== null && $rawPct !== '') ? (float) $rawPct : 100.0;
            if ($pct <= 0 || $pct > 100) {
                $pct = 100.0;
            }
            $totalAmount = min($netBase, round($subtotal * ($pct / 100), 2));
        } else {
            $totalAmount = $netBase;
        }

        $set("{$prefix}subtotal", number_format($subtotal, 2, '.', ''));
        $set("{$prefix}total_amount", number_format($totalAmount, 2, '.', ''));
    }

    protected static function generateInvoiceNumber(?Carbon $date = null): string
    {
        $maxSeq = 0;

        Invoice::query()
            ->pluck('invoice_number')
            ->each(function (?string $number) use (&$maxSeq): void {
                if (! $number) {
                    return;
                }

                if (str_contains($number, '-')) {
                    $parts = explode('-', $number);
                    $suffix = end($parts);
                    if (ctype_digit($suffix)) {
                        $maxSeq = max($maxSeq, (int) $suffix);
                    }
                }
            });

        $nextSeq = str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
        $ym = ($date ?? now())->format('Ym');

        return "INV-{$ym}-{$nextSeq}";
    }

    protected static function getNextBillingMonth(string $currentBillingMonth): string
    {
        try {
            return Carbon::createFromFormat('Y-m', trim($currentBillingMonth))
                ->startOfMonth()
                ->addMonth()
                ->format('Y-m');
        } catch (\Throwable) {
            return now()->addMonth()->format('Y-m');
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issue_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('No. Invoice')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('template_type')
                    ->label('Tipe Template')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'retainer_addon' => 'Retainer + Add-on',
                        'task_based' => 'Task-based',
                        'termin_dp' => 'Termin DP/Pelunasan',
                        default => $state ?: 'Retainer + Add-on',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'retainer_addon' => 'primary',
                        'task_based' => 'gray',
                        'termin_dp' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('billing_month')
                    ->label('Bulan Tagihan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('issue_date')
                    ->label('Tgl Terbit')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total Tagihan')
                    ->formatStateUsing(fn ($state, Invoice $record): string => self::formatCurrencyForExport($state, $record->currency))
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Draft',
                        'sent' => 'Terkirim',
                        'paid' => 'Lunas',
                        'overdue' => 'Jatuh Tempo',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'sent' => 'info',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        'cancelled' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\ToggleColumn::make('is_recurring')
                    ->label('Recurring'),
                Tables\Columns\TextColumn::make('parentInvoice.invoice_number')
                    ->label('Ref. DP')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('billing_month')
                    ->label('Bulan Tagihan')
                    ->options(fn (): array => Invoice::query()
                        ->select('billing_month')
                        ->distinct()
                        ->orderByDesc('billing_month')
                        ->pluck('billing_month', 'billing_month')
                        ->toArray()),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft',
                        'sent' => 'Terkirim',
                        'paid' => 'Lunas',
                        'overdue' => 'Jatuh Tempo',
                        'cancelled' => 'Dibatalkan',
                    ]),
                Tables\Filters\SelectFilter::make('template_type')
                    ->label('Tipe Template')
                    ->options([
                        'retainer_addon' => 'Retainer + Add-on',
                        'task_based' => 'Task-based',
                        'termin_dp' => 'Termin DP/Pelunasan',
                    ]),
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\TernaryFilter::make('is_recurring')
                    ->label('Recurring / Non-Recurring')
                    ->placeholder('Semua')
                    ->trueLabel('Recurring')
                    ->falseLabel('Non-Recurring'),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export Excel')
                    ->exports([
                        ExcelExport::make()
                            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                                'client',
                                'parentInvoice',
                                'items',
                                'senderProfile',
                            ]))
                            ->withFilename(fn (): string => 'Laporan-Invoice-' . now()->format('Y-m-d'))
                            ->withColumns([
                                Column::make('invoice_number')->heading('No. Invoice'),
                                Column::make('client.name')->heading('Klien'),
                                Column::make('template_type')
                                    ->heading('Tipe Template')
                                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                                        'retainer_addon' => 'Retainer + Add-on',
                                        'task_based' => 'Task-based',
                                        'termin_dp' => 'Termin DP/Pelunasan',
                                        default => (string) ($state ?: '-'),
                                    }),
                                Column::make('term_label')
                                    ->heading('Label Termin')
                                    ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                Column::make('term_percentage')
                                    ->heading('Persentase (%)')
                                    ->getStateUsing(fn (Invoice $record): ?float => $record->term_percentage !== null ? (float) $record->term_percentage : null)
                                    ->format('0"%"'),
                                Column::make('parentInvoice.invoice_number')
                                    ->heading('Ref. Invoice DP')
                                    ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                Column::make('billing_month')->heading('Bulan Tagihan'),
                                Column::make('issue_date')
                                    ->heading('Tanggal Terbit')
                                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d-m-Y') : '-'),
                                Column::make('due_date')
                                    ->heading('Jatuh Tempo')
                                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d-m-Y') : '-'),
                                Column::make('currency')->heading('Mata Uang'),
                                Column::make('items_summary')
                                    ->heading('Ringkasan Item')
                                    ->getStateUsing(fn (Invoice $record): string => $record->items->pluck('title')->filter()->implode(', ') ?: '-'),
                                Column::make('subtotal')
                                    ->heading('Subtotal')
                                    ->getStateUsing(fn (Invoice $record): float => (float) $record->subtotal)
                                    ->format('"Rp "#,##0'),
                                Column::make('dp_paid')
                                    ->heading('DP Dibayar')
                                    ->getStateUsing(fn (Invoice $record): float => (float) $record->dp_paid)
                                    ->format('"Rp "#,##0'),
                                Column::make('total_amount')
                                    ->heading('Total Tagihan')
                                    ->getStateUsing(fn (Invoice $record): float => (float) $record->total_amount)
                                    ->format('"Rp "#,##0'),
                                Column::make('remaining_balance')
                                    ->heading('Sisa Tagihan')
                                    ->getStateUsing(fn (Invoice $record): float => $record->template_type === 'termin_dp'
                                        ? max(0, (float) $record->subtotal - (float) $record->dp_paid - (float) $record->total_amount)
                                        : 0.0)
                                    ->format('"Rp "#,##0'),
                                Column::make('status')
                                    ->heading('Status')
                                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                                        'draft' => 'Draft',
                                        'sent' => 'Terkirim',
                                        'paid' => 'Lunas',
                                        'overdue' => 'Jatuh Tempo',
                                        'cancelled' => 'Dibatalkan',
                                        default => (string) $state,
                                    }),
                                Column::make('paid_date')
                                    ->heading('Tanggal Lunas')
                                    ->getStateUsing(fn (Invoice $record): string => $record->status === 'paid' && $record->updated_at
                                        ? $record->updated_at->format('d-m-Y')
                                        : '-'),
                                Column::make('is_recurring')
                                    ->heading('Recurring')
                                    ->getStateUsing(fn (Invoice $record): string => $record->is_recurring ? 'Ya' : 'Tidak'),
                                Column::make('bank_info')
                                    ->heading('Rekening / Bank')
                                    ->getStateUsing(function (Invoice $record): string {
                                        $profile = $record->senderProfile;
                                        if (! $profile) {
                                            return '-';
                                        }

                                        $parts = array_filter([
                                            $profile->bank_name,
                                            $profile->bank_account_number,
                                            $profile->bank_account_name ? "a/n {$profile->bank_account_name}" : null,
                                        ]);

                                        return $parts !== [] ? implode(' - ', $parts) : '-';
                                    }),
                            ])
                            ->useTableQuery(),
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('preview_pdf')
                    ->label('Preview')
                    ->tooltip('Preview PDF')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (Invoice $record): string => "Preview PDF — {$record->invoice_number}")
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Invoice $record): HtmlString => new HtmlString(
                        '<div style="display:flex; justify-content:flex-end; gap:8px; margin-bottom:10px; flex-wrap:wrap;">'
                        . '<a href="' . e(route('invoices.print', $record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#2563eb; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Print A4</a>'
                        . '<a href="' . e(route('invoices.print', ['invoice' => $record, 'download' => 'png'])) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#10b981; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download Image (PNG)</a>'
                        . '<a href="' . e(route('invoices.pdf.download', $record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#0f172a; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download PDF</a>'
                        . '</div>'
                        . '<iframe src="' . e(route('invoices.pdf.preview', $record)) . '" style="width:100%; height:75vh; border:none;"></iframe>'
                    )),
                Tables\Actions\EditAction::make()
                    ->label('Edit'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('print_a4')
                        ->label('Print A4')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->url(fn (Invoice $record): string => route('invoices.print', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (Invoice $record): string => route('invoices.pdf.download', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_png')
                        ->label('Download Image (PNG)')
                        ->icon('heroicon-o-photo')
                        ->color('primary')
                        ->url(fn (Invoice $record): string => route('invoices.print', ['invoice' => $record, 'download' => 'png']))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('toggle_paid')
                        ->label(fn (Invoice $record): string => $record->status === 'paid' ? 'Batal Lunas' : 'Tandai Lunas')
                        ->icon('heroicon-o-check-circle')
                        ->color(fn (Invoice $record): string => $record->status === 'paid' ? 'gray' : 'success')
                        ->action(function (Invoice $record): void {
                            $record->update([
                                'status' => $record->status === 'paid' ? 'sent' : 'paid',
                            ]);

                            Notification::make()
                                ->title("{$record->invoice_number} → " . strtoupper($record->status))
                                ->success()
                                ->send();
                        }),
                    Tables\Actions\Action::make('settlement')
                        ->label('+ Pelunasan')
                        ->icon('heroicon-o-banknotes')
                        ->color('primary')
                        ->visible(fn (Invoice $record): bool => $record->template_type === 'termin_dp' && $record->status === 'paid')
                        ->action(function (Invoice $record) {
                            $settlement = DB::transaction(function () use ($record): Invoice {
                                $contractTotal = (float) ($record->project?->contract_value ?? ((float) $record->total_amount * 2));
                                $dpPaid = (float) $record->total_amount;
                                $remaining = max(0, $contractTotal - $dpPaid);

                                $inv = Invoice::create([
                                    'invoice_number' => self::generateInvoiceNumber(),
                                    'sender_profile_id' => $record->sender_profile_id,
                                    'client_id' => $record->client_id,
                                    'parent_invoice_id' => $record->id,
                                    'template_type' => 'termin_dp',
                                    'billing_month' => now()->format('Y-m'),
                                    'issue_date' => now()->toDateString(),
                                    'due_date' => now()->addDays(7)->toDateString(),
                                    'currency' => $record->currency ?: 'IDR',
                                    'lang' => $record->lang ?: 'id',
                                    'subtotal' => $contractTotal,
                                    'dp_paid' => $dpPaid,
                                    'total_amount' => $remaining,
                                    'status' => 'draft',
                                    'privy_space' => $record->privy_space,
                                    'notes' => "Telah diterima pembayaran DP melalui {$record->invoice_number} (" . self::formatCurrencyForExport($dpPaid, $record->currency) . ').',
                                ]);

                                $inv->items()->create([
                                    'category' => 'main',
                                    'title' => $record->project?->name ?? 'Pelunasan Proyek',
                                    'description' => 'Penyelesaian penuh & handover',
                                    'period' => 'Final',
                                    'qty' => 1,
                                    'unit_price' => $contractTotal,
                                    'amount' => $contractTotal,
                                ]);

                                return $inv;
                            });

                            Notification::make()
                                ->title("Invoice pelunasan {$settlement->invoice_number} dibuat")
                                ->success()
                                ->send();

                            return redirect(static::getUrl('edit', ['record' => $settlement]));
                        }),
                    Tables\Actions\Action::make('create_recurring_schedule')
                        ->label('Buat Jadwal Recurring')
                        ->icon('heroicon-o-arrow-path')
                        ->color('info')
                        ->url(fn (Invoice $record): string => RecurringScheduleResource::getUrl('create', [
                            'source_invoice_id' => $record->getKey(),
                        ])),
                    Tables\Actions\Action::make('duplicate')
                        ->label('Duplikat')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('info')
                        ->modalHeading('Duplikat Invoice')
                        ->modalDescription('Buat salinan invoice ini untuk bulan tagihan berikutnya.')
                        ->form(fn (Invoice $record): array => [
                            Forms\Components\TextInput::make('invoice_number')
                                ->label('Nomor Invoice Baru')
                                ->default(fn (): string => self::generateInvoiceNumber())
                                ->unique(table: Invoice::class, column: 'invoice_number')
                                ->required(),
                            Forms\Components\TextInput::make('billing_month')
                                ->label('Bulan Tagihan Baru (YYYY-MM)')
                                ->default(fn (): string => self::getNextBillingMonth($record->billing_month))
                                ->required(),
                            Forms\Components\Radio::make('copy_mode')
                                ->label('Item yang Disalin')
                                ->options([
                                    'all' => 'Salin semua item',
                                    'retainer' => 'Salin item retainer saja',
                                ])
                                ->default('all')
                                ->required(),
                        ])
                        ->action(function (Invoice $record, array $data): void {
                            $newInvoice = DB::transaction(function () use ($record, $data): Invoice {
                                $itemsQuery = $record->items();
                                if ($data['copy_mode'] === 'retainer') {
                                    $itemsQuery->where('category', 'retainer');
                                }
                                $itemsToCopy = $itemsQuery->get();

                                $subtotal = (float) $itemsToCopy->sum('amount');

                                $duplicate = $record->replicate([
                                    'invoice_number',
                                    'parent_invoice_id',
                                    'billing_month',
                                    'issue_date',
                                    'due_date',
                                    'subtotal',
                                    'dp_paid',
                                    'total_amount',
                                    'status',
                                    'pdf_path',
                                ]);

                                $duplicate->invoice_number = $data['invoice_number'];
                                $duplicate->parent_invoice_id = null;
                                $duplicate->billing_month = $data['billing_month'];
                                $duplicate->issue_date = now()->toDateString();
                                $duplicate->due_date = null;
                                $duplicate->subtotal = $subtotal;
                                $duplicate->dp_paid = 0;
                                $duplicate->total_amount = $subtotal;
                                $duplicate->status = 'draft';
                                $duplicate->pdf_path = null;
                                $duplicate->save();

                                foreach ($itemsToCopy as $item) {
                                    $duplicate->items()->create([
                                        'category' => $item->category,
                                        'title' => $item->title,
                                        'description' => $item->description,
                                        'period' => $item->period,
                                        'qty' => $item->qty,
                                        'unit_price' => $item->unit_price,
                                        'amount' => $item->amount,
                                    ]);
                                }

                                return $duplicate;
                            });

                            Notification::make()
                                ->title('Invoice berhasil diduplikasi')
                                ->body("Invoice {$newInvoice->invoice_number} dibuat untuk bulan {$newInvoice->billing_month}.")
                                ->success()
                                ->send();
                        }),
                    Tables\Actions\DeleteAction::make(),
                ])
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Aksi Lainnya'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    ExportBulkAction::make()->label('Export Terpilih'),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function formatCurrencyForExport(mixed $amount, ?string $currency): string
    {
        $value = (float) $amount;

        if ($currency === 'USD') {
            return '$' . number_format($value, 2, '.', ',');
        }

        return 'Rp ' . number_format($value, 0, ',', '.');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}
