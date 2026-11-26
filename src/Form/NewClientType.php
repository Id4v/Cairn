<?php

namespace App\Form;

use App\Entity\Client;
use App\Entity\ClientStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Quick creation, in the dialog of the client list: the rest is filled in on the edit page.
 *
 * @extends AbstractType<Client>
 */
final class NewClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'help' => 'En général, le nom de l’entreprise.',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 255],
            ])
            ->add('status', EnumType::class, [
                'label' => 'Statut',
                'class' => ClientStatus::class,
                'choice_label' => static fn (ClientStatus $status): string => $status->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Client::class]);
    }
}
