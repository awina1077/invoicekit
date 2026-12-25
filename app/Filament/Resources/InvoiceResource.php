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
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
                Forms\Components\Section::make('Informasi Invoice')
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
                                $set('project_id', null);
                                $set('parent_invoice_id', null);

                                if ($state && ($client = Client::find($state))) {
                                    $set('currency', $client->default_currency ?: 'IDR');
                                }
                            })
                            ->required(),
                        Forms\Components\Select::make('project_id')
                            ->label('Proyek')
                            ->relationship(
                                name: 'project',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query, Forms\Get $get): Builder => $query->when(
                                    $get('client_id'),
                                    fn (Builder $q, $clientId): Builder => $q->where('client_id', $clientId)
                                )
                            )
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Forms\Components\Select::make('parent_invoice_id')
                            ->label('Invoice DP Sebelumnya (Opsional)')
                            ->helperText('Tautkan ke invoice DP sebelumnya jika invoice ini adalah Pelunasan.')
                            ->relationship(
                                name: 'parentInvoice',
                                titleAttribute: 'invoice_number',
                                modifyQueryUsing: fn (Builder $query, Forms\Get $get, ?Invoice $record): Builder => $query
                                    ->when($record, fn (Builder $q, Invoice $inv): Builder => $q->whereKeyNot($inv->getKey()))
                                    ->when($get('client_id'), fn (Builder $q, $clientId): Builder => $q->where('client_id', $clientId))
                            )
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state): void {
                                if ($state && ($parent = Invoice::find($state))) {
                                    $set('dp_paid', number_format((float) $parent->total_amount, 2, '.', ''));
                                } else {
                                    $set('dp_paid', '0.00');
                                }

                                self::recalculateInvoiceTotals($set, $get);
                            })
                            ->nullable(),
                        Forms\Components\TextInput::make('billing_month')
                            ->label('Bulan Tagihan (YYYY-MM)')
                            ->placeholder('2026-12')
                            ->default(fn (): string => now()->format('Y-m'))
                            ->required()
                            ->maxLength(255),
                        Forms\Components\DatePicker::make('issue_date')
                            ->label('Tanggal Terbit')
                            ->default(fn () => now())
                            ->required(),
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
                            ->required(),
                    ]),

                Forms\Components\Section::make('Item Invoice')
                    ->schema([
                        Forms\Components\Repeater::make('items')
                            ->label('Daftar Item')
                            ->relationship()
                            ->defaultItems(1)
                            ->columns(3)
                            ->live()
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get))
                            ->schema([
                                Forms\Components\Select::make('category')
                                    ->label('Kategori')
                                    ->options([
                                        'main' => 'Utama (Main)',
                                        'retainer' => 'Retainer',
                                        'addon' => 'Add-on',
                                    ])
                                    ->default('main')
                                    ->required(),
                                Forms\Components\TextInput::make('title')
                                    ->label('Judul Item')
                                    ->required()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('period')
                                    ->label('Periode')
                                    ->placeholder('Contoh: Des 2026')
                                    ->maxLength(255)
                                    ->nullable(),
                                Forms\Components\Textarea::make('description')
                                    ->label('Deskripsi')
                                    ->rows(2)
                                    ->columnSpanFull(),
                                Forms\Components\TextInput::make('qty')
                                    ->label('Qty')
                                    ->numeric()
                                    ->default(1)
                                    ->required()
                                    ->live(debounce: 300)
                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAndInvoiceTotals($set, $get)),
                                Forms\Components\TextInput::make('unit_price')
                                    ->label('Harga Satuan')
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->live(debounce: 300)
                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAndInvoiceTotals($set, $get)),
                                Forms\Components\TextInput::make('amount')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->default(0)
                                    ->readOnly()
                                    ->dehydrated(),
                            ]),
                    ]),

                Forms\Components\Section::make('Ringkasan Pembayaran')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('subtotal')
                            ->label('Subtotal')
                            ->numeric()
                            ->prefix(fn (Forms\Get $get): string => $get('currency') === 'USD' ? '$' : 'Rp')
                            ->default(0)
                            ->readOnly()
                            ->dehydrated(),
                        Forms\Components\TextInput::make('dp_paid')
                            ->label('DP Sudah Dibayar')
                            ->numeric()
                            ->prefix(fn (Forms\Get $get): string => $get('currency') === 'USD' ? '$' : 'Rp')
                            ->default(0)
                            ->live(debounce: 300)
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::recalculateInvoiceTotals($set, $get)),
                        Forms\Components\TextInput::make('total_amount')
                            ->label('Total Tagihan')
                            ->numeric()
                            ->prefix(fn (Forms\Get $get): string => $get('currency') === 'USD' ? '$' : 'Rp')
                            ->default(0)
                            ->readOnly()
                            ->dehydrated(),
                    ]),

                Forms\Components\Section::make('Catatan & Arsip')
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3),
                        Forms\Components\FileUpload::make('pdf_path')
                            ->label('Arsip PDF (Opsional)')
                            ->disk('public')
                            ->directory('invoice-archives')
                            ->acceptedFileTypes(['application/pdf']),
                    ]),
            ]);
    }

    protected static function updateItemAndInvoiceTotals(Forms\Set $set, Forms\Get $get): void
    {
        $qty = (float) ($get('qty') ?? 0);
        $unitPrice = (float) ($get('unit_price') ?? 0);
        $set('amount', number_format($qty * $unitPrice, 2, '.', ''));

        self::recalculateInvoiceTotals($set, $get, '../../');
    }

    protected static function recalculateInvoiceTotals(Forms\Set $set, Forms\Get $get, string $prefix = ''): void
    {
        $items = $get("{$prefix}items") ?? [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            $qty = (float) ($item['qty'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $subtotal += $qty * $unitPrice;
        }

        $dpPaid = (float) ($get("{$prefix}dp_paid") ?? 0);
        $totalAmount = max(0, $subtotal - $dpPaid);

        $set("{$prefix}subtotal", number_format($subtotal, 2, '.', ''));
        $set("{$prefix}total_amount", number_format($totalAmount, 2, '.', ''));
    }

    protected static function generateInvoiceNumber(): string
    {
        $nextId = ((int) Invoice::query()->max('id')) + 1;

        return 'INV-' . now()->format('Ym') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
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
                Tables\Columns\TextColumn::make('project.name')
                    ->label('Proyek')
                    ->searchable()
                    ->placeholder('-'),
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
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total Tagihan')
                    ->money(fn (Invoice $record): string => $record->currency ?: 'IDR')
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
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export Excel')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn (): string => 'Laporan-Invoice-' . now()->format('Y-m-d'))
                            ->withColumns([
                                Column::make('invoice_number')->heading('No. Invoice'),
                                Column::make('client.name')->heading('Klien'),
                                Column::make('project.name')->heading('Proyek'),
                                Column::make('billing_month')->heading('Bulan Tagihan'),
                                Column::make('issue_date')
                                    ->heading('Tanggal Terbit')
                                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d-m-Y') : '-'),
                                Column::make('due_date')
                                    ->heading('Jatuh Tempo')
                                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d-m-Y') : '-'),
                                Column::make('currency')->heading('Mata Uang'),
                                Column::make('subtotal')
                                    ->heading('Subtotal')
                                    ->formatStateUsing(fn ($state, Invoice $record): string => self::formatCurrencyForExport($state, $record->currency)),
                                Column::make('dp_paid')
                                    ->heading('DP Dibayar')
                                    ->formatStateUsing(fn ($state, Invoice $record): string => self::formatCurrencyForExport($state, $record->currency)),
                                Column::make('total_amount')
                                    ->heading('Total Tagihan')
                                    ->formatStateUsing(fn ($state, Invoice $record): string => self::formatCurrencyForExport($state, $record->currency)),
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
                            ]),
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('preview_pdf')
                    ->label('Preview PDF')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Invoice $record): string => route('invoices.pdf.preview', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('download_pdf')
                    ->label('Download PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->url(fn (Invoice $record): string => route('invoices.pdf.download', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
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
