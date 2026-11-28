<?php

namespace App\Form;

use App\Entity\Contact;
use App\Validator\PhoneNumber;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Short creation of a client's contact from the "Ajouter un contact" dialog of a project page: one
 * phone number at most (the others are added on the contact's form). The unmapped `phone` and
 * `primary` fields are applied by ProjectController::createContact().
 *
 * @extends AbstractType<Contact>
 */
final class QuickContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'required' => false, 'attr' => ['autocomplete' => 'off', 'maxlength' => 100]])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'off', 'maxlength' => 100]])
            ->add('jobTitle', TextType::class, ['label' => 'Fonction', 'required' => false, 'attr' => ['autocomplete' => 'off', 'maxlength' => 150]])
            ->add('email', EmailType::class, ['label' => 'Email', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'mapped' => false,
                'required' => false,
                'constraints' => [new PhoneNumber()],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('primary', CheckboxType::class, [
                'label' => 'Contact principal du projet',
                'mapped' => false,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Contact::class]);
    }
}
