<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Album;
use App\Service\ImageUploadService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\HiddenField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class AlbumCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ImageUploadService $imageUploadService,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Album::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        $user = $this->getUser();

        if (!$user) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        if (!$this->isGranted('ROLE_MODERATOR')) {
            throw $this->createAccessDeniedException('You cannot access album admin tools.');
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
            ->setDefaultSort(['title' => 'ASC'])
            ->setFormOptions([
                'attr' => ['enctype' => 'multipart/form-data'],
            ]);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title');
        yield TextField::new('artist');
        yield AssociationField::new('genre')
            ->setFormTypeOption('choice_label', 'name')
            ->formatValue(function ($value, $entity) {
                return $entity?->getGenre()?->getName() ?? '';
            });
        yield AssociationField::new('user')
            ->setFormTypeOption('choice_label', 'username')
            ->hideOnForm()
            ->formatValue(function ($value, $entity) {
                return $entity?->getUser()?->getUsername() ?? '';
            });

        yield ImageField::new('coverImage', 'Cover Image')
            ->setBasePath('/')
            ->onlyOnIndex()
            ->formatValue(function ($value, $entity) {
                if (!$entity || !$entity->getCoverImage()) {
                    return null;
                }
                $v = $entity->getCoverImage();
                if (1 === preg_match('#^https?://#i', $v)) {
                    return $v;
                }

                return '/'.ltrim($v, '/');
            });

        yield ImageField::new('coverImage', 'Cover Image')
            ->setBasePath('/')
            ->onlyOnDetail()
            ->formatValue(function ($value, $entity) {
                if (!$entity || !$entity->getCoverImage()) {
                    return null;
                }
                $v = $entity->getCoverImage();
                if (1 === preg_match('#^https?://#i', $v)) {
                    return $v;
                }

                return '/'.ltrim($v, '/');
            });

        if (Crud::PAGE_NEW === $pageName || Crud::PAGE_EDIT === $pageName) {
            yield HiddenField::new('currentCoverImage')
                ->setFormType(HiddenType::class)
                ->setFormTypeOptions([
                    'mapped' => false,
                    'required' => false,
                ])
                ->onlyOnForms();

            yield TextField::new('coverUpload', 'Cover Image')
                ->setFormType(FileType::class)
                ->setFormTypeOptions([
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['accept' => 'image/*'],
                ])
                ->onlyOnForms();
        }
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof Album) {
            parent::persistEntity($entityManager, $entityInstance);

            return;
        }

        $request = $this->getContext()->getRequest();
        $form = $request->files->get('Album');

        if (isset($form['coverUpload']) && $form['coverUpload'] instanceof UploadedFile) {
            $uploadedPath = $this->imageUploadService->upload($form['coverUpload']);
            if ($uploadedPath) {
                $entityInstance->setCoverImage($uploadedPath);
            }
        }

        if (!$entityInstance->getUser()) {
            $entityInstance->setUser($this->getUser());
        }

        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof Album) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        $originalEntity = $entityManager->getRepository(Album::class)->find($entityInstance->getId());
        if ($originalEntity && $originalEntity->getUser()) {
            $entityInstance->setUser($originalEntity->getUser());
        }

        $request = $this->getContext()->getRequest();
        $form = $request->files->get('Album');
        $formData = $request->request->all()['Album'] ?? [];

        $currentCoverImage = $entityInstance->getCoverImage();

        if (isset($form['coverUpload']) && $form['coverUpload'] instanceof UploadedFile) {
            $uploadedPath = $this->imageUploadService->upload($form['coverUpload']);
            if ($uploadedPath) {
                $entityInstance->setCoverImage($uploadedPath);
            }
        } elseif (isset($formData['currentCoverImage'])) {
            $entityInstance->setCoverImage($formData['currentCoverImage'] ?: $currentCoverImage);
        }

        parent::updateEntity($entityManager, $entityInstance);
    }
}
