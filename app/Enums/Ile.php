<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Ile: string implements HasLabel
{
    case Ngazidja = 'ngazidja';
    case Ndzuani = 'ndzuani';
    case Mwali = 'mwali';
    case Autre = 'autre';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Ngazidja => 'Grande Comore (Ngazidja)',
            self::Ndzuani => 'Anjouan (Ndzuani)',
            self::Mwali => 'Mohéli (Mwali)',
            self::Autre => 'Autre',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $i) => [$i->value => $i->label()])->all();
    }
}
