<?php

namespace App\Filament\Pages;

use App\Enums\StatutPresence;
use App\Models\Employe;
use App\Models\Pointage;
use App\Services\PersonnelService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use RuntimeException;
use UnitEnum;

/** Feuille de présence d'une journée : un bouton par statut et par employé. */
class Presences extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Présences';

    protected string $view = 'filament.pages.presences';

    #[Url]
    public ?string $date = null;

    /** Notes saisies : [employe_id => texte] */
    public array $notes = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->date = $this->jour()->toDateString();
    }

    public function jour(): Carbon
    {
        try {
            $d = Carbon::parse($this->date ?? today());
        } catch (\Throwable) {
            $d = today();
        }

        return $d->isAfter(today()) ? today() : $d->startOfDay();
    }

    public function decaler(int $jours): void
    {
        $this->date = $this->jour()->addDays($jours)->min(today())->toDateString();
        $this->notes = [];
    }

    public function updatedDate(): void
    {
        $this->date = $this->jour()->toDateString();
        $this->notes = [];
    }

    public function pointer(int $employeId, string $statut, PersonnelService $service): void
    {
        $employe = Employe::findOrFail($employeId);
        try {
            $service->pointer($employe, $this->jour(), StatutPresence::from($statut), auth()->user(), $this->notes[$employeId] ?? null);
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title('Opération refusée')->body($e->getMessage())->send();
        }
    }

    public function enregistrerNote(int $employeId, PersonnelService $service): void
    {
        $pointage = Pointage::where('employe_id', $employeId)->whereDate('date', $this->jour())->first();
        if ($pointage) {
            $this->pointer($employeId, $pointage->statut->value, $service);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tousPresents')
                ->label('Tous les autres présents')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->action(function (PersonnelService $service) {
                    $n = $service->tousPresents($this->jour(), auth()->user());
                    Notification::make()->success()->title($n ? "{$n} employé(s) marqué(s) présent(s)" : 'Tout le monde est déjà pointé')->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $pointages = Pointage::whereDate('date', $this->jour())->get()->keyBy('employe_id');
        $employes = Employe::actifs()->get();

        foreach ($pointages as $id => $p) {
            $this->notes[$id] ??= $p->note;
        }

        return [
            'employes' => $employes,
            'pointages' => $pointages,
            'statuts' => StatutPresence::cases(),
            'resume' => collect(StatutPresence::cases())
                ->mapWithKeys(fn (StatutPresence $s) => [$s->getLabel() => $pointages->where('statut', $s)->count()])
                ->filter(),
            'nonPointes' => $employes->count() - $pointages->whereIn('employe_id', $employes->pluck('id'))->count(),
        ];
    }
}
