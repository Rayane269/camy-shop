<?php

namespace App\Filament\Resources\OperationTresoreries;

use App\Enums\CategorieOperation;
use App\Filament\Resources\CommandeAchats\CommandeAchatResource;
use App\Filament\Resources\OperationTresoreries\Pages\ListOperationTresoreries;
use App\Filament\Resources\SessionCaisses\SessionCaisseResource;
use App\Filament\Resources\Ventes\VenteResource;
use App\Filament\Support\Operation;
use App\Models\CommandeAchat;
use App\Models\CompteTresorerie;
use App\Models\OperationTresorerie;
use App\Models\Paiement;
use App\Models\Retour;
use App\Models\SessionCaisse;
use App\Services\TresorerieService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

class OperationTresorerieResource extends Resource
{
    protected static ?string $model = OperationTresorerie::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Trésorerie';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'opération';

    protected static ?string $pluralModelLabel = 'trésorerie';

    protected static ?string $navigationLabel = 'Entrées et sorties';

    protected static ?string $slug = 'tresorerie';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Lien vers la vente, le retour, la clôture ou la commande à l'origine de l'opération. */
    public static function urlSource(OperationTresorerie $o): ?string
    {
        return match ($o->source_type) {
            Paiement::class => ($v = $o->source?->vente_id) ? VenteResource::getUrl('view', ['record' => $v]) : null,
            Retour::class => ($v = $o->source?->vente_id) ? VenteResource::getUrl('view', ['record' => $v]) : null,
            SessionCaisse::class => SessionCaisseResource::getUrl('view', ['record' => $o->source_id]),
            CommandeAchat::class => CommandeAchatResource::getUrl('view', ['record' => $o->source_id]),
            default => $o->session_caisse_id ? SessionCaisseResource::getUrl('view', ['record' => $o->session_caisse_id]) : null,
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['compte', 'user', 'source']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date_operation')->orderByDesc('id'))
            ->recordUrl(fn (OperationTresorerie $record) => static::urlSource($record))
            ->columns([
                TextColumn::make('date_operation')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('compte.nom')->label('Compte')->badge()->color('gray'),
                TextColumn::make('libelle')->label('Libellé')->searchable()->wrap()
                    ->description(fn (OperationTresorerie $record) => $record->reference),
                TextColumn::make('categorie')->label('Catégorie')->badge(),
                TextColumn::make('montant')->label('Montant')->alignEnd()->weight('bold')->sortable()
                    ->formatStateUsing(fn ($state) => Operation::kmf($state, true))
                    ->color(fn ($state) => (float) $state >= 0 ? 'success' : 'danger')
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => Operation::kmf($state, true))),
                TextColumn::make('user.name')->label('Par')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('compte_id')->label('Compte')->options(fn () => CompteTresorerie::query()->orderBy('ordre')->pluck('nom', 'id')),
                SelectFilter::make('categorie')->label('Catégorie')->multiple()->options(CategorieOperation::class),
                Filter::make('periode')
                    ->schema([
                        DatePicker::make('du')->label('Du'),
                        DatePicker::make('au')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['du'] ?? null, fn (Builder $query, $du) => $query->whereDate('date_operation', '>=', $du))
                        ->when($data['au'] ?? null, fn (Builder $query, $au) => $query->whereDate('date_operation', '<=', $au)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['du'] ?? null) ? 'Du '.Carbon::parse($data['du'])->format('d/m/Y') : null,
                        ($data['au'] ?? null) ? 'Au '.Carbon::parse($data['au'])->format('d/m/Y') : null,
                    ])),
            ])
            ->recordActions([
                Action::make('justificatif')
                    ->label('Reçu')
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->color('gray')
                    ->visible(fn (OperationTresorerie $record) => (bool) $record->justificatif)
                    ->url(fn (OperationTresorerie $record) => Storage::disk('public')->url($record->justificatif))
                    ->openUrlInNewTab(),
                Action::make('annuler')
                    ->label('Annuler')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->visible(fn (OperationTresorerie $record) => $record->peutEtreAnnulee())
                    ->modalHeading('Annuler cette opération ?')
                    ->modalDescription('Une opération inverse est enregistrée à la date du jour : l\'historique reste complet.')
                    ->schema([TextInput::make('motif')->label('Motif')->required()->maxLength(150)])
                    ->action(fn (Action $action, OperationTresorerie $record, array $data, TresorerieService $service) => Operation::executer($action,
                        fn () => $service->annuler($record, auth()->user(), $data['motif']), 'Opération annulée')),
            ])
            ->emptyStateHeading('Aucune opération')
            ->emptyStateDescription('Les ventes s\'inscrivent ici automatiquement. Saisissez vos dépenses avec le bouton « Dépense ».');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOperationTresoreries::route('/'),
        ];
    }
}
