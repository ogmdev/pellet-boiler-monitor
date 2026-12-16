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

/**
 * @extends AbstractType<SiloCheckData>
 */
final class SiloCheckType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'Date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('remainingKg', IntegerType::class, [
                'label' => 'Reste estimé dans le silo (kg)',
                'help' => 'À vue ou par pesée, le soir de préférence : la vis du jour même ne compte qu\'à partir du lendemain.',
            ])
            ->add('comment', TextareaType::class, ['label' => 'Commentaire', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SiloCheckData::class]);
    }
}
