<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SettingChangeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SettingChangeRepository::class)]
#[ORM\Index(columns: ['effective_at'])]
class SettingChange
{
    public const string SOURCE_TOUCH = 'touch';
    public const string SOURCE_MANUAL = 'manual';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variable = null;

    #[ORM\Column(length: 20)]
    private string $source = self::SOURCE_MANUAL;

    public function __construct(
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $effectiveAt,
        #[ORM\Column(length: 255)]
        private string $label,
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $oldValue = null,
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $newValue = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $comment = null,
    ) {
    }

    public static function fromTouch(\DateTimeImmutable $effectiveAt, string $variable, string $label, ?string $oldValue, ?string $newValue): self
    {
        $settingChange = new self($effectiveAt, $label, $oldValue, $newValue);
        $settingChange->variable = $variable;
        $settingChange->source = self::SOURCE_TOUCH;

        return $settingChange;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEffectiveAt(): \DateTimeImmutable
    {
        return $this->effectiveAt;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getVariable(): ?string
    {
        return $this->variable;
    }

    public function getOldValue(): ?string
    {
        return $this->oldValue;
    }

    public function getNewValue(): ?string
    {
        return $this->newValue;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function isDetected(): bool
    {
        return self::SOURCE_TOUCH === $this->source;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }
}
