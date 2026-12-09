<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Fotokoha\Domain\Event\ValidityPeriod;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class EventCreateType extends AbstractType
{
    public const MAX_LIMIT_GB = 2000;

    public function __construct(private readonly string $timezone)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'event.field.title',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)],
                'attr' => ['maxlength' => 150, 'autocomplete' => 'off'],
            ])
            ->add('date', DateType::class, [
                'label' => 'event.field.date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => $this->timezone,
                'view_timezone' => $this->timezone,
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('folder', TextType::class, [
                'label' => 'event.field.folder',
                'help' => 'event.field.folder_help',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 100),
                    new Assert\Regex(pattern: '/^[a-z0-9][a-z0-9._-]*\z/', message: 'event.error.folder_characters'),
                    new Assert\Regex(pattern: '/\.\./', match: false, message: 'event.error.folder_characters'),
                ],
                'attr' => ['maxlength' => 100, 'autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'none'],
            ])
            ->add('validUntil', DateTimeType::class, [
                'label' => 'event.field.valid_until',
                'help' => 'event.field.valid_until_help',
                'help_translation_parameters' => ['%days%' => ValidityPeriod::MAX_DAYS],
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'view_timezone' => $this->timezone,
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('totalLimitGb', IntegerType::class, [
                'label' => 'event.field.total_limit',
                'help' => 'event.field.total_limit_help',
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 1, max: self::MAX_LIMIT_GB)],
                'attr' => ['min' => 1, 'max' => self::MAX_LIMIT_GB, 'inputmode' => 'numeric'],
            ])
            ->add('rightsText', TextareaType::class, [
                'label' => 'event.field.rights_text',
                'help' => 'event.field.rights_text_help',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 20000)],
                'attr' => ['rows' => 10],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'messages']);
    }
}
