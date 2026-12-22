<?php

declare(strict_types=1);

namespace App\UI\Controller\Admin;

use App\Application\Design\LogoPaletteService;
use App\Domain\Taxonomy\Entity\TaxonomyTerm;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Validator\Constraints\Regex;
use Twig\Environment;
use Twig\Markup;

final class MapThemeCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly LogoPaletteService $logoPaletteService,
        private readonly Environment $twig,
    )
    {
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addCssFile(Asset::new('/admin-assets/icon-reference.css?v=2'))
            ->addCssFile(Asset::new('/admin-assets/data-source-form.css?v=2')->onlyOnForms())
            ->addJsFile(Asset::new('/admin-assets/data-source-form.js?v=2')->onlyOnForms()->defer());
    }

    public static function getEntityFqcn(): string
    {
        return TaxonomyTerm::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Thème cartothèque')
            ->setEntityLabelInPlural('Thèmes cartothèque')
            ->setDefaultSort(['label' => 'ASC'])
            ->setSearchFields(['label', 'slug', 'description']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(BooleanFilter::new('active', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addTab('Thème');
        yield TextField::new('label', 'Nom du thème');
        yield SlugField::new('slug', 'Slug')->setTargetFieldName('label');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield ChoiceField::new('iconKey', 'Icône')
            ->setChoices(TaxonomyTerm::ICON_CHOICES)
            ->setTemplatePath('admin/field/map_theme_icon.html.twig')
            ->setFormTypeOption('placeholder', 'Choisir une icône')
            ->setFormTypeOption('attr.data-icon-selector', 'true')
            ->setHelp($pageName === Crud::PAGE_INDEX ? '' : $this->twig->render('admin/_map_theme_icon_preview.html.twig', [
                'icons' => TaxonomyTerm::ICON_CHOICES,
                'palette' => $this->logoPaletteService->getThemePalette(),
            ]));
        yield TextField::new('colorHex', 'Couleur')
            ->onlyOnIndex()
            ->formatValue(function ($value, ?TaxonomyTerm $theme): Markup {
                $color = $theme?->getStoredColorHex();
                if ($color === null) {
                    return new Markup('<span style="display:inline-flex;align-items:center;gap:.5rem;"><span style="width:.9rem;height:.9rem;border-radius:999px;background:linear-gradient(135deg,#E84B17,#40C0E0,#B0B011,#20A241);border:1px solid rgba(0,0,0,.12);display:inline-block;"></span><span>Auto</span></span>', 'UTF-8');
                }

                return new Markup(sprintf(
                    '<span style="display:inline-flex;align-items:center;gap:.5rem;"><span style="width:.9rem;height:.9rem;border-radius:999px;background:%1$s;border:1px solid rgba(0,0,0,.12);display:inline-block;"></span><span>%1$s</span></span>',
                    htmlspecialchars($color, \ENT_QUOTES)
                ), 'UTF-8');
            });
        yield TextField::new('colorHex', 'Couleur de fond de l’icône')
            ->onlyOnForms()
            ->setRequired(false)
            ->setFormTypeOption('getter', static fn (TaxonomyTerm $theme): ?string => $theme->getStoredColorHex())
            ->setFormTypeOption('attr', ['data-theme-color' => 'background', 'list' => 'map-theme-palette', 'placeholder' => '#1F8A5B'])
            ->setFormTypeOption('constraints', [new Regex('/^#?[0-9a-f]{6}$/iD', 'Saisissez une couleur hexadécimale comme #1F8A5B.')])
            ->setHelp($pageName === Crud::PAGE_INDEX ? '' : $this->twig->render('admin/_map_theme_color_picker.html.twig', [
                'kind' => 'background',
                'label' => 'Choisir la couleur de fond',
                'hint' => 'Choisissez une couleur libre ou saisissez son code hexadécimal.',
            ]));
        yield TextField::new('iconColorHex', 'Couleur du pictogramme dans le héros')
            ->onlyOnForms()
            ->setRequired(false)
            ->setFormTypeOption('attr', ['data-theme-color' => 'icon', 'placeholder' => 'Automatique'])
            ->setFormTypeOption('constraints', [new Regex('/^#?[0-9a-f]{6}$/iD', 'Saisissez une couleur hexadécimale comme #1F8A5B.')])
            ->setHelp($pageName === Crud::PAGE_INDEX ? '' : $this->twig->render('admin/_map_theme_color_picker.html.twig', [
                'kind' => 'icon',
                'label' => 'Choisir la couleur du pictogramme',
                'hint' => 'Laissez vide pour un pictogramme noir ou blanc selon le contraste du fond.',
            ]));
        yield IntegerField::new('position', 'Ordre');
        yield BooleanField::new('featuredOnHomepage', 'Mise en avant sous le héros');

        yield FormField::addTab('Publication');
        yield BooleanField::new('active', 'Actif');
    }

    public function createEntity(string $entityFqcn): TaxonomyTerm
    {
        $theme = new TaxonomyTerm();
        $theme->setTaxonomy(TaxonomyTerm::MAP_THEME_TAXONOMY);

        return $theme;
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance instanceof TaxonomyTerm) {
            $entityInstance->setTaxonomy(TaxonomyTerm::MAP_THEME_TAXONOMY);
        }

        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($entityInstance instanceof TaxonomyTerm) {
            $entityInstance->setTaxonomy(TaxonomyTerm::MAP_THEME_TAXONOMY);
        }

        parent::updateEntity($entityManager, $entityInstance);
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $rootAliases = $queryBuilder->getRootAliases();
        $alias = $rootAliases[0] ?? 'entity';

        return $queryBuilder
            ->andWhere(sprintf('%s.taxonomy = :taxonomy', $alias))
            ->setParameter('taxonomy', TaxonomyTerm::MAP_THEME_TAXONOMY);
    }
}
