<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\DeliveryData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<DeliveryData>
 */
final class DeliveryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $euros = ['currency' => 'EUR', 'divisor' => 100, 'input' => 'integer', 'html5' => true];

        $builder
            ->add('date', DateType::class, [
                'label' => 'Date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('massKg', IntegerType::class, ['label' => 'Masse livrée (kg)'])
            ->add('pricePerTonneCents', MoneyType::class, [...$euros, 'label' => 'Prix à la tonne'])
            ->add('feeCents', MoneyType::class, [...$euros, 'label' => 'Frais de livraison', 'required' => false])
            ->add('remainingKg', IntegerType::class, [
                'label' => 'Reste estimé dans le silo avant la livraison (kg)',
                'help' => '0 si le silo était vide, à laisser vide si le reste est inconnu.',
                'required' => false,
            ])
            ->add('comment', TextareaType::class, ['label' => 'Commentaire', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DeliveryData::class]);
    }
}
