<?php

namespace App\Controller\Admin;

use App\Entity\Commerce;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Modération des commerces. La création passe par l'inscription commerçant (géocodage de
 * l'adresse) : l'admin consulte, corrige les textes, réattribue ou supprime.
 *
 * @extends AbstractCrudController<Commerce>
 */
class CommerceCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Commerce::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commerce')
            ->setEntityLabelInPlural('Commerces')
            ->setSearchFields(['name', 'category', 'address'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield TextField::new('category', 'Catégorie');
        // Modifier l'adresse ici ne relancerait pas le géocodage : lecture seule.
        yield TextField::new('address', 'Adresse')->hideOnForm();
        yield TelephoneField::new('phone', 'Téléphone');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield AssociationField::new('owner', 'Propriétaire')
            ->setFormTypeOption('choice_label', 'mail');
        yield AssociationField::new('offres', 'Offres')->onlyOnIndex();
        yield DateTimeField::new('createdAt', 'Créé le')->hideOnForm();
    }
}
