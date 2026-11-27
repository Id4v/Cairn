<?php

namespace App\Form;

use App\Entity\Contact;
use App\Entity\ContactStatus;
use App\Entity\Project;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adds an existing contact of the client to a project: only people in post who are not on the
 * project yet are offered.
 *
 * @extends AbstractType<array{contact: Contact|null}>
 */
final class AddProjectContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Project $project */
        $project = $options['project'];

        $builder->add('contact', EntityType::class, [
            'label' => 'Contact du client',
            'class' => Contact::class,
            'placeholder' => 'Choisis un contact',
            'query_builder' => static fn (EntityRepository $contacts): QueryBuilder => $contacts->createQueryBuilder('c')
                ->andWhere('c.client = :client')
                ->andWhere('c.status = :active')
                ->andWhere(':project NOT MEMBER OF c.projects')
                ->setParameter('client', $project->getClient())
                ->setParameter('active', ContactStatus::Active)
                ->setParameter('project', $project)
                ->orderBy('c.lastName', 'ASC')
                ->addOrderBy('c.firstName', 'ASC'),
            'choice_label' => static fn (Contact $contact): string => $contact->getFullName().($contact->getJobTitle() ? ' · '.$contact->getJobTitle() : ''),
            'constraints' => [new Assert\NotNull(message: 'Choisis le contact à ajouter.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('project');
        $resolver->setAllowedTypes('project', Project::class);
    }
}
