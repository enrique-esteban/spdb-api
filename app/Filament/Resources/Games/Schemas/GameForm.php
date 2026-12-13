<?php

namespace App\Filament\Resources\Games\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class GameForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $old, ?string $state): void {
                        // Only auto-fill the slug while it still matches the previous name.
                        if (($get('slug') ?? '') === Str::slug($old ?? '')) {
                            $set('slug', Str::slug($state ?? ''));
                        }
                    }),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('igdb_id')
                    ->label('ID de IGDB')
                    ->integer()
                    ->minValue(1)
                    ->unique(ignoreRecord: true),
                DatePicker::make('first_release_date')
                    ->label('Fecha de lanzamiento'),
                TextInput::make('rating')
                    ->label('Valoración')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01),
                TextInput::make('cover_image_id')
                    ->label('ID de imagen de la portada en IGDB')
                    ->helperText('Por ejemplo, «co1wyy».')
                    ->alphaDash()
                    ->maxLength(255),
                Textarea::make('summary')
                    ->label('Resumen')
                    ->rows(5)
                    ->columnSpanFull(),
            ]);
    }
}
