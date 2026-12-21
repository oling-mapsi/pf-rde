<?php

declare(strict_types=1);

namespace App\Tests\Application\Content;

use App\Application\Content\Service\HomepageHeroConfigurationService;
use App\Domain\Content\Entity\HomepageContent;
use PHPUnit\Framework\TestCase;

final class HomepageHeroConfigurationServiceTest extends TestCase
{
    public function testPanoramaKeepsHistoricalSettingsAndSupportsIndependentPhotos(): void
    {
        $homepage = (new HomepageContent())
            ->setHeroTitle('Bienvenue Portail SIG de Routes de Guadeloupe')
            ->setSearchIntro(null)
            ->setHeroBackgroundImagePath('ancien-fond.jpg')
            ->setHeroStyleConfig(['themePanelBlur' => '8px']);
        $service = new HomepageHeroConfigurationService();

        self::assertSame('panorama', $service->composition($homepage));
        self::assertSame('Bienvenue sur le portail SIG de Routes de Guadeloupe', $service->panoramaTitle($homepage));
        self::assertSame(HomepageHeroConfigurationService::EYEBROW, $service->panoramaEyebrow($homepage));

        $service->apply($homepage, [
            'name' => 'Accueil',
            'heroTitle' => 'Titre contrôlé',
            'composition' => 'panorama',
            'panorama' => [
                'primaryImage' => 'photo-principale.webp',
                'secondaryImage' => '/images/photo-secondaire.webp',
                'secondaryPosition' => '30% 65%',
                'cutAngle' => '19.5',
                'themeColumnsMobile' => 1,
            ],
        ]);

        $photos = $service->panoramaSettings($homepage);
        $styles = $service->buildPanoramaStyles($homepage);
        self::assertSame('ancien-fond.jpg', $homepage->getHeroBackgroundImagePath());
        self::assertSame('8px', $homepage->getHeroStyleConfig()['themePanelBlur']);
        self::assertSame('/uploads/content/photo-principale.webp', $service->panoramaImageUrl($photos['primaryImage']));
        self::assertSame('/images/photo-secondaire.webp', $service->panoramaImageUrl($photos['secondaryImage']));
        self::assertSame('30% 65%', $styles['--panorama-secondary-position']);
        self::assertSame('19.5deg', $styles['--panorama-cut-angle']);
        self::assertSame('1', $styles['--panorama-theme-columns-mobile']);
        self::assertNull($service->panoramaEyebrow($homepage));
    }

    public function testPanoramaRejectsAnUnusablePhotoSplit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new HomepageHeroConfigurationService())->apply(new HomepageContent(), [
            'name' => 'Accueil',
            'heroTitle' => 'Titre contrôlé',
            'composition' => 'panorama',
            'panorama' => ['editorialShare' => '55', 'secondaryShare' => '35'],
        ]);
    }

    public function testAppliesValidatedSettingsWithoutForcingPublication(): void
    {
        $homepage = (new HomepageContent())->setStatus('draft');
        $service = new HomepageHeroConfigurationService();

        $service->apply($homepage, [
            'name' => 'Accueil',
            'heroTitle' => 'Titre contrôlé',
            'heroTitleFontSize' => '48px',
            'heroTitleStrokeWidth' => '8px',
            'heroStyle' => [
                'textPanelBlur' => '15px',
                'themePanelEnabled' => '1',
                'themePanelBlur' => '0px',
            ],
        ]);

        self::assertSame('draft', $homepage->getStatus());
        self::assertSame('15px', $homepage->getHeroStyleConfig()['textPanelBlur']);
        self::assertTrue($homepage->getHeroStyleConfig()['themePanelEnabled']);
        self::assertSame('0px', $service->buildStyles($homepage)['--home-hero-theme-panel-blur']);
        self::assertSame('48px', $service->buildStyles($homepage)['--home-hero-title-size']);
        self::assertSame('8px', $service->buildStyles($homepage)['--home-hero-title-stroke-width']);
    }

    public function testRejectsBlurAboveConfiguredBoundary(): void
    {
        $homepage = new HomepageContent();
        $service = new HomepageHeroConfigurationService();

        $this->expectException(\InvalidArgumentException::class);
        $service->apply($homepage, [
            'name' => 'Accueil',
            'heroTitle' => 'Titre contrôlé',
            'heroStyle' => ['textPanelBlur' => '16px'],
        ]);
    }

    public function testRejectsThemePanelBlurAboveConfiguredBoundary(): void
    {
        $homepage = new HomepageContent();
        $service = new HomepageHeroConfigurationService();

        $this->expectException(\InvalidArgumentException::class);
        $service->apply($homepage, [
            'name' => 'Accueil',
            'heroTitle' => 'Titre contrôlé',
            'heroStyle' => ['themePanelBlur' => '16px'],
        ]);
    }
}
