<?php

declare(strict_types=1);

namespace App\Form\Data;

use App\Entity\SettingChange;
use Symfony\Component\Validator\Constraints as Assert;

final class SettingChangeData
{
    #[Assert\NotNull(message: 'Indiquez la date du changement.')]
    public ?\DateTimeImmutable $effectiveAt = null;

    #[Assert\NotBlank(message: 'Décrivez le réglage modifié.')]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    #[Assert\Length(max: 100)]
    public ?string $oldValue = null;

    #[Assert\Length(max: 100)]
    public ?string $newValue = null;

    public ?string $comment = null;

    public static function at(\DateTimeImmutable $effectiveAt): self
    {
        $data = new self();
        $data->effectiveAt = $effectiveAt;

        return $data;
    }

    public function toSettingChange(): SettingChange
    {
        if (!$this->effectiveAt instanceof \DateTimeImmutable || null === $this->label) {
            throw new \LogicException('Réglage incomplet : le formulaire n\'a pas été validé.');
        }

        return new SettingChange($this->effectiveAt, $this->label, $this->oldValue, $this->newValue, $this->comment);
    }
}
