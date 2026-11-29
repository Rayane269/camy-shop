<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Ventes\VenteResource;
use App\Filament\Support\Whatsapp;
use App\Models\Client;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Créances clients : qui doit combien, depuis quand. */
class Creances extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.creances';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Créances clients';

    protected static ?string $navigationLabel = 'Créances clients';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    /** Somme due et plus ancienne échéance, par client. */
    public static function sousRequete(): \Illuminate\Database\Query\Builder
    {
        return DB::table('ventes')
            ->selectRaw('client_id,
                SUM((total - total_retourne) - (montant_paye - montant_rembourse)) as du,
                COUNT(*) as nb_factures,
                MIN(COALESCE(date_echeance, created_at)) as plus_ancienne_echeance,
                SUM(CASE WHEN date_echeance < ? THEN (total - total_retourne) - (montant_paye - montant_rembourse) ELSE 0 END) as du_en_retard', [today()->toDateString()])
            ->whereRaw('(total - total_retourne) - (montant_paye - montant_rembourse) > 0.009')
            ->groupBy('client_id');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = DB::query()->fromSub(static::sousRequete(), 'c')->count();

        return $n ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function table(Table $table): Table
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';

        return $table
            ->query(fn () => Client::query()
                ->joinSub(static::sousRequete(), 'creances', 'creances.client_id', '=', 'clients.id')
                ->select('clients.*', 'creances.du', 'creances.nb_factures', 'creances.plus_ancienne_echeance', 'creances.du_en_retard'))
            ->defaultSort('du', 'desc')
            ->emptyStateHeading('Aucune créance')
            ->emptyStateDescription('Tous les clients sont à jour.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                TextColumn::make('nom')->label('Client')->searchable()->weight('bold')
                    ->description(fn (Client $c) => $c->telephone),
                TextColumn::make('nb_factures')->label('Factures dues')->alignCenter(),
                TextColumn::make('plus_ancienne_echeance')
                    ->label('Plus ancienne échéance')
                    ->date('d/m/Y')
                    ->sortable()
                    ->description(function (Client $c) {
                        $jours = (int) Carbon::parse($c->plus_ancienne_echeance)->startOfDay()->diffInDays(today(), false);

                        return $jours > 0 ? "en retard de {$jours} j" : 'à échoir';
                    })
                    ->color(fn (Client $c) => Carbon::parse($c->plus_ancienne_echeance)->lt(today()) ? 'danger' : null),
                TextColumn::make('du_en_retard')->label('Dont en retard')->formatStateUsing($kmf)->alignEnd()
                    ->color(fn ($state) => (float) $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('plafond_credit')->label('Plafond')->formatStateUsing($kmf)->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('du')->label('Total dû')->formatStateUsing($kmf)->alignEnd()->sortable()->weight('bold')
                    ->summarize(Sum::make()->label('Total')->formatStateUsing($kmf)),
            ])
            ->filters([
                Filter::make('en_retard')->label('Seulement les retards')->toggle()
                    ->query(fn (Builder $query) => $query->where('creances.du_en_retard', '>', 0)),
            ])
            ->recordActions([
                Whatsapp::action('relance_client', 'Relancer'),
                Action::make('releve')
                    ->label('Relevé')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->url(fn (Client $c) => route('documents.releve', $c))
                    ->openUrlInNewTab(),
                Action::make('ventes')
                    ->label('Factures')
                    ->icon(Heroicon::OutlinedReceiptPercent)
                    ->url(fn (Client $c) => VenteResource::getUrl('index', [
                        'filters' => ['client_id' => ['value' => $c->id], 'a_credit' => ['isActive' => true], 'periode' => ['du' => null]],
                    ])),
            ]);
    }
}
