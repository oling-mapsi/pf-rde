<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Domain\Agent\Entity\AgentRequest;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class AgentRequestCrudController extends AbstractRequestCrudController
{
    protected const STATUS_BADGES = [
        AgentRequest::STATUS_SUBMITTED => 'info',
        AgentRequest::STATUS_PROCESSING => 'warning',
        AgentRequest::STATUS_ON_HOLD => 'secondary',
        AgentRequest::STATUS_PROCESSED => 'success',
        AgentRequest::STATUS_REJECTED => 'danger',
        AgentRequest::STATUS_ARCHIVED => 'secondary',
    ];

    public static function getEntityFqcn(): string
    {
        return AgentRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Demande interne')
            ->setEntityLabelInPlural('Demandes internes')
            ->setSearchFields(['requestNumber', 'title', 'description', 'requester.email', 'requester.displayName']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('requestType')
            ->add(EntityFilter::new('requester', 'Demandeur'))
            ->add(EntityFilter::new('assignedTo', 'Assignée à'))
            ->add(TextFilter::new('requestNumber', 'Numéro'))
            ->add(TextFilter::new('title', 'Objet'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_EDIT === $pageName) {
            yield from $this->treatmentFields();
            yield FormField::addFieldset('Demande initiale');
            yield TextField::new('title', 'Objet')->setFormTypeOption('disabled', true)->setColumns(6);
            yield AssociationField::new('requester', 'Demandeur')->setColumns(6)->setFormTypeOption('disabled', true);
            yield TextareaField::new('description', 'Description')->setFormTypeOption('disabled', true)->setColumns(12);

            yield from $this->deliveryFields();
            yield from $this->noteFields();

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

        yield from $this->queueFields('title', 'requester');
    }
}
