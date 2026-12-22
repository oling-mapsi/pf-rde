<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Application\Security\SecurityConfigurationService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Content\Entity\ContactMessage;
use App\Domain\Notification\Entity\MailNotification;
use App\Domain\Notification\Entity\MailSettings;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Uuid;

final class MailOutboxProcessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly MailerInterface $mailer,
        private readonly ManagedMailTransport $managedTransport,
        private readonly MailConfigurationService $configuration,
        private readonly SecurityConfigurationService $securityConfiguration,
        private readonly MailErrorSanitizer $sanitizer,
        private readonly RouterInterface $router,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function processOne(MailNotification $notification): string
    {
        if ($notification->getId() === null) {
            $this->entityManager->flush();
        }
        if (!$this->claim($notification, [MailNotification::STATUS_PENDING])) {
            $this->entityManager->refresh($notification);
            return $notification->getStatus();
        }
        $this->entityManager->refresh($notification);

        return $this->deliver($notification);
    }

    /** @param list<string> $expectedStatuses */
    private function claim(MailNotification $notification, array $expectedStatuses): bool
    {
        $parameters = [
            'processing' => MailNotification::STATUS_PROCESSING,
            'id' => $notification->getId(),
        ];
        $statusPlaceholders = [];
        foreach ($expectedStatuses as $index => $status) {
            $name = 'status_'.$index;
            $statusPlaceholders[] = ':'.$name;
            $parameters[$name] = $status;
        }

        return $this->connection->executeStatement(
            sprintf(
                'UPDATE mail_notification SET status = :processing, attempts = attempts + 1, last_attempt_at = CURRENT_TIMESTAMP, last_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status IN (%s)',
                implode(', ', $statusPlaceholders),
            ),
            $parameters,
        ) === 1;
    }

    private function deliver(MailNotification $notification): string
    {
        try {
            $settings = $this->configuration->settings();
            $enabled = $notification->getEventType() === MailNotificationService::TEST
                ? $this->configuration->isTestAllowed()
                : $this->configuration->isEnabled($settings);
            if (!$enabled) {
                throw new \RuntimeException('Messagerie désactivée par la configuration effective.');
            }
            $managed = $settings->getTransportOptions() !== null;
            if (!$managed && parse_url($this->configuration->mailerDsn(), PHP_URL_SCHEME) === 'null') {
                throw new \RuntimeException('Transport nul configuré. Aucun email n’a été envoyé.');
            }
            $email = $this->buildEmail($notification, $settings);
            $email->from(new Address($this->configuration->fromEmail($settings), $this->configuration->fromName($settings)));
            if ($this->configuration->replyToEmail($settings)) {
                $email->replyTo($this->configuration->replyToEmail($settings));
            }
            if ($managed) {
                $this->managedTransport->send($settings, $email);
            } else {
                $this->mailer->send($email);
            }
            $notification->markAccepted();
        } catch (\Throwable $exception) {
            $notification->markFailed($this->sanitizer->sanitize($exception));
            $this->logger->error('Mail notification transport failed', [
                'notification' => (string) $notification->getUuid(),
                'event' => $notification->getEventType(),
                'status' => MailNotification::STATUS_FAILED,
            ]);
        }
        $this->entityManager->flush();

        return $notification->getStatus();
    }

    public function processPending(int $limit = 50): int
    {
        $this->markStaleProcessingUncertain();
        $notifications = $this->entityManager->getRepository(MailNotification::class)->findBy(
            ['status' => MailNotification::STATUS_PENDING],
            ['createdAt' => 'ASC'],
            max(1, min(200, $limit)),
        );
        foreach ($notifications as $notification) {
            $this->processOne($notification);
        }

        return count($notifications);
    }

    public function retry(MailNotification $notification): string
    {
        if (!$this->claim($notification, [MailNotification::STATUS_FAILED, MailNotification::STATUS_UNCERTAIN])) {
            $this->entityManager->refresh($notification);
            throw new \LogicException('Seuls les envois échoués ou incertains peuvent être relancés.');
        }
        $this->entityManager->refresh($notification);

        return $this->deliver($notification);
    }

    private function markStaleProcessingUncertain(): void
    {
        $this->connection->executeStatement(
            "UPDATE mail_notification SET status = :uncertain, last_error = :error, updated_at = CURRENT_TIMESTAMP WHERE status = :processing AND last_attempt_at < CURRENT_TIMESTAMP - INTERVAL '10 minutes'",
            [
                'uncertain' => MailNotification::STATUS_UNCERTAIN,
                'processing' => MailNotification::STATUS_PROCESSING,
                'error' => 'Interruption possible après remise au transport ; relance manuelle requise.',
            ],
        );
    }

    private function buildEmail(MailNotification $notification, MailSettings $settings): TemplatedEmail
    {
        $context = [
            'portalUrl' => $this->router->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'privateUrl' => $this->router->generate('app_private_home', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'contactEmail' => $this->configuration->contactAddress(),
            'adminUrl' => $this->router->generate('admin_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'responseDelayHours' => $settings->isRequestResponseDelayVisible() ? $settings->getRequestResponseDelayHours() : null,
        ];
        [$htmlTemplate, $textTemplate] = match ($notification->getEventType()) {
            MailNotificationService::CONTACT_ACK => $this->contactTemplates($notification, $context, false),
            MailNotificationService::CONTACT_SERVICE => $this->contactTemplates($notification, $context, true),
            MailNotificationService::EXTERNAL_ACK => $this->externalRequestTemplates($notification, $context, false),
            MailNotificationService::EXTERNAL_SERVICE => $this->externalRequestTemplates($notification, $context, true),
            MailNotificationService::AGENT_ACK => $this->agentRequestTemplates($notification, $context, false),
            MailNotificationService::AGENT_SERVICE => $this->agentRequestTemplates($notification, $context, true),
            MailNotificationService::EXTERNAL_STATUS => $this->externalStatusTemplates($notification, $context),
            MailNotificationService::AGENT_STATUS => $this->agentStatusTemplates($notification, $context),
            MailNotificationService::AGENT_ASSIGNMENT => $this->agentAssignmentTemplates($notification, $context),
            MailNotificationService::REGISTRATION_ACTIVATION => $this->registrationTemplates($notification, $context, false),
            MailNotificationService::REGISTRATION_ADMIN => $this->registrationTemplates($notification, $context, true),
            MailNotificationService::PASSWORD_RESET => $this->passwordResetTemplates($notification, $context),
            MailNotificationService::TEST => ['emails/test_email.html.twig', 'emails/test_email.txt.twig'],
            default => throw new \RuntimeException('Type de notification non pris en charge.'),
        };

        return (new TemplatedEmail())
            ->to(new Address($notification->getRecipientEmail(), $notification->getRecipientName() ?? ''))
            ->subject($notification->getSubject())
            ->htmlTemplate($htmlTemplate)
            ->textTemplate($textTemplate)
            ->context($context);
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function contactTemplates(MailNotification $notification, array &$context, bool $service): array
    {
        $context['message'] = $this->find(ContactMessage::class, $notification);
        return $service
            ? ['emails/contact_service_notification.html.twig', 'emails/contact_service_notification.txt.twig']
            : ['emails/contact_acknowledgement.html.twig', 'emails/contact_acknowledgement.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function externalRequestTemplates(MailNotification $notification, array &$context, bool $service): array
    {
        $context['request'] = $this->find(ExternalResourceRequest::class, $notification);
        return $service
            ? ['emails/external_request_service_notification.html.twig', 'emails/external_request_service_notification.txt.twig']
            : ['emails/request_acknowledgement.html.twig', 'emails/request_acknowledgement.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function agentRequestTemplates(MailNotification $notification, array &$context, bool $service): array
    {
        $context['request'] = $this->find(AgentRequest::class, $notification);
        return $service
            ? ['emails/agent_request_service_notification.html.twig', 'emails/agent_request_service_notification.txt.twig']
            : ['emails/request_acknowledgement.html.twig', 'emails/request_acknowledgement.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function externalStatusTemplates(MailNotification $notification, array &$context): array
    {
        /** @var ExternalResourceRequest $request */
        $request = $this->find(ExternalResourceRequest::class, $notification);
        $context['request'] = $request;
        if (
            $request->getRequester() === null
            && $request->getDeliveryRevokedAt() === null
            && $request->hasResponseContent()
            && \in_array($request->getStatus(), [ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED], true)
        ) {
            $token = bin2hex(random_bytes(32));
            $ttlHours = $this->securityConfiguration->publicDeliveryTtlHours();
            $request
                ->setDeliveryTokenHash(hash('sha256', $token))
                ->setDeliveryTokenExpiresAt(new \DateTimeImmutable(sprintf('+%d hours', $ttlHours)));
            $this->entityManager->flush();
            $context['publicDeliveryUrl'] = $this->router->generate('public_request_delivery_show', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
            $context['publicDeliveryTtlHours'] = $ttlHours;
        }
        return ['emails/external_request_status_updated.html.twig', 'emails/external_request_status_updated.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function agentStatusTemplates(MailNotification $notification, array &$context): array
    {
        $context['request'] = $this->find(AgentRequest::class, $notification);
        return ['emails/agent_request_status_updated.html.twig', 'emails/agent_request_status_updated.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function agentAssignmentTemplates(MailNotification $notification, array &$context): array
    {
        $context['request'] = $this->find(AgentRequest::class, $notification);
        return ['emails/agent_request_assignment.html.twig', 'emails/agent_request_assignment.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function registrationTemplates(MailNotification $notification, array &$context, bool $admin): array
    {
        /** @var User $user */
        $user = $this->find(User::class, $notification);
        $context['user'] = $user;
        if ($admin) {
            return ['emails/registration_admin_notification.html.twig', 'emails/registration_admin_notification.txt.twig'];
        }
        $token = bin2hex(random_bytes(32));
        $ttlHours = $this->securityConfiguration->activationTtlHours();
        $user
            ->setEmailVerificationTokenHash(hash('sha256', $token))
            ->setEmailVerificationTokenExpiresAt(new \DateTimeImmutable(sprintf('+%d hours', $ttlHours)));
        $this->entityManager->flush();
        $context['confirmationUrl'] = $this->router->generate('app_register_external_confirm', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
        $context['activationTtlHours'] = $ttlHours;
        return ['emails/external_registration_confirmation.html.twig', 'emails/external_registration_confirmation.txt.twig'];
    }

    /** @param array<string, mixed> $context @return array{string, string} */
    private function passwordResetTemplates(MailNotification $notification, array &$context): array
    {
        /** @var User $user */
        $user = $this->find(User::class, $notification);
        $token = bin2hex(random_bytes(32));
        $ttlMinutes = $this->securityConfiguration->passwordResetTtlMinutes();
        $user
            ->setPasswordResetTokenHash(hash('sha256', $token))
            ->setPasswordResetTokenExpiresAt(new \DateTimeImmutable(sprintf('+%d minutes', $ttlMinutes)));
        $this->entityManager->flush();
        $context['user'] = $user;
        $context['resetUrl'] = $this->router->generate('app_password_reset', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
        $context['passwordResetTtlMinutes'] = $ttlMinutes;

        return ['emails/password_reset.html.twig', 'emails/password_reset.txt.twig'];
    }

    private function find(string $className, MailNotification $notification): object
    {
        $resourceId = $notification->getResourceId();
        $entity = $resourceId ? $this->entityManager->getRepository($className)->findOneBy(['uuid' => Uuid::fromString($resourceId)]) : null;
        if (!is_object($entity)) {
            throw new \RuntimeException('La ressource métier liée à la notification est introuvable.');
        }
        return $entity;
    }
}
