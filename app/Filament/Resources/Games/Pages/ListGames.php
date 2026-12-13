<?php

namespace App\Filament\Resources\Games\Pages;

use App\Filament\Resources\Games\GameResource;
use App\Services\Igdb\IgdbGameImporter;
use App\Services\Igdb\IgdbGameNotFoundException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

class ListGames extends ListRecords
{
    protected static string $resource = GameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->importFromIgdbAction(),
            CreateAction::make(),
        ];
    }

    private function importFromIgdbAction(): Action
    {
        return Action::make('importFromIgdb')
            ->label('Importar desde IGDB')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->modalHeading('Importar juego desde IGDB')
            ->modalSubmitActionLabel('Importar')
            ->schema([
                Select::make('igdb_id')
                    ->label('Juego')
                    ->placeholder('Escribe el nombre del juego…')
                    ->searchable()
                    ->searchDebounce(500)
                    ->searchPrompt('Escribe para buscar en IGDB')
                    ->searchingMessage('Buscando en IGDB…')
                    ->noSearchResultsMessage('No hay resultados en IGDB.')
                    ->getSearchResultsUsing(fn (string $search, IgdbGameImporter $importer): array => $this->searchIgdb($importer, $search))
                    ->getOptionLabelUsing(fn (int|string $value, IgdbGameImporter $importer): ?string => $this->igdbOptionLabel($importer, (int) $value))
                    ->required(),
            ])
            ->action(function (array $data, Action $action, IgdbGameImporter $importer): void {
                try {
                    $game = $importer->import((int) $data['igdb_id']);
                } catch (IgdbGameNotFoundException $exception) {
                    $this->notifyImportFailure($exception->getMessage());
                    $action->halt();
                } catch (ConnectionException|RequestException) {
                    $this->notifyImportFailure('No se ha podido conectar con IGDB. Inténtalo de nuevo en un momento.');
                    $action->halt();
                }

                Notification::make()
                    ->success()
                    ->title($game->wasRecentlyCreated ? '¡Partida guardada!' : 'Partida actualizada')
                    ->body("«{$game->name}» se ha importado desde IGDB.")
                    ->send();

                $this->redirect(GameResource::getUrl('view', ['record' => $game]));
            });
    }

    /**
     * @return array<int, string>
     */
    private function searchIgdb(IgdbGameImporter $importer, string $search): array
    {
        try {
            return $importer->search($search);
        } catch (ConnectionException|RequestException) {
            $this->notifyImportFailure('No se ha podido buscar en IGDB. Inténtalo de nuevo en un momento.');

            return [];
        }
    }

    private function igdbOptionLabel(IgdbGameImporter $importer, int $igdbId): ?string
    {
        try {
            return $importer->optionLabel($igdbId);
        } catch (ConnectionException|RequestException) {
            $this->notifyImportFailure('No se ha podido conectar con IGDB. Inténtalo de nuevo en un momento.');

            return null;
        }
    }

    private function notifyImportFailure(string $message): void
    {
        Notification::make()
            ->danger()
            ->title('No se ha podido importar')
            ->body($message)
            ->send();
    }
}
