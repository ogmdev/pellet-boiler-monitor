<?php

declare(strict_types=1);

namespace App\Tests\Analysis;

use App\Analysis\Minute;
use App\Entity\Measurement;
use PHPUnit\Framework\TestCase;

final class MinuteTest extends TestCase
{
    public function testAColumnMissingFromTheRowIsRejectedRatherThanReadAsEmpty(): void
    {
        $row = array_fill_keys(Measurement::COLUMNS, null);
        $row['recorded_at'] = '2026-11-27 10:00:00';
        $row['status'] = 99;
        self::assertFalse(Minute::fromRow($row, new \DateTimeZone('UTC'))->pump1);
        unset($row['pump1']);

        $this->expectExceptionMessageIsOrContains('pump1');

        Minute::fromRow($row, new \DateTimeZone('UTC'));
    }
}
