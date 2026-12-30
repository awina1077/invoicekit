<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RecurringScheduleResource\Pages;
use App\Models\Invoice;
use App\Models\RecurringSchedule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class RecurringScheduleResource extends Resource
{
    protected static ?string $model = RecurringSchedule::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationGroup = 'Penagihan';

    protected static ?string $navigationLabel = 'Jadwal Recurring';

    protected static ?string $modelLabel = 'Jadwal Recurring';

    protected static ?string $pluralModelLabel = 'Jadwal Recurring';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Ambil Data dari Invoice')
                    ->description('Pilih invoice yang sudah ada untuk mengisi otomatis profil, klien, proyek, dan item tagihan.')
                    ->schema([
                        Forms\Components\Select::make('source_invoice_id')
                            ->label('Ambil dari Invoice (Opsional)')
                            ->placeholder('Cari nomor invoice atau nama klien...')
                            ->options(fn (): array => self::getSourceInvoiceOptions())
                            ->getSearchResultsUsing(fn (string $search): array => self::getSourceInvoiceOptions($search))
                            ->getOptionLabelUsing(function ($value): ?string {
                                if (! $value) {
                                    return null;
                                }

                                $invoice = Invoice::query()->with('client')->find($value);

                                return $invoice ? self::formatSourceInvoiceLabel($invoice) : null;
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, ?string $state): void {
                                if (! $state) {
                                    return;
                                }

                                $invoice = Invoice::query()->with('items')->find($state);
                                if (! $invoice) {
                                    return;
                                }

                                $mapped = self::mapInvoiceToScheduleData($invoice);

                                $set('sender_profile_id', $mapped['sender_profile_id']);
                                $set('client_id', $mapped['client_id']);
                                $set('template_type', $mapped['template_type']);
                                $set('currency', $mapped['currency']);
                                $set('notes', $mapped['notes']);

                                if (! $get('billing_day') && $mapped['billing_day']) {
                                    $set('billing_day', $mapped['billing_day']);
                                }

                                if ($mapped['default_items'] !== []) {
                                    $set('default_items', $mapped['default_items']);
                                }
                            })
                            ->nullable(),
                    ]),

                Forms\Components\Section::make('Informasi Jadwal')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('sender_profile_id')
                            ->label('Profil Pengirim')
                            ->relationship('senderProfile', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\Select::make('client_id')
                            ->label('Klien')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\Select::make('template_type')
                            ->label('Tipe Template')
                            ->options([
                                'retainer_addon' => 'Retainer + Add-on',
                                'task_based' => 'Task-based',
                                'termin_dp' => 'Termin DP/Pelunasan',
                            ])
                            ->default('retainer_addon')
                            ->required(),
                        Forms\Components\Select::make('currency')
                            ->label('Mata Uang')
                            ->options([
                                'IDR' => 'IDR (Rupiah)',
                                'USD' => 'USD (Dolar AS)',
                            ])
                            ->default('IDR')
                            ->required(),
                        Forms\Components\TextInput::make('billing_day')
                            ->label('Tanggal Tagih (1–31)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(31)
                            ->required(),
                        Forms\Components\Select::make('duration_type')
                            ->label('Tipe Durasi')
                            ->options([
                                'indefinite' => 'Tanpa Batas (Indefinite)',
                                'fixed' => 'Tetap (Fixed)',
                            ])
                            ->default('indefinite')
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                if ($state !== 'fixed') {
                                    $set('total_cycles', null);
                                }
                            })
                            ->required(),
                        Forms\Components\TextInput::make('total_cycles')
                            ->label('Total Siklus')
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Forms\Get $get): bool => $get('duration_type') === 'fixed')
                            ->required(fn (Forms\Get $get): bool => $get('duration_type') === 'fixed')
                            ->dehydrateStateUsing(fn ($state, Forms\Get $get): ?int => $get('duration_type') === 'fixed' && filled($state) ? (int) $state : null)
                            ->nullable(),
                        Forms\Components\TextInput::make('completed_cycles')
                            ->label('Siklus Selesai')
                            ->helperText('Otomatis dihitung dari jumlah invoice yang terhubung ke jadwal ini.')
                            ->numeric()
                            ->default(0)
                            ->formatStateUsing(fn (?RecurringSchedule $record): int => $record?->getCompletedCyclesCount() ?? 0)
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Status Aktif')
                            ->default(true)
                            ->inline(false),
                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan Default')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Item Tagihan Default')
                    ->schema([
                        Forms\Components\Repeater::make('default_items')
                            ->label('Daftar Item Default')
                            ->columns(3)
                            ->defaultItems(1)
                            ->required()
                            ->schema([
                                Forms\Components\Select::make('category')
                                    ->label('Kategori')
                                    ->options([
                                        'retainer' => 'Retainer',
                                        'addon' => 'Add-on',
                                        'main' => 'Utama (Main)',
                                    ])
                                    ->default('retainer')
                                    ->required(),
                                Forms\Components\TextInput::make('title')
                                    ->label('Judul Item')
                                    ->required()
                                    ->columnSpan(2),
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
                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAmount($set, $get)),
                                Forms\Components\TextInput::make('unit_price')
                                    ->label('Harga Satuan')
                                    ->formatStateUsing(fn ($state): ?string => filled($state) ? (string) (int) round((float) $state) : null)
                                    ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                    ->stripCharacters('.')
                                    ->dehydrateStateUsing(fn ($state): float => filled($state) ? InvoiceResource::parseMoney($state) : 0.0)
                                    ->inputMode('numeric')
                                    ->prefix(fn (Forms\Get $get): string => ($get('../../currency') ?? 'IDR') === 'USD' ? '$' : 'Rp')
                                    ->default(0)
                                    ->required()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAmount($set, $get)),
                                Forms\Components\Placeholder::make('amount_display')
                                    ->label('Jumlah')
                                    ->content(function (Forms\Get $get): string {
                                        $qty = InvoiceResource::parseMoney($get('qty') ?? 0);
                                        $unitPrice = InvoiceResource::parseMoney($get('unit_price') ?? 0);
                                        $amount = $qty * $unitPrice;
                                        $currency = $get('../../currency') ?? 'IDR';

                                        return $currency === 'USD'
                                            ? '$' . number_format($amount, 2, '.', ',')
                                            : 'Rp ' . number_format($amount, 0, ',', '.');
                                    }),
                                Forms\Components\Hidden::make('amount')
                                    ->default(0)
                                    ->dehydrated(),
                            ]),
                    ]),
            ]);
    }

    public static function getSourceInvoiceOptions(?string $search = null): array
    {
        return Invoice::query()
            ->with('client')
            ->when($search, function (Builder $query, string $term): Builder {
                return $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('invoice_number', 'like', "%{$term}%")
                        ->orWhereHas('client', fn (Builder $cq): Builder => $cq->where('name', 'like', "%{$term}%"));
                });
            })
            ->orderByDesc('is_recurring')
            ->orderByDesc('issue_date')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Invoice $invoice): array => [
                $invoice->id => self::formatSourceInvoiceLabel($invoice),
            ])
            ->toArray();
    }

    public static function formatSourceInvoiceLabel(Invoice $invoice): string
    {
        $clientName = trim((string) ($invoice->client?->name ?? 'Tanpa Klien'));
        $currency = $invoice->currency ?: 'IDR';
        $amount = $currency === 'USD'
            ? '$' . number_format((float) $invoice->total_amount, 2, '.', ',')
            : 'Rp ' . number_format((float) $invoice->total_amount, 0, ',', '.');
        $recurringTag = $invoice->is_recurring ? ' ★ Recurring' : '';

        return "{$invoice->invoice_number} | {$clientName} | {$amount}{$recurringTag}";
    }

    public static function mapInvoiceToScheduleData(Invoice $invoice): array
    {
        $invoice->loadMissing('items');

        $items = [];
        foreach ($invoice->items as $item) {
            $qty = (float) $item->qty;
            $unitPrice = (float) $item->unit_price;

            $items[(string) Str::uuid()] = [
                'category' => $item->category ?: 'retainer',
                'title' => $item->title,
                'description' => $item->description,
                'qty' => rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'),
                'unit_price' => (string) (int) round($unitPrice),
                'amount' => number_format($qty * $unitPrice, 2, '.', ''),
            ];
        }

        return [
            'source_invoice_id' => $invoice->id,
            'sender_profile_id' => $invoice->sender_profile_id,
            'client_id' => $invoice->client_id,
            'template_type' => $invoice->template_type ?: 'retainer_addon',
            'currency' => $invoice->currency ?: 'IDR',
            'billing_day' => $invoice->issue_date?->day ?: now()->day,
            'duration_type' => 'indefinite',
            'completed_cycles' => 0,
            'is_active' => true,
            'notes' => $invoice->notes,
            'default_items' => $items,
        ];
    }

    protected static function updateItemAmount(Forms\Set $set, Forms\Get $get): void
    {
        $qty = InvoiceResource::parseMoney($get('qty') ?? 0);
        $unitPrice = InvoiceResource::parseMoney($get('unit_price') ?? 0);
        $set('amount', number_format($qty * $unitPrice, 2, '.', ''));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('sourceInvoice.invoice_number')
                    ->label('Sumber Invoice')
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('senderProfile.name')
                    ->label('Pengirim')
                    ->searchable(),
                Tables\Columns\TextColumn::make('billing_day')
                    ->label('Tgl Tagih')
                    ->formatStateUsing(fn (int $state): string => "Tgl {$state}")
                    ->sortable(),
                Tables\Columns\TextColumn::make('duration_type')
                    ->label('Durasi')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'indefinite' => 'Tanpa Batas',
                        'fixed' => 'Tetap',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'indefinite' => 'info',
                        'fixed' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('completed_cycles')
                    ->label('Siklus')
                    ->state(function (RecurringSchedule $record): string {
                        $completed = $record->getCompletedCyclesCount();

                        return $record->duration_type === 'fixed'
                            ? "{$completed} / {$record->total_cycles}"
                            : "{$completed} / ∞";
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('duration_type')
                    ->label('Tipe Durasi')
                    ->options([
                        'indefinite' => 'Tanpa Batas',
                        'fixed' => 'Tetap',
                    ]),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status Aktif'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRecurringSchedules::route('/'),
            'create' => Pages\CreateRecurringSchedule::route('/create'),
            'edit' => Pages\EditRecurringSchedule::route('/{record}/edit'),
        ];
    }
}
