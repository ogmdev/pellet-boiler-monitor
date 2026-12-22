<?php

declare(strict_types=1);

namespace App\Analysis;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum Phase: string implements TranslatableInterface
{
    case Ignition = 'ignition';
    case Combustion = 'combustion';
    case Burnout = 'burnout';
    case Suction = 'suction';
    case Alarm = 'alarm';
    case Off = 'off';

    private const array START_STATUSES = [1, 2];

    public static function fromStatus(int $status): self
    {
        return match ($status) {
            0, 1, 2, 3 => self::Ignition,
            4 => self::Combustion,
            5 => self::Burnout,
            7 => self::Suction,
            8, 9, 10 => self::Alarm,
            default => self::Off,
        };
    }

    public static function isStart(int $status, ?int $previousStatus): bool
    {
        return \in_array($status, self::START_STATUSES, true) && !\in_array($previousStatus, self::START_STATUSES, true);
    }

    public function isRunning(): bool
    {
        return \in_array($this, [self::Ignition, self::Combustion, self::Burnout], true);
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Ignition => $translator->trans('phase.ignition', locale: $locale),
            self::Combustion => $translator->trans('phase.combustion', locale: $locale),
            self::Burnout => $translator->trans('phase.burnout', locale: $locale),
            self::Suction => $translator->trans('phase.suction', locale: $locale),
            self::Alarm => $translator->trans('phase.alarm', locale: $locale),
            self::Off => $translator->trans('phase.off', locale: $locale),
        };
    }

    public function color(): string
    {
        return '--phase-'.$this->value;
    }
}
