<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Domain\Access\Entity\ExternalResourceRequest;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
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

final class ExternalResourceRequestCrudController extends AbstractRequestCrudController
{
    protected const STATUS_BADGES = [
        ExternalResourceRequest::STATUS_SUBMITTED => 'info',
        ExternalResourceRequest::STATUS_ACKNOWLEDGED => 'primary',
        ExternalResourceRequest::STATUS_IN_REVIEW => 'warning',
        ExternalResourceRequest::STATUS_PROCESSING => 'warning',
        ExternalResourceRequest::STATUS_ON_HOLD => 'secondary',
        ExternalResourceRequest::STATUS_PROCESSED => 'success',
        ExternalResourceRequest::STATUS_REJECTED => 'danger',
        ExternalResourceRequest::STATUS_ARCHIVED => 'secondary',
    ];

    public static function getEntityFqcn(): string
    {
        return ExternalResourceRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Demande externe')
            ->setEntityLabelInPlural('Demandes externes')
            ->setSearchFields(['requestNumber', 'subject', 'message', 'email', 'firstName', 'lastName', 'organizationName', 'companySiret']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('requestKind', 'Type')->setChoices(array_flip(ExternalResourceRequest::REQUEST_KIND_LABELS)))
            ->add(EntityFilter::new('requester', 'Compte lié'))
            ->add(EntityFilter::new('assignedTo', 'Assignée à'))
            ->add(TextFilter::new('organizationName', 'Organisation'))
            ->add(TextFilter::new('companySiret', 'SIRET'));
    }

    public function configureFields(string $pageName): iterable
    {
        if (Crud::PAGE_EDIT === $pageName) {
            yield from $this->treatmentFields();
            yield FormField::addFieldset('Demande initiale');
            yield TextField::new('subject', 'Objet')->setFormTypeOption('disabled', true)->setColumns(6);
            yield TextField::new('requesterDisplayName', 'Demandeur')->setColumns(6)->setFormTypeOption('disabled', true);
            yield TextareaField::new('message', 'Description')->setFormTypeOption('disabled', true)->setColumns(12);

            yield from $this->deliveryFields();
            $request = $this->getContext()->getEntity()->getInstance();
            if ($request->getRequester() === null) {
                yield BooleanField::new('publicDeliveryRevoked', 'Révoquer le lien de remise publique');
            }
            yield from $this->noteFields();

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

        yield from $this->queueFields('subject', 'requesterDisplayName');
    }
}
