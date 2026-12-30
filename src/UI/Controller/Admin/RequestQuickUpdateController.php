<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Notification\MailNotificationService;
use App\Application\Request\Service\RequestStatisticsService;
use App\Application\Request\Service\RequestWorkflowService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_MANAGER')]
final class RequestQuickUpdateController extends AbstractController
{
    #[Route('/admin/{queue}/{id}/tri', name: 'admin_request_quick_update', requirements: ['queue' => 'agent-request|external-resource-request', 'id' => '\d+'], methods: ['POST'])]
    public function __invoke(
        string $queue,
        int $id,
        Request $httpRequest,
        EntityManagerInterface $entityManager,
        RequestWorkflowService $workflow,
        MailNotificationService $mail,
    ): RedirectResponse {
        $actor = $this->getUser();
        if (!$actor instanceof User || !$actor->isActive() || !$this->isCsrfTokenValid("request_quick_{$queue}_{$id}", $httpRequest->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Action non autorisée.');
        }

        $internal = $queue === 'agent-request';
        $entityClass = $internal ? AgentRequest::class : ExternalResourceRequest::class;
        $index = $internal ? 'admin_dashboard_agent_request_index' : 'admin_dashboard_external_resource_request_index';
        $filters = array_intersect_key($httpRequest->query->all(), array_flip(['queueView', 'queueStatus', 'queueProfile', 'query', 'sort', 'filters']));
        $operation = $httpRequest->request->getString('operation');
        $target = $httpRequest->request->getString('status');
        $expectedStatus = $httpRequest->request->getString('previousStatus');

        try {
            $notifications = $entityManager->getConnection()->transactional(function () use (
                $entityManager, $workflow, $entityClass, $id, $actor, $operation, $target, $expectedStatus,
            ): array {
                $request = $entityManager->find($entityClass, $id, LockMode::PESSIMISTIC_WRITE);
                if ($request === null) {
                    throw $this->createNotFoundException();
                }
                $previousStatus = $request->getStatus();
                $previousAssignee = $request->getAssignedTo();
                if ($operation === 'status' && $previousStatus === $expectedStatus
                    && in_array($target, $workflow->quickStatusChoices($entityClass, $previousStatus), true)
                ) {
                    $request->setStatus($target);
                } elseif ($operation === 'claim' && $previousAssignee === null
                    && !in_array($previousStatus, RequestStatisticsService::COMPLETED, true)
                ) {
                    $request->setAssignedTo($actor);
                } else {
                    throw new \DomainException('La demande a changé ou cette action n’est plus disponible.');
                }

                return $workflow->update($request, $previousStatus, $previousAssignee, $actor);
            });
        } catch (\DomainException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute($index, $filters, Response::HTTP_SEE_OTHER);
        }

        $mail->dispatch($notifications);
        $this->addFlash('success', $operation === 'claim' ? 'La demande vous est assignée.' : 'Statut mis à jour.');

        return $this->redirectToRoute($index, $filters, Response::HTTP_SEE_OTHER);
    }
}
