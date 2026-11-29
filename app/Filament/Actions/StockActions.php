<?php

namespace App\Filament\Actions;

use App\Enums\TypeMouvement;
use App\Models\Depot;
use App\Models\Produit;
use App\Services\StockService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Component;
use RuntimeException;

/**
 * Actions de stock réutilisables.
 * - Sur la fiche produit : le produit est déjà connu ($record).
 * - Sur le journal des mouvements : un champ « Produit » est ajouté.
 */
class StockActions
{
    /** @return Action[] */
    public static function toutes(bool $choisirProduit = false): array
    {
        return [
            static::entree($choisirProduit),
            static::inventaire($choisirProduit),
            static::transfert($choisirProduit),
            static::sortie($choisirProduit),
        ];
    }

    public static function entree(bool $choisirProduit = false): Action
    {
        return Action::make('entreeStock')
            ->label('Entrée de stock')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('success')
            ->modalDescription('Réception de marchandise : le prix d\'achat moyen (CUMP) sera recalculé.')
            ->visible(fn () => auth()->user()?->peutGererStock())
            ->schema([
                ...static::champProduit($choisirProduit),
                static::champDepot('depot_id', 'Dépôt'),
                static::champQuantite(),
                TextInput::make('cout_unitaire')
                    ->label('Coût d\'achat unitaire (rendu magasin)')
                    ->helperText('Prix fournisseur + transport + douane, ramené à l\'unité')
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->suffix('KMF')
                    ->default(fn (?Model $record) => $record instanceof Produit ? (float) $record->prix_achat : null),
                Textarea::make('motif')->label('Référence / commentaire')->placeholder('N° BL, facture fournisseur…')->rows(2),
            ])
            ->action(function (array $data, ?Model $record, Action $action, Component $livewire) use ($choisirProduit) {
                static::executer($action, $livewire, function () use ($data, $record, $choisirProduit) {
                    $produit = static::produit($data, $record, $choisirProduit);
                    app(StockService::class)->mouvement(
                        $produit, Depot::findOrFail($data['depot_id']), TypeMouvement::Entree,
                        (float) $data['quantite'], (float) $data['cout_unitaire'], $data['motif'] ?? null,
                    );

                    return "Entrée enregistrée : {$data['quantite']} × {$produit->nom}";
                });
            });
    }

    public static function inventaire(bool $choisirProduit = false): Action
    {
        return Action::make('inventaire')
            ->label('Inventaire')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('warning')
            ->modalDescription('Saisir la quantité réellement comptée : l\'écart est enregistré comme ajustement.')
            ->visible(fn () => auth()->user()?->peutGererStock())
            ->schema([
                ...static::champProduit($choisirProduit),
                static::champDepot('depot_id', 'Dépôt')->live(),
                TextInput::make('quantite_comptee')
                    ->label('Quantité comptée')
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->helperText(function (Get $get, ?Model $record) use ($choisirProduit) {
                        $produit = $choisirProduit ? Produit::find($get('produit_id')) : $record;
                        $depot = $get('depot_id');

                        return $produit instanceof Produit && $depot
                            ? 'Stock théorique : '.$produit->stockDans((int) $depot)
                            : null;
                    }),
                TextInput::make('motif')->label('Motif')->default('Inventaire')->placeholder('Inventaire, casse, perte…'),
            ])
            ->action(function (array $data, ?Model $record, Action $action, Component $livewire) use ($choisirProduit) {
                static::executer($action, $livewire, function () use ($data, $record, $choisirProduit) {
                    $produit = static::produit($data, $record, $choisirProduit);
                    $mvt = app(StockService::class)->inventorier(
                        $produit, Depot::findOrFail($data['depot_id']), (float) $data['quantite_comptee'], $data['motif'] ?? null,
                    );

                    return $mvt ? "Écart enregistré : {$mvt->quantite}" : 'Aucun écart : stock conforme.';
                });
            });
    }

