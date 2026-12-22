<?php

declare(strict_types=1);

namespace App\Application\Content\Service;

use App\Application\Design\LogoPaletteService;
use App\Domain\Access\VisibilityScope;
use App\Domain\Content\Entity\HomepageContent;
use App\Domain\Content\Entity\HomepageSection;
use App\Infrastructure\Repository\HomepageContentRepository;
use App\Infrastructure\Repository\HomepageSectionRepository;
use App\Infrastructure\Repository\NewsRepository;
use App\Infrastructure\Repository\QuickLinkRepository;
use App\Infrastructure\Repository\DataSourceRepository;
use App\Infrastructure\Repository\DatasetResourceRepository;
use App\Infrastructure\Repository\StaticMapRepository;
use App\Infrastructure\Repository\TaxonomyTermRepository;

final class HomepageQueryService
{
    public function __construct(
        private readonly NewsRepository $newsRepository,
        private readonly QuickLinkRepository $quickLinkRepository,
        private readonly DataSourceRepository $dataSourceRepository,
        private readonly DatasetResourceRepository $datasetResourceRepository,
        private readonly StaticMapRepository $staticMapRepository,
        private readonly HomepageContentRepository $homepageContentRepository,
        private readonly HomepageSectionRepository $homepageSectionRepository,
        private readonly TaxonomyTermRepository $taxonomyTermRepository,
        private readonly LogoPaletteService $logoPaletteService,
        private readonly HomepageHeroConfigurationService $heroConfiguration,
    ) {
    }

    public function buildHomepageViewModel(): array
    {
        $legacyDatasetCount = $this->datasetResourceRepository->countPublishedResources();
        $legacyThemeCount = $this->staticMapRepository->countPublishedThemes();
        $sourceCount = $this->dataSourceRepository->countPublishedSources();
        $sourceThemeCount = $this->dataSourceRepository->countPublishedThemes();
        $datasetCount = $sourceCount > 0 ? $sourceCount : $legacyDatasetCount;
        $themeCount = $sourceThemeCount > 0 ? $sourceThemeCount : $legacyThemeCount;
        $homepage = $this->homepageContentRepository->findPublishedHomepage();
        $heroThemeItems = $this->buildHeroThemeItems($homepage);
        $historicalLimit = (int) $this->heroConfiguration->effectiveSettings($homepage)['themesDisplayLimit'];
        $sectionThemeItems = $historicalLimit > 0 ? array_slice($heroThemeItems, 0, $historicalLimit) : $heroThemeItems;
        $sections = $this->homepageSectionRepository->findPublishedOrdered();
        $homepageSections = $sections === []
            ? $this->buildDefaultSections($datasetCount, $themeCount, $sectionThemeItems)
            : $this->buildSectionsViewModel($sections, $datasetCount, $themeCount, $sectionThemeItems);

        return [
            'homepage' => $homepage,
            'homepageHero' => $this->buildHeroViewModel($homepage, $datasetCount, $themeCount),
            'homeHeroThemes' => $heroThemeItems,
            'homepageSections' => $homepageSections,
            'latestNews' => $this->newsRepository->findLatestPublished(3),
            'quickLinks' => $this->quickLinkRepository->findBy(['status' => 'published'], ['position' => 'ASC'], 8),
            'datasetCount' => $datasetCount,
            'themeCount' => $themeCount,
            'sourceCount' => $sourceCount,
            'sourceThemeCount' => $sourceThemeCount,
        ];
    }

