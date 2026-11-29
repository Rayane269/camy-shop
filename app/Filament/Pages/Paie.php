<?php

namespace App\Filament\Pages;

use App\Filament\Support\Operation;
use App\Models\CompteTresorerie;
use App\Models\Paie as ModelePaie;
use App\Services\PersonnelService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Url;
use UnitEnum;

/** Salaires du mois : préparer, ajuster les primes, payer, imprimer les fiches. */
class Paie extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Salaires';

    protected static ?string $slug = 'salaires';

    protected string $view = 'filament.pages.paie';

    #[Url]
    public ?string $mois = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', (string) $this->mois)) {
            // En début de mois, on paie généralement le mois précédent
            $this->mois = (today()->day <= 10 ? today()->subMonthNoOverflow() : today())->format('Y-m');
        }
    }

    public function updatedMois(): void
    {
        $this->resetTable();
    }

    public static function moisDisponibles(): array
    {
        return collect(range(0, 11))
            ->mapWithKeys(fn ($i) => [($d = today()->startOfMonth()->subMonthsNoOverflow($i))->format('Y-m') => ucfirst($d->translatedFormat('F Y'))])
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preparer')
                ->label('Préparer / recalculer')
                ->icon(Heroicon::OutlinedCalculator)
                ->modalDescription('Calcule le salaire de chaque employé actif à partir des présences et des avances. Les salaires déjà payés ne changent pas.')
                ->requiresConfirmation()
                ->action(function (PersonnelService $service) {
                    $n = $service->preparerMois($this->mois, auth()->user())->count();
                    Notification::make()->success()->title("{$n} salaire(s) calculé(s)")->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $kmf = fn ($state) => Operation::kmf($state);

        return $table
            ->query(fn () => ModelePaie::query()->where('mois', $this->mois)->with('employe'))
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('employe.nom')->label('Employé')->weight('bold')->description(fn (ModelePaie $record) => $record->employe->poste),
                TextColumn::make('salaire_base')->label('Salaire')->alignEnd()->formatStateUsing($kmf),
                TextColumn::make('retenue_absences')->label('Absences')->alignEnd()
                    ->formatStateUsing(fn ($state, ModelePaie $record) => (float) $state ? '−'.Operation::kmf($state) : '—')
                    ->description(fn (ModelePaie $record) => (float) $record->jours_absence ? rtrim(rtrim(number_format((float) $record->jours_absence, 1, ',', ''), '0'), ',').' jour(s)' : null),
                TextColumn::make('primes')->label('Primes')->alignEnd()
                    ->formatStateUsing(fn ($state) => (float) $state ? '+'.Operation::kmf($state) : '—')
                    ->description(fn (ModelePaie $record) => $record->motif_primes),
                TextColumn::make('avances')->label('Avances')->alignEnd()->formatStateUsing(fn ($state) => (float) $state ? '−'.Operation::kmf($state) : '—'),
                TextColumn::make('net')->label('Net à payer')->alignEnd()->weight('bold')->formatStateUsing($kmf)
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : null)
                    ->summarize(Sum::make()->label('Total')->formatStateUsing($kmf)),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn ($state, ModelePaie $record) => $state === 'payee' ? 'Payé le '.$record->payee_le->format('d/m') : 'À payer')
                    ->color(fn ($state) => $state === 'payee' ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('primes')
                    ->label('Prime')
                    ->icon(Heroicon::OutlinedGift)
                    ->color('gray')
                    ->visible(fn (ModelePaie $record) => ! $record->estPayee())
                    ->fillForm(fn (ModelePaie $record) => ['primes' => (float) $record->primes, 'motif_primes' => $record->motif_primes])
                    ->schema([
                        TextInput::make('primes')->label('Prime du mois')->numeric()->minValue(0)->suffix('KMF')->required(),
                        TextInput::make('motif_primes')->label('Motif')->placeholder('Objectif atteint, heures supplémentaires…')->maxLength(120),
                    ])
                    ->action(fn (ModelePaie $record, array $data, PersonnelService $service) => $service->calculer(
                        $record->employe, $record->mois, auth()->user(), (float) $data['primes'], $data['motif_primes'] ?? null)),
                Action::make('payer')
                    ->label('Payer')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->visible(fn (ModelePaie $record) => ! $record->estPayee())
                    ->modalHeading(fn (ModelePaie $record) => 'Payer '.$record->employe->nom)
                    ->modalDescription(fn (ModelePaie $record) => 'Net à verser : '.Operation::kmf($record->net).'. La sortie d\'argent est enregistrée en trésorerie et la fiche est figée.')
                    ->schema([
                        Select::make('compte_id')->label('Payé depuis')->options(fn () => CompteTresorerie::actifs()->pluck('nom', 'id'))
                            ->default(fn () => CompteTresorerie::caisse()->id)->required(),
                        DatePicker::make('date')->label('Date du paiement')->default(today())->maxDate(today())->required(),
                    ])
                    ->action(fn (Action $action, ModelePaie $record, array $data, PersonnelService $service) => Operation::executer($action,
                        fn () => $service->payer($record, CompteTresorerie::findOrFail($data['compte_id']), auth()->user(), $data['date']), 'Salaire payé')),
                Action::make('fiche')
                    ->label('Fiche')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (ModelePaie $record) => route('documents.fiche-paie', $record))
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('Aucun salaire pour ce mois')
            ->emptyStateDescription('Cliquez sur « Préparer / recalculer » pour calculer les salaires à partir des présences.');
    }
}
