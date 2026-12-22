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

use function Symfony\Component\Translation\t;

/**
 * @extends AbstractType<SettingChangeData>
 */
final class SettingChangeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('effectiveAt', DateTimeType::class, [
                'label' => t('setting_change.form.effective_at'),
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $options['timezone'],
                'model_timezone' => 'UTC',
            ])
            ->add('label', TextType::class, ['label' => t('setting_change.form.label'), 'attr' => ['placeholder' => t('setting_change.form.label_placeholder')]])
            ->add('oldValue', TextType::class, ['label' => t('setting_change.form.old_value'), 'required' => false])
            ->add('newValue', TextType::class, ['label' => t('setting_change.form.new_value'), 'required' => false])
            ->add('comment', TextareaType::class, ['label' => t('setting_change.form.comment'), 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SettingChangeData::class, 'timezone' => 'UTC']);
        $resolver->setAllowedTypes('timezone', 'string');
    }
}
