<?php

declare(strict_types=1);

namespace App\Touch;

final readonly class TouchVariable
{
    /**
     * @param list<string> $valueLabels
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $rawValue,
        public ?int $divisor,
        public string $unit,
        public array $valueLabels,
        public bool $read,
    ) {
    }

    /**
     * @param array<mixed> $response
     */
    public static function fromResponse(array $response): self
    {
        $divisor = $response['divisor'] ?? '';
        $labels = self::text($response['formatTexts'] ?? '');
        $unit = self::text($response['unitText'] ?? '');

        return new self(
            self::text($response['name'] ?? ''),
            self::text($response['shortText'] ?? ''),
            self::text($response['value'] ?? ''),
            is_numeric($divisor) && (int) $divisor > 0 ? (int) $divisor : null,
            '???' === $unit ? '' : $unit,
            '' === $labels ? [] : explode('|', $labels),
            'OK' === ($response['status'] ?? null),
        );
    }

    public function value(): float|string|null
    {
        if (!$this->read || '???' === $this->rawValue) {
            return null;
        }
        if (!is_numeric($this->rawValue)) {
            return $this->rawValue;
        }
        if ([] !== $this->valueLabels) {
            return $this->valueLabels[(int) $this->rawValue] ?? $this->rawValue;
        }

        return (float) $this->rawValue / ($this->divisor ?? 1);
    }

    public function display(): ?string
    {
        $value = $this->value();
        if (!\is_float($value)) {
            return $value;
        }
        $decimals = null === $this->divisor ? 0 : (int) round(log10($this->divisor));
        $text = number_format($value, $decimals, ',', ' ');

        return '' === $this->unit ? $text : $text.' '.$this->unit;
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
