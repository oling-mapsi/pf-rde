<?php

declare(strict_types=1);

namespace App\UI\EventSubscriber;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Agent\Entity\AgentRequest;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterCrudActionEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class RequestOpenedListener
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(AfterCrudActionEvent $event): void
    {
        $context = $event->getAdminContext();
        if (!$context?->getRequest()->isMethod('GET')
            || !\in_array($event->getResponseParameters()->get('pageName'), [Crud::PAGE_DETAIL, Crud::PAGE_EDIT], true)
        ) {
            return;
        }

        $entity = $context->getEntity();
        $request = $entity->getInstance();
        if ((!$request instanceof AgentRequest && !$request instanceof ExternalResourceRequest) || $request->isOpened()) {
            return;
        }

        $this->entityManager->createQueryBuilder()
            ->update($entity->getFqcn(), 'r')
            ->set('r.opened', 'true')
            ->where('r.id = :id AND r.opened = false')
            ->setParameter('id', $request->getId())
            ->getQuery()
            ->execute();
    }
}
