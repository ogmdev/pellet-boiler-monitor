<?php

declare(strict_types=1);

namespace App\Touch;

final readonly class ReadValue
{
    public function __construct(
        public float|string|null $value,
        public string $unit = '',
        public int $decimals = 0,
    ) {
    }

    public function wasRead(): bool
    {
        return null !== $this->value && '' !== $this->value;
    }

    public function display(): ?string
    {
        if (!\is_float($this->value)) {
            return $this->value;
        }
        $text = number_format($this->value, $this->decimals, ',', ' ');

        return '' === $this->unit ? $text : $text.' '.$this->unit;
    }
}
