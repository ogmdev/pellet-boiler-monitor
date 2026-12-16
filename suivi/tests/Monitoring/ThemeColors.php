<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use PHPUnit\Framework\Assert;
use Symfony\UX\Chartjs\Model\Chart;

final class ThemeColors
{
    private const array THEME_SELECTORS = [
        'light' => ':root {',
        'automatic dark' => ':root:not([data-theme="light"]) {',
        'chosen dark' => ':root[data-theme="dark"] {',
    ];

    /**
     * @param list<Chart>  $charts
     * @param list<string> $tokens
     */
    public static function assertDefinedInEveryTheme(array $charts, array $tokens = []): void
    {
        foreach ($charts as $chart) {
            $configuration = [$chart->getData(), $chart->getOptions()];
            array_walk_recursive($configuration, static function (mixed $value) use (&$tokens): void {
                if (\is_string($value) && str_starts_with($value, '--')) {
                    $tokens[] = $value;
                }
            });
        }

        $sheet = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/styles/app.css');
        foreach (self::THEME_SELECTORS as $theme => $selector) {
            $start = strpos($sheet, $selector);
            Assert::assertNotFalse($start, $theme);
            $block = substr($sheet, $start, (int) strpos($sheet, '}', $start) - $start);
            foreach (array_unique($tokens) as $token) {
                Assert::assertStringContainsString($token.':', $block, $theme);
            }
        }
    }
}
