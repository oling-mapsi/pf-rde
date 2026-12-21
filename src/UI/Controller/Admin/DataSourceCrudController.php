<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\DataSource;
use App\Infrastructure\Repository\DataSourceRepository;
use App\Infrastructure\Repository\StaticMapRepository;
use App\Infrastructure\Repository\TaxonomyTermRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class DataSourceCrudController extends AbstractCrudController
{
    private const STATUS_CHOICES = [
        'Brouillon' => 'draft',
        'Publié' => 'published',
        'Archivé' => 'archived',
    ];

    private const FORMAT_CHOICES = [
        'Excel (.xlsx)' => 'xlsx',
        'CSV (.csv)' => 'csv',
        'JSON (.json)' => 'json',
        'GeoJSON (.geojson)' => 'geojson',
        'GeoPackage (.gpkg)' => 'gpkg',
        'Shapefile (.zip)' => 'shp',
        'PDF (.pdf)' => 'pdf',
        'PNG (.png)' => 'png',
        'Image' => 'image',
        'WMS' => 'wms',
        'WFS' => 'wfs',
        'Web-SIG' => 'websig',
        'Autre' => 'other',
    ];

    public function __construct(
        private readonly TaxonomyTermRepository $taxonomyTermRepository,
        private readonly DataSourceRepository $dataSourceRepository,
        private readonly StaticMapRepository $staticMapRepository,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return DataSource::class;
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addCssFile(Asset::new('/admin-assets/icon-reference.css'))
            ->addCssFile(Asset::new('/admin-assets/data-source-form.css')->onlyOnForms())
            ->addJsFile(Asset::new('/admin-assets/data-source-form.js')->onlyOnForms()->defer());
    }

    public function configureCrud(Crud $crud): Crud
    {
        $library = $this->isObjectLibrary();

        return $crud
            ->setEntityLabelInSingular($library ? 'Objet de données' : 'Fiche du catalogue')
            ->setEntityLabelInPlural($library ? 'Objets de données' : 'Fiches du catalogue')
            ->setPageTitle(Crud::PAGE_INDEX, $library ? 'Objets de données' : 'Fiches du catalogue')
            ->setPageTitle(Crud::PAGE_NEW, $library ? 'Créer un objet de données' : 'Créer une fiche du catalogue')
            ->setPageTitle(Crud::PAGE_EDIT, $library ? 'Modifier l’objet de données' : 'Modifier la fiche du catalogue')
            ->setHelp(Crud::PAGE_INDEX, $library
                ? 'Enregistrez une seule fois vos fichiers, liens et services WMS/WFS. Pour les réutiliser, ouvrez une fiche puis Objets associés.'
                : 'Préparez la fiche, associez ses objets de données, puis prévisualisez-la avant publication.')
            ->setHelp(Crud::PAGE_NEW, $library
                ? 'Renseignez le fichier, le lien ou le service à réutiliser.'
                : 'Commencez par identifier la fiche. L’enregistrement ouvre l’étape de rattachement des objets.')
            ->setDefaultSort($library ? ['title' => 'ASC'] : ['publishedAt' => 'DESC', 'createdAt' => 'DESC'])
            ->setSearchFields(['title', 'summary', 'description', 'theme', 'format', 'sourceUrl', 'categories.name']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('sourceType', 'Type')->setChoices(DataSource::TYPE_CHOICES))
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(self::STATUS_CHOICES))
            ->add('theme')
            ->add('categories')
            ->add('serviceEndpoint');
    }

    public function configureActions(Actions $actions): Actions
    {
        $library = $this->isObjectLibrary();
        $actions
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action) => $action->setLabel($library ? 'Créer un objet' : 'Créer une fiche'))
            ->update(Crud::PAGE_INDEX, Action::EDIT, static fn (Action $action) => $action->setLabel($library ? 'Modifier l’objet' : 'Modifier la fiche'))
            ->update(Crud::PAGE_NEW, Action::SAVE_AND_RETURN, static fn (Action $action) => $action->setLabel(
                $library ? 'Enregistrer l’objet' : 'Enregistrer et associer des objets'
            ))
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER);

        if ($library) {
            return $actions
                ->add(Crud::PAGE_NEW, Action::new('returnToCatalogEntry', 'Retour à la fiche', 'fa fa-arrow-left')
                    ->renderAsLink()
                    ->linkToRoute('admin_catalog_attachments', fn (): array => ['entryId' => $this->parentEntryId()])
                    ->displayIf(fn (): bool => $this->parentEntryId() > 0))
                ->add(Crud::PAGE_EDIT, Action::new('openCatalogEntry', 'Ouvrir la fiche du catalogue', 'fa fa-file-lines')
                    ->renderAsLink()
                    ->linkToUrl(fn (DataSource $source): string => $this->generateUrl('admin_dashboard_data_source_edit', ['entityId' => $source->getId()])));
        }

        $attachments = Action::new('catalogAttachments', 'Objets associés', 'fa fa-paperclip')
            ->renderAsLink()
            ->linkToRoute('admin_catalog_attachments', static fn (DataSource $entry): array => ['entryId' => $entry->getId()]);

        return $actions->add(Crud::PAGE_INDEX, $attachments)->add(Crud::PAGE_EDIT, clone $attachments);
    }

    protected function getRedirectResponseAfterSave(AdminContext $context, string $action): RedirectResponse
    {
        if ($action === Action::NEW) {
            $request = $context->getRequest();
            $button = $request->request->all()['ea']['newForm']['btn'] ?? null;
            $id = $context->getEntity()->getPrimaryKeyValue();
            if ($button === Action::SAVE_AND_RETURN) {
                if (!$this->isObjectLibrary()) {
                    return $this->attachmentRedirect(['entryId' => $id]);
                }

                $parentId = $this->parentEntryId();
                if ($parentId > 0 && $this->dataSourceRepository->find($parentId) !== null) {
                    return $this->attachmentRedirect(['entryId' => $parentId, 'sourceId' => $id]);
                }
            }
        }

        return parent::getRedirectResponseAfterSave($context, $action);
    }

    protected function isObjectLibrary(): bool
    {
        return false;
    }

    private function parentEntryId(): int
    {
        $query = $this->getContext()?->getRequest()->query->all() ?? [];

        return filter_var($query['fiche'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }

    private function attachmentRedirect(array $parameters): RedirectResponse
    {
        return $this->redirect($this->container->get(AdminUrlGeneratorInterface::class)
            ->unsetAll()
            ->setRoute('admin_catalog_attachments', $parameters)
            ->generateUrl());
    }

    public function configureFields(string $pageName): iterable
    {
        $library = $this->isObjectLibrary();
        yield FormField::addTab('Identification');
        yield TextField::new('title', 'Titre');
        yield SlugField::new('slug')->setTargetFieldName('title');
        yield ChoiceField::new('sourceType', $library ? 'Type d’objet' : 'Type de fiche')
            ->setChoices(DataSource::TYPE_CHOICES)
            ->setFormTypeOption('attr.data-source-type-selector', 'true')
            ->setHelp('<div class="ds-guide" data-source-guide aria-live="polite"></div>')
            ->renderAsBadges([
                DataSource::TYPE_CARTOGRAPHY_LINK => 'primary',
                DataSource::TYPE_WMS => 'info',
                DataSource::TYPE_WFS => 'success',
                DataSource::TYPE_DATA_FILE => 'warning',
                DataSource::TYPE_STATIC_MAP => 'secondary',
            ]);
        yield ChoiceField::new('iconKey', 'Icône')
            ->setChoices(DataSource::ICON_CHOICES)
            ->setFormTypeOption('placeholder', 'Choisir une icône')
            ->setFormTypeOption('attr.data-icon-selector', 'true')
            ->setHelp('<div class="ds-icon-preview" data-icon-preview aria-live="polite">Sélectionnez une icône pour prévisualiser.</div>')
            ->hideOnIndex();
        if ($library) {
            yield TextField::new('format', 'Format')->onlyOnIndex();
        } else {
            yield AssociationField::new('categories', 'Catégories')->onlyOnIndex();
        }
        yield AssociationField::new('categories', 'Catégories')
            ->autocomplete()
            ->setFormTypeOption('by_reference', false)
            ->hideOnIndex()
            ->setHelp('Choisissez les catégories dans lesquelles cette ressource peut être trouvée.');
        yield ChoiceField::new('theme', 'Thème cartothèque')
            ->setChoices($this->themeChoices())
            ->setRequired(false)
            ->setFormTypeOption('placeholder', 'Choisir un thème')
            ->renderAsNativeWidget()
            ->hideOnIndex();
        yield ImageField::new('thumbnailPath', 'Image de couverture')
            ->setBasePath('/uploads/data-sources')
            ->setUploadDir('public/uploads/data-sources')
            ->setUploadedFileNamePattern('[slug]-[timestamp].[extension]')
            ->setRequired(false)
            ->hideOnIndex()
            ->setHelp('Téléversez une image pour illustrer cette ressource dans le catalogue.');

        yield FormField::addTab('Contenu');
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield $this->forTypes(
            TextField::new('sourceUrl', 'Adresse du lien ou du service')
                ->hideOnIndex()
                ->setHelp('URL de service (WMS/WFS), lien externe de consultation ou endpoint API. Pour une source publique, les hôtes localhost et *.local sont refusés.'),
            [
                DataSource::TYPE_CARTOGRAPHY_LINK,
                DataSource::TYPE_WMS,
                DataSource::TYPE_WFS,
                DataSource::TYPE_DATA_FILE,
            ]
        );
        yield $this->forTypes(
            TextField::new('filePath', 'Fichier')
                ->hideOnIndex()
                ->setHelp('Pour un fichier public, indiquez par exemple /files/datasets/comptages.csv. Pour un fichier réservé déposé dans var/uploads/catalogue, indiquez private:comptages.csv.'),
            [DataSource::TYPE_DATA_FILE, DataSource::TYPE_STATIC_MAP]
        );
        yield $this->forTypes(
            ChoiceField::new('format', 'Format')
                ->setChoices($this->formatChoices())
                ->renderAsNativeWidget()
                ->hideOnIndex()
                ->setHelp('Choisissez le format principal de consommation de la source.'),
            [
                DataSource::TYPE_CARTOGRAPHY_LINK,
                DataSource::TYPE_WMS,
                DataSource::TYPE_WFS,
                DataSource::TYPE_DATA_FILE,
                DataSource::TYPE_STATIC_MAP,
            ]
        );
        yield TextField::new('license', 'Licence')->hideOnIndex();

        yield $this->forTypes(
            AssociationField::new('linkedStaticMap', 'Carte statique liée')
                ->hideOnIndex()
                ->setHelp('Sélectionnez la carte statique existante à ouvrir depuis cette fiche.'),
            [DataSource::TYPE_STATIC_MAP]
        );
        yield $this->forTypes(
            AssociationField::new('linkedInteractiveMap', 'Cartographie liée')
                ->hideOnIndex()
                ->setHelp('Sélectionnez la carte interactive interne dans laquelle afficher les couches associées.'),
            [DataSource::TYPE_CARTOGRAPHY_LINK]
        );
        yield $this->forTypes(
            AssociationField::new('serviceEndpoint', 'Service SIG référencé')
                ->hideOnIndex()
                ->setHelp('Choisissez un service déjà référencé si vous en disposez.'),
            [DataSource::TYPE_WMS, DataSource::TYPE_WFS]
        );

        yield FormField::addTab('Publication');
        yield ChoiceField::new('visibilityScope', 'Droits d’accès')
            ->setChoices(array_flip(VisibilityScope::LABELS))
            ->renderAsNativeWidget();
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(self::STATUS_CHOICES)
            ->renderAsBadges([
                'draft' => 'secondary',
                'published' => 'success',
                'archived' => 'dark',
            ]);
        yield DateTimeField::new('publishedAt', 'Publication')->hideOnIndex();
    }

    private function forTypes(FieldInterface $field, array $types): FieldInterface
    {
        $field->setFormTypeOption('row_attr', [
            'class' => 'js-data-source-field',
            'data-source-types' => implode(',', $types),
        ]);

        return $field;
    }

    /** @return array<string, string> */
    private function formatChoices(): array
    {
        $choices = self::FORMAT_CHOICES;
        $entry = $this->getContext()?->getEntity()?->getInstance();
        $current = $entry instanceof DataSource ? $entry->getFormat() : null;
        if ($current !== null && $current !== '' && !\in_array($current, $choices, true)) {
            $choices['Format existant ('.$current.')'] = $current;
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    private function themeChoices(): array
    {
        $choices = $this->taxonomyTermRepository->findMapThemeChoicesForSelect();

        foreach ($this->dataSourceRepository->findAvailableThemes(VisibilityScope::all()) as $theme) {
            $theme = trim($theme);
            if ($theme !== '') {
                $choices[$theme] = $theme;
            }
        }

        foreach ($this->staticMapRepository->findAvailableThemes(VisibilityScope::all()) as $theme) {
            $theme = trim($theme);
            if ($theme !== '') {
                $choices[$theme] = $theme;
            }
        }

        ksort($choices, \SORT_NATURAL | \SORT_FLAG_CASE);

        return $choices;
    }
}
