<?php

declare(strict_types=1);

namespace App\Application\Content\Service;

use App\Domain\Content\Entity\HomepageContent;

final class HomepageHeroConfigurationService
{
    /** @var array<string, bool|int|string> */
    private const DEFAULTS = [
        'backgroundPosition' => 'center top',
        'backgroundPositionMobile' => '54% center',
        'backgroundSize' => 'cover',
        'textPanelEnabled' => true,
        'textPanelColor' => 'var(--color-text-heading)',
        'textPanelOpacity' => '0.12',
        'textPanelBlur' => '4px',
        'textPanelRadius' => 'var(--radius-sm)',
        'textPanelBorderColor' => 'transparent',
        'textPanelBorderWidth' => '0px',
        'textPanelMaxWidth' => '100%',
        'textPanelPaddingX' => '0.5em',
        'textPanelPaddingY' => '0.25em',
        'titleWeight' => '800',
        'titleLineHeight' => '1.06',
        'titleAlign' => 'center',
        'titleMaxWidth' => '100%',
        'titleSizeMobile' => 'clamp(2rem, 9.6vw, 2.35rem)',
        'baselineWeight' => '400',
        'baselineLineHeight' => '1.5',
        'baselineAlign' => 'center',
        'baselineMaxWidth' => '74ch',
        'baselineSizeMobile' => '1rem',
        'heroMinHeight' => 'auto',
        'containerMaxWidth' => '100%',
        'contentMaxWidth' => '100%',
        'contentGap' => 'var(--spacing-2)',
        'paddingTop' => '40px',
        'paddingBottom' => 'var(--spacing-5)',
        'searchEnabled' => true,
        'searchRadius' => '999px',
        'searchMaxWidth' => '62.56rem',
        'searchMarginTop' => '0px',
        'ctaEnabled' => true,
        'ctaRadius' => '999px',
        'ctaBorderColor' => 'transparent',
        'ctaBorderWidth' => '0px',
        'ctaFontWeight' => '800',
        'themesEnabled' => true,
        'themesVisibleDesktop' => true,
        'themesVisibleMobile' => false,
        'themesDisplayLimit' => 0,
        'themesGapMobile' => '1rem 1.2rem',
        'themePanelEnabled' => false,
        'themePanelBlur' => '3px',
        'themeLabelFontSize' => 'clamp(0.8rem, 0.9vw, 1rem)',
        'themeLabelFontWeight' => '800',
        'themeBorderColor' => 'transparent',
        'themeBorderWidth' => '0px',
    ];

    /** @return array<string, bool|int|string|null> */
    public function effectiveSettings(?HomepageContent $homepage): array
    {
        if (!$homepage instanceof HomepageContent) {
            return self::DEFAULTS;
        }

        return array_replace(self::DEFAULTS, array_intersect_key($homepage->getHeroStyleConfig(), self::DEFAULTS));
    }

