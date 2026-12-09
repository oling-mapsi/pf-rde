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
        $heroThemeItems = $this->buildFeaturedThemeHeroItems();
        $homepage = $this->homepageContentRepository->findPublishedHomepage();
        $sections = $this->homepageSectionRepository->findPublishedOrdered();
        $homepageSections = $sections === []
            ? $this->buildDefaultSections($datasetCount, $themeCount, $heroThemeItems)
            : $this->buildSectionsViewModel($sections, $datasetCount, $themeCount, $heroThemeItems);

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
    private function buildHeroViewModel(?HomepageContent $homepage, int $datasetCount, int $themeCount): array
    {
        $title = $homepage?->getHeroTitle() ?: 'La plateforme Open Data et SIG de Routes de Guadeloupe';
        $baseline = $homepage?->getHeroBaseline() ?: 'Plateforme de référence pour la cartographie routière de la Guadeloupe. Cartothèque statique, cartes interactives, information usagers et services agents.';

        return [
            'title' => $title,
            'titleLines' => $this->splitHeroTitle($title),
            'eyebrow' => $homepage?->getSearchIntro(),
            'baseline' => $baseline,
            'baselineLines' => $this->splitHeroBaseline($baseline),
            'searchPlaceholder' => $homepage?->getSearchPlaceholder() ?: sprintf('Recherchez dans les %d thématiques, %d cartes ou jeux de données', $themeCount, $datasetCount),
            'primaryCtaLabel' => $homepage?->getPrimaryCtaLabel(),
            'primaryCtaUrl' => $homepage?->getPrimaryCtaUrl(),
            'titleStrokeEnabled' => $homepage?->isHeroTitleStrokeEnabled() ?? true,
            'styles' => array_filter([
                '--home-hero-background-image' => $this->normalizeHeroBackgroundImage($homepage?->getHeroBackgroundImagePath()) ?? 'none',
                '--home-hero-background-base' => $this->normalizeCssColor($homepage?->getHeroBackgroundColor()),
                '--home-hero-background-gradient' => $this->buildHeroGradient($homepage),
                '--home-hero-dark-overlay-opacity' => $this->normalizeOpacity($homepage?->getHeroDarkOverlayOpacity()),
                '--home-hero-white-veil-opacity' => $this->normalizeOpacity($homepage?->getHeroWhiteVeilOpacity()),
                '--home-hero-eyebrow-color' => $this->normalizeCssColor($homepage?->getHeroEyebrowColor()),
                '--home-hero-title-color' => $this->normalizeCssColor($homepage?->getHeroTitleColor()),
                '--home-hero-baseline-color' => $this->normalizeCssColor($homepage?->getHeroBaselineColor()),
                '--home-hero-title-size' => $this->normalizeCssSize($homepage?->getHeroTitleFontSize()),
                '--home-hero-baseline-size' => $this->normalizeCssSize($homepage?->getHeroBaselineFontSize()),
                '--home-hero-title-stroke-color' => $this->normalizeCssColor($homepage?->getHeroTitleStrokeColor()),
                '--home-hero-title-stroke-width' => $this->normalizeCssSize($homepage?->getHeroTitleStrokeWidth()),
                '--home-hero-title-stroke-opacity' => $this->normalizeOpacity($homepage?->getHeroTitleStrokeOpacity()),
                '--home-hero-title-stroke-opacity-percent' => $this->normalizeOpacityPercent($homepage?->getHeroTitleStrokeOpacity()),
                '--home-hero-search-background' => $this->normalizeCssColor($homepage?->getHeroSearchBackgroundColor()),
                '--home-hero-search-border' => $this->normalizeCssColor($homepage?->getHeroSearchBorderColor()),
                '--home-hero-search-text' => $this->normalizeCssColor($homepage?->getHeroSearchTextColor()),
                '--home-hero-search-placeholder' => $this->normalizeCssColor($homepage?->getHeroSearchPlaceholderColor()),
                '--home-hero-search-button-color' => $this->normalizeCssColor($homepage?->getHeroSearchButtonColor()),
                '--home-hero-search-button-background' => $this->normalizeCssColor($homepage?->getHeroSearchButtonBackgroundColor()),
                '--home-hero-primary-cta-background' => $this->normalizeCssColor($homepage?->getHeroPrimaryCtaBackgroundColor()),
                '--home-hero-primary-cta-color' => $this->normalizeCssColor($homepage?->getHeroPrimaryCtaTextColor()),
                '--home-hero-themes-gap' => $this->normalizeCssSize($homepage?->getHeroThemesGap(), true),
                '--home-hero-theme-padding' => $this->normalizeCssSize($homepage?->getHeroThemeButtonPadding(), true),
                '--home-hero-theme-radius' => $this->normalizeCssSize($homepage?->getHeroThemeButtonRadius()),
                '--home-hero-theme-label-color' => $this->normalizeCssColor($homepage?->getHeroThemeLabelColor()),
                '--home-hero-theme-icon-background' => $this->normalizeCssColor($homepage?->getHeroThemeIconBackgroundColor()),
                '--home-hero-theme-icon-background-opacity' => $this->normalizeOpacity($homepage?->getHeroThemeIconBackgroundOpacity()),
                '--home-hero-theme-icon-padding' => $this->normalizeCssSize($homepage?->getHeroThemeIconPadding(), true),
                '--home-hero-theme-icon-margin' => $this->normalizeCssSize($homepage?->getHeroThemeIconMargin(), true),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        ];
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

    private function normalizeCssColor(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^(?:rgb|rgba|hsl|hsla)\([\d\s.,%+-]+\)$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^var\(--[a-zA-Z0-9-]+\)$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^[a-zA-Z]+$/', $value) === 1) {
            return strtolower($value);
        }

        return null;
    }

    private function normalizeCssSize(?string $value, bool $allowCompound = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $pattern = $allowCompound
            ? '/^[\d\s.,%()+\-\/a-zA-Z]+$|^var\(--[a-zA-Z0-9-]+\)$/'
            : '/^[\d.,%()+\-\/a-zA-Z]+$|^var\(--[a-zA-Z0-9-]+\)$/';

        return preg_match($pattern, $value) === 1 ? $value : null;
    }

    private function normalizeOpacity(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(str_replace(',', '.', $value));
        if ($value === '') {
            return null;
        }

        if (str_ends_with($value, '%')) {
            $number = (float) rtrim($value, '%');
            if ($number < 0 || $number > 100) {
                return null;
            }

            return (string) round($number / 100, 3);
        }

        if (!is_numeric($value)) {
            return null;
        }

        $number = (float) $value;
        if ($number < 0 || $number > 1) {
            return null;
        }

        return (string) round($number, 3);
    }

    private function normalizeOpacityPercent(?string $value): ?string
    {
        $opacity = $this->normalizeOpacity($value);
        if ($opacity === null) {
            return null;
        }

        return sprintf('%d%%', (int) round(((float) $opacity) * 100));
    }

    private function normalizeHeroBackgroundImage(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '/')) {
            return sprintf("url('%s')", $value);
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            return sprintf("url('%s')", $value);
        }

        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/', $value) === 1) {
            return sprintf("url('/uploads/content/%s')", $value);
        }

        return null;
    }

    private function buildHeroGradient(?HomepageContent $homepage): ?string
    {
        if (!$homepage?->isHeroBackgroundUseGradient()) {
            return null;
        }

        $from = $this->normalizeCssColor($homepage->getHeroBackgroundGradientFromColor());
        $to = $this->normalizeCssColor($homepage->getHeroBackgroundGradientToColor());
        if ($from === null || $to === null) {
            return null;
        }

        $angle = $this->normalizeCssSize($homepage->getHeroBackgroundGradientAngle()) ?? '135deg';
        $via = $this->normalizeCssColor($homepage->getHeroBackgroundGradientViaColor());

        if ($via !== null) {
            return sprintf('linear-gradient(%s, %s 0%%, %s 52%%, %s 100%%)', $angle, $from, $via, $to);
        }

        return sprintf('linear-gradient(%s, %s 0%%, %s 100%%)', $angle, $from, $to);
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
            'items' => $items,
        ];

        return $viewModel;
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

    /** @return list<array{title: string, url: string, label: string, icon: string, color: string, accent: string}> */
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
                'color' => $theme->getStoredColorHex() ?? $fallbackColors[$index % \count($fallbackColors)],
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
                'accent' => $fallbackAccents[$index % \count($fallbackAccents)],
            ];
        }

        return $items;
    }
}
