<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ReadingRepository;
use App\Touch\TouchVariable;
use App\Touch\TouchVariables;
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
     * @param array<string, array{label: string, value: float|string|null, display: string}> $variables
     */
    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $recordedAt,
        #[ORM\Column(type: Types::JSON)]
        private array $variables,
    ) {
    }

    /**
     * @param array<string, TouchVariable> $variables
     */
    public static function fromVariables(\DateTimeImmutable $recordedAt, array $variables): self
    {
        $values = [];
        foreach ($variables as $name => $variable) {
            $values[$name] = [
                'label' => TouchVariables::label($name, $variable->label),
                'value' => $variable->value(),
                'display' => $variable->display() ?? '',
            ];
        }

        return new self($recordedAt, $values);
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
     * @return array<string, array{label: string, value: float|string|null, display: string}>
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    public function value(string $variable): float|string|null
    {
        return $this->variables[$variable]['value'] ?? null;
    }

    public function display(string $variable): ?string
    {
        return $this->variables[$variable]['display'] ?? null;
    }
}