    /** @return array<string, mixed> */
    public function buildHeroViewModel(?HomepageContent $homepage, int $datasetCount, int $themeCount): array
    {
        $title = $homepage?->getHeroTitle() ?: 'La plateforme Open Data et SIG de Routes de Guadeloupe';
        $baseline = $homepage?->getHeroBaseline() ?: 'Plateforme de référence pour la cartographie routière de la Guadeloupe. Cartothèque statique, cartes interactives, information usagers et services agents.';
        if ($this->heroConfiguration->composition($homepage) === 'panorama') {
            $panorama = $this->heroConfiguration->panoramaSettings($homepage);

            return [
                'composition' => 'panorama',
                'immersive' => $panorama['layout'] === 'immersive',
                'titleLines' => $this->splitHeroTitle($this->heroConfiguration->panoramaTitle($homepage)),
                'eyebrow' => $panorama['eyebrowVisible'] ? $this->heroConfiguration->panoramaEyebrow($homepage) : null,
                'baseline' => $baseline,
                'searchPlaceholder' => $homepage?->getSearchPlaceholder() ?: HomepageHeroConfigurationService::SEARCH_PLACEHOLDER,
                'searchEnabled' => $panorama['searchEnabled'],
                'themesEnabled' => $panorama['themesEnabled'],
                'mobileImages' => $panorama['mobileImages'],
                'primaryImage' => $this->heroConfiguration->panoramaImageUrl($panorama['primaryImage']),
                'secondaryImage' => $this->heroConfiguration->panoramaImageUrl($panorama['secondaryImage']),
                'primaryAlt' => $panorama['primaryAlt'],
                'secondaryAlt' => $panorama['secondaryAlt'],
                'primaryCtaLabel' => $homepage?->getPrimaryCtaLabel(),
                'primaryCtaUrl' => $homepage?->getPrimaryCtaUrl(),
                'ctaEnabled' => $panorama['layout'] === 'immersive' && ($homepage?->getHeroStyleConfig()['ctaEnabled'] ?? false),
                'styles' => $this->heroConfiguration->buildPanoramaStyles($homepage),
            ];
        }
        $settings = $this->heroConfiguration->effectiveSettings($homepage);

        return [
            'composition' => 'historical',
            'title' => $title,
            'titleLines' => $this->splitHeroTitle($title),
            'eyebrow' => $homepage?->getSearchIntro(),
            'baseline' => $baseline,
            'baselineLines' => $this->splitHeroBaseline($baseline),
            'searchPlaceholder' => $homepage?->getSearchPlaceholder() ?: sprintf('Recherchez dans les %d thématiques, %d cartes ou jeux de données', $themeCount, $datasetCount),
            'primaryCtaLabel' => $homepage?->getPrimaryCtaLabel(),
            'primaryCtaUrl' => $homepage?->getPrimaryCtaUrl(),
            'titleStrokeEnabled' => $homepage?->isHeroTitleStrokeEnabled() ?? true,
            'textPanelEnabled' => $settings['textPanelEnabled'],
            'searchEnabled' => $settings['searchEnabled'],
            'ctaEnabled' => $settings['ctaEnabled'],
            'themesEnabled' => $settings['themesEnabled'],
            'themesVisibleDesktop' => $settings['themesVisibleDesktop'],
            'themesVisibleMobile' => $settings['themesVisibleMobile'],
            'themePanelEnabled' => $settings['themePanelEnabled'],
            'styles' => $this->heroConfiguration->buildStyles($homepage),
        ];
    }

    /** @return list<array{title: string, url: string, label: string, icon: string, color: string, iconColor: ?string, accent: string}> */
    public function buildHeroThemeItems(?HomepageContent $homepage): array
    {
        $items = $this->buildFeaturedThemeHeroItems();
        if ($this->heroConfiguration->composition($homepage) === 'panorama') {
            return $items;
        }
        $limit = (int) $this->heroConfiguration->effectiveSettings($homepage)['themesDisplayLimit'];

        return $limit > 0 ? array_slice($items, 0, $limit) : $items;
    }

    /** @return list<string> */
    private function splitHeroTitle(string $title): array
    {
        $lines = $this->splitEditableLines($title);
        if (\count($lines) > 1) {
            return $lines;
        }

        $oldHomeTitleSuffix = ' de Routes de Guadeloupe';
        if (str_ends_with($title, $oldHomeTitleSuffix)) {
            return [
                substr($title, 0, -\strlen($oldHomeTitleSuffix)),
                'de Routes de Guadeloupe',
            ];
        }

        return $lines;
    }

    /** @return list<string> */
    private function splitHeroBaseline(string $baseline): array
    {
        $lines = $this->splitEditableLines($baseline);
        if (\count($lines) > 1) {
            return [$lines[0], implode(' ', array_slice($lines, 1))];
        }

        $sentences = preg_split('/(?<=\\.)\\s+/', $baseline) ?: [];
        $sentences = array_values(array_filter(array_map('trim', $sentences)));
        if (\count($sentences) > 1) {
            return [$sentences[0], implode(' ', array_slice($sentences, 1))];
        }

        $words = preg_split('/\\s+/', trim($baseline)) ?: [];
        if (\count($words) > 1) {
            $middle = (int) ceil(\count($words) / 2);

            return [
                implode(' ', array_slice($words, 0, $middle)),
                implode(' ', array_slice($words, $middle)),
            ];
        }

        return $lines;
    }

