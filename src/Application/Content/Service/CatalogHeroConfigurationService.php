<?php

declare(strict_types=1);

namespace App\Application\Content\Service;

use App\Domain\Content\Entity\HomepageContent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class CatalogHeroConfigurationService
{
    private const DEFAULTS = [
        'title' => 'Données et cartes',
        'introduction' => 'Consultez les cartes, téléchargez les données routières et accédez aux services SIG de Routes de Guadeloupe.',
        'image' => '/images/rdg-travaux-route.jpg',
        'placeholder' => 'Mot-clé ou commune…',
        'buttonLabel' => 'Rechercher',
        'backgroundMode' => 'transparent',
        'background' => '#F7F6F1',
        'titleColor' => '#0A1F39',
        'textColor' => '#37485E',
        'searchBackground' => '#FFFFFF',
        'buttonBackground' => '#0D5DA1',
        'buttonColor' => '#FFFFFF',
        'titleSize' => 68,
        'height' => 372,
        'padding' => 51,
        'photoShare' => 42,
        'angle' => 20,
        'radius' => 8,
        'photoX' => 50,
        'photoY' => 58,
        'searchHeight' => 68,
        'searchRadius' => 40,
        'searchGap' => 32,
    ];

    private const LENGTHS = ['title' => 110, 'introduction' => 420, 'placeholder' => 90, 'buttonLabel' => 24];
    private const COLORS = ['background', 'titleColor', 'textColor', 'searchBackground', 'buttonBackground', 'buttonColor'];

    public const RANGES = [
        'titleSize' => [36, 82],
        'height' => [260, 420],
        'padding' => [24, 68],
        'photoShare' => [30, 48],
        'angle' => [0, 27],
        'radius' => [0, 34],
        'photoX' => [0, 100],
        'photoY' => [0, 100],
        'searchHeight' => [48, 80],
        'searchRadius' => [4, 50],
        'searchGap' => [12, 48],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        private readonly HomepageHeroConfigurationService $homepageHeroConfiguration,
    ) {
    }

    /** @return array<string, string|int> */
    public function settings(?HomepageContent $homepage): array
    {
        $stored = $homepage?->getHeroStyleConfig()['catalogHero'] ?? [];

        return array_replace(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    /** @return array{title: string, introduction: string, image: string, placeholder: string, buttonLabel: string, styles: array<string, string>} */
    public function view(?HomepageContent $homepage): array
    {
        $settings = $this->settings($homepage);
        $styles = [];
        foreach ([...self::COLORS, ...array_keys(self::RANGES)] as $key) {
            $name = '--catalog-hero-'.strtolower(preg_replace('/[A-Z]/', '-$0', $key));
            $unit = match ($key) {
                'angle' => 'deg',
                'photoShare', 'photoX', 'photoY' => '%',
                default => isset(self::RANGES[$key]) ? 'px' : '',
            };
            $styles[$name] = $settings[$key].$unit;
        }

        if ($settings['backgroundMode'] === 'transparent') {
            $styles['--catalog-hero-background'] = 'transparent';
        }

        $homepageStyles = $this->homepageHeroConfiguration->buildPanoramaStyles($homepage);
        $styles['--catalog-hero-button-background'] = $homepageStyles['--panorama-search-button-background'];
        $styles['--catalog-hero-button-color'] = $homepageStyles['--panorama-search-button-color'];
        $styles['--catalog-hero-button-radius'] = $homepageStyles['--panorama-search-radius'];

        return [
            'title' => $settings['title'],
            'introduction' => $settings['introduction'],
            'image' => $settings['image'],
            'placeholder' => $settings['placeholder'],
            'buttonLabel' => $settings['buttonLabel'],
            'styles' => $styles,
        ];
    }

    public function apply(HomepageContent $homepage, array $input): void
    {
        $settings = [];
        foreach (self::LENGTHS as $field => $limit) {
            $text = trim(is_string($input[$field] ?? null) ? $input[$field] : '');
            if ($text === '' || mb_strlen($text) > $limit) {
                throw new \InvalidArgumentException('Vérifiez les textes du mini-héros et leur longueur.');
            }
            $settings[$field] = $text;
        }

        $image = is_string($input['image'] ?? null) ? trim($input['image']) : '';
        if (!preg_match('~^/(?:images|uploads/content)/[\pL\pN ._-]+\.(?:png|jpe?g|webp|gif)$~iuD', $image)
            || !is_file($this->projectDir.'/public'.$image)) {
            throw new \InvalidArgumentException('Sélectionnez une image disponible dans la médiathèque du portail.');
        }
        $settings['image'] = $image;

        foreach (self::COLORS as $field) {
            $color = $input[$field] ?? null;
            if (!is_string($color) || !preg_match('/^#[a-f0-9]{6}$/iD', $color)) {
                throw new \InvalidArgumentException('Choisissez des couleurs valides pour le mini-héros.');
            }
            $settings[$field] = $color;
        }
        $backgroundMode = $input['backgroundMode'] ?? $this->settings($homepage)['backgroundMode'];
        if (!in_array($backgroundMode, ['transparent', 'color'], true)) {
            throw new \InvalidArgumentException('Choisissez un fond valide pour le mini-héros.');
        }
        $settings['backgroundMode'] = $backgroundMode;

        foreach (self::RANGES as $field => [$min, $max]) {
            $value = filter_var($input[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            if ($value === false) {
                throw new \InvalidArgumentException('Vérifiez les bornes des dimensions et du cadrage.');
            }
            $settings[$field] = $value;
        }

        $config = $homepage->getHeroStyleConfig();
        $config['catalogHero'] = $settings;
        $homepage->setHeroStyleConfig($config);
    }
}
