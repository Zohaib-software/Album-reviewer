<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Genre;
use App\Form\GenreType;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Service\AuthorizationService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/genres')]
final class GenreController extends AbstractController
{
    use Trait\NotFoundResourceResponseTrait;

    #[Route(name: 'app_genre_index', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function index(
        GenreRepository $genreRepository,
        AlbumRepository $albumRepository,
        PaginatorInterface $paginator,
        Request $request,
    ): Response {
        $query = $request->query->get('q', '');

        $genres = $genreRepository->search($query ?: null);

        $pagination = $paginator->paginate(
            $genres,
            $request->query->getInt('page', 1),
            6,
            ['distinct' => true]
        );

        $paginatedGenres = iterator_to_array($pagination);
        if (!empty($paginatedGenres)) {
            $genreIds = array_map(fn ($genre) => $genre->getId(), $paginatedGenres);
            $albumRepository->createQueryBuilder('a')
                ->leftJoin('a.genre', 'g')
                ->leftJoin('a.tracks', 't')
                ->addSelect('t')
                ->where('g.id IN (:ids)')
                ->andWhere('a.user IS NOT NULL')
                ->setParameter('ids', $genreIds)
                ->getQuery()
                ->getResult();
        }

        return $this->render('genre/index.html.twig', [
            'pagination' => $pagination,
            'currentQuery' => $query,
        ]);
    }

    #[Route('/new', name: 'app_genre_new', methods: ['GET'])]
    #[RateLimiter(name: 'read_operations')]
    public function newForm(Request $request, EntityManagerInterface $entityManager, AuthorizationService $authorizationService): Response
    {
        return $this->handleGenreCreateFormRequest($request, $entityManager, $authorizationService);
    }

    #[Route(name: 'app_genre_create', methods: ['POST'])]
    #[RateLimiter(name: 'content_creation')]
    public function create(Request $request, EntityManagerInterface $entityManager, AuthorizationService $authorizationService): Response
    {
        return $this->handleGenreCreateFormRequest($request, $entityManager, $authorizationService);
    }

    #[Route('/{id}', name: 'app_genre_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'read_operations')]
    public function show(
        int $id,
        GenreRepository $genreRepository,
        AlbumRepository $albumRepository,
        PaginatorInterface $paginator,
        Request $request,
        AuthorizationService $authorizationService,
    ): Response {
        $genre = $genreRepository->createQueryBuilder('g')
            ->where('g.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$genre) {
            return $this->notFoundResourceResponse(
                'Genre not found',
                'We could not find a genre with this link. It may have been removed or the URL is incorrect.',
                $this->generateUrl('app_genre_index'),
                'Browse genres',
            );
        }

        $albumsQuery = $albumRepository->createQueryBuilder('a')
            ->leftJoin('a.user', 'au')
            ->addSelect('au')
            ->leftJoin('a.genre', 'ag')
            ->addSelect('ag')
            ->leftJoin('a.reviews', 'r')
            ->addSelect('r')
            ->leftJoin('r.user', 'ru')
            ->addSelect('ru')
            ->where('a.genre = :genreId')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('genreId', $genre->getId())
            ->orderBy('a.id', 'DESC');

        $pagination = $paginator->paginate(
            $albumsQuery,
            $request->query->getInt('page', 1),
            6,
            ['distinct' => false]
        );

        $totalAlbums = $albumRepository->createQueryBuilder('a')
            ->leftJoin('a.user', 'au')
            ->where('a.genre = :genreId')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('genreId', $genre->getId())
            ->select('COUNT(a.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $totalTracks = $albumRepository->createQueryBuilder('a')
            ->leftJoin('a.user', 'au')
            ->leftJoin('a.tracks', 't')
            ->where('a.genre = :genreId')
            ->andWhere('au.id IS NOT NULL')
            ->setParameter('genreId', $genre->getId())
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();

        if ('edit' === $request->query->get('mode')) {
            $authorizationService->requireModeratorRole();
            $form = $this->createForm(GenreType::class, $genre);
            $form->handleRequest($request);

            return $this->render('genre/edit.html.twig', [
                'genre' => $genre,
                'form' => $form,
            ]);
        }

        return $this->render('genre/show.html.twig', [
            'genre' => $genre,
            'pagination' => $pagination,
            'albumCount' => $totalAlbums,
            'totalTracks' => $totalTracks,
        ]);
    }

    #[Route('/{id}', name: 'app_genre_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_editing')]
    public function update(Request $request, int $id, EntityManagerInterface $entityManager, AuthorizationService $authorizationService): Response
    {
        $genre = $entityManager->find(Genre::class, $id);
        if (null === $genre) {
            return $this->notFoundResourceResponse(
                'Genre not found',
                'We could not find a genre with this link.',
                $this->generateUrl('app_genre_index'),
                'Browse genres',
            );
        }

        $authorizationService->requireModeratorRole();
        $form = $this->createForm(GenreType::class, $genre, ['method' => 'PUT']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_genre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('genre/edit.html.twig', [
            'genre' => $genre,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_genre_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[RateLimiter(name: 'content_deletion')]
    public function delete(Request $request, int $id, EntityManagerInterface $entityManager, AuthorizationService $authorizationService): Response
    {
        $genre = $entityManager->find(Genre::class, $id);
        if (null === $genre) {
            return $this->notFoundResourceResponse(
                'Genre not found',
                'We could not find a genre with this link.',
                $this->generateUrl('app_genre_index'),
                'Browse genres',
            );
        }

        $authorizationService->requireModeratorRole();

        if ($this->isCsrfTokenValid('delete'.$genre->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($genre);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_genre_index', [], Response::HTTP_SEE_OTHER);
    }

    private function handleGenreCreateFormRequest(
        Request $request,
        EntityManagerInterface $entityManager,
        AuthorizationService $authorizationService,
    ): Response {
        $authorizationService->requireModeratorRole();
        $genre = new Genre();
        $form = $this->createForm(GenreType::class, $genre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($genre);
            $entityManager->flush();

            return $this->redirectToRoute('app_genre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('genre/new.html.twig', [
            'genre' => $genre,
            'form' => $form,
        ]);
    }
}
