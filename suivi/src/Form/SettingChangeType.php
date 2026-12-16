<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Data\SettingChangeData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<SettingChangeData>
 */
final class SettingChangeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('effectiveAt', DateTimeType::class, [
                'label' => 'Date du changement',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $options['timezone'],
                'model_timezone' => 'UTC',
            ])
            ->add('label', TextType::class, ['label' => 'Réglage', 'attr' => ['placeholder' => 'Chauffage 1 · limite de chauffe confort']])
            ->add('oldValue', TextType::class, ['label' => 'Avant', 'required' => false])
            ->add('newValue', TextType::class, ['label' => 'Après', 'required' => false])
            ->add('comment', TextareaType::class, ['label' => 'Pourquoi, et ce qu\'on en attend', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SettingChangeData::class, 'timezone' => 'UTC']);
        $resolver->setAllowedTypes('timezone', 'string');
    }
}
