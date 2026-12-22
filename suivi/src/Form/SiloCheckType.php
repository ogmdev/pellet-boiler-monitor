<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\SiloCheckData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function Symfony\Component\Translation\t;

/**
 * @extends AbstractType<SiloCheckData>
 */
final class SiloCheckType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => t('form.date'),
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('remainingKg', IntegerType::class, [
                'label' => t('silo_check.form.remaining'),
                'help' => t('silo_check.form.remaining_help'),
            ])
            ->add('comment', TextareaType::class, ['label' => t('form.comment'), 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SiloCheckData::class]);
    }
}
