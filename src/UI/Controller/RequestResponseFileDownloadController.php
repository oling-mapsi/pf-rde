<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Access\Entity\User;
use App\Domain\Request\Entity\RequestResponseFile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class RequestResponseFileDownloadController extends AbstractController
{
    #[Route('/admin/demandes/reponses/fichiers/{id}/telecharger', name: 'admin_request_response_file_download', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function admin(RequestResponseFile $file): BinaryFileResponse
    {
        return $this->privateFile($file);
    }

    #[Route('/extranet/demandes/reponses/fichiers/{id}/telecharger', name: 'extranet_request_response_file_download', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function owner(RequestResponseFile $file): BinaryFileResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Accès interdit.');
        }
        $owner = $file->getAgentRequest()?->getRequester() ?? $file->getExternalRequest()?->getRequester();
        if (!$owner instanceof User || $owner->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Ce fichier ne vous appartient pas.');
        }

        return $this->privateFile($file);
    }

    public function privateFile(RequestResponseFile $file): BinaryFileResponse
    {
        $root = $this->getParameter('kernel.project_dir').'/var/uploads';
        $realRoot = realpath($root);
        $realPath = realpath($root.'/'.$file->getStoragePath());
        if ($realRoot === false || $realPath === false || !str_starts_with($realPath, $realRoot.DIRECTORY_SEPARATOR)) {
            throw $this->createNotFoundException('Fichier de restitution introuvable.');
        }

        $response = $this->file($realPath, $file->getOriginalName());
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $response;
    }
}
