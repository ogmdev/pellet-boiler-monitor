<?php

declare(strict_types=1);

namespace App\Analysis;

final readonly class DayWindow
{
    /**
     * @param list<Minute> $measurementsWithMargin
     */
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public array $measurementsWithMargin,
    ) {
    }

    public function contains(\DateTimeImmutable $instant): bool
    {
        return $instant >= $this->start && $instant < $this->end;
    }

    /**
     * @return list<Minute>
     */
    public function measurementsOfTheDay(): array
    {
        return array_values(array_filter($this->measurementsWithMargin, fn (Minute $minute): bool => $this->contains($minute->recordedAt)));
    }

    public function burnerStatusBeforeTheDay(): ?int
    {
        $before = array_filter($this->measurementsWithMargin, fn (Minute $minute): bool => $minute->recordedAt < $this->start && Phase::Suction !== Phase::fromStatus($minute->status));

        return [] === $before ? null : array_last($before)->status;
    }
}
