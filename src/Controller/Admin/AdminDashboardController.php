<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Album;
use App\Entity\Genre;
use App\Entity\Review;
use App\Entity\Track;
use App\Entity\User;
use App\Repository\AlbumRepository;
use App\Repository\GenreRepository;
use App\Repository\ReviewRepository;
use App\Repository\TrackRepository;
use App\Repository\UserRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimiter;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class AdminDashboardController extends AbstractDashboardController
{
    public function __construct(
        private AlbumRepository $albumRepository,
        private TrackRepository $trackRepository,
        private ReviewRepository $reviewRepository,
        private GenreRepository $genreRepository,
        private UserRepository $userRepository,
    ) {
    }

    #[RateLimiter(name: 'admin_operations')]
    public function index(): Response
    {
        if (!$this->isGranted('ROLE_MODERATOR')) {
            throw $this->createAccessDeniedException();
        }

        $adminUrlGenerator = $this->container->get(AdminUrlGenerator::class);

        $stats = [
            'albums' => $this->formatNumber($this->albumRepository->count([])),
            'tracks' => $this->formatNumber($this->trackRepository->count([])),
            'reviews' => $this->formatNumber($this->reviewRepository->count([])),
            'genres' => $this->formatNumber($this->genreRepository->count([])),
        ];

        if ($this->isGranted('ROLE_ADMIN')) {
            $stats['users'] = $this->formatNumber($this->userRepository->count([]));
        }

        return $this->render('admin/dashboard.html.twig', [
            'stats' => $stats,
            'adminUrlGenerator' => $adminUrlGenerator,
            'currentUser' => $this->getUser(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Album Reviewer Admin Panel');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkToRoute('Back to Homepage', 'fa fa-arrow-left', 'app_home');

        if ($this->isGranted('ROLE_MODERATOR')) {
            yield MenuItem::section('Content Management');
            yield MenuItem::linkToCrud('Albums', 'fas fa-compact-disc', Album::class);
            yield MenuItem::linkToCrud('Tracks', 'fas fa-music', Track::class);
            yield MenuItem::linkToCrud('Reviews', 'fas fa-star', Review::class);
            yield MenuItem::linkToCrud('Genres', 'fas fa-tags', Genre::class);
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            yield MenuItem::section('User Management');
            yield MenuItem::linkToCrud('Users', 'fas fa-users', User::class);
            yield MenuItem::linkToRoute('API Tools', 'fas fa-code', 'admin_api_tools');
        }
    }

    private function formatNumber(int $number): string
    {
        if ($number >= 1000000) {
            $formatted = $number / 1000000;

            return ($formatted == (int) $formatted) ? (int) $formatted.'M' : number_format($formatted, 1).'M';
        } elseif ($number >= 1000) {
            $formatted = $number / 1000;

            return ($formatted == (int) $formatted) ? (int) $formatted.'K' : number_format($formatted, 1).'K';
        }

        return (string) $number;
    }
}