    /** @param array<string, mixed> $input */
    public function apply(HomepageContent $homepage, array $input): void
    {
        $homepage
            ->setName($this->requiredText($input['name'] ?? null, 'Nom interne', 120))
            ->setHeroTitle($this->requiredText($input['heroTitle'] ?? null, 'Titre', 255))
            ->setSearchIntro($this->optionalText($input['searchIntro'] ?? null, 180))
            ->setHeroBaseline($this->optionalText($input['heroBaseline'] ?? null, 5000))
            ->setSearchPlaceholder($this->optionalText($input['searchPlaceholder'] ?? null, 180))
            ->setPrimaryCtaLabel($this->optionalText($input['primaryCtaLabel'] ?? null, 180))
            ->setPrimaryCtaUrl($this->normalizeUrl($input['primaryCtaUrl'] ?? null))
            ->setHeroBackgroundImagePath($this->normalizeImagePath($input['heroBackgroundImagePath'] ?? null))
            ->setHeroBackgroundColor($this->normalizeColor($input['heroBackgroundColor'] ?? null))
            ->setHeroBackgroundUseGradient($this->normalizeBoolean($input['heroBackgroundUseGradient'] ?? false))
            ->setHeroBackgroundGradientFromColor($this->normalizeColor($input['heroBackgroundGradientFromColor'] ?? null))
            ->setHeroBackgroundGradientViaColor($this->normalizeColor($input['heroBackgroundGradientViaColor'] ?? null))
            ->setHeroBackgroundGradientToColor($this->normalizeColor($input['heroBackgroundGradientToColor'] ?? null))
            ->setHeroBackgroundGradientAngle($this->normalizeSize($input['heroBackgroundGradientAngle'] ?? null))
            ->setHeroDarkOverlayOpacity($this->normalizeOpacity($input['heroDarkOverlayOpacity'] ?? $homepage->getHeroDarkOverlayOpacity()))
            ->setHeroWhiteVeilOpacity($this->normalizeOpacity($input['heroWhiteVeilOpacity'] ?? $homepage->getHeroWhiteVeilOpacity()))
            ->setHeroEyebrowColor($this->normalizeColor($input['heroEyebrowColor'] ?? null))
            ->setHeroTitleColor($this->normalizeColor($input['heroTitleColor'] ?? null))
            ->setHeroBaselineColor($this->normalizeColor($input['heroBaselineColor'] ?? null))
            ->setHeroTitleFontSize($this->normalizeSize($input['heroTitleFontSize'] ?? null))
            ->setHeroBaselineFontSize($this->normalizeSize($input['heroBaselineFontSize'] ?? null))
            ->setHeroTitleStrokeEnabled($this->normalizeBoolean($input['heroTitleStrokeEnabled'] ?? true))
            ->setHeroTitleStrokeColor($this->normalizeColor($input['heroTitleStrokeColor'] ?? null))
            ->setHeroTitleStrokeWidth($this->normalizePixelRange($input['heroTitleStrokeWidth'] ?? null, 0, 8))
            ->setHeroTitleStrokeOpacity($this->normalizeOpacity($input['heroTitleStrokeOpacity'] ?? null))
            ->setHeroSearchBackgroundColor($this->normalizeColor($input['heroSearchBackgroundColor'] ?? $homepage->getHeroSearchBackgroundColor()))
            ->setHeroSearchTextColor($this->normalizeColor($input['heroSearchTextColor'] ?? $homepage->getHeroSearchTextColor()))
            ->setHeroSearchPlaceholderColor($this->normalizeColor($input['heroSearchPlaceholderColor'] ?? $homepage->getHeroSearchPlaceholderColor()))
            ->setHeroSearchButtonColor($this->normalizeColor($input['heroSearchButtonColor'] ?? $homepage->getHeroSearchButtonColor()))
            ->setHeroSearchButtonBackgroundColor($this->normalizeColor($input['heroSearchButtonBackgroundColor'] ?? $homepage->getHeroSearchButtonBackgroundColor()))
            ->setHeroSearchBorderColor($this->normalizeColor($input['heroSearchBorderColor'] ?? $homepage->getHeroSearchBorderColor()))
            ->setHeroPrimaryCtaTextColor($this->normalizeColor($input['heroPrimaryCtaTextColor'] ?? $homepage->getHeroPrimaryCtaTextColor()))
            ->setHeroPrimaryCtaBackgroundColor($this->normalizeColor($input['heroPrimaryCtaBackgroundColor'] ?? $homepage->getHeroPrimaryCtaBackgroundColor()))
            ->setHeroThemesGap($this->normalizeSize($input['heroThemesGap'] ?? $homepage->getHeroThemesGap(), true))
            ->setHeroThemeButtonRadius($this->normalizeSize($input['heroThemeButtonRadius'] ?? $homepage->getHeroThemeButtonRadius()))
            ->setHeroThemeButtonPadding($this->normalizeSize($input['heroThemeButtonPadding'] ?? $homepage->getHeroThemeButtonPadding(), true))
            ->setHeroThemeLabelColor($this->normalizeColor($input['heroThemeLabelColor'] ?? $homepage->getHeroThemeLabelColor()))
            ->setHeroThemeIconBackgroundColor($this->normalizeColor($input['heroThemeIconBackgroundColor'] ?? $homepage->getHeroThemeIconBackgroundColor()))
            ->setHeroThemeIconBackgroundOpacity($this->normalizeOpacity($input['heroThemeIconBackgroundOpacity'] ?? $homepage->getHeroThemeIconBackgroundOpacity()))
            ->setHeroThemeIconPadding($this->normalizeSize($input['heroThemeIconPadding'] ?? $homepage->getHeroThemeIconPadding(), true))
            ->setHeroThemeIconMargin($this->normalizeSize($input['heroThemeIconMargin'] ?? $homepage->getHeroThemeIconMargin(), true));

        $styles = is_array($input['heroStyle'] ?? null) ? $input['heroStyle'] : $homepage->getHeroStyleConfig();
        $homepage->setHeroStyleConfig($this->normalizeAdvancedSettings($styles));

        $status = (string) ($input['status'] ?? $homepage->getStatus());
        if (!\in_array($status, ['draft', 'published', 'archived'], true)) {
            throw new \InvalidArgumentException('Le statut de publication est invalide.');
        }
        $homepage->setStatus($status);
        if ($status === 'published' && $homepage->getPublishedAt() === null) {
            $homepage->setPublishedAt(new \DateTimeImmutable());
        }
    }

