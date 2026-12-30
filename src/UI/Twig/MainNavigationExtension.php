<?php

declare(strict_types=1);

namespace App\UI\Twig;

use App\Domain\Content\Entity\Page;
use App\Infrastructure\Repository\PageRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class MainNavigationExtension extends AbstractExtension
{
    public function __construct(private readonly PageRepository $pages)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('app_main_navigation', [$this, 'getNavigation'])];
    }

    /** @return array<string, string> */
    public function getNavigation(): array
    {
        $labels = Page::DEFAULT_NAVIGATION_LABELS;
        foreach ($this->pages->findBy(['slug' => array_keys($labels)]) as $page) {
            $labels[$page->getSlug()] = $page->getNavigationLabel();
        }

        return $labels;
    }
}
