<?php

namespace App\Form;

use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\ContactStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A contact of a client, with any number of phone numbers (rows added in the page by the
 * `form-collection` Stimulus controller; a row left without a number is ignored).
 * The unmapped `primary` checkbox is applied to the client by ContactController, or to the project
 * by ProjectContactController (which changes its label and help).
 *
 * @extends AbstractType<Contact>
 */
final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'required' => false, 'attr' => ['autocomplete' => 'off', 'maxlength' => 100]])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'off', 'maxlength' => 100]])
            ->add('jobTitle', TextType::class, [
                'label' => 'Fonction',
                'required' => false,
                'attr' => ['autocomplete' => 'off', 'maxlength' => 150, 'placeholder' => 'Directrice des achats'],
            ])
            ->add('email', EmailType::class, ['label' => 'Email', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('status', EnumType::class, [
                'label' => 'Statut',
                'class' => ContactStatus::class,
                'choice_label' => static fn (ContactStatus $status): string => $status->label(),
                'help' => 'Garde les personnes parties plutôt que de les supprimer : leur historique reste lisible.',
            ])
            ->add('primary', CheckboxType::class, [
                'label' => $options['primary_label'],
                'help' => $options['primary_help'],
                'mapped' => false,
                'required' => false,
                'data' => $options['primary'],
                'constraints' => [new Assert\Callback(static function (mixed $primary, ExecutionContextInterface $context): void {
                    $contact = $context->getRoot()->getData();
                    if ($primary === true && $contact instanceof Contact && $contact->hasLeft()) {
                        $context->addViolation('Une personne qui a quitté l’entreprise ne peut pas être le contact principal.');
                    }
                })],
            ])
            ->add('phones', CollectionType::class, [
                'label' => 'Téléphones',
                'entry_type' => ContactPhoneType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'delete_empty' => static fn (?ContactPhone $phone = null): bool => $phone === null || trim((string) $phone->getNumber()) === '',
                'prototype' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contact::class,
            'primary' => false,
            'primary_label' => 'Contact principal',
            'primary_help' => 'La personne à joindre en premier chez ce client. Il n’y en a qu’une : cocher ici remplace l’actuelle.',
        ]);
        $resolver->setAllowedTypes('primary', 'bool');
        $resolver->setAllowedTypes('primary_label', 'string');
        $resolver->setAllowedTypes('primary_help', 'string');
    }
}
