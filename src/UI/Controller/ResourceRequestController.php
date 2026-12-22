<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Access\Service\GodModeService;
use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Common\Service\SubmissionConfirmationStore;
use App\Application\Notification\MailNotificationService;
use App\Application\Request\Service\AgentRequestSubmissionService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Infrastructure\Logging\AuditLogger;
use App\UI\Form\AgentRequestRichSubmissionType;
use App\UI\Form\ExternalResourceRequestSubmissionType;
use App\UI\Form\Model\ResourceRequestSubmissionData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ResourceRequestController extends AbstractController
{
    private const NOTICE_VERSION = 'requests-v1';

    public function __construct(private readonly GodModeService $godModeService)
    {
    }

    #[Route('/demande/cartes-donnees', name: 'app_resource_request_public', methods: ['GET', 'POST'])]
    public function publicRequest(
        Request $request,
        EntityManagerInterface $entityManager,
        AuditLogger $auditLogger,
        MailNotificationService $notificationService,
        AgentRequestSubmissionService $agentSubmissionService,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        /** @var User|null $user */
        $user = $this->getUser() instanceof User ? $this->getUser() : null;
        if ($user instanceof User && !$this->godModeService->isPublicSimulation($user)) {
            if ($this->godModeService->hasEffectiveRole($user, 'ROLE_AGENT')) {
                return $this->handleAgentRequest(
                    $request,
                    $user,
                    $agentSubmissionService,
                    $submissionGuard,
                    $confirmationStore,
                );
            }

            return $this->handleExternalRequest(
                request: $request,
                data: $this->createPrefilledExternalData($user),
                requester: $user,
                entityManager: $entityManager,
                auditLogger: $auditLogger,
                notificationService: $notificationService,
                submissionGuard: $submissionGuard,
                confirmationStore: $confirmationStore,
                scope: 'resource_request_professional',
                context: 'professional',
                showRequesterType: false,
                actionRoute: 'app_resource_request_public',
                template: 'public/resource_request.html.twig',
                requestMode: 'professional',
                returnRoute: 'extranet_dashboard',
            );
        }

        return $this->handleExternalRequest(
            request: $request,
            data: new ResourceRequestSubmissionData(),
            requester: null,
            entityManager: $entityManager,
            auditLogger: $auditLogger,
            notificationService: $notificationService,
            submissionGuard: $submissionGuard,
            confirmationStore: $confirmationStore,
            scope: 'resource_request_public',
            context: 'public',
            showRequesterType: true,
            actionRoute: 'app_resource_request_public',
            template: 'public/resource_request.html.twig',
            requestMode: 'public',
            returnRoute: 'app_home',
        );
    }

    #[Route('/extranet/demandes/nouvelle', name: 'extranet_request_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function professionalRequest(
        Request $request,
        EntityManagerInterface $entityManager,
        AuditLogger $auditLogger,
        MailNotificationService $notificationService,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        if ($this->godModeService->hasEffectiveRole($user, 'ROLE_AGENT')) {
            return $this->redirectToRoute('agent_request_new');
        }

        return $this->handleExternalRequest(
            request: $request,
            data: $this->createPrefilledExternalData($user),
            requester: $user,
            entityManager: $entityManager,
            auditLogger: $auditLogger,
            notificationService: $notificationService,
            submissionGuard: $submissionGuard,
            confirmationStore: $confirmationStore,
            scope: 'resource_request_professional',
            context: 'professional',
            showRequesterType: false,
            actionRoute: 'extranet_request_new',
            template: 'extranet/request_new.html.twig',
            requestMode: 'professional',
            returnRoute: 'extranet_dashboard',
        );
    }

    private function handleExternalRequest(
        Request $request,
        ResourceRequestSubmissionData $data,
        ?User $requester,
        EntityManagerInterface $entityManager,
        AuditLogger $auditLogger,
        MailNotificationService $notificationService,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
        string $scope,
        string $context,
        bool $showRequesterType,
        string $actionRoute,
        string $template,
        string $requestMode,
        string $returnRoute,
    ): Response {
        $form = $this->createForm(ExternalResourceRequestSubmissionType::class, $data, [
            'submission_context' => $context,
            'show_requester_type' => $showRequesterType,
            'requester_type' => $data->requesterType,
            'known_siret' => $requester !== null && preg_match('/^[0-9]{14}$/D', (string) $data->companySiret) === 1,
            'action' => $this->generateUrl($actionRoute),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $token = $submissionGuard->token($form);
            $claim = $submissionGuard->claim($scope, $token);
            if (!$claim->acquired && !$claim->completed) {
                $this->addFlash('info', 'Votre demande est déjà en cours d’enregistrement.');

                return $this->redirectToRoute($actionRoute);
            }

            $reference = $claim->resultReference;
            if ($claim->acquired) {
                try {
                    $resourceRequest = $this->buildResourceRequestFromData($data, $requester);
                    $entityManager->persist($resourceRequest);
                    $auditLogger->log(
                        action: $requester instanceof User
                            ? 'external_resource_request.professional_created'
                            : 'external_resource_request.public_created',
                        resourceType: 'external_resource_request',
                        resourceIdentifier: $resourceRequest->getRequestNumber(),
                        actor: $requester,
                        ipAddress: $request->getClientIp(),
                        userAgent: $request->headers->get('User-Agent'),
                        context: [
                            'requester_type' => $resourceRequest->getRequesterType(),
                            'request_kind' => $resourceRequest->getRequestKind(),
                        ]
                    );
                    $notifications = $notificationService->queueExternalRequestSubmitted(
                        $resourceRequest,
                        $requester instanceof User ? 'partner' : 'public',
                    );
                    $entityManager->flush();
                    $notificationService->dispatch($notifications);
                    $reference = $resourceRequest->getRequestNumber();
                    $confirmation = $this->requestConfirmation($reference, $actionRoute, $returnRoute);
                    $confirmationStore->put($request, $scope, $confirmation);
                    $submissionGuard->complete($scope, $token, $reference);
                } catch (\Throwable $exception) {
                    $submissionGuard->release($scope, $token);
                    throw $exception;
                }
            } else {
                $confirmationStore->put(
                    $request,
                    $scope,
                    $this->requestConfirmation($reference, $actionRoute, $returnRoute)
                );
            }

            return $this->redirectToRoute($actionRoute);
        }

        return $this->render($template, [
            'form' => $form,
            'isPublicRequest' => $requestMode === 'public',
            'requestMode' => $requestMode,
            'requester' => $requester,
            'confirmation' => $confirmationStore->get($request, $scope),
        ]);
    }

    private function handleAgentRequest(
        Request $request,
        User $user,
        AgentRequestSubmissionService $submissionService,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        $scope = 'agent_request';
        $data = $submissionService->createPrefilledData($user);
        $form = $this->createForm(AgentRequestRichSubmissionType::class, $data, [
            'action' => $this->generateUrl('app_resource_request_public'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $token = $submissionGuard->token($form);
            $claim = $submissionGuard->claim($scope, $token);
            if (!$claim->acquired && !$claim->completed) {
                $this->addFlash('info', 'Votre demande est déjà en cours d’enregistrement.');

                return $this->redirectToRoute('app_resource_request_public');
            }

            $reference = $claim->resultReference;
            if ($claim->acquired) {
                try {
                    /** @var UploadedFile|null $file */
                    $file = $form->get('attachment')->getData();
                    $reference = $submissionService->submit($data, $file, $user, $request)->getRequestNumber();
                    $confirmation = $this->requestConfirmation($reference, 'app_resource_request_public', 'extranet_dashboard', true);
                    $confirmationStore->put($request, $scope, $confirmation);
                    $submissionGuard->complete($scope, $token, $reference);
                } catch (\Throwable $exception) {
                    $submissionGuard->release($scope, $token);
                    throw $exception;
                }
            } else {
                $confirmationStore->put(
                    $request,
                    $scope,
                    $this->requestConfirmation($reference, 'app_resource_request_public', 'extranet_dashboard', true)
                );
            }

            return $this->redirectToRoute('app_resource_request_public');
        }

        return $this->render('public/resource_request.html.twig', [
            'form' => $form,
            'isPublicRequest' => false,
            'requestMode' => 'agent',
            'requester' => $user,
            'confirmation' => $confirmationStore->get($request, $scope),
        ]);
    }

    private function createPrefilledExternalData(User $user): ResourceRequestSubmissionData
    {
        $data = new ResourceRequestSubmissionData();
        $data->requesterType = $user->getUserType() === User::TYPE_EXTERNAL_USAGER
            ? ExternalResourceRequest::REQUESTER_TYPE_USAGER
            : ExternalResourceRequest::REQUESTER_TYPE_PROFESSIONAL;
        $data->lastName = $user->getLastName() ?? '';
        $data->firstName = $user->getFirstName() ?? '';
        $data->email = $user->getEmail();
        if ($data->requesterType === ExternalResourceRequest::REQUESTER_TYPE_PROFESSIONAL) {
            $data->organizationName = $user->getOrganizationName();
            $data->companySiret = $user->getCompanySiret();
        }
        // The account stores a free-text address, or just a postcode for new usagers.
        if (preg_match('/\b([0-9]{5})(?:[ \t]+([^\r\n]+))?\s*$/u', (string) $user->getPostalAddress(), $location)) {
            $data->postalCode = $location[1];
            $data->city = trim($location[2] ?? '');
        }
        $data->privacyConsent = true;

        return $data;
    }

    private function buildResourceRequestFromData(ResourceRequestSubmissionData $data, ?User $requester): ExternalResourceRequest
    {
        return (new ExternalResourceRequest())
            ->setRequester($requester)
            ->setRequesterType((string) $data->requesterType)
            ->setLastName($data->lastName)
            ->setFirstName($data->firstName)
            ->setEmail($data->email)
            ->setPhoneNumber($data->phoneNumber)
            ->setOrganizationName($data->organizationName)
            ->setCompanySiret($data->companySiret)
            ->setPostalCode($data->postalCode)
            ->setCity($data->city)
            ->setSubject($data->subject)
            ->setMessage($data->message)
            ->setAdditionalInformation($data->additionalInformation)
            ->setRequestKind($this->resolveRequestKind($data->requestKinds))
            ->setNetworkTypes($data->networkTypes)
            ->setDeliveryDestination($data->deliveryDestination)
            ->setDataFormats($data->dataFormats)
            ->setProjectionSystem($data->projectionSystem)
            ->setMapFormats($data->mapFormats)
            ->setMapScale($data->mapScale)
            ->setPrivacyConsent($data->privacyConsent)
            ->setNoticeVersion(self::NOTICE_VERSION)
            ->setStatus(ExternalResourceRequest::STATUS_SUBMITTED);
    }

    /** @param list<string> $requestKinds */
    private function resolveRequestKind(array $requestKinds): ?string
    {
        $hasMap = in_array(ExternalResourceRequest::REQUEST_KIND_MAP, $requestKinds, true);
        $hasData = in_array(ExternalResourceRequest::REQUEST_KIND_DATA, $requestKinds, true);

        return match (true) {
            $hasMap && $hasData => ExternalResourceRequest::REQUEST_KIND_MIXED,
            $hasMap => ExternalResourceRequest::REQUEST_KIND_MAP,
            $hasData => ExternalResourceRequest::REQUEST_KIND_DATA,
            default => null,
        };
    }

    /** @return array<string, string|null> */
    private function requestConfirmation(?string $reference, string $newRoute, string $returnRoute, bool $isAgent = false): array
    {
        return [
            'title' => 'Votre demande a bien été enregistrée',
            'message' => 'Le service SIG peut désormais instruire votre demande.',
            'reference' => $reference,
            'nextStep' => $returnRoute === 'extranet_dashboard'
                ? 'Vous pouvez suivre son traitement depuis votre espace.'
                : 'Conservez cette référence pour vos échanges avec le service.',
            'followUrl' => $returnRoute === 'extranet_dashboard'
                ? $this->generateUrl($returnRoute, ['_fragment' => $reference ? 'demande-'.$reference : ($isAgent ? 'demandes-internes' : 'demandes-externes')])
                : null,
            'returnUrl' => $this->generateUrl($returnRoute),
            'returnLabel' => $returnRoute === 'extranet_dashboard' ? 'Retour à mon espace' : 'Retour à l’accueil',
            'newUrl' => $this->generateUrl($newRoute, ['new' => 1]),
            'newLabel' => 'Déposer une autre demande',
        ];
    }
}
