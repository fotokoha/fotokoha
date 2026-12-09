<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Fotokoha\Application\Exception\WeakPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class AdminCreateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'account.field.email',
                'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
                'attr' => ['autocomplete' => 'off', 'maxlength' => 254],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'account.field.password',
                'help' => 'account.field.password_help',
                'help_translation_parameters' => ['%count%' => WeakPassword::MIN_LENGTH],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(min: WeakPassword::MIN_LENGTH, max: 4096)],
                'attr' => ['autocomplete' => 'new-password', 'minlength' => WeakPassword::MIN_LENGTH],
            ])
            ->add('receivesDigest', CheckboxType::class, [
                'label' => 'account.field.receives_digest',
                'required' => false,
            ])
        ;
    }
}
