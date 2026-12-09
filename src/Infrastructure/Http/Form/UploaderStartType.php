<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class UploaderStartType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'entry.field.name',
                'help' => 'entry.field.name_help',
                'required' => false,
                'constraints' => [new Assert\Length(max: 80)],
                'attr' => ['maxlength' => 80, 'autocomplete' => 'name'],
            ])
            ->add('attribution', CheckboxType::class, [
                'label' => 'entry.field.attribution',
                'required' => false,
            ])
            ->add('consent', CheckboxType::class, [
                'label' => 'entry.field.consent',
                'constraints' => [new Assert\IsTrue(message: 'entry.error.consent_required')],
            ])
        ;
    }
}
