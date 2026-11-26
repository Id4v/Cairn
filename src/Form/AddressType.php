<?php

namespace App\Form;

use App\Entity\Address;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Address>
 */
final class AddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('line1', TextType::class, ['label' => 'Adresse', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('line2', TextType::class, ['label' => 'Complément d’adresse', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('city', TextType::class, ['label' => 'Ville', 'required' => false, 'attr' => ['autocomplete' => 'off']])
            ->add('country', CountryType::class, [
                'label' => 'Pays',
                'required' => false,
                'placeholder' => 'Non renseigné',
                'preferred_choices' => [Address::DEFAULT_COUNTRY],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Address::class]);
    }
}
