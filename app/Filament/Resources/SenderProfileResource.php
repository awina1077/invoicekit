<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SenderProfileResource\Pages;
use App\Models\SenderProfile;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SenderProfileResource extends Resource
{
    protected static ?string $model = SenderProfile::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Profil Pengirim';

    protected static ?string $modelLabel = 'Profil Pengirim';

    protected static ?string $pluralModelLabel = 'Profil Pengirim';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Pengirim')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Pengirim / Bisnis')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->label('No. Telepon / WhatsApp')
                            ->tel()
                            ->maxLength(255),
                        Forms\Components\Toggle::make('is_default')
                            ->label('Jadikan Profil Default')
                            ->default(false)
                            ->inline(false),
                        Forms\Components\Textarea::make('address')
                            ->label('Alamat')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Informasi Rekening Bank')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('bank_name')
                            ->label('Nama Bank')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('bank_account_number')
                            ->label('Nomor Rekening')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('bank_account_name')
                            ->label('Atas Nama Rekening')
                            ->maxLength(255),
                    ]),

                Forms\Components\Section::make('Logo & Tanda Tangan')
                    ->columns(2)
                    ->schema([
                        Forms\Components\FileUpload::make('logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('sender-logos')
                            ->imageEditor(),
                        Forms\Components\FileUpload::make('signature_path')
                            ->label('Tanda Tangan')
                            ->image()
                            ->disk('public')
                            ->directory('sender-signatures')
                            ->imageEditor(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('logo_path')
                    ->label('Logo')
                    ->disk('public')
                    ->circular(),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Pengirim')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                Tables\Columns\TextColumn::make('bank_name')
                    ->label('Bank')
                    ->searchable(),
                Tables\Columns\TextColumn::make('bank_account_number')
                    ->label('No. Rekening')
                    ->copyable(),
                Tables\Columns\IconColumn::make('is_default')
                    ->label('Default')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_default')
                    ->label('Profil Default'),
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
            'index' => Pages\ListSenderProfiles::route('/'),
            'create' => Pages\CreateSenderProfile::route('/create'),
            'edit' => Pages\EditSenderProfile::route('/{record}/edit'),
        ];
    }
}
