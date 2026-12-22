<?php

declare(strict_types=1);

namespace App\UI\Api;

use App\Application\Access\Service\VisibilityScopeResolver;
use App\Application\Cartography\DTO\DataCatalogSearchCriteria;
use App\Application\Cartography\Service\DataCatalogService;
use App\Domain\Access\Entity\User;
use App\Domain\Access\Entity\UserFavorite;
use App\Infrastructure\Repository\UserFavoriteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/api/catalog', name: 'api_catalog_')]
final class DataCatalogApiController extends AbstractController
{
    public function __construct(private readonly VisibilityScopeResolver $visibilityScopeResolver)
    {
    }

    #[Route('/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(
        Request $request,
        DataCatalogService $catalogService,
        UserFavoriteRepository $favorites,
        CsrfTokenManagerInterface $csrfTokens,
    ): JsonResponse {
        $query = trim((string) $request->query->get('q', ''));
        if (mb_strlen($query) < 2) {
            return $this->json(['suggestions' => []]);
        }

        $baseCriteria = DataCatalogSearchCriteria::fromRequest($request);

        $criteria = new DataCatalogSearchCriteria(
            query: $query,
            themes: $baseCriteria->themes,
            types: $baseCriteria->types,
            categories: $baseCriteria->categories,
            page: 1,
            perPage: 8,
        );
        $user = $this->getUser();
        $catalog = $catalogService->search(
            $criteria,
            $this->visibilityScopeResolver->resolveForUser($user),
        );

        $kind = UserFavorite::KIND_DATA_SOURCE;
        $canFavorite = $user instanceof User && $this->isGranted('ROLE_USER');
        $favoriteSlugs = $canFavorite ? array_fill_keys($favorites->findResourceSlugsForUserAndKind($user, $kind), true) : [];
        $suggestions = [];
        foreach ($catalog['items'] as $item) {
            $source = $item['entity'];
            $slug = $source->getSlug();
            $url = $this->generateUrl('app_data_source_show', ['slug' => $slug]);
            $suggestion = [
                'title' => $source->getTitle(),
                'type' => $item['type'],
                'typeLabel' => $source->getSourceTypeLabel(),
                'theme' => $source->getTheme(),
                'url' => $url,
                'detailsUrl' => $url,
            ];
            if ($canFavorite) {
                $suggestion['favorite'] = [
                    'url' => $this->generateUrl('extranet_favorite_toggle', ['kind' => $kind, 'slug' => $slug]),
                    'csrf' => $csrfTokens->getToken(sprintf('favorite_toggle_%s_%s', $kind, $slug))->getValue(),
                    'active' => isset($favoriteSlugs[$slug]),
                ];
            }
            $suggestions[] = $suggestion;
        }

        return $this->json(['suggestions' => $suggestions])->setPrivate();
    }
}
