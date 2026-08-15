<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminApiToolsController extends AbstractController
{
    #[Route('/admin/api-tools', name: 'admin_api_tools', methods: ['GET'])]
    /**
     * Renders the API Tools admin page.
     *
     * Provides a REST explorer interface for admin users to test API endpoints,
     * manage OAuth tokens, and inspect request/response cycles.
     *
     * @return Response
     */
    public function index(): Response
    {
        return $this->render('admin/api_tools/index.html.twig');
    }
}
