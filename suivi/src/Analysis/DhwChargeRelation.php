<?php

declare(strict_types=1);

namespace App\Analysis;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum DhwChargeRelation implements TranslatableInterface
{
    case StartCaused;
    case DuringCycle;
    case WithoutBurner;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::StartCaused => $translator->trans('dhw_charge.start_caused', locale: $locale),
            self::DuringCycle => $translator->trans('dhw_charge.during_cycle', locale: $locale),
            self::WithoutBurner => $translator->trans('dhw_charge.without_burner', locale: $locale),
        };
    }
}