    /** @return array<string, string> */
    public function buildStyles(?HomepageContent $homepage): array
    {
        $settings = $this->effectiveSettings($homepage);
        $styles = [
            '--home-hero-background-image' => $this->normalizeHeroBackgroundImage($homepage?->getHeroBackgroundImagePath()) ?? 'none',
            '--home-hero-background-base' => $this->normalizeColor($homepage?->getHeroBackgroundColor()),
            '--home-hero-background-gradient' => $this->buildGradient($homepage),
            '--home-hero-dark-overlay-opacity' => $this->normalizeOpacity($homepage?->getHeroDarkOverlayOpacity()),
            '--home-hero-white-veil-opacity' => $this->normalizeOpacity($homepage?->getHeroWhiteVeilOpacity()),
            '--home-hero-eyebrow-color' => $this->normalizeColor($homepage?->getHeroEyebrowColor()),
            '--home-hero-title-color' => $this->normalizeColor($homepage?->getHeroTitleColor()),
            '--home-hero-baseline-color' => $this->normalizeColor($homepage?->getHeroBaselineColor()),
            '--home-hero-title-size' => $this->normalizeSize($homepage?->getHeroTitleFontSize()),
            '--home-hero-baseline-size' => $this->normalizeSize($homepage?->getHeroBaselineFontSize()),
            '--home-hero-title-stroke-color' => $this->normalizeColor($homepage?->getHeroTitleStrokeColor()),
            '--home-hero-title-stroke-width' => $this->normalizePixelRange($homepage?->getHeroTitleStrokeWidth(), 0, 8),
            '--home-hero-title-stroke-opacity-percent' => $this->opacityPercent($homepage?->getHeroTitleStrokeOpacity()),
            '--home-hero-search-background' => $this->normalizeColor($homepage?->getHeroSearchBackgroundColor()),
            '--home-hero-search-border' => $this->normalizeColor($homepage?->getHeroSearchBorderColor()),
            '--home-hero-search-text' => $this->normalizeColor($homepage?->getHeroSearchTextColor()),
            '--home-hero-search-placeholder' => $this->normalizeColor($homepage?->getHeroSearchPlaceholderColor()),
            '--home-hero-search-button-color' => $this->normalizeColor($homepage?->getHeroSearchButtonColor()),
            '--home-hero-search-button-background' => $this->normalizeColor($homepage?->getHeroSearchButtonBackgroundColor()),
            '--home-hero-primary-cta-background' => $this->normalizeColor($homepage?->getHeroPrimaryCtaBackgroundColor()),
            '--home-hero-primary-cta-color' => $this->normalizeColor($homepage?->getHeroPrimaryCtaTextColor()),
            '--home-hero-themes-gap' => $this->normalizeSize($homepage?->getHeroThemesGap(), true),
            '--home-hero-theme-padding' => $this->normalizeSize($homepage?->getHeroThemeButtonPadding(), true),
            '--home-hero-theme-radius' => $this->normalizeSize($homepage?->getHeroThemeButtonRadius()),
            '--home-hero-theme-label-color' => $this->normalizeColor($homepage?->getHeroThemeLabelColor()),
            '--home-hero-theme-panel-background' => $this->normalizeColor($homepage?->getHeroThemeIconBackgroundColor()),
            '--home-hero-theme-panel-opacity' => $this->normalizeOpacity($homepage?->getHeroThemeIconBackgroundOpacity()),
            '--home-hero-theme-icon-padding' => $this->normalizeSize($homepage?->getHeroThemeIconPadding(), true),
            '--home-hero-theme-icon-margin' => $this->normalizeSize($homepage?->getHeroThemeIconMargin(), true),
        ];

        $advancedMap = [
            'backgroundPosition' => '--home-hero-background-position',
            'backgroundPositionMobile' => '--home-hero-background-position-mobile',
            'backgroundSize' => '--home-hero-background-size',
            'textPanelColor' => '--home-hero-text-panel-color',
            'textPanelOpacity' => '--home-hero-text-panel-opacity',
            'textPanelBlur' => '--home-hero-text-panel-blur',
            'textPanelRadius' => '--home-hero-text-panel-radius',
            'textPanelBorderColor' => '--home-hero-text-panel-border-color',
            'textPanelBorderWidth' => '--home-hero-text-panel-border-width',
            'textPanelMaxWidth' => '--home-hero-text-panel-max-width',
            'textPanelPaddingX' => '--home-hero-text-panel-padding-x',
            'textPanelPaddingY' => '--home-hero-text-panel-padding-y',
            'titleWeight' => '--home-hero-title-weight',
            'titleLineHeight' => '--home-hero-title-line-height',
            'titleAlign' => '--home-hero-title-align',
            'titleMaxWidth' => '--home-hero-title-max-width',
            'titleSizeMobile' => '--home-hero-title-size-mobile',
            'baselineWeight' => '--home-hero-baseline-weight',
            'baselineLineHeight' => '--home-hero-baseline-line-height',
            'baselineAlign' => '--home-hero-baseline-align',
            'baselineMaxWidth' => '--home-hero-baseline-max-width',
            'baselineSizeMobile' => '--home-hero-baseline-size-mobile',
            'heroMinHeight' => '--home-hero-min-height',
            'containerMaxWidth' => '--home-hero-container-max-width',
            'contentMaxWidth' => '--home-hero-content-max-width',
            'contentGap' => '--home-hero-content-gap',
            'paddingTop' => '--home-hero-padding-top',
            'paddingBottom' => '--home-hero-padding-bottom',
            'searchRadius' => '--home-hero-search-radius',
            'searchMaxWidth' => '--home-hero-search-max-width',
            'searchMarginTop' => '--home-hero-search-margin-top',
            'ctaRadius' => '--home-hero-cta-radius',
            'ctaBorderColor' => '--home-hero-cta-border-color',
            'ctaBorderWidth' => '--home-hero-cta-border-width',
            'ctaFontWeight' => '--home-hero-cta-font-weight',
            'themesGapMobile' => '--home-hero-themes-gap-mobile',
            'themePanelBlur' => '--home-hero-theme-panel-blur',
            'themeLabelFontSize' => '--home-hero-theme-label-size',
            'themeLabelFontWeight' => '--home-hero-theme-label-weight',
            'themeBorderColor' => '--home-hero-theme-border-color',
            'themeBorderWidth' => '--home-hero-theme-border-width',
        ];
        foreach ($advancedMap as $key => $cssName) {
            $styles[$cssName] = (string) $settings[$key];
        }

        return array_filter($styles, static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function normalizeAdvancedSettings(array $input): array
    {
        $settings = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = $input[$key] ?? $default;
            $settings[$key] = match ($key) {
                'textPanelEnabled', 'searchEnabled', 'ctaEnabled', 'themesEnabled', 'themesVisibleDesktop', 'themesVisibleMobile', 'themePanelEnabled' => $this->normalizeBoolean($value),
                'themesDisplayLimit' => $this->normalizeInteger($value, 0, 20),
                'textPanelColor', 'textPanelBorderColor', 'ctaBorderColor', 'themeBorderColor' => $this->normalizeColorRequired($value, $key),
                'textPanelOpacity' => $this->normalizeOpacityRequired($value, $key),
                'textPanelBlur', 'themePanelBlur' => $this->normalizePixelRangeRequired($value, 0, 15, $key),
                'textPanelBorderWidth', 'ctaBorderWidth', 'themeBorderWidth' => $this->normalizePixelRangeRequired($value, 0, 8, $key),
                'backgroundSize' => $this->normalizeChoice($value, ['cover', 'contain', 'auto'], $key),
                'titleAlign', 'baselineAlign' => $this->normalizeChoice($value, ['left', 'center', 'right'], $key),
                'titleWeight', 'baselineWeight', 'ctaFontWeight', 'themeLabelFontWeight' => $this->normalizeChoice((string) $value, ['400', '500', '600', '700', '800', '900'], $key),
                'titleLineHeight', 'baselineLineHeight' => $this->normalizeDecimalRange($value, 0.8, 2.5, $key),
                default => $this->normalizeSizeRequired($value, true, $key),
            };
        }

        return $settings;
    }

    private function requiredText(mixed $value, string $label, int $max): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new \InvalidArgumentException(sprintf('%s est obligatoire.', $label));
        }
        if (mb_strlen($value) > $max) {
            throw new \InvalidArgumentException(sprintf('%s dépasse %d caractères.', $label, $max));
        }

