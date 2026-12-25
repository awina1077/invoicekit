<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RecurringScheduleResource\Pages;
use App\Models\RecurringSchedule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                            ->live()
                            ->afterStateUpdated(fn (Forms\Set $set) => $set('project_id', null))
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
                            ->required(),
                        Forms\Components\TextInput::make('total_cycles')
                            ->label('Total Siklus')
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Forms\Get $get): bool => $get('duration_type') === 'fixed')
                            ->required(fn (Forms\Get $get): bool => $get('duration_type') === 'fixed')
                            ->nullable(),
                        Forms\Components\TextInput::make('completed_cycles')
                            ->label('Siklus Selesai')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Status Aktif')
                            ->default(true)
                            ->inline(false),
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
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->live(debounce: 300)
                                    ->afterStateUpdated(fn (Forms\Set $set, Forms\Get $get) => self::updateItemAmount($set, $get)),
                                Forms\Components\TextInput::make('amount')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->default(0)
                                    ->readOnly()
                                    ->dehydrated(),
                            ]),
                    ]),
            ]);
    }

    protected static function updateItemAmount(Forms\Set $set, Forms\Get $get): void
    {
        $qty = (float) ($get('qty') ?? 0);
        $unitPrice = (float) ($get('unit_price') ?? 0);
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
                Tables\Columns\TextColumn::make('project.name')
                    ->label('Proyek')
                    ->searchable()
                    ->placeholder('-'),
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
                    ->formatStateUsing(fn (RecurringSchedule $record): string => $record->duration_type === 'fixed'
                        ? "{$record->completed_cycles} / {$record->total_cycles}"
                        : "{$record->completed_cycles} / ∞"),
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
