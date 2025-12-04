<?php

namespace App\Controller\Admin;

use App\Entity\Track;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;

class TrackCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Track::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        $user = $this->getUser();

        if (!$user) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        if (!$this->isGranted('ROLE_MODERATOR')) {
            throw $this->createAccessDeniedException('You cannot access track admin tools.');
        }

        $backToIndex = Action::new('backToIndex', 'Back to List', 'fa fa-arrow-left')
            ->linkToCrudAction('index');
        
        return $actions
            ->setPermission(Action::INDEX, 'ROLE_MODERATOR')
            ->setPermission(Action::DETAIL, 'ROLE_MODERATOR')
            ->setPermission(Action::NEW, 'ROLE_MODERATOR')
            ->setPermission(Action::EDIT, 'ROLE_MODERATOR')
            ->setPermission(Action::DELETE, 'ROLE_ADMIN')
            ->add(Action::EDIT, $backToIndex)
            ->add(Action::NEW, $backToIndex)
            ->add(Action::DETAIL, $backToIndex);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityPermission('ROLE_MODERATOR')
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title');
        yield TextField::new('duration');
        yield AssociationField::new('album')
            ->setFormTypeOption('choice_label', 'title')
            ->formatValue(function ($value, $entity) {
                return $entity?->getAlbum()?->getTitle() ?? '';
            });
        yield AssociationField::new('genre')
            ->setFormTypeOption('choice_label', 'name')
            ->formatValue(function ($value, $entity) {
                return $entity?->getGenre()?->getName() ?? '';
            });
    }
}

