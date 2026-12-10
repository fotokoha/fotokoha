<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class PasswordForgotType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'account.field.email',
            'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 254)],
            'attr' => ['autocomplete' => 'username', 'maxlength' => 254],
        ]);
    }
}
