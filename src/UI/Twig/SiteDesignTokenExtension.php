<?php

declare(strict_types=1);

namespace App\UI\Twig;

use App\Application\Content\Service\SiteDesignTokenService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class SiteDesignTokenExtension extends AbstractExtension
{
    public function __construct(private readonly SiteDesignTokenService $siteDesignTokenService)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('app_site_design_styles', [$this, 'getSiteDesignStyles']),
            new TwigFunction('theme_icon_ink', [$this, 'themeIconInk']),
        ];
    }

    /** @return array<string, string> */
    public function getSiteDesignStyles(): array
    {
        return $this->siteDesignTokenService->buildGlobalStyles();
    }

    public function themeIconInk(?string $color): string
    {
        if (!preg_match('/^#[a-f0-9]{6}$/i', $color ?? '')) {
            return '#fff';
        }

        [$red, $green, $blue] = array_map(static function (string $hex): float {
            $channel = hexdec($hex) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return $red * 0.2126 + $green * 0.7152 + $blue * 0.0722 >= 0.179 ? '#000' : '#fff';
    }
}
