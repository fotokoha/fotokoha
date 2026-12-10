<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Fotokoha\Application\Exception\WeakPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class PasswordResetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('newPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'account.error.password_mismatch',
            'first_options' => [
                'label' => 'account.field.new_password',
                'help' => 'account.field.password_help',
                'help_translation_parameters' => ['%count%' => WeakPassword::MIN_LENGTH],
                'attr' => ['autocomplete' => 'new-password', 'minlength' => WeakPassword::MIN_LENGTH],
            ],
            'second_options' => [
                'label' => 'account.field.repeat_password',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'constraints' => [new Assert\NotBlank(), new Assert\Length(min: WeakPassword::MIN_LENGTH, max: 4096)],
        ]);
    }
}
