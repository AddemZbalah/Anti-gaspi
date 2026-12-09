<?php

namespace App\Form;

use App\Entity\Preference;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Préférences alimentaires du compte connecté : choix limités aux préférences existantes.
 *
 * @extends AbstractType<User>
 */
class PreferencesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('preferences', EntityType::class, [
            'class' => Preference::class,
            'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder('p')->orderBy('p.name', \SortDirection::Ascending),
            'choice_label' => static fn (Preference $preference): string => ucfirst((string) $preference->getName()),
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'by_reference' => false,
            'label' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_token_id' => 'preferences',
        ]);
    }
}
