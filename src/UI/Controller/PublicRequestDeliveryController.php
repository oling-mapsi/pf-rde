<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Request\Entity\RequestResponseFile;
use App\Infrastructure\Repository\ExternalResourceRequestRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/demande/cartes-donnees/remise', name: 'public_request_delivery_')]
final class PublicRequestDeliveryController extends AbstractController
{
    #[Route('/{token}', name: 'show', methods: ['GET'])]
    public function show(string $token, ExternalResourceRequestRepository $repository): Response
    {
        $request = $this->resolve($token, $repository);
        $response = $this->render('public/request_delivery.html.twig', ['request' => $request, 'token' => $token]);
        $this->protect($response);

        return $response;
    }

    #[Route('/{token}/fichiers/{id}', name: 'file', methods: ['GET'])]
    public function download(
        string $token,
        RequestResponseFile $file,
        ExternalResourceRequestRepository $repository,
        RequestResponseFileDownloadController $downloads,
    ): Response {
        $request = $this->resolve($token, $repository);
        if ($file->getExternalRequest()?->getId() !== $request->getId()) {
            throw $this->createAccessDeniedException('Ce fichier ne correspond pas à cette remise.');
        }

        return $downloads->privateFile($file);
    }

    private function resolve(string $token, ExternalResourceRequestRepository $repository): ExternalResourceRequest
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw $this->createNotFoundException('Lien de remise invalide.');
        }
        $request = $repository->findOneByDeliveryTokenHash(hash('sha256', $token));
        $now = new \DateTimeImmutable();
        if (
            !$request instanceof ExternalResourceRequest
            || $request->getRequester() !== null
            || $request->getDeliveryTokenExpiresAt() === null
            || $request->getDeliveryTokenExpiresAt() <= $now
            || $request->getDeliveryRevokedAt() !== null
            || !\in_array($request->getStatus(), [ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED, ExternalResourceRequest::STATUS_ARCHIVED], true)
        ) {
            throw $this->createNotFoundException('Ce lien de remise est invalide, expiré ou révoqué.');
        }

        return $request;
    }

    private function protect(Response $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
