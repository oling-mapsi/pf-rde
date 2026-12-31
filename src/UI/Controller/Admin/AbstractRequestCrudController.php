<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Notification\MailNotificationService;
use App\Application\Request\Service\RequestStatisticsService;
use App\Application\Request\Service\RequestWorkflowService;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Infrastructure\Repository\UserRepository;
use App\UI\Form\RequestResponseUploadsType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use Symfony\Component\HttpFoundation\Request;

abstract class AbstractRequestCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly MailNotificationService $notifications,
        private readonly RequestWorkflowService $workflow,
        private readonly RequestStatisticsService $statistics,
    ) {
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->overrideTemplate('crud/index', 'admin/request_index.html.twig')
            ->addFormTheme('admin/request_form_theme.html.twig')
            ->setDefaultSort(['submittedAt' => 'ASC', 'id' => 'ASC'])
            ->setDefaultRowAction(Action::DETAIL)
            ->setPaginatorPageSize(25);
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addCssFile(Asset::new('/admin-assets/requests.css?v=1'))
            ->addJsFile(Asset::new('/admin-assets/request-uploads.js?v=1')->onlyOnForms());
    }

    public function configureActions(Actions $actions): Actions
    {
        $takeCharge = static fn (Action $action): Action => $action
            ->setLabel('Prendre en charge')
            ->setIcon('fa fa-shield-halved');

        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_EDIT, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::EDIT, $takeCharge)
            ->update(Crud::PAGE_DETAIL, Action::EDIT, $takeCharge);
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        if ($this->getContext()?->getCrud()?->getCurrentAction() !== Action::INDEX) {
            return $query;
        }

        $request = $searchDto->getRequest();
        $view = $this->view($request);
        $actor = $this->getUser();
        $alias = $query->getRootAliases()[0];
        if ($view !== 'all') {
            $operator = $view === 'completed' ? 'IN' : 'NOT IN';
            $query->andWhere("$alias.status $operator (:queueCompleted)")
                ->setParameter('queueCompleted', RequestStatisticsService::COMPLETED);
        }
        if ($view === 'overdue') {
            $query->andWhere("$alias.submittedAt <= :queueCutoff")
                ->setParameter('queueCutoff', $this->statistics->overdueCutoff($this->statistics->responseDelayHours()), Types::DATETIME_IMMUTABLE);
        } elseif ($view === 'unassigned') {
            $query->andWhere("$alias.assignedTo IS NULL");
        } elseif ($view === 'mine' && $actor instanceof User) {
            $query->andWhere("$alias.assignedTo = :queueOwner")->setParameter('queueOwner', $actor->getId());
        }

        $status = $request->query->getString('queueStatus');
        if (isset(static::getEntityFqcn()::STATUS_LABELS[$status])) {
            $query->andWhere("$alias.status = :queueStatus")->setParameter('queueStatus', $status);
        }
        $profile = $request->query->getString('queueProfile');
        if (isset($this->statistics->profiles($this->isInternal())[$profile])) {
            if ($this->isInternal()) {
                $query->innerJoin("$alias.requester", 'queueRequester')
                    ->andWhere('queueRequester.userType = :queueProfile');
            } else {
                $query->andWhere("$alias.requesterType = :queueProfile");
            }
            $query->setParameter('queueProfile', $profile);
        }

        if (!$request->query->has('sort') && in_array($view, ['all', 'completed'], true)) {
            $query->orderBy("$alias.submittedAt", 'DESC')->addOrderBy("$alias.id", 'DESC');
        }

        return $query;
    }

    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        if ($responseParameters->get('pageName') !== Crud::PAGE_INDEX) {
            return $responseParameters;
        }

        $request = $this->getContext()->getRequest();
        $actor = $this->getUser();
        $report = $this->statistics->report($actor instanceof User ? $actor->getId() : null);
        $entityClass = static::getEntityFqcn();
        $statusChoices = [];
        foreach (array_keys($entityClass::STATUS_LABELS) as $status) {
            $statusChoices[$status] = $this->workflow->quickStatusChoices($entityClass, $status);
        }
        $responseParameters->set('queue', [
            'name' => $this->isInternal() ? 'agent-request' : 'external-resource-request',
            'activeView' => $this->view($request),
            'views' => RequestStatisticsService::VIEWS,
            'counts' => $report['queues'][$this->isInternal() ? 'internal' : 'external']['counts'],
            'delayHours' => $report['delayHours'],
            'statuses' => $entityClass::STATUS_LABELS,
            'profiles' => $this->statistics->profiles($this->isInternal()),
            'quickStatuses' => $statusChoices,
            'completedStatuses' => RequestStatisticsService::COMPLETED,
        ]);

        return $responseParameters;
    }

    protected function queueFields(string $subject, string $requester): iterable
    {
        yield TextField::new('requestNumber', 'Référence');
        yield TextField::new($subject, 'Objet')->setTemplatePath('admin/field/request_subject.html.twig');
        yield Field::new($requester, 'Demandeur')
            ->setTemplatePath('admin/field/request_profile.html.twig')
            ->setCustomOption('profiles', $this->statistics->profiles($this->isInternal()));
        yield ChoiceField::new('status', 'Statut')->setChoices(array_flip(static::getEntityFqcn()::STATUS_LABELS))
            ->renderAsBadges(static::STATUS_BADGES);
        yield AssociationField::new('assignedTo', 'Assignée à')->setTemplatePath('admin/field/request_assignee.html.twig');
        yield DateTimeField::new('submittedAt', 'Échéance')
            ->setTemplatePath('admin/field/request_deadline.html.twig')
            ->setCustomOption('delayHours', $this->statistics->responseDelayHours())
            ->setCustomOption('completedStatuses', RequestStatisticsService::COMPLETED);
    }

    protected function treatmentFields(): iterable
    {
        $currentAssignee = $this->getContext()?->getEntity()->getInstance()?->getAssignedTo();
        yield FormField::addTab('Traitement');
        yield TextField::new('requestNumber', 'Référence')->setFormTypeOption('disabled', true)->setColumns(4);
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(fn ($request): array => $this->workflow->statusChoices(static::getEntityFqcn(), $request->getStatus()))
            ->renderAsNativeWidget()
            ->setRequired(true)
            ->setFormTypeOption('placeholder', false)
            ->setColumns(4);
        yield AssociationField::new('assignedTo', 'Assignée à')
            ->renderAsNativeWidget()
            ->setRequired(false)
            ->setFormTypeOptions([
                'placeholder' => 'Non assignée',
                'query_builder' => static fn (UserRepository $users) => $users->createRequestAssigneeQueryBuilder($currentAssignee),
            ])
            ->setColumns(4);
    }

    protected function deliveryFields(): iterable
    {
        yield FormField::addTab('Réponse et livraison');
        yield TextareaField::new('responseMessage', 'Message au demandeur')->setColumns(12);
        yield Field::new('responseUploads', 'Fichiers de restitution')->setFormType(RequestResponseUploadsType::class)->setColumns(12);
        yield FormField::addFieldset('Liens et compléments')->collapsible()->renderCollapsed();
        yield UrlField::new('responseMapUrl', 'Lien vers une carte')->setColumns(6);
        yield UrlField::new('responseDataUrl', 'Lien vers un jeu de données')->setColumns(6);
        yield TextareaField::new('responseAdditionalInformation', 'Informations complémentaires')->setColumns(12);
    }

    protected function noteFields(): iterable
    {
        yield FormField::addTab('Notes internes');
        yield TextareaField::new('internalComment', 'Notes réservées aux gestionnaires')->setColumns(12);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $original = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);
        $actor = $this->getUser();

        $this->notifications->dispatch($this->workflow->update(
            $entityInstance,
            (string) $original['status'],
            $original['assignedTo'] ?? null,
            $actor instanceof User ? $actor : null,
        ));
    }

    private function isInternal(): bool
    {
        return static::getEntityFqcn() === AgentRequest::class;
    }

    private function view(Request $request): string
    {
        $default = $request->query->getString('query') !== '' ? 'all' : 'active';
        $view = $request->query->getString('queueView', $default);

        return isset(RequestStatisticsService::VIEWS[$view]) ? $view : $default;
    }
}
