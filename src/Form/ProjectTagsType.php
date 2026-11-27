<?php

namespace App\Form;

use App\Entity\Project;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The tags of a project, edited on the project page (see TagsType).
 *
 * @extends AbstractType<Project>
 */
final class ProjectTagsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('tags', TagsType::class, [
            'label' => 'Tags du projet',
            'by_reference' => false,
            'help' => 'Choisis un tag existant, ou tape un nouveau nom et appuie sur Entrée pour le créer.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Project::class]);
    }
}
