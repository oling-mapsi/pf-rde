<?php

declare(strict_types=1);

namespace App\Tests\Application\Content;

use App\Application\Content\Service\HomepageHeroConfigurationService;
use App\Domain\Content\Entity\HomepageContent;
use PHPUnit\Framework\TestCase;

final class HomepageHeroConfigurationServiceTest extends TestCase
{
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
