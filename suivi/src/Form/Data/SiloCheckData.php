<?php

declare(strict_types=1);

namespace App\Form\Data;

use App\Entity\SiloCheck;
use Symfony\Component\Validator\Constraints as Assert;

final class SiloCheckData
{
    #[Assert\NotNull(message: 'Indiquez la date du contrôle.')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: 'Indiquez le reste estimé.')]
    #[Assert\PositiveOrZero(message: 'Le reste ne peut pas être négatif.')]
    public ?int $remainingKg = null;

    public ?string $comment = null;

    public static function on(\DateTimeImmutable $date): self
    {
        $data = new self();
        $data->date = $date;

        return $data;
    }

    public function toSiloCheck(): SiloCheck
    {
        if (!$this->date instanceof \DateTimeImmutable || null === $this->remainingKg) {
            throw new \LogicException('Contrôle du silo incomplet : le formulaire n\'a pas été validé.');
        }

        return new SiloCheck($this->date, $this->remainingKg, $this->comment);
    }
}
