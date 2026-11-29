<?php

namespace App\Filament\Resources\OperationTresoreries\Pages;

use App\Enums\CategorieOperation;
use App\Filament\Resources\OperationTresoreries\OperationTresorerieResource;
use App\Filament\Support\Operation;
use App\Filament\Widgets\SoldesTresorerie;
use App\Models\CompteTresorerie;
use App\Services\TresorerieService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListOperationTresoreries extends ListRecords
{
    protected static string $resource = OperationTresorerieResource::class;

    protected ?string $heading = 'Trésorerie';

    protected function getHeaderWidgets(): array
    {
        return [SoldesTresorerie::class];
    }

    public static function comptes(): array
    {
        return CompteTresorerie::actifs()->pluck('nom', 'id')->all();
    }

    protected function getHeaderActions(): array
    {
        $montant = fn () => TextInput::make('montant')->label('Montant')->numeric()->minValue(1)->suffix('KMF')->required();
        $date = fn () => DatePicker::make('date')->label('Date')->default(today())->maxDate(today())->required();

        return [
            Action::make('depense')
                ->label('Dépense')
                ->icon(Heroicon::OutlinedMinusCircle)
                ->color('danger')
                ->modalHeading('Enregistrer une dépense')
                ->schema([
                    Select::make('categorie')->label('Nature')->options(CategorieOperation::depenses())->required()->searchable(),
                    TextInput::make('libelle')->label('Libellé')->placeholder('Loyer novembre, facture MAMWE…')->required()->maxLength(150),
                    $montant(),
                    Select::make('compte_id')->label('Payé depuis')->options(fn () => static::comptes())->default(fn () => CompteTresorerie::caisse()->id)->required(),
                    $date(),
                    TextInput::make('reference')->label('N° de facture / reçu')->maxLength(80),
                    FileUpload::make('justificatif')->label('Photo du reçu')->image()->disk('public')->directory('justificatifs/'.now()->format('Y-m'))->maxSize(8192),
                ])
                ->action(fn (Action $action, array $data, TresorerieService $service) => Operation::executer($action, fn () => $service->depense(
                    CompteTresorerie::findOrFail($data['compte_id']), CategorieOperation::from($data['categorie']), (float) $data['montant'],
                    $data['libelle'], auth()->user(), $data['date'], $data['reference'] ?? null, $data['justificatif'] ?? null,
                ), 'Dépense enregistrée')),

            Action::make('transfert')
                ->label('Transfert')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('gray')
                ->modalHeading('Transfert entre comptes')
                ->modalDescription('Ex. dépôt des espèces à la banque, retrait au guichet, recharge MVola.')
                ->schema([
                    Select::make('de')->label('De')->options(fn () => static::comptes())->default(fn () => CompteTresorerie::caisse()->id)->required(),
                    Select::make('vers')->label('Vers')->options(fn () => static::comptes())->required()->different('de'),
                    $montant(),
                    $date(),
                    TextInput::make('reference')->label('N° de bordereau')->maxLength(80),
                ])
                ->action(fn (Action $action, array $data, TresorerieService $service) => Operation::executer($action, fn () => $service->transferer(
                    CompteTresorerie::findOrFail($data['de']), CompteTresorerie::findOrFail($data['vers']), (float) $data['montant'],
                    auth()->user(), $data['date'], reference: $data['reference'] ?? null,
                ), 'Transfert enregistré')),

            Action::make('apport')
                ->label('Apport / retrait')
                ->icon(Heroicon::OutlinedUser)
                ->color('gray')
                ->modalHeading('Argent du patron')
                ->schema([
                    Radio::make('sens')->label('Opération')->options([
                        CategorieOperation::Apport->value => 'Apport : je mets de l\'argent dans l\'entreprise',
                        CategorieOperation::Retrait->value => 'Retrait : je prends de l\'argent pour moi',
                    ])->default(CategorieOperation::Apport->value)->required(),
                    Select::make('compte_id')->label('Compte')->options(fn () => static::comptes())->default(fn () => CompteTresorerie::caisse()->id)->required(),
                    $montant(),
                    $date(),
                    TextInput::make('libelle')->label('Commentaire')->maxLength(150),
                ])
                ->action(fn (Action $action, array $data, TresorerieService $service) => Operation::executer($action, fn () => $service->apportRetrait(
                    CompteTresorerie::findOrFail($data['compte_id']), CategorieOperation::from($data['sens']), (float) $data['montant'],
                    auth()->user(), $data['date'], $data['libelle'] ?? null,
                ), 'Opération enregistrée')),
        ];
    }

    public function getTabs(): array
    {
        return [
            'tout' => Tab::make('Tout'),
            'entrees' => Tab::make('Entrées')->modifyQueryUsing(fn (Builder $query) => $query->where('montant', '>', 0)),
            'sorties' => Tab::make('Sorties')->modifyQueryUsing(fn (Builder $query) => $query->where('montant', '<', 0)),
            'depenses' => Tab::make('Dépenses')->modifyQueryUsing(fn (Builder $query) => $query->depenses()),
        ];
    }
}
