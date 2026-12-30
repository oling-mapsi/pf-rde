<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Content\Entity\News;
use App\Domain\Content\Entity\Page;
use App\Infrastructure\Repository\NewsRepository;
use App\Infrastructure\Repository\PageRepository;
use App\Infrastructure\Repository\TaxonomyTermRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '', name: 'app_content_')]
final class ContentController extends AbstractController
{
    #[Route('/actualites', name: 'news_index', methods: ['GET'])]
    public function newsIndex(NewsRepository $newsRepository, PageRepository $pageRepository): Response
    {
        $news = $newsRepository->findBy(['status' => 'published'], ['publishedAt' => 'DESC'], 30);

        return $this->render('public/news/index.html.twig', [
            'page' => $pageRepository->findOneBy(['slug' => Page::NEWS_SLUG, 'status' => 'published']),
            'news' => $news,
            'newsPreviewImages' => $this->buildNewsPreviewImages($news),
        ]);
    }

    #[Route('/actualites/{slug}', name: 'news_show', methods: ['GET'])]
    public function newsShow(string $slug, NewsRepository $newsRepository): Response
    {
        $article = $newsRepository->findOneBy(['slug' => $slug, 'status' => 'published']);
        if ($article === null) {
            throw $this->createNotFoundException('Actualité introuvable.');
        }

        return $this->render('public/news/show.html.twig', [
            'article' => $article,
        ]);
    }

    #[Route('/pages/{slug}', name: 'page_show', methods: ['GET'])]
    public function pageShow(string $slug, PageRepository $pageRepository): Response
    {
        $page = $pageRepository->findOneBy(['slug' => $slug, 'status' => 'published']);
        if ($page === null) {
            throw $this->createNotFoundException('Page introuvable.');
        }
        if ($slug === Page::NEWS_SLUG) {
            return $this->redirectToRoute('app_content_news_index', status: Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('public/page/show.html.twig', [
            'page' => $page,
        ]);
    }

    #[Route('/thematiques', name: 'themes', methods: ['GET'])]
    public function themes(TaxonomyTermRepository $taxonomy): Response
    {
        return $this->render('public/page/themes.html.twig', ['themes' => $taxonomy->findActiveMapThemes()]);
    }

    #[Route('/sig-innova', name: 'sig_innova', methods: ['GET'])]
    public function sigInnova(PageRepository $pageRepository): Response
    {
        return $this->render('public/page/show.html.twig', [
            'page' => $pageRepository->findOneBy(['slug' => 'sig-innova', 'status' => 'published']),
            'fallbackTitle' => 'SIG-Innova',
        ]);
    }

    #[Route('/partenaires', name: 'partners_hub', methods: ['GET'])]
    public function partnersHub(PageRepository $pageRepository): Response
    {
        return $this->render('public/page/show.html.twig', [
            'page' => $pageRepository->findOneBy(['slug' => 'partenaires', 'status' => 'published']),
            'fallbackTitle' => 'Partenaires',
        ]);
    }

    #[Route('/mentions-legales', name: 'legal_mentions', methods: ['GET'])]
    public function legalMentions(PageRepository $pageRepository): Response
    {
        $page = $pageRepository->findOneBy(['slug' => 'mentions-legales', 'status' => 'published']);

        return $this->render('public/page/show.html.twig', [
            'page' => $page,
            'fallbackTitle' => 'Mentions légales',
        ]);
    }

    #[Route('/politique-confidentialite', name: 'legal_privacy', methods: ['GET'])]
    public function privacy(PageRepository $pageRepository): Response
    {
        $page = $pageRepository->findOneBy(['slug' => 'politique-confidentialite', 'status' => 'published']);

        return $this->render('public/page/show.html.twig', [
            'page' => $page,
            'fallbackTitle' => 'Politique de confidentialité',
        ]);
    }

    #[Route('/cookies', name: 'legal_cookies', methods: ['GET'])]
    public function cookies(PageRepository $pageRepository): Response
    {
        $page = $pageRepository->findOneBy(['slug' => 'politique-cookies', 'status' => 'published']);

        return $this->render('public/page/show.html.twig', [
            'page' => $page,
            'fallbackTitle' => 'Politique de cookies',
        ]);
    }

    #[Route('/accessibilite', name: 'legal_accessibility', methods: ['GET'])]
    public function accessibility(PageRepository $pageRepository): Response
    {
        $page = $pageRepository->findOneBy(['slug' => 'declaration-accessibilite', 'status' => 'published']);

        return $this->render('public/page/show.html.twig', [
            'page' => $page,
            'fallbackTitle' => 'Accessibilité',
        ]);
    }

    /**
     * @param list<News> $news
     *
     * @return array<string, string>
     */
    private function buildNewsPreviewImages(array $news): array
    {
        $images = [];

        foreach ($news as $article) {
            $images[$article->getSlug()] = $this->resolveNewsPreviewImage($article);
        }

        return $images;
    }

    private function resolveNewsPreviewImage(News $article): string
    {
        $coverImagePath = $article->getCoverImagePath();
        if (is_string($coverImagePath) && $coverImagePath !== '') {
            return $coverImagePath;
        }

        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $article->getBody(), $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    #[Route('/partenaires-financeurs', name: 'partners', methods: ['GET'])]
    public function partners(): Response
    {
        return $this->render('public/page/partners.html.twig');
    }
}