        return $value;
    }

    private function optionalText(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new \InvalidArgumentException(sprintf('Une valeur dépasse %d caractères.', $max));
        }

        return $value;
    }

    private function normalizeBoolean(mixed $value): bool
    {
        return \in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    private function normalizeInteger(mixed $value, int $min, int $max): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new \InvalidArgumentException('Une valeur entière est invalide.');
        }
        $number = (int) $value;
        if ($number < $min || $number > $max) {
            throw new \InvalidArgumentException(sprintf('La valeur doit être comprise entre %d et %d.', $min, $max));
        }

        return $number;
    }

    private function normalizeChoice(mixed $value, array $choices, string $key): string
    {
        $value = trim((string) $value);
        if (!\in_array($value, $choices, true)) {
            throw new \InvalidArgumentException(sprintf('La valeur %s est invalide.', $key));
        }

        return $value;
    }

    private function normalizeDecimalRange(mixed $value, float $min, float $max, string $key): string
    {
        $value = str_replace(',', '.', trim((string) $value));
        if (!is_numeric($value) || (float) $value < $min || (float) $value > $max) {
            throw new \InvalidArgumentException(sprintf('La valeur %s est hors limites.', $key));
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    private function normalizeColor(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^#[0-9a-fA-F]{3,8}$|^(?:rgb|rgba|hsl|hsla)\([\d\s.,%+\/-]+\)$|^var\(--[a-zA-Z0-9-]+\)$|^[a-zA-Z]+$/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('Couleur CSS invalide : %s.', $value));
        }

        return $value;
    }

    private function normalizeColorRequired(mixed $value, string $key): string
    {
        return $this->normalizeColor($value) ?? throw new \InvalidArgumentException(sprintf('La couleur %s est obligatoire.', $key));
    }

    private function normalizeSize(mixed $value, bool $compound = false): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (strpbrk($value, ';{}') !== false || (!$compound && str_contains($value, ' '))) {
            throw new \InvalidArgumentException(sprintf('Valeur CSS invalide : %s.', $value));
        }
        if (preg_match('/^[\d\s.,%()+\-\/a-zA-Z]+$|^var\(--[a-zA-Z0-9-]+\)$/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('Valeur CSS invalide : %s.', $value));
        }

        return $value;
    }

    private function normalizeSizeRequired(mixed $value, bool $compound, string $key): string
    {
        return $this->normalizeSize($value, $compound) ?? throw new \InvalidArgumentException(sprintf('La valeur %s est obligatoire.', $key));
    }

    private function normalizeOpacity(mixed $value): ?string
    {
        $value = trim(str_replace(',', '.', (string) $value));
        if ($value === '') {
            return null;
        }
        $number = str_ends_with($value, '%') ? (float) rtrim($value, '%') / 100 : (float) $value;
        if (!is_numeric(rtrim($value, '%')) || $number < 0 || $number > 1) {
            throw new \InvalidArgumentException('Une opacité doit être comprise entre 0 et 1 ou 0% et 100%.');
        }

        return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
    }

    private function normalizeOpacityRequired(mixed $value, string $key): string
    {
        return $this->normalizeOpacity($value) ?? throw new \InvalidArgumentException(sprintf('La valeur %s est obligatoire.', $key));
    }

    private function opacityPercent(mixed $value): ?string
    {
        $opacity = $this->normalizeOpacity($value);

        return $opacity === null ? null : sprintf('%d%%', (int) round((float) $opacity * 100));
    }

    private function normalizePixelRange(mixed $value, float $min, float $max): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^([\d]+(?:[.,]\d+)?)px$/', $value, $matches) !== 1) {
            throw new \InvalidArgumentException('Une valeur en pixels est attendue.');
        }
        $number = (float) str_replace(',', '.', $matches[1]);
        if ($number < $min || $number > $max) {
            throw new \InvalidArgumentException(sprintf('La valeur doit être comprise entre %s et %s px.', $min, $max));
        }

        return sprintf('%spx', rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.'));
    }

    private function normalizePixelRangeRequired(mixed $value, float $min, float $max, string $key): string
    {
        return $this->normalizePixelRange($value, $min, $max) ?? throw new \InvalidArgumentException(sprintf('La valeur %s est obligatoire.', $key));
    }

    private function normalizeUrl(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!str_starts_with($value, '/') && !str_starts_with($value, '#') && filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('URL du CTA invalide.');
        }

        return $value;
    }

    private function normalizeImagePath(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!str_starts_with($value, '/') && preg_match('#^https?://#i', $value) !== 1 && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/', $value) !== 1) {
            throw new \InvalidArgumentException('Chemin de l’image de fond invalide.');
        }

        return $value;
    }

    private function normalizeHeroBackgroundImage(?string $value): ?string
    {
        $value = $this->normalizeImagePath($value);
        if ($value === null) {
            return null;
        }

        return str_starts_with($value, '/') || preg_match('#^https?://#i', $value) === 1
            ? sprintf("url('%s')", $value)
            : sprintf("url('/uploads/content/%s')", $value);
    }

    private function buildGradient(?HomepageContent $homepage): ?string
    {
        if (!$homepage?->isHeroBackgroundUseGradient()) {
            return null;
        }
        $from = $this->normalizeColor($homepage->getHeroBackgroundGradientFromColor());
        $to = $this->normalizeColor($homepage->getHeroBackgroundGradientToColor());
        if ($from === null || $to === null) {
            return null;
        }
        $angle = $this->normalizeSize($homepage->getHeroBackgroundGradientAngle()) ?? '135deg';
        $via = $this->normalizeColor($homepage->getHeroBackgroundGradientViaColor());

        return $via === null
            ? sprintf('linear-gradient(%s, %s 0%%, %s 100%%)', $angle, $from, $to)
            : sprintf('linear-gradient(%s, %s 0%%, %s 52%%, %s 100%%)', $angle, $from, $via, $to);
    }
}
