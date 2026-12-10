<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Fotokoha\Infrastructure\Install\EnvFile;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * What the installer asks about the server: database, storage folder,
 * time zone and how mail is sent.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class InstallSettingsType extends AbstractType
{
    public const MAIL_NONE = 'none';
    public const MAIL_NATIVE = 'native';
    public const MAIL_SMTP = 'smtp';

    private const HOST = '/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?\z/';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $port = [new Assert\NotBlank(), new Assert\Range(min: 1, max: 65535)];

        $builder
            ->add('dbHost', TextType::class, [
                'label' => 'install.field.db_host',
                'help' => 'install.field.db_host_help',
                'constraints' => [new Assert\NotBlank(), new Assert\Regex(self::HOST), new Assert\Length(max: 253)],
            ])
            ->add('dbPort', IntegerType::class, ['label' => 'install.field.db_port', 'constraints' => $port])
            ->add('dbName', TextType::class, [
                'label' => 'install.field.db_name',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 64)],
            ])
            ->add('dbUser', TextType::class, [
                'label' => 'install.field.db_user',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 128)],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('dbPassword', PasswordType::class, [
                'label' => 'install.field.db_password',
                'required' => false,
                'constraints' => [new Assert\Length(max: 1024)],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('storageDir', TextType::class, [
                'label' => 'install.field.storage_dir',
                'help' => 'install.field.storage_dir_help',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 1024),
                    new Assert\Regex('#^(/|[A-Za-z]:[\\\\/])#', message: 'install.error.storage_absolute'),
                    new Assert\Regex('/%/', message: 'install.error.storage_characters', match: false),
                    new Assert\Callback(self::fitsTheSettingsFile(...)),
                ],
            ])
            ->add('clubName', TextType::class, [
                'label' => 'install.field.club_name',
                'help' => 'install.field.club_name_help',
                'required' => false,
                'constraints' => [new Assert\Length(max: 80), new Assert\Regex(pattern: '/[\x00-\x1F\x7F<>"]/', match: false, message: 'install.error.characters')],
                'attr' => ['autocomplete' => 'organization', 'maxlength' => 80],
            ])
            ->add('locale', ChoiceType::class, [
                'label' => 'install.field.locale',
                'help' => 'install.field.locale_help',
                'choices' => ['Deutsch' => 'de', 'English' => 'en'],
                'choice_translation_domain' => false,
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'install.field.timezone',
                'help' => 'install.field.timezone_help',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('mailTransport', ChoiceType::class, [
                'label' => 'install.field.mail_transport',
                'help' => 'install.field.mail_transport_help',
                'choices' => [
                    'install.mail.native' => self::MAIL_NATIVE,
                    'install.mail.smtp' => self::MAIL_SMTP,
                    'install.mail.none' => self::MAIL_NONE,
                ],
            ])
            ->add('mailFrom', EmailType::class, [
                'label' => 'install.field.mail_from',
                'help' => 'install.field.mail_from_help',
                'required' => false,
                'constraints' => [new Assert\Email(), new Assert\Length(max: 254), new Assert\Callback(self::fitsTheSettingsFile(...))],
            ])
            ->add('smtpHost', TextType::class, [
                'label' => 'install.field.smtp_host',
                'required' => false,
                'constraints' => [new Assert\Regex(self::HOST), new Assert\Length(max: 253)],
            ])
            ->add('smtpPort', IntegerType::class, ['label' => 'install.field.smtp_port', 'constraints' => $port])
            ->add('smtpUser', TextType::class, [
                'label' => 'install.field.smtp_user',
                'required' => false,
                'constraints' => [new Assert\Length(max: 254)],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('smtpPassword', PasswordType::class, [
                'label' => 'install.field.smtp_password',
                'required' => false,
                'constraints' => [new Assert\Length(max: 1024)],
                'attr' => ['autocomplete' => 'off'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'constraints' => [new Assert\Callback(self::mailSettingsAreComplete(...))],
        ]);
    }

    public static function mailSettingsAreComplete(mixed $data, ExecutionContextInterface $context): void
    {
        if (!\is_array($data)) {
            return;
        }

        $transport = $data['mailTransport'] ?? self::MAIL_NONE;

        if (self::MAIL_NONE !== $transport && \in_array($data['mailFrom'] ?? null, [null, ''], true)) {
            $context->buildViolation('install.error.mail_from_missing')->atPath('[mailFrom]')->addViolation();
        }

        if (self::MAIL_SMTP === $transport && \in_array($data['smtpHost'] ?? null, [null, ''], true)) {
            $context->buildViolation('install.error.smtp_host_missing')->atPath('[smtpHost]')->addViolation();
        }
    }

    public static function fitsTheSettingsFile(mixed $value, ExecutionContextInterface $context): void
    {
        if (\is_string($value) && !EnvFile::canHold($value)) {
            $context->buildViolation('install.error.characters')->addViolation();
        }
    }
}
