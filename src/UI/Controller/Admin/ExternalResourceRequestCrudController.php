<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Notification\MailNotificationService;
use App\Application\Request\Service\RequestResponseFilePolicy;
use App\Application\Request\Service\RequestWorkflowService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Infrastructure\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Form\Extension\Core\Type\FileType;

final class ExternalResourceRequestCrudController extends AbstractCrudController
{
    private const STATUS_BADGES = [
        ExternalResourceRequest::STATUS_SUBMITTED => 'info',
        ExternalResourceRequest::STATUS_ACKNOWLEDGED => 'primary',
        ExternalResourceRequest::STATUS_IN_REVIEW => 'warning',
        ExternalResourceRequest::STATUS_PROCESSING => 'warning',
        ExternalResourceRequest::STATUS_ON_HOLD => 'secondary',
        ExternalResourceRequest::STATUS_PROCESSED => 'success',
        ExternalResourceRequest::STATUS_REJECTED => 'danger',
        ExternalResourceRequest::STATUS_ARCHIVED => 'secondary',
    ];

    public function __construct(
        private readonly MailNotificationService $notificationService,
        private readonly RequestWorkflowService $workflow,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return ExternalResourceRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Demande externe')
            ->setEntityLabelInPlural('Demandes externes')
            ->overrideTemplate('crud/index', 'admin/request_index.html.twig')
            ->setDefaultSort(['submittedAt' => 'DESC'])
            ->setSearchFields(['requestNumber', 'subject', 'message', 'email', 'firstName', 'lastName', 'organizationName', 'companySiret'])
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
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(array_flip(ExternalResourceRequest::STATUS_LABELS)))
            ->add(ChoiceFilter::new('requesterType', 'Profil')->setChoices(array_flip(ExternalResourceRequest::REQUESTER_TYPE_LABELS)))
            ->add(ChoiceFilter::new('requestKind', 'Type')->setChoices(array_flip(ExternalResourceRequest::REQUEST_KIND_LABELS)))
            ->add(EntityFilter::new('requester', 'Compte lié'))
            ->add(EntityFilter::new('assignedTo', 'Assignée à'))
            ->add(TextFilter::new('organizationName', 'Organisation'))
            ->add(TextFilter::new('companySiret', 'SIRET'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_EDIT === $pageName) {
            yield FormField::addTab('Demande');
            yield FormField::addFieldset('Gestion et suivi');
            yield TextField::new('requestNumber', 'N°')->setFormTypeOption('disabled', true)->setColumns(4);
            yield ChoiceField::new('status', 'Statut')
                ->setChoices(fn (ExternalResourceRequest $request): array => $this->workflow->externalStatusChoices($request->getStatus()))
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
            yield ChoiceField::new('requesterType', 'Profil')->setChoices(array_flip(ExternalResourceRequest::REQUESTER_TYPE_LABELS))->setFormTypeOption('disabled', true)->setColumns(4);
            yield TextField::new('requesterDisplayName', 'Nom')->setFormTypeOption('disabled', true)->setColumns(4);
            yield EmailField::new('email', 'Email')->setFormTypeOption('disabled', true)->setColumns(4);
            yield TextField::new('organizationName', 'Organisation')->setFormTypeOption('disabled', true)->setColumns(6);
            yield TextField::new('phoneNumber', 'Téléphone')->setFormTypeOption('disabled', true)->setColumns(6);

            yield FormField::addFieldset('Expression du besoin');
            yield ChoiceField::new('requestKind', 'Type')->setChoices(array_flip(ExternalResourceRequest::REQUEST_KIND_LABELS))->setFormTypeOption('disabled', true)->setColumns(4);
            yield TextField::new('subject', 'Objet')->setFormTypeOption('disabled', true)->setColumns(8);
            yield TextareaField::new('message', 'Description')->setFormTypeOption('disabled', true);
            yield TextareaField::new('additionalInformation', 'Information fournie par le demandeur')->setFormTypeOption('disabled', true);

            yield FormField::addTab('Réponse et livraison');
            yield TextareaField::new('responseMessage', 'Message au demandeur')->setColumns(12);
            yield UrlField::new('responseMapUrl', 'Lien vers une carte')->setColumns(6);
            yield UrlField::new('responseDataUrl', 'Lien vers un jeu de données')->setColumns(6);
            yield TextareaField::new('responseAdditionalInformation', 'Informations complémentaires au demandeur')->setColumns(12);
            yield Field::new('responseUpload', 'Ajouter un fichier de restitution')
                ->setFormType(FileType::class)
                ->setFormTypeOptions(['required' => false, 'constraints' => [RequestResponseFilePolicy::constraint()]])
                ->setHelp('PDF, JPEG, PNG, CSV, XLSX, GeoJSON ou ZIP — 20 Mo maximum.');
            yield BooleanField::new('publicDeliveryRevoked', 'Révoquer le lien de remise publique')
                ->setHelp('Applicable uniquement aux demandes sans compte.');

            yield FormField::addTab('Notes internes');
            yield TextareaField::new('internalComment', 'Notes réservées aux gestionnaires')
                ->setHelp('Ce contenu ne figure jamais dans les emails ni dans les espaces utilisateurs.');

            return;
        }

        if (Crud::PAGE_DETAIL === $pageName) {
            yield FormField::addTab('Demande');
            yield FormField::addFieldset('Gestion et suivi');
            yield TextField::new('requestNumber', 'N°');
            yield ChoiceField::new('status', 'Statut')->setChoices(array_flip(ExternalResourceRequest::STATUS_LABELS))->renderAsBadges(self::STATUS_BADGES);
            yield AssociationField::new('assignedTo', 'Assignée à');
            yield DateTimeField::new('submittedAt', 'Reçue le');
            yield DateTimeField::new('acknowledgedAt', 'Accusée le');
            yield DateTimeField::new('processedAt', 'Réponse publiée le');
            yield DateTimeField::new('closedAt', 'Clôturée le');

            yield FormField::addFieldset('Informations du demandeur');
            yield TextField::new('requesterDisplayName', 'Nom complet');
            yield ChoiceField::new('requesterType', 'Profil')->setChoices(array_flip(ExternalResourceRequest::REQUESTER_TYPE_LABELS));
            yield EmailField::new('email', 'Email');
            yield TextField::new('phoneNumber', 'Téléphone');
            yield TextField::new('organizationName', 'Organisation');
            yield TextField::new('companySiret', 'SIRET');
            yield TextField::new('postalCode', 'Code postal');
            yield TextField::new('city', 'Ville');
            yield AssociationField::new('requester', 'Compte lié');

            yield FormField::addFieldset('Expression du besoin');
            yield TextField::new('subject', 'Objet');
            yield TextareaField::new('message', 'Description');
            yield TextareaField::new('additionalInformation', 'Information complémentaire');
            yield ChoiceField::new('requestKind', 'Type')->setChoices(array_flip(ExternalResourceRequest::REQUEST_KIND_LABELS));
            yield ArrayField::new('networkTypes', 'Réseaux');
            yield ArrayField::new('dataFormats', 'Formats données');
            yield TextField::new('projectionSystem', 'Projection');
            yield ArrayField::new('mapFormats', 'Formats carte');
            yield TextField::new('mapScale', 'Échelle');
            yield TextField::new('deliveryDestination', 'Destination');

            yield FormField::addTab('Réponse et livraison');
            yield TextareaField::new('responseMessage', 'Message au demandeur');
            yield UrlField::new('responseMapUrl', 'Lien vers une carte');
            yield UrlField::new('responseDataUrl', 'Lien vers un jeu de données');
            yield TextareaField::new('responseAdditionalInformation', 'Informations complémentaires');
            yield Field::new('responseFiles', 'Fichiers de restitution')->setTemplatePath('admin/field/request_response_files.html.twig');
            yield BooleanField::new('publicDeliveryRevoked', 'Lien public révoqué');

            yield FormField::addTab('Notes internes');
            yield TextareaField::new('internalComment', 'Notes réservées aux gestionnaires');

            yield FormField::addTab('Historique');
            yield Field::new('statusHistory', 'Changements de statut')->setTemplatePath('admin/field/request_status_history.html.twig');
            yield DateTimeField::new('createdAt', 'Créée le');
            yield DateTimeField::new('updatedAt', 'Mise à jour le');

            return;
        }

        yield TextField::new('requestNumber', 'N°');
        yield ChoiceField::new('requesterType', 'Profil')->setChoices(array_flip(ExternalResourceRequest::REQUESTER_TYPE_LABELS));
        yield TextField::new('subject', 'Objet');
        yield ChoiceField::new('requestKind', 'Type')->setChoices(array_flip(ExternalResourceRequest::REQUEST_KIND_LABELS));
        yield ChoiceField::new('status', 'Statut')->setChoices(array_flip(ExternalResourceRequest::STATUS_LABELS))->renderAsBadges(self::STATUS_BADGES);
        yield TextField::new('requesterDisplayName', 'Demandeur');
        yield AssociationField::new('assignedTo', 'Assignée à');
        yield DateTimeField::new('submittedAt', 'Reçue le');
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (!$entityInstance instanceof ExternalResourceRequest) {
            parent::updateEntity($entityManager, $entityInstance);

            return;
        }

        $original = $entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance);
        $previousStatus = (string) ($original['status'] ?? $entityInstance->getStatus());
        $actor = $this->getUser() instanceof User ? $this->getUser() : null;
        $this->workflow->updateExternal($entityInstance, $previousStatus, $actor);

        if ($previousStatus !== $entityInstance->getStatus()) {
            $notifications = $this->notificationService->queueExternalRequestStatusUpdated($entityInstance);
            $entityManager->flush();
            $this->notificationService->dispatch($notifications);
        }
    }
}
