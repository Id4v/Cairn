<?php

namespace App\Form;

use App\Entity\Project;
use App\Entity\ProjectStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Edit form of a project. The client never changes; archiving, tags, contacts and notes are
 * managed on the project page.
 *
 * @extends AbstractType<Project>
 */
final class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'off', 'maxlength' => 255]])
            ->add('status', EnumType::class, [
                'label' => 'Statut',
                'class' => ProjectStatus::class,
                'choice_label' => static fn (ProjectStatus $status): string => $status->label(),
                'help' => 'En discussion : rien de signé. En cours : signé. En attente : en pause. Terminé : plus rien en attente.',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'help' => 'Le contexte, le périmètre, les objectifs. Le contenu n’est pas conservé dans l’historique.',
                'attr' => ['rows' => 8],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Project::class]);
    }
}
