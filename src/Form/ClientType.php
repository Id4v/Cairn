<?php

namespace App\Form;

use App\Entity\Client;
use App\Entity\ClientStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Full edit form of a client. Archiving is a separate action, not a field.
 *
 * @extends AbstractType<Client>
 */
final class ClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'off', 'maxlength' => 255]])
            ->add('status', EnumType::class, [
                'label' => 'Statut',
                'class' => ClientStatus::class,
                'choice_label' => static fn (ClientStatus $status): string => $status->label(),
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'required' => false,
                'help' => 'L’adresse générale de l’entreprise (contact@…), pas celle d’une personne.',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('website', UrlType::class, [
                'label' => 'Site web',
                'required' => false,
                'default_protocol' => 'https',
                'help' => 'Par exemple exemple.fr : « https:// » est ajouté si tu ne le saisis pas.',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('address', AddressType::class, ['label' => false])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'help' => 'Visibles par toute l’équipe. Le contenu des notes n’est pas conservé dans l’historique.',
                'attr' => ['rows' => 6],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Client::class]);
    }
}
