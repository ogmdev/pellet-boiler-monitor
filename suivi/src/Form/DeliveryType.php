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

use function Symfony\Component\Translation\t;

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
                'label' => t('form.date'),
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('massKg', IntegerType::class, ['label' => t('delivery.form.mass')])
            ->add('pricePerTonneCents', MoneyType::class, [...$euros, 'label' => t('delivery.form.price_per_tonne')])
            ->add('feeCents', MoneyType::class, [...$euros, 'label' => t('delivery.form.fee'), 'required' => false])
            ->add('remainingKg', IntegerType::class, [
                'label' => t('delivery.form.remaining'),
                'help' => t('delivery.form.remaining_help'),
                'required' => false,
            ])
            ->add('comment', TextareaType::class, ['label' => t('form.comment'), 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DeliveryData::class]);
    }
}
