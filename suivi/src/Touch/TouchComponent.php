<?php

declare(strict_types=1);

namespace App\Touch;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum TouchComponent implements TranslatableInterface
{
    case Boiler;
    case FirstHeatingCircuit;
    case SecondHeatingCircuit;
    case HotWater;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Boiler => $translator->trans('touch.component.boiler', locale: $locale),
            self::FirstHeatingCircuit => $translator->trans('touch.component.first_heating_circuit', locale: $locale),
            self::SecondHeatingCircuit => $translator->trans('touch.component.second_heating_circuit', locale: $locale),
            self::HotWater => $translator->trans('touch.component.hot_water', locale: $locale),
        };
    }
}
