<?php

namespace App\Controller\Admin;

use App\Entity\Review;
use App\Entity\Album;
use App\Entity\Track;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use Doctrine\ORM\EntityManagerInterface;

class ReviewCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Review::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        $user = $this->getUser();
        if (!$user) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        if (!$this->isGranted('ROLE_MODERATOR')) {
            throw $this->createAccessDeniedException('Only moderators and admins can manage reviews.');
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
            ->setEntityPermission('ROLE_MODERATOR');
    }

    public function configureFields(string $pageName): iterable
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            yield AssociationField::new('user')
                ->hideOnForm()
                ->formatValue(function ($value, $entity) {
                    $username = $entity?->getUser()?->getUsername() ?? '';
                    return $username ? ucfirst($username) : '';
                });
        } else {
            yield TextField::new('user', 'User')
                ->hideOnForm()
                ->formatValue(function ($value, $entity) {
                    $username = $entity?->getUser()?->getUsername() ?? '';
                    return $username ? ucfirst($username) : '';
                });
        }
        
        yield IntegerField::new('rating');
        yield TextareaField::new('reviewText');
        yield DateTimeField::new('createdAt');
        yield AssociationField::new('album')
            ->setCrudController(AlbumCrudController::class)
            ->setFormTypeOption('choice_label', 'title')
            ->formatValue(function ($value, $entity) {
                if ($entity->getAlbum()) {
                    return $entity->getAlbum()->getTitle();
                }
                return null;
            })
            ->onlyOnIndex()
            ->onlyOnDetail();
        yield AssociationField::new('track')
            ->setCrudController(TrackCrudController::class)
            ->setFormTypeOption('choice_label', 'title')
            ->formatValue(function ($value, $entity) {
                if ($entity->getTrack()) {
                    return $entity->getTrack()->getTitle();
                }
                return null;
            })
            ->onlyOnIndex()
            ->onlyOnDetail();
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof Review) {
            parent::persistEntity($entityManager, $entityInstance);
            return;
        }

        if (!$entityInstance->getUser()) {
            $entityInstance->setUser($this->getUser());
        }

        if (!$entityInstance->getCreatedAt()) {
            $entityInstance->setCreatedAt(new \DateTimeImmutable());
        }

        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof Review) {
            parent::updateEntity($entityManager, $entityInstance);
            return;
        }

        $originalEntity = $entityManager->getRepository(Review::class)->find($entityInstance->getId());
        if ($originalEntity && $originalEntity->getUser()) {
            $entityInstance->setUser($originalEntity->getUser());
        }

        parent::updateEntity($entityManager, $entityInstance);
    }
}
