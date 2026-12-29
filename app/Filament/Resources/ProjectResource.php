<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectResource\Pages;
use App\Models\Project;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Proyek';

    protected static ?string $modelLabel = 'Proyek';

    protected static ?string $pluralModelLabel = 'Proyek';

    protected static ?int $navigationSort = 3;

    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Detail Proyek')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('client_id')
                            ->label('Klien')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Proyek')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('type')
                            ->label('Tipe Proyek')
                            ->options([
                                'one_off' => 'One-Off (Sekali)',
                                'recurring' => 'Recurring (Berulang)',
                            ])
                            ->required(),
                        Forms\Components\TextInput::make('contract_value')
                            ->label('Nilai Kontrak')
                            ->numeric()
                            ->prefix('Rp')
                            ->nullable(),
                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options([
                                'active' => 'Aktif',
                                'completed' => 'Selesai',
                                'archived' => 'Diarsipkan',
                            ])
                            ->default('active')
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Proyek')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'one_off' => 'One-Off',
                        'recurring' => 'Recurring',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'one_off' => 'info',
                        'recurring' => 'primary',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('contract_value')
                    ->label('Nilai Kontrak')
                    ->money('IDR')
                    ->sortable(),
                Tables\Columns\TextColumn::make('paid_total')
                    ->label('Sudah Dibayar')
                    ->state(fn (Project $record): string => 'Rp ' . number_format((float) $record->invoices()->where('status', 'paid')->sum('total_amount'), 0, ',', '.')),
                Tables\Columns\TextColumn::make('remaining_unbilled')
                    ->label('Sisa Unbilled')
                    ->state(function (Project $record): string {
                        $paid = (float) $record->invoices()->where('status', 'paid')->sum('total_amount');
                        $remaining = max(0, (float) ($record->contract_value ?? 0) - $paid);

                        return 'Rp ' . number_format($remaining, 0, ',', '.');
                    }),
                Tables\Columns\TextColumn::make('payment_progress')
                    ->label('Progres')
                    ->badge()
                    ->color('primary')
                    ->state(function (Project $record): string {
                        $cv = (float) ($record->contract_value ?? 0);
                        if ($cv <= 0) {
                            return '0%';
                        }
                        $paid = (float) $record->invoices()->where('status', 'paid')->sum('total_amount');

                        return min(100, (int) round(($paid / $cv) * 100)) . '%';
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'completed' => 'Selesai',
                        'archived' => 'Diarsipkan',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'completed' => 'info',
                        'archived' => 'gray',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client_id')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('type')
                    ->label('Tipe')
                    ->options([
                        'one_off' => 'One-Off',
                        'recurring' => 'Recurring',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'completed' => 'Selesai',
                        'archived' => 'Diarsipkan',
                    ]),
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
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
