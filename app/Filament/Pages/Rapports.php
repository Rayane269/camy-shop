<?php

namespace App\Filament\Pages;

use App\Services\RapportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

class Rapports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Trésorerie';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'Rapports';

    protected string $view = 'filament.pages.rapports';

    #[Url]
    public string $periode = 'mois';

    #[Url]
    public ?string $du = null;

    #[Url]
    public ?string $au = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public function mount(): void
    {
        if ($this->periode !== 'perso' || ! $this->du || ! $this->au) {
            $this->choisir(array_key_exists($this->periode, RapportService::periodes()) ? $this->periode : 'mois');
        }
    }

    public function choisir(string $periode): void
    {
        [, $du, $au] = RapportService::periodes()[$periode] ?? RapportService::periodes()['mois'];
        $this->periode = $periode;
        $this->du = $du->toDateString();
        $this->au = $au->toDateString();
    }

    public function updatedDu(): void
    {
        $this->periode = 'perso';
    }

    public function updatedAu(): void
    {
        $this->periode = 'perso';
    }

    #[Computed]
    public function rapport(): array
    {
        $du = $this->dateValide($this->du) ?? today()->startOfMonth();
        $au = $this->dateValide($this->au) ?? today();

        return app(RapportService::class)->calculer(min($du, $au), max($du, $au));
    }

    private function dateValide(?string $date): ?Carbon
    {
        try {
            return $date ? Carbon::parse($date) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimer')
                ->label('Imprimer')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('documents.rapport', ['du' => $this->rapport['du']->toDateString(), 'au' => $this->rapport['au']->toDateString()]))
                ->openUrlInNewTab(),
            Action::make('pdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn () => route('documents.rapport', ['du' => $this->rapport['du']->toDateString(), 'au' => $this->rapport['au']->toDateString(), 'pdf' => 1])),
        ];
    }
}
