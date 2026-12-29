<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseResource\Pages;
use App\Models\Expense;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Pengeluaran';

    protected static ?string $modelLabel = 'Pengeluaran';

    protected static ?string $pluralModelLabel = 'Pengeluaran';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Pengeluaran')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('category')
                            ->label('Kategori')
                            ->options([
                                'salary' => 'Gaji Karyawan',
                                'freelance' => 'Freelance',
                                'vendor' => 'Vendor',
                                'operational' => 'Operasional',
                            ])
                            ->default('salary')
                            ->required(),
                        Forms\Components\TextInput::make('recipient_name')
                            ->label('Nama Penerima')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('billing_month')
                            ->label('Bulan Tagihan (YYYY-MM)')
                            ->placeholder('2026-12')
                            ->default(now()->format('Y-m'))
                            ->required()
                            ->maxLength(7),
                        Forms\Components\Toggle::make('is_recurring')
                            ->label('Pengeluaran Berulang')
                            ->default(false)
                            ->inline(false),
                        Forms\Components\Select::make('project_id')
                            ->label('Proyek Terkait')
                            ->relationship('project', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Forms\Components\Select::make('invoice_id')
                            ->label('Invoice Terkait')
                            ->relationship('invoice', 'invoice_number')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                    ]),

                Forms\Components\Section::make('Nominal & Status Pembayaran')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('base_salary')
                            ->label('Gaji Tetap / Nominal Dasar')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->required()
                            ->live(debounce: 300)
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateTotalAmount($set, $get)),
                        Forms\Components\TextInput::make('additional_amount')
                            ->label('Tambahan / Bonus')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->required()
                            ->live(debounce: 300)
                            ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateTotalAmount($set, $get)),
                        Forms\Components\TextInput::make('total_amount')
                            ->label('Total Pengeluaran')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->readOnly()
                            ->dehydrated()
                            ->required(),
                        Forms\Components\Select::make('status')
                            ->label('Status Pembayaran')
                            ->options([
                                'pending' => 'Menunggu',
                                'paid' => 'Sudah Dibayar',
                            ])
                            ->default('pending')
                            ->required(),
                        Forms\Components\DatePicker::make('paid_at')
                            ->label('Tanggal Bayar')
                            ->nullable(),
                    ]),

                Forms\Components\Section::make('Bukti & Catatan')
                    ->schema([
                        Forms\Components\FileUpload::make('proof_path')
                            ->label('Bukti Transfer / Kwitansi')
                            ->disk('public')
                            ->directory('expense-proofs')
                            ->acceptedFileTypes(['image/*', 'application/pdf']),
                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3),
                    ]),
            ]);
    }

    protected static function updateTotalAmount(Forms\Set $set, Forms\Get $get): void
    {
        $base = (float) ($get('base_salary') ?? 0);
        $additional = (float) ($get('additional_amount') ?? 0);
        $set('total_amount', number_format($base + $additional, 2, '.', ''));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('billing_month', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'salary' => 'Gaji',
                        'freelance' => 'Freelance',
                        'vendor' => 'Vendor',
                        'operational' => 'Operasional',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'salary' => 'primary',
                        'freelance' => 'info',
                        'vendor' => 'warning',
                        'operational' => 'gray',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('billing_month')
                    ->label('Bulan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('base_salary')
                    ->label('Nominal Dasar')
                    ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('additional_amount')
                    ->label('Tambahan')
                    ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn ($state): string => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Menunggu',
                        'paid' => 'Sudah Dibayar',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('paid_at')
                    ->label('Tgl Bayar')
                    ->date('d M Y')
                    ->placeholder('-'),
                Tables\Columns\IconColumn::make('is_recurring')
                    ->label('Berulang')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('billing_month')
                    ->label('Bulan Tagihan')
                    ->options(fn (): array => Expense::query()
                        ->select('billing_month')
                        ->distinct()
                        ->orderByDesc('billing_month')
                        ->pluck('billing_month', 'billing_month')
                        ->toArray()),
                Tables\Filters\SelectFilter::make('category')
                    ->label('Kategori')
                    ->options([
                        'salary' => 'Gaji Karyawan',
                        'freelance' => 'Freelance',
                        'vendor' => 'Vendor',
                        'operational' => 'Operasional',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu',
                        'paid' => 'Sudah Dibayar',
                    ]),
                Tables\Filters\TernaryFilter::make('is_recurring')
                    ->label('Pengeluaran Berulang'),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export Excel')
                    ->exports([
                        ExcelExport::make()
                            ->useTableQuery()
                            ->withFilename(fn (): string => 'Laporan-Pengeluaran-' . now()->format('Y-m-d'))
                            ->withColumns([
                                Column::make('recipient_name')->heading('Penerima'),
                                Column::make('category')
                                    ->heading('Kategori')
                                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                                        'salary' => 'Gaji Karyawan',
                                        'freelance' => 'Freelance',
                                        'vendor' => 'Vendor',
                                        'operational' => 'Operasional',
                                        default => (string) $state,
                                    }),
                                Column::make('billing_month')->heading('Bulan Tagihan'),
                                Column::make('base_salary')
                                    ->heading('Nominal Dasar')
                                    ->getStateUsing(fn (Expense $record): float => (float) $record->base_salary)
                                    ->format('"Rp "#,##0'),
                                Column::make('additional_amount')
                                    ->heading('Tambahan')
                                    ->getStateUsing(fn (Expense $record): float => (float) $record->additional_amount)
                                    ->format('"Rp "#,##0'),
                                Column::make('total_amount')
                                    ->heading('Total Pengeluaran')
                                    ->getStateUsing(fn (Expense $record): float => (float) $record->total_amount)
                                    ->format('"Rp "#,##0'),
                                Column::make('status')
                                    ->heading('Status')
                                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                                        'pending' => 'Menunggu',
                                        'paid' => 'Sudah Dibayar',
                                        default => (string) $state,
                                    }),
                                Column::make('paid_at')
                                    ->heading('Tanggal Bayar')
                                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d-m-Y') : '-'),
                                Column::make('is_recurring')
                                    ->heading('Recurring')
                                    ->getStateUsing(fn (Expense $record): string => $record->is_recurring ? 'Ya' : 'Tidak'),
                            ]),
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    ExportBulkAction::make()->label('Export Terpilih'),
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
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
        ];
    }
}
