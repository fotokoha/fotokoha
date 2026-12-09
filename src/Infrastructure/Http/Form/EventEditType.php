<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Date and folder are fixed once an event exists; uploads may already lie
 * in the folder.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class EventEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->remove('date')->remove('folder');
    }

    public function getParent(): string
    {
        return EventCreateType::class;
    }
}