    /** @return list<string> */
    private function splitEditableLines(string $text): array
    {
        $lines = preg_split('/\\R+/', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines)));

        return $lines !== [] ? $lines : [$text];
    }

    /**
     * @param list<HomepageSection> $sections
     * @param list<array{title: string, url: string, label: string, icon: string, color: string, accent: string}> $featuredHeroItems
     *
     * @return list<array<string, mixed>>
     */
    private function buildSectionsViewModel(array $sections, int $datasetCount, int $themeCount, array $featuredHeroItems): array
    {
        return array_map(fn (HomepageSection $section): array => $this->buildSectionViewModel($section, $datasetCount, $themeCount, $featuredHeroItems), $sections);
    }

    /** @return array<string, mixed> */
    private function buildSectionViewModel(HomepageSection $section, int $datasetCount, int $themeCount, array $featuredHeroItems): array
    {
        $items = $section->getItemsConfigArray();
        $filters = $section->getFiltersConfigArray();

        if ($section->getType() === HomepageSection::TYPE_LATEST_NEWS) {
            $items = $this->newsRepository->findLatestPublished($section->getItemLimit());
        }

        if ($section->getType() === HomepageSection::TYPE_FEATURED_RESOURCES) {
            $items = $this->staticMapRepository->findPublishedForHomepage($section->getItemLimit(), $filters);
        }

        if ($section->getType() === HomepageSection::TYPE_QUICK_LINKS) {
            $items = $this->quickLinkRepository->findBy(['status' => 'published'], ['position' => 'ASC'], $section->getItemLimit());
        }

        if ($section->getType() === HomepageSection::TYPE_DATA_HIGHLIGHTS) {
            $items = [
                ['title' => 'Jeux de données publiés', 'text' => sprintf('%d ressource%s disponible%s au format réutilisable.', $datasetCount, $datasetCount > 1 ? 's' : '', $datasetCount > 1 ? 's' : '')],
                ['title' => 'Thèmes de diffusion', 'text' => sprintf('%d thème%s organisé%s pour faciliter la recherche.', $themeCount, $themeCount > 1 ? 's' : '', $themeCount > 1 ? 's' : '')],
            ];
        }

        if ($section->getBackgroundStyle() === 'kpi' && $items === [] && $featuredHeroItems !== []) {
            $items = $featuredHeroItems;
        }

        $viewModel = [
            'id' => $section->getId(),
            'name' => $section->getName(),
            'type' => $section->getType(),
            'title' => $section->getTitle(),
            'intro' => $section->getIntro(),
            'body' => $section->getBody(),
            'imagePath' => $section->getImagePath(),
            'ctaLabel' => $section->getCtaLabel(),
            'ctaUrl' => $section->getCtaUrl(),
            'layout' => $section->getLayout(),
            'backgroundStyle' => $section->getBackgroundStyle(),
            'editorialStyles' => $this->buildEditorialStyles($filters['presentation'] ?? []),
            'items' => $items,
        ];

        return $viewModel;
    }

    /** @return array<string, string> */
    private function buildEditorialStyles(mixed $presentation): array
    {
        if (!\is_array($presentation)) {
            return [];
        }

        $styles = [];
        foreach ([
            'paddingDesktop' => ['padding-desktop', 40, 160],
            'paddingTablet' => ['padding-tablet', 32, 120],
            'paddingMobile' => ['padding-mobile', 24, 96],
            'maxWidth' => ['width', 900, 1600],
            'radius' => ['radius', 0, 32],
        ] as $key => [$property, $min, $max]) {
            $value = filter_var($presentation[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            if ($value !== false) {
                $styles['--home-editorial-'.$property] = $value.'px';
            }
        }

        foreach ([
            'backgroundColor' => 'background',
            'titleColor' => 'title-color',
            'textColor' => 'text-color',
            'accentColor' => 'accent',
            'iconColor' => 'icon-color',
            'motifColor' => 'motif-color',
            'cardBorderColor' => 'card-border',
        ] as $key => $property) {
            $value = $presentation[$key] ?? null;
            if (\is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD', $value)) {
                $styles['--home-editorial-'.$property] = $value;
            }
        }

        foreach (['motifOpacity' => 'motif-opacity', 'motifX' => 'motif-x', 'motifY' => 'motif-y'] as $key => $property) {
            $value = filter_var($presentation[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
            if ($value !== false) {
                $styles['--home-editorial-'.$property] = $value.'%';
            }
        }

        if (\is_bool($presentation['motifEnabled'] ?? null)) {
            $styles['--home-editorial-motif-display'] = $presentation['motifEnabled'] ? 'block' : 'none';
        }

        if (\is_bool($presentation['cardShadow'] ?? null)) {
            $styles['--home-editorial-card-shadow'] = $presentation['cardShadow'] ? '0 .35rem .8rem rgb(15 62 91 / 12%)' : 'none';
        }

        return $styles;
    }

    /** @return list<array<string, mixed>> */
    private function buildDefaultSections(int $datasetCount, int $themeCount, array $featuredHeroItems): array
    {
        return [
            [
                'id' => 'quick-access',
                'type' => HomepageSection::TYPE_MANUAL_CARDS,
                'title' => 'Accès principaux du portail',
                'intro' => null,
                'body' => null,
                'imagePath' => null,
                'ctaLabel' => null,
                'ctaUrl' => null,
                'layout' => HomepageSection::LAYOUT_GRID,
                'backgroundStyle' => 'kpi',
                'items' => $featuredHeroItems !== [] ? $featuredHeroItems : [
                    ['title' => 'Cartothèque statique', 'url' => '/donnees-cartes?type%5B0%5D=static', 'label' => 'Accéder à la cartothèque', 'accent' => 'orange', 'icon' => 'map'],
                    ['title' => 'Cartes interactives', 'url' => '/donnees-cartes?type%5B0%5D=interactive', 'label' => 'Voir les cartes', 'accent' => 'blue', 'icon' => 'layers'],
                    ['title' => 'Information publique', 'url' => '/actualites', 'label' => 'Lire les actualités', 'accent' => 'yellow', 'icon' => 'megaphone'],
                    ['title' => 'Espace agents', 'url' => '/connexion', 'label' => 'Accéder à l’espace', 'accent' => 'green', 'icon' => 'shield'],
                ],
            ],
            [
                'id' => 'featured-resources',
                'type' => HomepageSection::TYPE_FEATURED_RESOURCES,
                'title' => 'Données de référence',
                'intro' => sprintf('%d jeu%s de données publié%s dans %d thème%s.', $datasetCount, $datasetCount > 1 ? 'x' : '', $datasetCount > 1 ? 's' : '', $themeCount, $themeCount > 1 ? 's' : ''),
                'body' => null,
                'imagePath' => null,
                'ctaLabel' => 'Explorer le catalogue',
                'ctaUrl' => '/donnees-cartes',
                'layout' => HomepageSection::LAYOUT_GRID,
                'backgroundStyle' => 'light',
                'items' => $this->staticMapRepository->findPublishedForHomepage(3),
            ],
            [
                'id' => 'latest-news',
                'type' => HomepageSection::TYPE_LATEST_NEWS,
                'title' => 'Actualités et communiqués',
                'intro' => null,
                'body' => null,
                'imagePath' => null,
                'ctaLabel' => 'Voir toutes les actualités',
                'ctaUrl' => '/actualites',
                'layout' => HomepageSection::LAYOUT_GRID,
                'backgroundStyle' => 'muted',
                'items' => $this->newsRepository->findLatestPublished(3),
            ],
        ];
    }

    /** @return list<array{title: string, url: string, label: string, icon: string, color: string, iconColor: ?string, accent: string}> */
    private function buildFeaturedThemeHeroItems(?int $limit = null): array
    {
        $themes = $this->taxonomyTermRepository->findFeaturedMapThemes($limit);
        if ($themes === []) {
            $themes = $this->taxonomyTermRepository->findActiveMapThemes($limit);
        }

        $fallbackAccents = ['orange', 'blue', 'yellow', 'green'];
        $fallbackColors = $this->logoPaletteService->getThemePalette(4);
        $items = [];

        foreach ($themes as $index => $theme) {
            $themeName = $theme->getLabel();
            $items[] = [
                'title' => $themeName,
                'url' => '/donnees-cartes?theme%5B0%5D='.rawurlencode($themeName),
                'label' => sprintf('Filtrer le catalogue sur le thème %s', $themeName),
                'icon' => $theme->getIconKey(),
                'color' => $theme->getColorHex(),
                'iconColor' => $theme->getIconColorHex(),
                'accent' => $fallbackAccents[$index % \count($fallbackAccents)],
            ];
        }

        if ($items !== []) {
            return $items;
        }

        $fallbackThemes = array_unique(array_filter(array_merge(
            $this->dataSourceRepository->findAvailableThemes(VisibilityScope::all()),
            $this->staticMapRepository->findAvailableThemes(VisibilityScope::all()),
        )));

        $fallbackIcons = ['map', 'layers', 'route', 'shield'];

        foreach (array_slice(array_values($fallbackThemes), 0, $limit) as $index => $themeName) {
            $items[] = [
                'title' => $themeName,
                'url' => '/donnees-cartes?theme%5B0%5D='.rawurlencode($themeName),
                'label' => sprintf('Filtrer le catalogue sur le thème %s', $themeName),
                'icon' => $fallbackIcons[$index % \count($fallbackIcons)],
                'color' => $fallbackColors[$index % \count($fallbackColors)],
                'iconColor' => null,
                'accent' => $fallbackAccents[$index % \count($fallbackAccents)],
            ];
        }

        return $items;
    }
}
