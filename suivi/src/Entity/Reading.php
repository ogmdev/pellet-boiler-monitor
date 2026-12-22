<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ReadingRepository;
use App\Touch\ReadValue;
use App\Touch\TouchVariable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReadingRepository::class)]
#[ORM\Index(columns: ['recorded_at'])]
class Reading
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @var array<string, array{value: float|string|null, unit: string, decimals: int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $variables;

    /**
     * @param array<string, ReadValue> $variables
     */
    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $recordedAt,
        array $variables,
    ) {
        $this->variables = array_map(static fn (ReadValue $variable): array => (array) $variable, $variables);
    }

    /**
     * @param array<string, TouchVariable> $variables
     */
    public static function fromVariables(\DateTimeImmutable $recordedAt, array $variables): self
    {
        return new self($recordedAt, array_map(static fn (TouchVariable $variable): ReadValue => $variable->readValue(), $variables));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }

    /**
     * @return array<string, ReadValue>
     */
    public function getVariables(): array
    {
        return array_map(static fn (array $variable): ReadValue => new ReadValue(...$variable), $this->variables);
    }

    public function variable(string $name): ?ReadValue
    {
        $variable = $this->variables[$name] ?? null;

        return null === $variable ? null : new ReadValue(...$variable);
    }

    public function value(string $variable): float|string|null
    {
        return $this->variables[$variable]['value'] ?? null;
    }

    public function display(string $variable): ?string
    {
        return $this->variable($variable)?->display();
    }
}
