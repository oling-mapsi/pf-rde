<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Common\Service\SubmissionConfirmationStore;
use App\Application\Notification\MailNotificationService;
use App\Domain\Access\Entity\User;
use App\Domain\Content\Entity\ContactMessage;
use App\Infrastructure\Logging\AuditLogger;
use App\UI\Form\ContactMessageType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        EntityManagerInterface $entityManager,
        AuditLogger $auditLogger,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
        MailNotificationService $notificationService,
    ): Response {
        $scope = 'contact';
        $contactMessage = new ContactMessage();
        $form = $this->createForm(ContactMessageType::class, $contactMessage, [
            'action' => $this->generateUrl('app_contact'),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $token = $submissionGuard->token($form);
            $claim = $submissionGuard->claim($scope, $token);
            if (!$claim->acquired && !$claim->completed) {
                return $request->isXmlHttpRequest()
                    ? new JsonResponse(['ok' => false, 'errors' => ['Votre message est déjà en cours d’enregistrement.']], Response::HTTP_CONFLICT)
                    : $this->redirectToRoute('app_contact');
            }

            $confirmation = $this->contactConfirmation();
            if ($claim->acquired) {
                try {
                    $contactMessage->setIpAddress($request->getClientIp());
                    $entityManager->persist($contactMessage);
                    $auditLogger->log(
                        action: 'contact_message.created',
                        resourceType: 'contact_message',
                        resourceIdentifier: (string) $contactMessage->getUuid(),
                        actor: $this->getUser() instanceof User ? $this->getUser() : null,
                        ipAddress: $request->getClientIp(),
                        userAgent: $request->headers->get('User-Agent')
                    );
                    $notifications = $notificationService->queueContact($contactMessage);
                    $entityManager->flush();
                    $notificationService->dispatch($notifications);
                    $confirmationStore->put($request, $scope, $confirmation);
                    $submissionGuard->complete($scope, $token, (string) $contactMessage->getUuid());
                } catch (\Throwable $exception) {
                    $submissionGuard->release($scope, $token);
                    throw $exception;
                }
            } else {
                $confirmationStore->put($request, $scope, $confirmation);
            }

            if ($request->isXmlHttpRequest()) {
                return new JsonResponse([
                    'ok' => true,
                    'confirmationHtml' => $this->renderView('shared/_submission_confirmation.html.twig', [
                        'confirmation' => $confirmation,
                    ]),
                ]);
            }

            return $this->redirectToRoute('app_contact');
        }

        if ($request->isXmlHttpRequest() && $form->isSubmitted()) {
            return new JsonResponse([
                'ok' => false,
                'errors' => $this->extractFormErrors($form->getErrors(true)),
                'formHtml' => $this->renderView('public/_contact_form.html.twig', ['form' => $form]),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->render('public/contact.html.twig', [
            'form' => $form,
            'confirmation' => $confirmationStore->get($request, $scope),
        ]);
    }

    /** @return list<string> */
    private function extractFormErrors(FormErrorIterator $errors): array
    {
        $messages = [];
        foreach ($errors as $error) {
            $messages[] = $error->getMessage();
        }

        return array_values(array_unique($messages));
    }

    /** @return array<string, string|null> */
    private function contactConfirmation(): array
    {
        return [
            'title' => 'Votre message a bien été enregistré',
            'message' => 'Le service SIG peut désormais en prendre connaissance.',
            'reference' => null,
            'nextStep' => null,
            'returnUrl' => $this->generateUrl('app_home'),
            'returnLabel' => 'Retour à l’accueil',
            'newUrl' => $this->generateUrl('app_contact', ['new' => 1]),
            'newLabel' => 'Envoyer un autre message',
        ];
    }
}
