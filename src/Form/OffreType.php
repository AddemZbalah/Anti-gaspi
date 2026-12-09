<?php

namespace App\Form;

use Doctrine\ORM\QueryBuilder;
use App\Entity\Commerce;
use App\Entity\Offre;
use App\Entity\OffreImage;
use App\Entity\Preference;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * @extends AbstractType<Offre>
 */
class OffreType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Commerce[] $commerces */
        $commerces = $options['commerces'];

        if (count($commerces) > 1) {
            $builder->add('commerce', EntityType::class, [
                'class' => Commerce::class,
                'choices' => $commerces,
                'choice_label' => 'name',
                'label' => 'Commerce',
            ]);
        }

        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre de l’offre',
                'attr' => ['placeholder' => 'Ex. Panier surprise viennoiseries', 'maxlength' => 255],
                'constraints' => [new Assert\NotBlank(message: 'Donnez un titre à votre offre.')],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['placeholder' => 'Que peut contenir le panier ? Allergènes, conseils…', 'rows' => 3],
            ])
            ->add('originalPrice', NumberType::class, [
                'label' => 'Valeur réelle (€)',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0.01, 'step' => '0.01', 'placeholder' => '15.00'],
                'constraints' => [new Assert\NotBlank(), new Assert\Positive(message: 'Le prix doit être positif.')],
            ])
            ->add('discountedPrice', NumberType::class, [
                'label' => 'Prix de vente (€)',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0.01, 'step' => '0.01', 'placeholder' => '5.00'],
                'constraints' => [new Assert\NotBlank(), new Assert\Positive(message: 'Le prix doit être positif.')],
            ])
            ->add('quantityTotal', IntegerType::class, [
                'label' => 'Nombre de paniers',
                'attr' => ['min' => 1, 'placeholder' => '5'],
                'constraints' => [new Assert\NotBlank(), new Assert\Range(notInRangeMessage: 'Entre {{ min }} et {{ max }} paniers.', min: 1, max: 999)],
            ])
            ->add('preferences', EntityType::class, [
                'class' => Preference::class,
                'choice_label' => static fn (Preference $p): string => ucfirst((string) $p->getName()),
                'query_builder' => static fn (EntityRepository $repo): QueryBuilder => $repo->createQueryBuilder('p')->orderBy('p.name', \SortDirection::Ascending),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'Régimes compatibles',
                'help' => 'Cochez uniquement ce qui est garanti pour tout le panier.',
            ])
            ->add('pickupStart', DateTimeType::class, [
                'label' => 'Début du retrait',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('pickupEnd', DateTimeType::class, [
                'label' => 'Fin du retrait',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotBlank()],
            ])
        ;

        /** @var list<OffreImage> $images */
        $images = $options['images'];
        $locked = $options['existing_images'];
        PhotoFields::add($builder, 'Photos des produits', $images, \is_int($locked) ? $locked : 0);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Offre::class,
            'commerces' => [],
            // Photos reprises d'une offre (« Republier ») : comptent dans la limite, non modifiables ici.
            'existing_images' => 0,
            // Photos déjà enregistrées (modification) : suppression et couverture dans le formulaire.
            'images' => [],
            'constraints' => [new Assert\Callback($this->validateOffre(...))],
        ]);
        $resolver->setAllowedTypes('commerces', 'array');
        $resolver->setAllowedTypes('existing_images', 'int');
        $resolver->setAllowedTypes('images', OffreImage::class.'[]');
    }

    public function validateOffre(Offre $offre, ExecutionContextInterface $context): void
    {
        if ($offre->getOriginalPrice() !== null && $offre->getDiscountedPrice() !== null
            && (float) $offre->getDiscountedPrice() >= (float) $offre->getOriginalPrice()) {
            $context->buildViolation('Le prix de vente doit être inférieur à la valeur réelle.')
                ->atPath('discountedPrice')->addViolation();
        }

        if ($offre->getPickupStart() instanceof \DateTimeImmutable && $offre->getPickupEnd() instanceof \DateTimeImmutable && $offre->getPickupEnd() <= $offre->getPickupStart()) {
            $context->buildViolation('La fin du retrait doit être après le début.')
                ->atPath('pickupEnd')->addViolation();
        }

        if ($offre->getId() === null && $offre->getPickupEnd() instanceof \DateTimeImmutable && $offre->getPickupEnd() <= new \DateTimeImmutable()) {
            $context->buildViolation('Le créneau de retrait est déjà passé.')
                ->atPath('pickupEnd')->addViolation();
        }
    }
}
