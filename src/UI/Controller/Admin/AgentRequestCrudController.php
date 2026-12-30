<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Notification\MailNotificationService;
use App\Application\Request\Service\RequestResponseFilePolicy;
use App\Application\Request\Service\RequestWorkflowService;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Infrastructure\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Form\Extension\Core\Type\FileType;

final class AgentRequestCrudController extends AbstractCrudController
{
    private const STATUS_BADGES = [
        AgentRequest::STATUS_SUBMITTED => 'info',
        AgentRequest::STATUS_PROCESSING => 'warning',
        AgentRequest::STATUS_ON_HOLD => 'secondary',
        AgentRequest::STATUS_PROCESSED => 'success',
        AgentRequest::STATUS_REJECTED => 'danger',
        AgentRequest::STATUS_ARCHIVED => 'secondary',
    ];

    public function __construct(
        private readonly MailNotificationService $notificationService,
        private readonly RequestWorkflowService $workflow,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return AgentRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Demande interne')
            ->setEntityLabelInPlural('Demandes internes')
            ->overrideTemplate('crud/index', 'admin/request_index.html.twig')
            ->setDefaultSort(['submittedAt' => 'DESC'])
            ->setSearchFields(['requestNumber', 'title', 'description', 'requester.email', 'requester.displayName'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        $treat = static fn (Action $action): Action => $action
            ->setLabel('Traiter')
            ->setIcon('fa fa-pen-to-square');

        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::EDIT, $treat)
            ->update(Crud::PAGE_DETAIL, Action::EDIT, $treat);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(array_flip(AgentRequest::STATUS_LABELS)))
            ->add('requestType')
            ->add(EntityFilter::new('requester', 'Demandeur'))
            ->add(EntityFilter::new('assignedTo', 'Assignée à'))
            ->add(TextFilter::new('requestNumber', 'Numéro'))
            ->add(TextFilter::new('title', 'Objet'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_EDIT === $pageName) {
            yield FormField::addTab('Demande');
            yield FormField::addFieldset('Gestion et suivi');
            yield TextField::new('requestNumber', 'N°')->setFormTypeOption('disabled', true)->setColumns(4);
            yield ChoiceField::new('status', 'Statut')
                ->setChoices(fn (AgentRequest $request): array => $this->workflow->agentStatusChoices($request->getStatus()))
                ->renderAsNativeWidget()
                ->setRequired(true)
                ->setFormTypeOption('placeholder', false)
                ->setHelp('Passez par « En cours » pour publier une réponse.')
                ->setColumns(4);
            yield AssociationField::new('assignedTo', 'Assignée à')
                ->renderAsNativeWidget()
                ->setRequired(false)
                ->setFormTypeOptions([
                    'placeholder' => 'Non assignée',
                    'query_builder' => fn (UserRepository $users) => $users->createRequestAssigneeQueryBuilder(
                        $this->getContext()?->getEntity()->getInstance()?->getAssignedTo(),
                    ),
                ])
                ->setColumns(4);

            yield FormField::addFieldset('Informations du demandeur');
            yield AssociationField::new('requester', 'Demandeur')->setFormTypeOption('disabled', true)->setColumns(6);
            yield AssociationField::new('requestType', 'Type de ticket')->setFormTypeOption('disabled', true)->setColumns(6);

            yield FormField::addFieldset('Expression du besoin');
            yield TextField::new('title', 'Objet')->setFormTypeOption('disabled', true);
            yield TextareaField::new('description', 'Description')->setFormTypeOption('disabled', true);

            yield FormField::addTab('Réponse et livraison');
            yield TextareaField::new('responseMessage', 'Message au demandeur')->setColumns(12);
            yield UrlField::new('responseMapUrl', 'Lien vers une carte')->setColumns(6);
            yield UrlField::new('responseDataUrl', 'Lien vers un jeu de données')->setColumns(6);
            yield TextareaField::new('responseAdditionalInformation', 'Informations complémentaires au demandeur')->setColumns(12);
            yield Field::new('responseUpload', 'Ajouter un fichier de restitution')
                ->setFormType(FileType::class)
                ->setFormTypeOptions(['required' => false, 'constraints' => [RequestResponseFilePolicy::constraint()]])
                ->setHelp('PDF, JPEG, PNG, CSV, XLSX, GeoJSON ou ZIP — 20 Mo maximum.');

            yield FormField::addTab('Notes internes');
            yield TextareaField::new('internalComment', 'Notes réservées aux gestionnaires')
                ->setHelp('Ce contenu ne figure jamais dans les emails ni dans les espaces utilisateurs.');

            return;
        }

        if (Crud::PAGE_DETAIL === $pageName) {
            yield FormField::addTab('Demande');
            yield FormField::addFieldset('Gestion et suivi');
            yield TextField::new('requestNumber', 'N°');
            yield ChoiceField::new('status', 'Statut')->setChoices(array_flip(AgentRequest::STATUS_LABELS))->renderAsBadges(self::STATUS_BADGES);
            yield AssociationField::new('assignedTo', 'Assignée à');
            yield DateTimeField::new('submittedAt', 'Reçue le');
            yield DateTimeField::new('processedAt', 'Réponse publiée le');
            yield DateTimeField::new('closedAt', 'Clôturée le');

            yield FormField::addFieldset('Informations du demandeur');
            yield AssociationField::new('requester', 'Demandeur');
            yield AssociationField::new('requestType', 'Type de ticket');

            yield FormField::addFieldset('Expression du besoin');
            yield TextField::new('title', 'Objet');
            yield TextareaField::new('description', 'Description');
            yield TextField::new('urgencyLabel', 'Urgence');
            yield TextField::new('requestKindLabel', 'Nature');
            yield TextField::new('networkTypesLabel', 'Réseaux');
            yield TextField::new('geographicAreaLabel', 'Emprise');
            yield TextField::new('directionServiceLabel', 'Direction / service');
            yield TextField::new('centerLabel', 'Centre');
            yield TextField::new('orderReferenceLabel', 'Référence dossier');
            yield TextField::new('routeDetailsLabel', 'Type de route');
            yield TextField::new('deliveryDestinationLabel', 'Destination');
            yield TextField::new('projectionSystemLabel', 'Projection');
            yield TextField::new('dataFormatsLabel', 'Formats données');
            yield TextField::new('mapFormatsLabel', 'Formats carte');
            yield TextField::new('mapScaleLabel', 'Échelle');
            yield Field::new('attachments', 'Pièces jointes initiales')->setTemplatePath('admin/field/agent_request_attachments.html.twig');

            yield FormField::addTab('Réponse et livraison');
            yield TextareaField::new('responseMessage', 'Message au demandeur');
            yield UrlField::new('responseMapUrl', 'Lien vers une carte');
            yield UrlField::new('responseDataUrl', 'Lien vers un jeu de données');
            yield TextareaField::new('responseAdditionalInformation', 'Informations complémentaires');
            yield Field::new('responseFiles', 'Fichiers de restitution')->setTemplatePath('admin/field/request_response_files.html.twig');

            yield FormField::addTab('Notes internes');
            yield TextareaField::new('internalComment', 'Notes réservées aux gestionnaires');

            yield FormField::addTab('Historique');
            yield Field::new('statusHistory', 'Changements de statut')->setTemplatePath('admin/field/request_status_history.html.twig');
            yield DateTimeField::new('createdAt', 'Créée le');
            yield DateTimeField::new('updatedAt', 'Mise à jour le');

            return;
        }

        yield TextField::new('requestNumber', 'N°');
        yield TextField::new('title', 'Objet');
        yield TextField::new('requestKindLabel', 'Nature');
        yield TextField::new('urgencyLabel', 'Urgence');
        yield AssociationField::new('requester', 'Demandeur');
        yield ChoiceField::new('status', 'Statut')->setChoices(array_flip(AgentRequest::STATUS_LABELS))->renderAsBadges(self::STATUS_BADGES);
        yield DateTimeField::new('submittedAt', 'Reçue le');
        yield AssociationField::new('assignedTo', 'Assignée à');
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof AgentRequest) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        $original = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);
        $previousStatus = (string) ($original['status'] ?? $entityInstance->getStatus());
        $previousAssignee = $original['assignedTo'] ?? null;
        $actor = $this->getUser() instanceof User ? $this->getUser() : null;
        $this->workflow->updateAgent($entityInstance, $previousStatus, $actor);

        $notifications = [];
        if ($previousStatus !== $entityInstance->getStatus()) {
            $notifications = $this->notificationService->queueAgentRequestStatusUpdated($entityInstance);
        }
        if ($entityInstance->getAssignedTo() !== null && $previousAssignee !== $entityInstance->getAssignedTo()) {
            $notifications = array_merge($notifications, $this->notificationService->queueAgentAssignment($entityInstance));
        }
        if ($notifications !== []) {
            $entityManager->flush();
            $this->notificationService->dispatch($notifications);
        }
    }
}
