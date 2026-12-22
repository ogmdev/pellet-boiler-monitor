<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;
use Twig\Environment;
use Twig\Extension\CoreExtension;

final class QuantityFilter
{
    public const string MISSING = '—';

    #[AsTwigFilter('quantity', needsEnvironment: true)]
    public function format(Environment $twig, float|int|null $value, int $decimals = 0, ?string $unit = null): string
    {
        if (null === $value) {
            return self::MISSING;
        }
        $number = $twig->getExtension(CoreExtension::class)->formatNumber($value, $decimals);

        return null === $unit ? $number : $number.' '.$unit;
    }
}
