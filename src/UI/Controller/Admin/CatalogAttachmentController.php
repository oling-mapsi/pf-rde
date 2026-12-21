<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\CatalogAttachment;
use App\Infrastructure\Repository\CatalogAttachmentRepository;
use App\Infrastructure\Repository\DataSourceRepository;
use App\UI\Form\CatalogAttachmentType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class CatalogAttachmentController extends AbstractController
{
    #[Route('/admin/catalogue/{entryId}/sources/{attachmentId}', name: 'admin_catalog_attachments', defaults: ['attachmentId' => null], requirements: ['entryId' => '\d+', 'attachmentId' => '\d+'], methods: ['GET', 'POST'])]
    public function __invoke(
        int $entryId,
        ?int $attachmentId,
        Request $request,
        DataSourceRepository $sources,
        CatalogAttachmentRepository $attachments,
        EntityManagerInterface $entityManager,
        AdminUrlGenerator $adminUrl,
    ): Response {
        $entry = $sources->find($entryId);
        if ($entry === null) {
            throw $this->createNotFoundException();
        }

        $indexUrl = $adminUrl->unsetAll()->setRoute('admin_catalog_attachments', ['entryId' => $entryId])->generateUrl();
        $attachment = $attachmentId === null ? new CatalogAttachment($entry) : $attachments->find($attachmentId);
        if ($attachment === null || $attachment->getEntry() !== $entry) {
            throw $this->createNotFoundException();
        }
        $sourceId = filter_var(
            $request->attributes->get('sourceId') ?? $request->query->all()['sourceId'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($attachmentId === null && $sourceId > 0 && $sourceId !== $entryId) {
            $attachment->source = $sources->find($sourceId);
            if ($attachment->source !== null) {
                $attachment->usage = $attachment->availableUsages($attachment->source)[0];
            }
        }

        if ($attachmentId !== null && $request->isMethod('POST') && $request->request->has('remove_attachment')) {
            if (!$this->isCsrfTokenValid('catalog_attachment_remove_'.$attachmentId, $request->request->getString('remove_attachment'))) {
                throw $this->createAccessDeniedException();
            }

            $entityManager->remove($attachment);
            $entityManager->flush();
            $this->addFlash('success', 'L’objet a été détaché de cette fiche.');

            return $this->redirect($indexUrl, Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(CatalogAttachmentType::class, $attachment, ['entry' => $entry]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($attachment);
                $entityManager->flush();
                $this->addFlash('success', 'Le rattachement a été enregistré.');
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('warning', 'Cet objet est déjà associé à la fiche pour cet usage.');
            }

            return $this->redirect($indexUrl, Response::HTTP_SEE_OTHER);
        }

        if ($request->isMethod('GET') && !$request->query->has('routeName')) {
            return $this->redirect($adminUrl->unsetAll()->setRoute('admin_catalog_attachments', [
                'entryId' => $entryId,
                'attachmentId' => $attachmentId,
                'sourceId' => $sourceId ?: null,
            ])->generateUrl());
        }

        return $this->render('admin/catalog_attachments.html.twig', [
            'entry' => $entry,
            'attachments' => $attachments->findForEntry($entry),
            'edited' => $attachmentId,
            'indexUrl' => $indexUrl,
            'attachmentForm' => $form,
            'usageLabels' => CatalogAttachment::USAGES,
            'scopeLabels' => VisibilityScope::LABELS,
        ]);
    }
}
