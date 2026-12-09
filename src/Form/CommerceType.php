<?php

namespace App\Form;

use App\Entity\Commerce;
use App\Entity\CommerceImage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Commerce>
 */
class CommerceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', null, [
                'label' => 'Nom du commerce',
                'attr' => ['placeholder' => 'Ex. Boulangerie du Marché'],
            ])
            ->add('description', null, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['placeholder' => 'Présentez votre commerce en quelques mots', 'rows' => 3],
            ])
            ->add('address', null, [
                'label' => 'Adresse',
                'attr' => ['placeholder' => '12 rue de la République, 75011 Paris', 'autocomplete' => 'street-address'],
            ])
            ->add('category', null, [
                'label' => 'Catégorie',
                'attr' => ['placeholder' => 'Boulangerie, Restaurant, Primeur…'],
            ])
            ->add('phone', null, [
                'label' => 'Téléphone',
                'required' => false,
                'attr' => ['placeholder' => '01 23 45 67 89', 'autocomplete' => 'tel'],
            ]);

        /** @var list<CommerceImage> $images */
        $images = $options['images'];
        PhotoFields::add($builder, 'Photos', $images);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Commerce::class,
            // Photos déjà enregistrées (modification) : suppression et couverture dans le formulaire.
            'images' => [],
        ]);
        $resolver->setAllowedTypes('images', CommerceImage::class.'[]');
    }
}
