<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Access\Service\GodModeService;
use App\Application\Common\Service\FormSubmissionGuardService;
use App\Application\Common\Service\SubmissionConfirmationStore;
use App\Application\Request\Service\AgentRequestSubmissionService;
use App\Domain\Access\Entity\User;
use App\UI\Form\AgentRequestRichSubmissionType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/agents', name: 'agent_')]
#[IsGranted('ROLE_AGENT')]
final class AgentController extends AbstractController
{
    public function __construct(private readonly GodModeService $godModeService)
    {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(): RedirectResponse
    {
        $this->guardEffectiveAgentAccess();

        return $this->redirectToRoute('extranet_dashboard');
    }

    #[Route('/demandes/nouvelle', name: 'request_new', methods: ['GET', 'POST'])]
    public function newRequest(
        Request $request,
        AgentRequestSubmissionService $submissionService,
        FormSubmissionGuardService $submissionGuard,
        SubmissionConfirmationStore $confirmationStore,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $this->guardEffectiveAgentAccess($user);
        $scope = 'agent_request';

        $data = $submissionService->createPrefilledData($user);
        $form = $this->createForm(AgentRequestRichSubmissionType::class, $data, [
            'action' => $this->generateUrl('agent_request_new'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $token = $submissionGuard->token($form);
            $claim = $submissionGuard->claim($scope, $token);
            if (!$claim->acquired && !$claim->completed) {
                $this->addFlash('info', 'Votre demande est déjà en cours d’enregistrement.');

                return $this->redirectToRoute('agent_request_new');
            }

            $reference = $claim->resultReference;
            if ($claim->acquired) {
                try {
                    /** @var UploadedFile|null $file */
                    $file = $form->get('attachment')->getData();
                    $reference = $submissionService->submit($data, $file, $user, $request)->getRequestNumber();
                    $confirmation = $this->requestConfirmation($reference, 'agent_request_new', 'extranet_dashboard');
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
                    $this->requestConfirmation($reference, 'agent_request_new', 'extranet_dashboard')
                );
            }

            return $this->redirectToRoute('agent_request_new');
        }

        return $this->render('agent/request_new.html.twig', [
            'form' => $form,
            'requester' => $user,
            'requestMode' => 'agent',
            'confirmation' => $confirmationStore->get($request, $scope),
        ]);
    }

    /** @return array<string, string|null> */
    private function requestConfirmation(?string $reference, string $newRoute, string $returnRoute): array
    {
        return [
            'title' => 'Votre demande a bien été enregistrée',
            'message' => 'Le service SIG peut désormais instruire votre demande.',
            'reference' => $reference,
            'nextStep' => 'Vous pouvez suivre son traitement depuis votre espace.',
            'followUrl' => $this->generateUrl($returnRoute, ['_fragment' => $reference ? 'demande-'.$reference : 'demandes-internes']),
            'returnUrl' => $this->generateUrl($returnRoute),
            'returnLabel' => 'Retour à mon espace',
            'newUrl' => $this->generateUrl($newRoute, ['new' => 1]),
            'newLabel' => 'Déposer une autre demande',
        ];
    }

    private function guardEffectiveAgentAccess(?User $user = null): void
    {
        $actor = $user ?? ($this->getUser() instanceof User ? $this->getUser() : null);
        if (!$this->godModeService->hasEffectiveRole($actor, 'ROLE_AGENT')) {
            throw $this->createAccessDeniedException('Accès agent indisponible pour le profil simulé courant.');
        }
    }
}
