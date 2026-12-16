<?php

declare(strict_types=1);

namespace App\Analysis;

use App\Entity\Reading;

final readonly class FlowLimits
{
    /**
     * @param list<Reading> $readings
     */
    private function __construct(
        private array $readings,
    ) {
    }

    /**
     * @param list<Reading> $readings
     */
    public static function from(array $readings): self
    {
        usort($readings, static fn (Reading $a, Reading $b): int => $a->getRecordedAt() <=> $b->getRecordedAt());

        return new self($readings);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @return array{min: float, max: float}|null
     */
    public function at(int $circuit, \DateTimeImmutable $instant): ?array
    {
        $limits = null;
        foreach ($this->readings as $reading) {
            if ($reading->getRecordedAt() > $instant) {
                break;
            }
            $min = $reading->value(\sprintf('CAPPL:LOCAL.hk[%d].vorlauftemp_min', $circuit - 1));
            $max = $reading->value(\sprintf('CAPPL:LOCAL.hk[%d].vorlauftemp_max', $circuit - 1));
            if (\is_float($min) && \is_float($max)) {
                $limits = ['min' => $min, 'max' => $max];
            }
        }

        return $limits;
    }
}
