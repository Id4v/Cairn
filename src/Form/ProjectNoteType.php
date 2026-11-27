<?php

namespace App\Form;

use App\Entity\ProjectNote;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A note of a project: added on the project page, edited on its own page.
 *
 * @extends AbstractType<ProjectNote>
 */
final class ProjectNoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => $options['content_label'],
            'help' => 'Visible par toute l’équipe. Le contenu n’est pas conservé dans l’historique.',
            'attr' => ['rows' => $options['rows'], 'maxlength' => 10000],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ProjectNote::class, 'content_label' => 'Nouvelle note', 'rows' => 3]);
        $resolver->setAllowedTypes('content_label', 'string');
        $resolver->setAllowedTypes('rows', 'int');
    }
}
