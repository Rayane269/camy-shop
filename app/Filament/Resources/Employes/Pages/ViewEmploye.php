<?php

namespace App\Filament\Resources\Employes\Pages;

use App\Filament\Resources\Employes\EmployeResource;
use App\Filament\Support\Operation;
use App\Models\CompteTresorerie;
use App\Models\Employe;
use App\Services\PersonnelService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** @property Employe $record */
class ViewEmploye extends ViewRecord
{
    protected static string $resource = EmployeResource::class;

    public function getTitle(): string
    {
        return $this->record->nom;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('avance')
                ->label('Avance sur salaire')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('warning')
                ->modalDescription('L\'avance sort de la trésorerie et sera retenue sur le prochain salaire.')
                ->schema([
                    TextInput::make('montant')->label('Montant')->numeric()->minValue(1)->suffix('KMF')->required(),
                    TextInput::make('motif')->label('Motif')->maxLength(100),
                    Select::make('compte_id')->label('Payée depuis')->options(fn () => CompteTresorerie::actifs()->pluck('nom', 'id'))
                        ->default(fn () => CompteTresorerie::caisse()->id)->required(),
                    DatePicker::make('date')->label('Date')->default(today())->maxDate(today())->required(),
                ])
                ->action(fn (Action $action, array $data, PersonnelService $service) => Operation::executer($action, fn () => $service->avance(
                    $this->record, (float) $data['montant'], CompteTresorerie::findOrFail($data['compte_id']), auth()->user(), $data['date'], $data['motif'] ?? null,
                ), 'Avance enregistrée')),
            EditAction::make(),
        ];
    }
}
