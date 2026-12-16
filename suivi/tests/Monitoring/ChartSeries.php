<?php

declare(strict_types=1);

namespace App\Tests\Monitoring;

use PHPUnit\Framework\Assert;
use Symfony\UX\Chartjs\Model\Chart;

final class ChartSeries
{
    /**
     * @return list<array<mixed>>
     */
    public static function from(Chart $chart): array
    {
        $series = $chart->getData()['datasets'] ?? null;
        Assert::assertIsList($series);

        return array_map(static function (mixed $dataset): array {
            Assert::assertIsArray($dataset);

            return $dataset;
        }, $series);
    }
}
