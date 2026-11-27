<?php

namespace App\Form;

use App\Entity\Client;
use App\Entity\ProjectStatus;
use App\Project\NewProject;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Quick creation, in the dialog of the project list or of a client page: the rest is filled in on
 * the project page. With `fixed_client` (dialog of a client page), the client is not asked.
 *
 * @extends AbstractType<NewProject>
 */
final class NewProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Nom',
            'help' => 'Par exemple « Refonte du site » ou « Audit 2027 ».',
            'attr' => ['autocomplete' => 'off', 'maxlength' => 255],
        ]);

        if (!$options['fixed_client']) {
            $builder->add('client', EntityType::class, [
                'label' => 'Client',
                'class' => Client::class,
                'placeholder' => 'Choisis un client',
                'query_builder' => static fn (EntityRepository $clients): QueryBuilder => $clients->createQueryBuilder('c')
                    ->addSelect('CASE WHEN c.archivedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN archivedLast')
                    ->orderBy('archivedLast', 'ASC')
                    ->addOrderBy('LOWER(c.name)', 'ASC'),
                'choice_label' => static fn (Client $client): string => $client->getName().($client->isArchived() ? ' (archivé)' : ''),
            ]);
        }

        $builder->add('status', EnumType::class, [
            'label' => 'Statut',
            'class' => ProjectStatus::class,
            'choice_label' => static fn (ProjectStatus $status): string => $status->label(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewProject::class, 'fixed_client' => false]);
        $resolver->setAllowedTypes('fixed_client', 'bool');
    }
}
