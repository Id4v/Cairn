<?php

namespace App\Form;

use App\Entity\ContactPhone;
use App\Entity\PhoneType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ContactPhone>
 */
final class ContactPhoneType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'label' => 'Type',
                'class' => PhoneType::class,
                'choice_label' => static fn (PhoneType $type): string => $type->label(),
            ])
            ->add('number', TelType::class, [
                'label' => 'Numéro',
                'required' => false,
                'attr' => ['autocomplete' => 'off'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContactPhone::class]);
    }
}