    public static function transfert(bool $choisirProduit = false): Action
    {
        return Action::make('transfert')
            ->label('Transfert')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('info')
            ->visible(fn () => auth()->user()?->peutGererStock() && Depot::where('actif', true)->count() > 1)
            ->schema([
                ...static::champProduit($choisirProduit),
                static::champDepot('depot_id', 'Depuis'),
                static::champDepot('vers_depot_id', 'Vers')->default(null)->different('depot_id'),
                static::champQuantite(),
                TextInput::make('motif')->label('Commentaire'),
            ])
            ->action(function (array $data, ?Model $record, Action $action, Component $livewire) use ($choisirProduit) {
                static::executer($action, $livewire, function () use ($data, $record, $choisirProduit) {
                    $produit = static::produit($data, $record, $choisirProduit);
                    app(StockService::class)->transferer(
                        $produit, Depot::findOrFail($data['depot_id']), Depot::findOrFail($data['vers_depot_id']),
                        (float) $data['quantite'], $data['motif'] ?? null,
                    );

                    return "Transfert effectué : {$data['quantite']} × {$produit->nom}";
                });
            });
    }

    public static function sortie(bool $choisirProduit = false): Action
    {
        return Action::make('sortieStock')
            ->label('Sortie / retour fournisseur')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('danger')
            ->visible(fn () => auth()->user()?->peutGererStock())
            ->schema([
                ...static::champProduit($choisirProduit),
                Select::make('type')
                    ->label('Type')
                    ->options([
                        TypeMouvement::AjustementMoins->value => 'Casse / perte / usage interne',
                        TypeMouvement::RetourFournisseur->value => TypeMouvement::RetourFournisseur->label(),
                    ])
                    ->default(TypeMouvement::AjustementMoins->value)
                    ->required(),
                static::champDepot('depot_id', 'Dépôt'),
                static::champQuantite(),
                TextInput::make('motif')->label('Motif')->required(),
            ])
            ->action(function (array $data, ?Model $record, Action $action, Component $livewire) use ($choisirProduit) {
                static::executer($action, $livewire, function () use ($data, $record, $choisirProduit) {
                    $produit = static::produit($data, $record, $choisirProduit);
                    app(StockService::class)->mouvement(
                        $produit, Depot::findOrFail($data['depot_id']), TypeMouvement::from($data['type']),
                        (float) $data['quantite'], motif: $data['motif'],
                    );

                    return "Sortie enregistrée : {$data['quantite']} × {$produit->nom}";
                });
            });
    }

    // ---------------------------------------------------------------- utilitaires

    private static function champProduit(bool $choisirProduit): array
    {
        if (! $choisirProduit) {
            return [];
        }

        return [
            Select::make('produit_id')
                ->label('Produit')
                ->searchable()
                ->required()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => Produit::where('actif', true)
                    ->where(fn ($q) => $q->whereLike('nom', "%{$search}%")
                        ->orWhereLike('reference', "%{$search}%")
                        ->orWhere('code_barre', $search))
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (Produit $p) => [$p->id => "{$p->reference} — {$p->nom}"]))
                ->getOptionLabelUsing(fn ($value) => ($p = Produit::find($value)) ? "{$p->reference} — {$p->nom}" : null),
        ];
    }

    private static function champDepot(string $nom, string $label): Select
    {
        return Select::make($nom)
            ->label($label)
            ->options(fn () => Depot::where('actif', true)->orderByDesc('principal')->pluck('nom', 'id'))
            ->default(fn () => Depot::principal()?->id)
            ->required();
    }

    private static function champQuantite(): TextInput
    {
        return TextInput::make('quantite')
            ->label('Quantité')
            ->numeric()
            ->minValue(0.001)
            ->required();
    }

    private static function produit(array $data, ?Model $record, bool $choisirProduit): Produit
    {
        return $choisirProduit ? Produit::findOrFail($data['produit_id']) : $record;
    }

    /** Exécute l'opération, affiche une notification, garde la fenêtre ouverte en cas d'erreur. */
    private static function executer(Action $action, Component $livewire, callable $operation): void
    {
        try {
            $message = $operation();
        } catch (InvalidArgumentException|RuntimeException $e) {
            Notification::make()->danger()->title('Opération refusée')->body($e->getMessage())->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title($message)->send();

        // Rafraîchit les tableaux (stock par dépôt, historique) de la page en cours
        $livewire->dispatch('stock-modifie');
    }
}
