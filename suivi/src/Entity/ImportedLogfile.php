<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ImportedLogfileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ImportedLogfileRepository::class)]
class ImportedLogfile
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 64)]
        private string $name,
        #[ORM\Column]
        private int $size,
        #[ORM\Column(length: 64)]
        private string $hash,
        #[ORM\Column]
        private int $rowCount,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $importedAt,
    ) {
    }

    public function update(int $size, string $hash, int $rowCount, \DateTimeImmutable $importedAt): void
    {
        $this->size = $size;
        $this->hash = $hash;
        $this->rowCount = $rowCount;
        $this->importedAt = $importedAt;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getRowCount(): int
    {
        return $this->rowCount;
    }

    public function getImportedAt(): \DateTimeImmutable
    {
        return $this->importedAt;
    }
}
