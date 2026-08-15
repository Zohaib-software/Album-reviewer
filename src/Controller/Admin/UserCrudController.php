<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        $currentUser = $this->getUser();
        if (!$currentUser || !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only admins can manage users.');
        }

        $promoteToModerator = Action::new('promoteModerator', 'Promote to Moderator', 'fa fa-arrow-up')
            ->linkToCrudAction('promoteToModerator')
            ->setCssClass('btn btn-success')
            ->displayIf(fn (User $user) => !in_array('ROLE_ADMIN', $user->getRoles()) && !in_array('ROLE_MODERATOR', $user->getRoles()));

        $demoteFromModerator = Action::new('demoteModerator', 'Demote from Moderator', 'fa fa-arrow-down')
            ->linkToCrudAction('demoteFromModerator')
            ->setCssClass('btn btn-warning')
            ->displayIf(fn (User $user) => !in_array('ROLE_ADMIN', $user->getRoles()) && in_array('ROLE_MODERATOR', $user->getRoles()));

        $promoteToAdmin = Action::new('promoteAdmin', 'Promote to Admin', 'fa fa-crown')
            ->linkToCrudAction('promoteToAdmin')
            ->setCssClass('btn btn-danger')
            ->displayIf(function (User $user) {
                return $this->isGranted('ROLE_ADMIN') && !in_array('ROLE_ADMIN', $user->getRoles());
            });

        $backToIndex = Action::new('backToIndex', 'Back to List', 'fa fa-arrow-left')
            ->linkToCrudAction('index');

        return $actions
            ->setPermission(Action::INDEX, 'ROLE_ADMIN')
            ->setPermission(Action::DETAIL, 'ROLE_ADMIN')
            ->setPermission(Action::NEW, 'ROLE_ADMIN')
            ->setPermission(Action::EDIT, 'ROLE_ADMIN')
            ->setPermission(Action::DELETE, 'ROLE_ADMIN')
            ->add(Action::INDEX, $promoteToModerator)
            ->add(Action::INDEX, $demoteFromModerator)
            ->add(Action::INDEX, $promoteToAdmin)
            ->add(Action::DETAIL, $promoteToModerator)
            ->add(Action::DETAIL, $demoteFromModerator)
            ->add(Action::DETAIL, $promoteToAdmin)
            ->add(Action::EDIT, $backToIndex)
            ->add(Action::NEW, $backToIndex)
            ->add(Action::DETAIL, $backToIndex)
            ->update(Action::INDEX, Action::EDIT, function (Action $action) {
                return $action->displayIf(function (User $user) {
                    return !in_array('ROLE_ADMIN', $user->getRoles());
                });
            })
            ->update(Action::DETAIL, Action::EDIT, function (Action $action) {
                return $action->displayIf(function (User $user) {
                    return !in_array('ROLE_ADMIN', $user->getRoles());
                });
            })
            ->update(Action::INDEX, Action::DELETE, function (Action $action) {
                return $action->displayIf(function (User $user) {
                    return !in_array('ROLE_ADMIN', $user->getRoles());
                });
            })
            ->update(Action::DETAIL, Action::DELETE, function (Action $action) {
                return $action->displayIf(function (User $user) {
                    return !in_array('ROLE_ADMIN', $user->getRoles());
                });
            });
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityPermission('ROLE_ADMIN')
            ->setPageTitle('index', 'User Management')
            ->setPageTitle('detail', 'User Details');
    }

    public function configureFields(string $pageName): iterable
    {
        yield EmailField::new('email');
        yield TextField::new('username');

        if (Crud::PAGE_INDEX === $pageName || Crud::PAGE_DETAIL === $pageName) {
            yield TextField::new('roleDisplay', 'Role')
                ->setHelp('Current role assigned to this user.')
                ->hideOnForm();
        }

        if (Crud::PAGE_EDIT === $pageName) {
            yield ChoiceField::new('roles')
                ->setChoices([
                    'User' => 'ROLE_USER',
                    'Moderator' => 'ROLE_MODERATOR',
                ])
                ->setHelp('Select role for this user.')
                ->hideOnForm(function ($entity) {
                    return $entity && in_array('ROLE_ADMIN', $entity->getRoles());
                })
                ->setFormTypeOption('multiple', false)
                ->setFormTypeOption('expanded', false)
                ->formatValue(function ($value, $entity) {
                    if (!$entity) {
                        return 'ROLE_USER';
                    }
                    $roles = $entity->getRoles();
                    if (in_array('ROLE_MODERATOR', $roles)) {
                        return 'ROLE_MODERATOR';
                    }

                    return 'ROLE_USER';
                });
        }

        if (Crud::PAGE_NEW === $pageName) {
            yield ChoiceField::new('roles')
                ->setChoices([
                    'User' => 'ROLE_USER',
                    'Moderator' => 'ROLE_MODERATOR',
                ])
                ->setHelp('Select role for this user.');
        }
    }

    public function promoteToModerator(EntityManagerInterface $entityManager, AdminUrlGenerator $adminUrlGenerator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only admins can promote users.');
        }

        $entityId = $this->getContext()->getRequest()->query->get('entityId');
        if (!$entityId) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $user = $entityManager->getRepository(User::class)->find($entityId);
        if (!$user) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        if (in_array('ROLE_ADMIN', $user->getRoles())) {
            $this->addFlash('error', 'Cannot modify roles of admin users.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $roles = $user->getRoles();
        if (!in_array('ROLE_MODERATOR', $roles)) {
            $storedRoles = array_filter($roles, fn ($role) => 'ROLE_USER' !== $role);
            $storedRoles[] = 'ROLE_MODERATOR';
            $user->setRoles(array_unique($storedRoles));
            $entityManager->flush();
            $this->addFlash('success', 'User promoted to moderator.');
        } else {
            $this->addFlash('info', 'User is already a moderator.');
        }

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }

    public function demoteFromModerator(EntityManagerInterface $entityManager, AdminUrlGenerator $adminUrlGenerator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only admins can demote users.');
        }

        $entityId = $this->getContext()->getRequest()->query->get('entityId');
        if (!$entityId) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $user = $entityManager->getRepository(User::class)->find($entityId);
        if (!$user) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        if (in_array('ROLE_ADMIN', $user->getRoles())) {
            $this->addFlash('error', 'Cannot modify roles of admin users.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $roles = $user->getRoles();
        $storedRoles = array_filter($roles, fn ($role) => 'ROLE_MODERATOR' !== $role && 'ROLE_USER' !== $role);
        $user->setRoles(array_values($storedRoles));
        $entityManager->flush();
        $this->addFlash('success', 'User demoted from moderator.');

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }

    #[IsGranted('ROLE_ADMIN')]
    public function promoteToAdmin(EntityManagerInterface $entityManager, AdminUrlGenerator $adminUrlGenerator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only admins can promote users to admin.');
        }

        $entityId = $this->getContext()->getRequest()->query->get('entityId');
        if (!$entityId) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $user = $entityManager->getRepository(User::class)->find($entityId);
        if (!$user) {
            $this->addFlash('error', 'User not found.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        if (in_array('ROLE_ADMIN', $user->getRoles())) {
            $this->addFlash('info', 'User is already an admin.');

            return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
        }

        $roles = $user->getRoles();
        $storedRoles = array_filter($roles, fn ($role) => 'ROLE_USER' !== $role && 'ROLE_MODERATOR' !== $role);
        $storedRoles[] = 'ROLE_ADMIN';
        $user->setRoles(array_unique($storedRoles));
        $entityManager->flush();
        $this->addFlash('success', 'User promoted to admin. Admin users cannot be demoted.');

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance instanceof User) {
            $roles = $entityInstance->getRoles();
            if (in_array('ROLE_ADMIN', $roles)) {
                $this->addFlash('error', 'Cannot assign admin role through this interface.');
                $roles = array_filter($roles, fn ($role) => 'ROLE_ADMIN' !== $role);
                $entityInstance->setRoles(array_values($roles));
            }
        }
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Only admins can manage users.');
        }

        if ($entityInstance instanceof User) {
            $originalEntity = $entityManager->getRepository(User::class)->find($entityInstance->getId());

            if (!$originalEntity) {
                parent::updateEntity($entityManager, $entityInstance);

                return;
            }

            $originalRoles = $originalEntity->getRoles();

            if (in_array('ROLE_ADMIN', $originalRoles)) {
                $entityInstance->setEmail($originalEntity->getEmail());
                $entityInstance->setRoles($originalRoles);
                $this->addFlash('info', 'Admin users cannot be demoted. Their roles have been preserved.');
                parent::updateEntity($entityManager, $entityInstance);

                return;
            }

            $request = $this->getContext()->getRequest();
            $formData = $request->request->all();
            $selectedRole = $formData['User']['roles'] ?? 'ROLE_USER';

            if ('ROLE_ADMIN' === $selectedRole) {
                $this->addFlash('error', 'Cannot assign admin role through this interface. Use the "Promote to Admin" action instead.');
                $selectedRole = 'ROLE_USER';
            }

            if ('ROLE_USER' === $selectedRole) {
                $entityInstance->setRoles([]);
            } elseif ('ROLE_MODERATOR' === $selectedRole) {
                $entityInstance->setRoles(['ROLE_MODERATOR']);
            } else {
                $entityInstance->setRoles([]);
            }
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance instanceof User) {
            if (in_array('ROLE_ADMIN', $entityInstance->getRoles())) {
                $this->addFlash('error', 'Cannot delete admin users.');

                return;
            }
        }
        parent::deleteEntity($entityManager, $entityInstance);
    }
}
