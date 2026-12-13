<?php

namespace App\Filament\Resources\Games\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class GameInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ImageEntry::make('cover_url')
                    ->label('Portada')
                    ->imageHeight(200)
                    ->placeholder('-'),
                TextEntry::make('name')
                    ->label('Nombre'),
                TextEntry::make('slug'),
                TextEntry::make('igdb_id')
                    ->label('ID de IGDB')
                    ->placeholder('-'),
                TextEntry::make('first_release_date')
                    ->label('Fecha de lanzamiento')
                    ->date()
                    ->placeholder('-'),
                TextEntry::make('rating')
                    ->label('Valoración')
                    ->numeric(decimalPlaces: 1)
                    ->placeholder('-'),
                TextEntry::make('summary')
                    ->label('Resumen')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->label('Creado')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }
}
