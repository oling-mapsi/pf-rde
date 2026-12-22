<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Notification\MailConfigurationService;
use App\Application\Notification\MailNotificationService;
use App\Application\Notification\MailOutboxProcessor;
use App\Application\Notification\ManagedMailTransport;
use App\Application\Notification\SmtpDiagnosticService;
use App\Domain\Access\Entity\User;
use App\Domain\Notification\Entity\MailNotification;
use App\Infrastructure\Logging\AuditLogger;
use App\Infrastructure\Repository\MailNotificationRepository;
use App\UI\Form\MailSettingsType;
use App\UI\Form\MailTransportType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class MailSettingsController extends AbstractController
{
    #[Route('/admin/parametres/messagerie', name: 'admin_mail_settings', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        MailConfigurationService $configuration,
        ManagedMailTransport $transport,
        MailNotificationRepository $notificationRepository,
        EntityManagerInterface $entityManager,
        AdminUrlGenerator $adminUrlGenerator,
        AuditLogger $auditLogger,
    ): Response {
        if ($request->isMethod('GET') && !$request->query->has('routeName')) {
            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        $settings = $configuration->settings();
        $transportForm = $this->createForm(MailTransportType::class, $transport->formData($settings), [
            'action' => $this->settingsUrl($adminUrlGenerator),
        ]);
        $transportForm->handleRequest($request);
        if ($transportForm->isSubmitted() && $transportForm->isValid()) {
            try {
                $transport->save($settings, $transportForm->getData());
            } catch (\InvalidArgumentException|\RuntimeException $exception) {
                $transportForm->addError(new FormError($exception->getMessage()));
            }
            if ($transportForm->isValid()) {
                if ($settings->getId() === null) {
                    $entityManager->persist($settings);
                }
                $auditLogger->log(
                    action: 'mail.transport.updated',
                    resourceType: 'mail_settings',
                    resourceIdentifier: (string) $settings->getUuid(),
                    actor: $this->getUser() instanceof User ? $this->getUser() : null,
                    context: ['mode' => $settings->getTransportOptions()['mode'] ?? ManagedMailTransport::ENVIRONMENT],
                );
                $entityManager->flush();
                $this->addFlash('success', 'Transport enregistré. Testez la connexion, puis envoyez un email de test.');

                return $this->redirect($this->settingsUrl($adminUrlGenerator).'#transport');
            }
        }
        $form = $this->createForm(MailSettingsType::class, $settings, [
            'action' => $this->settingsUrl($adminUrlGenerator),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($settings->getId() === null) {
                $entityManager->persist($settings);
            }
            $auditLogger->log(
                action: 'mail.settings.updated',
                resourceType: 'mail_settings',
                resourceIdentifier: (string) $settings->getUuid(),
                actor: $this->getUser() instanceof User ? $this->getUser() : null,
                context: ['secret_changed' => false, 'transport_origin' => 'environment'],
            );
            $entityManager->flush();
            $this->addFlash('success', 'Les paramètres de messagerie ont été enregistrés.');

            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        $event = trim((string) $request->query->get('event', '')) ?: null;
        $status = trim((string) $request->query->get('status', '')) ?: null;

        return $this->render('admin/mail_settings.html.twig', [
            'settingsForm' => $form,
            'transportForm' => $transportForm,
            'smtpHosts' => $transport->allowedHosts(),
            'effective' => $configuration->effectiveConfiguration($settings),
            'notifications' => $notificationRepository->search($event, $status),
            'eventFilter' => $event,
            'statusFilter' => $status,
            'statusChoices' => [
                MailNotification::STATUS_PENDING,
                MailNotification::STATUS_PROCESSING,
                MailNotification::STATUS_ACCEPTED,
                MailNotification::STATUS_FAILED,
                MailNotification::STATUS_UNCERTAIN,
            ],
            'statusLabels' => [
                MailNotification::STATUS_PENDING => 'En attente',
                MailNotification::STATUS_PROCESSING => 'En cours',
                MailNotification::STATUS_ACCEPTED => 'Accepté par le transport',
                MailNotification::STATUS_FAILED => 'Échec',
                MailNotification::STATUS_UNCERTAIN => 'Incertain',
            ],
        ]);
    }

    #[Route('/admin/parametres/messagerie/test-connexion', name: 'admin_mail_test_connection', methods: ['POST'])]
    public function testConnection(
        Request $request,
        MailConfigurationService $configuration,
        SmtpDiagnosticService $diagnostic,
        EntityManagerInterface $entityManager,
        AdminUrlGenerator $adminUrlGenerator,
        AuditLogger $auditLogger,
    ): Response {
        if (!$this->isCsrfTokenValid('mail_test_connection', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $settings = $configuration->settings();
        if ($this->tooSoon($settings->getLastConnectionTestAt())) {
            $this->addFlash('warning', 'Patientez 30 secondes avant un nouveau test de connexion.');
            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        $result = $diagnostic->testConnection($settings);
        $settings->recordConnectionTest($result['success'], $result['success'] ? null : $result['message']);
        if ($settings->getId() === null) {
            $entityManager->persist($settings);
        }
        $auditLogger->log(
            action: 'mail.connection_tested',
            resourceType: 'mail_settings',
            resourceIdentifier: (string) $settings->getUuid(),
            actor: $this->getUser() instanceof User ? $this->getUser() : null,
            context: ['success' => $result['success']],
        );
        $entityManager->flush();
        $this->addFlash($result['success'] ? 'success' : 'danger', $result['message']);

        return $this->redirect($this->settingsUrl($adminUrlGenerator));
    }

    #[Route('/admin/parametres/messagerie/test-email', name: 'admin_mail_test_email', methods: ['POST'])]
    public function testEmail(
        Request $request,
        MailConfigurationService $configuration,
        MailNotificationService $notificationService,
        EntityManagerInterface $entityManager,
        AdminUrlGenerator $adminUrlGenerator,
        AuditLogger $auditLogger,
    ): Response {
        if (!$this->isCsrfTokenValid('mail_test_email', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $settings = $configuration->settings();
        if ($this->tooSoon($settings->getLastEmailTestAt())) {
            $this->addFlash('warning', 'Patientez 30 secondes avant un nouvel email de test.');
            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }
        try {
            $recipient = (new Address(trim((string) $request->request->get('recipient'))))->getAddress();
        } catch (\Throwable) {
            $this->addFlash('danger', 'Adresse de test invalide.');
            return $this->redirect($this->settingsUrl($adminUrlGenerator));
        }

        if ($settings->getId() === null) {
            $entityManager->persist($settings);
        }
        $notification = $notificationService->queueTest($recipient);
        $entityManager->flush();
        $notificationService->dispatch([$notification]);
        $settings->recordEmailTest($notification->getStatus());
        $auditLogger->log(
            action: 'mail.test_sent',
            resourceType: 'mail_notification',
            resourceIdentifier: (string) $notification->getUuid(),
            actor: $this->getUser() instanceof User ? $this->getUser() : null,
            context: ['status' => $notification->getStatus()],
        );
        $entityManager->flush();
        $this->addFlash(
            $notification->getStatus() === MailNotification::STATUS_ACCEPTED ? 'success' : 'danger',
            $notification->getStatus() === MailNotification::STATUS_ACCEPTED
                ? 'Email accepté par le transport. Cela ne garantit pas sa livraison finale.'
                : 'Le transport n’a pas accepté l’email de test. Consultez l’historique.'
        );

        return $this->redirect($this->settingsUrl($adminUrlGenerator));
    }

    #[Route('/admin/parametres/messagerie/notification/{id}/relancer', name: 'admin_mail_notification_retry', methods: ['POST'])]
    public function retry(
        Request $request,
        MailNotification $notification,
        MailOutboxProcessor $processor,
        AdminUrlGenerator $adminUrlGenerator,
        AuditLogger $auditLogger,
    ): Response {
        if (!$this->isCsrfTokenValid('mail_notification_retry_'.$notification->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        try {
            $status = $processor->retry($notification);
            $auditLogger->log(
                action: 'mail.notification_retried',
                resourceType: 'mail_notification',
                resourceIdentifier: (string) $notification->getUuid(),
                actor: $this->getUser() instanceof User ? $this->getUser() : null,
                context: ['status' => $status, 'attempts' => $notification->getAttempts()],
                flush: true,
            );
            $this->addFlash($status === MailNotification::STATUS_ACCEPTED ? 'success' : 'danger', 'Relance exécutée ; consultez son nouveau statut.');
        } catch (\LogicException $exception) {
            $this->addFlash('warning', $exception->getMessage());
        }

        return $this->redirect($this->settingsUrl($adminUrlGenerator));
    }

    private function settingsUrl(AdminUrlGenerator $adminUrlGenerator): string
    {
        return $adminUrlGenerator->unsetAll()->setRoute('admin_mail_settings')->generateUrl();
    }

    private function tooSoon(?\DateTimeImmutable $lastTestAt): bool
    {
        return $lastTestAt !== null && $lastTestAt > new \DateTimeImmutable('-30 seconds');
    }
}
