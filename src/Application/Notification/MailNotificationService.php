<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Content\Entity\ContactMessage;
use App\Domain\Notification\Entity\MailNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final class MailNotificationService
{
    public const CONTACT_ACK = 'contact_acknowledgement';
    public const CONTACT_SERVICE = 'contact_service_notification';
    public const EXTERNAL_ACK = 'external_request_acknowledgement';
    public const EXTERNAL_SERVICE = 'external_request_service_notification';
    public const AGENT_ACK = 'agent_request_acknowledgement';
    public const AGENT_SERVICE = 'agent_request_service_notification';
    public const EXTERNAL_STATUS = 'external_request_status_updated';
    public const AGENT_STATUS = 'agent_request_status_updated';
    public const AGENT_ASSIGNMENT = 'agent_request_assignment';
    public const REGISTRATION_ACTIVATION = 'registration_activation';
    public const REGISTRATION_ADMIN = 'registration_admin_notification';
    public const PASSWORD_RESET = 'password_reset';
    public const TEST = 'test_email';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailConfigurationService $configuration,
        private readonly MailOutboxProcessor $processor,
    ) {
    }

    /** @return list<MailNotification> */
    public function queueContact(ContactMessage $message): array
    {
        $settings = $this->configuration->settings();
        $notifications = [];
        if ($settings->isContactAcknowledgementEnabled() && $message->getEmail() !== '') {
            $notifications[] = $this->queue(
                self::CONTACT_ACK,
                'contact_message',
                (string) $message->getUuid(),
                (string) $message->getUuid(),
                $message->getEmail(),
                $message->getFullName(),
                'Votre message a été reçu par le portail SIG',
            );
        }
        if ($settings->isServiceNotificationsEnabled()) {
            foreach ($this->configuration->recipients('contact', $settings) as $recipient) {
                $notifications[] = $this->queue(
                    self::CONTACT_SERVICE,
                    'contact_message',
                    (string) $message->getUuid(),
                    (string) $message->getUuid(),
                    $recipient,
                    'Service SIG',
                    sprintf('Nouveau message de contact : %s', $message->getSubject()),
                );
            }
        }

        return $notifications;
    }

    /** @return list<MailNotification> */
    public function queueExternalRequestSubmitted(ExternalResourceRequest $request, string $channel): array
    {
        $settings = $this->configuration->settings();
        $notifications = [];
        if ($settings->isRequestAcknowledgementsEnabled() && $request->getEmail()) {
            $notifications[] = $this->queue(
                self::EXTERNAL_ACK,
                'external_resource_request',
                (string) $request->getUuid(),
                $request->getRequestNumber(),
                $request->getEmail(),
                $request->getRequesterDisplayName(),
                sprintf('Confirmation de votre demande %s', $request->getRequestNumber()),
            );
        }
        if ($settings->isServiceNotificationsEnabled()) {
            $recipientChannel = $channel === 'partner' ? 'partner_request' : 'public_request';
            foreach ($this->configuration->recipients($recipientChannel, $settings) as $recipient) {
                $notifications[] = $this->queue(
                    self::EXTERNAL_SERVICE,
                    'external_resource_request',
                    (string) $request->getUuid(),
                    $request->getRequestNumber(),
                    $recipient,
                    'Service SIG',
                    sprintf('Nouvelle demande %s', $request->getRequestNumber()),
                    $channel,
                );
            }
        }

        return $notifications;
    }

    /** @return list<MailNotification> */
    public function queueAgentRequestSubmitted(AgentRequest $request): array
    {
        $settings = $this->configuration->settings();
        $notifications = [];
        $requester = $request->getRequester();
        if ($settings->isRequestAcknowledgementsEnabled() && $requester instanceof User) {
            $notifications[] = $this->queue(
                self::AGENT_ACK,
                'agent_request',
                (string) $request->getUuid(),
                $request->getRequestNumber(),
                $requester->getEmail(),
                $requester->getDisplayName(),
                sprintf('Confirmation de votre demande interne %s', $request->getRequestNumber()),
            );
        }
        if ($settings->isServiceNotificationsEnabled()) {
            foreach ($this->configuration->recipients('agent_request', $settings) as $recipient) {
                $notifications[] = $this->queue(
                    self::AGENT_SERVICE,
                    'agent_request',
                    (string) $request->getUuid(),
                    $request->getRequestNumber(),
                    $recipient,
                    'Service SIG',
                    sprintf('Nouvelle demande interne %s', $request->getRequestNumber()),
                );
            }
        }

        return $notifications;
    }

    /** @return list<MailNotification> */
    public function queueRegistration(User $user): array
    {
        $settings = $this->configuration->settings();
        $notifications = [$this->queueActivation($user, 'initial')];
        if ($settings->isRegistrationAdminNotificationEnabled()) {
            foreach ($this->configuration->recipients('admin', $settings) as $recipient) {
                $notifications[] = $this->queue(
                    self::REGISTRATION_ADMIN,
                    'user',
                    (string) $user->getUuid(),
                    (string) $user->getUuid(),
                    $recipient,
                    'Administration',
                    'Nouvelle inscription sur le portail SIG',
                );
            }
        }

        return $notifications;
    }

    public function queueActivation(User $user, string $variant): MailNotification
    {
        return $this->queue(
            self::REGISTRATION_ACTIVATION,
            'user',
            (string) $user->getUuid(),
            (string) $user->getUuid(),
            $user->getEmail(),
            $user->getDisplayName(),
            'Activez votre compte externe',
            $variant,
        );
    }

    public function queuePasswordReset(User $user, string $variant): MailNotification
    {
        return $this->queue(
            self::PASSWORD_RESET,
            'user',
            (string) $user->getUuid(),
            (string) $user->getUuid(),
            $user->getEmail(),
            $user->getDisplayName(),
            'Réinitialisez votre mot de passe',
            $variant,
        );
    }

    /** @return list<MailNotification> */
    public function queueExternalRequestStatusUpdated(ExternalResourceRequest $request): array
    {
        $settings = $this->configuration->settings();
        if (!$settings->isStatusNotificationsEnabled() || !$request->getEmail()) {
            return [];
        }

        return [$this->queue(
            self::EXTERNAL_STATUS,
            'external_resource_request',
            (string) $request->getUuid(),
            $request->getRequestNumber(),
            $request->getEmail(),
            $request->getRequesterDisplayName(),
            sprintf('Mise à jour de votre demande %s', $request->getRequestNumber()),
            $request->getStatus(),
        )];
    }

    /** @return list<MailNotification> */
    public function queueAgentRequestStatusUpdated(AgentRequest $request): array
    {
        $settings = $this->configuration->settings();
        $requester = $request->getRequester();
        if (!$settings->isStatusNotificationsEnabled() || !$requester instanceof User) {
            return [];
        }

        return [$this->queue(
            self::AGENT_STATUS,
            'agent_request',
            (string) $request->getUuid(),
            $request->getRequestNumber(),
            $requester->getEmail(),
            $requester->getDisplayName(),
            sprintf('Suivi de votre demande interne %s', $request->getRequestNumber()),
            $request->getStatus(),
        )];
    }

    /** @return list<MailNotification> */
    public function queueAgentAssignment(AgentRequest $request): array
    {
        $settings = $this->configuration->settings();
        $assignee = $request->getAssignedTo();
        if (!$settings->isStatusNotificationsEnabled() || !$assignee instanceof User) {
            return [];
        }

        return [$this->queue(
            self::AGENT_ASSIGNMENT,
            'agent_request',
            (string) $request->getUuid(),
            $request->getRequestNumber(),
            $assignee->getEmail(),
            $assignee->getDisplayName(),
            sprintf('Demande %s affectée', $request->getRequestNumber()),
            (string) $assignee->getUuid(),
        )];
    }

    public function queueTest(string $recipient): MailNotification
    {
        return $this->queue(self::TEST, 'diagnostic', Uuid::v7()->toRfc4122(), null, $recipient, 'Destinataire du test', 'Test de la messagerie Routes de Guadeloupe');
    }

    /** @param list<MailNotification> $notifications */
    public function dispatch(array $notifications): void
    {
        foreach ($notifications as $notification) {
            $this->processor->processOne($notification);
        }
    }

    private function queue(
        string $eventType,
        string $resourceType,
        string $resourceId,
        ?string $businessReference,
        string $recipientEmail,
        ?string $recipientName,
        string $subject,
        string $variant = '',
    ): MailNotification {
        $key = hash('sha256', implode('|', [$eventType, $resourceId, strtolower($recipientEmail), $variant]));
        $existing = $this->entityManager->getRepository(MailNotification::class)->findOneBy(['idempotencyKey' => $key]);
        if ($existing instanceof MailNotification) {
            return $existing;
        }

        $notification = (new MailNotification($key, $eventType, $recipientEmail, $subject))
            ->setResourceType($resourceType)
            ->setResourceId($resourceId)
            ->setBusinessReference($businessReference)
            ->setRecipientName($recipientName);
        $this->entityManager->persist($notification);

        return $notification;
    }
}
