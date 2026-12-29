<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WorkspaceController extends AbstractController
{
    #[Route('/herramientas', name: 'app_tools', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $selectedTool = (string) $request->query->get('tool', 'merge');

        return $this->render('pages/tools.html.twig', [
            'selectedTool' => $selectedTool,
        ]);
    }
}
