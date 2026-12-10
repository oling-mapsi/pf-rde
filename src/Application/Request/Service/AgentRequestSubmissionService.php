<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use App\Application\Notification\MailNotificationService;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Agent\Entity\AgentRequestAttachment;
use App\Domain\Agent\Entity\AgentRequestType;
use App\Infrastructure\Logging\AuditLogger;
use App\Infrastructure\Repository\AgentRequestTypeRepository;
use App\UI\Form\Model\AgentRequestSubmissionData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

final class AgentRequestSubmissionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AgentRequestTypeRepository $requestTypeRepository,
        private readonly AuditLogger $auditLogger,
        private readonly MailNotificationService $notificationService,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function createPrefilledData(User $user): AgentRequestSubmissionData
    {
        $data = new AgentRequestSubmissionData();
        $data->lastName = $user->getLastName() ?? '';
        $data->firstName = $user->getFirstName() ?? '';
        $data->email = $user->getEmail();
        $data->emailConfirmation = $user->getEmail();

        return $data;
    }

    public function submit(
        AgentRequestSubmissionData $data,
        ?UploadedFile $file,
        User $user,
        Request $request,
    ): AgentRequest {
        $agentRequest = (new AgentRequest())
            ->setRequester($user)
            ->setRequestNumber(sprintf('RDG-%s-%s', date('Ymd'), strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))))
            ->setRequestType($this->resolveRequestType($data->requestKinds))
            ->setTitle($data->subject)
            ->setDescription($data->description)
            ->setPayload([
                'structureType' => $data->structureType,
                'directionService' => $data->directionService,
                'center' => $data->center,
                'lastName' => $data->lastName,
                'firstName' => $data->firstName,
                'email' => $data->email,
                'phoneNumber' => $data->phoneNumber,
                'orderReference' => $data->orderReference,
                'urgencyLevel' => $data->urgencyLevel,
                'urgencyJustification' => $data->urgencyJustification,
                'requestKinds' => $data->requestKinds,
                'networkTypes' => $data->networkTypes,
                'routeDetails' => $data->routeDetails,
                'geographicArea' => $data->geographicArea,
                'additionalInformation' => $data->additionalInformation,
                'hasProvidedData' => $data->hasProvidedData,
                'deliveryDestination' => $data->deliveryDestination,
                'dataFormats' => $data->dataFormats,
                'projectionSystem' => $data->projectionSystem,
                'mapFormats' => $data->mapFormats,
                'mapScale' => $data->mapScale,
                'attachmentDescription' => $data->attachmentDescription,
            ]);

        if ($file instanceof UploadedFile) {
            $uploadDirectory = sprintf('%s/var/uploads/agent_requests/%s', $this->projectDir, date('Y/m'));
            (new Filesystem())->mkdir($uploadDirectory);
            $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            $originalName = preg_replace('/[\x00-\x1F\x7F]+/u', '', $originalName) ?: 'piece-jointe';
            $originalName = mb_substr($originalName, 0, 255);
            $mimeType = $file->getMimeType() ?? 'application/octet-stream';
            $sizeBytes = $file->getSize() ?? 0;
            $extension = strtolower($file->getClientOriginalExtension());
            if (!in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'csv', 'xlsx', 'geojson', 'zip'], true)) {
                throw new \RuntimeException('Extension de pièce jointe non autorisée.');
            }
            $filename = sprintf('%s.%s', Uuid::v7()->toRfc4122(), $extension);
            $file->move($uploadDirectory, $filename);

            $agentRequest->addAttachment(
                (new AgentRequestAttachment())
                    ->setOriginalName($originalName)
                    ->setStoragePath(sprintf('agent_requests/%s/%s', date('Y/m'), $filename))
                    ->setMimeType($mimeType)
                    ->setSizeBytes($sizeBytes)
            );
        }

        $this->entityManager->persist($agentRequest);
        $this->auditLogger->log(
            action: 'agent_request.created',
            resourceType: 'agent_request',
            resourceIdentifier: $agentRequest->getRequestNumber(),
            actor: $user,
            ipAddress: $request->getClientIp(),
            userAgent: $request->headers->get('User-Agent'),
            context: [
                'status' => $agentRequest->getStatus(),
                'urgency' => $data->urgencyLevel,
                'request_kinds' => $data->requestKinds,
            ]
        );
        $notifications = $this->notificationService->queueAgentRequestSubmitted($agentRequest);
        $this->entityManager->flush();
        $this->notificationService->dispatch($notifications);

        return $agentRequest;
    }

    /** @param list<string> $requestKinds */
    private function resolveRequestType(array $requestKinds): AgentRequestType
    {
        $code = match (true) {
            in_array('map', $requestKinds, true) && in_array('data', $requestKinds, true) => 'MIXED_REQUEST',
            in_array('map', $requestKinds, true) => 'MAP_REQUEST',
            default => 'DATA_REQUEST',
        };

        $requestType = $this->requestTypeRepository->findOneBy(['code' => $code, 'active' => true]);
        if ($requestType instanceof AgentRequestType) {
            return $requestType;
        }

        $fallback = $this->requestTypeRepository->findOneBy(['code' => 'MAP_REQUEST', 'active' => true])
            ?? $this->requestTypeRepository->findOneBy(['code' => 'DATA_REQUEST', 'active' => true]);
        if (!$fallback instanceof AgentRequestType) {
            throw new \RuntimeException('Aucun type de demande agent actif n’est configuré.');
        }

        return $fallback;
    }
}
