<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Application\Access\Service\VisibilityScopeResolver;
use App\Application\Cartography\DTO\DataCatalogSearchCriteria;
use App\Application\Cartography\Service\DataCatalogService;
use App\Application\Content\Service\CatalogHeroConfigurationService;
use App\Domain\Access\Entity\User;
use App\Domain\Access\Entity\UserFavorite;
use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\CatalogAttachment;
use App\Domain\Cartography\Entity\DatasetResource;
use App\Domain\Cartography\Entity\DataSource;
use App\Application\Interop\Sig\SigHealthcheckService;
use App\Infrastructure\Repository\CatalogAttachmentRepository;
use App\Infrastructure\Repository\DataSourceRepository;
use App\Infrastructure\Repository\HomepageContentRepository;
use App\Infrastructure\Repository\InteractiveMapRepository;
use App\Infrastructure\Repository\StaticMapRepository;
use App\Infrastructure\Repository\UserFavoriteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

final class CartographyController extends AbstractController
{
    public function __construct(
        private readonly VisibilityScopeResolver $visibilityScopeResolver,
        private readonly UserFavoriteRepository $favoriteRepository,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $portalUri,
    ) {}

    #[Route('/donnees-cartes', name: 'app_data_catalog', methods: ['GET'])]
    #[Route('/cartotheque', name: 'app_static_map_catalog', methods: ['GET'])]
    #[Route('/cartes-interactives', name: 'app_interactive_map_catalog', methods: ['GET'])]
    public function dataCatalog(
        Request $request,
        DataCatalogService $catalogService,
        CatalogHeroConfigurationService $heroConfiguration,
        HomepageContentRepository $homepages,
    ): Response
    {
        $criteria = DataCatalogSearchCriteria::fromRequest($request);
        $catalog = $catalogService->search(
            $criteria,
            $this->visibilityScopeResolver->resolveForUser($this->getUser()),
        );
        $favoriteSlugs = [];
        $currentUser = $this->getUser();
        if ($currentUser instanceof User && $this->isGranted('ROLE_USER')) {
            $favoriteSlugs = $this->favoriteRepository->findResourceSlugsForUserAndKind(
                $currentUser,
                UserFavorite::KIND_DATA_SOURCE,
            );
        }

        $query = $request->query->all();
        unset($query['partial'], $query['ajax'], $query['page'], $query['view'], $query['sort'], $query['direction']);
        $query['view'] = $criteria->view;
        if ($criteria->sort !== null) {
            $query['sort'] = $criteria->sort;
            $query['direction'] = $criteria->direction;
        }

        $viewData = [
            'catalog' => $catalog,
            'criteria' => $criteria,
            'favoriteSlugs' => $favoriteSlugs,
            'query' => $query,
        ];

        if ($request->isXmlHttpRequest() || $request->query->getBoolean('partial')) {
            if ($request->query->getBoolean('ajax')) {
                return new JsonResponse([
                    'html' => $this->renderView('public/catalog/_results.html.twig', $viewData),
                    'pagination' => $this->renderView('public/catalog/_pagination.html.twig', [
                        'catalog' => $catalog,
                        'query' => $query,
                        'position' => 'top',
                    ]),
                    'typeCounters' => $catalog['typeCounters'] ?? [],
                    'categoryCounters' => $catalog['categoryCounters'] ?? [],
                    'themeCounters' => $catalog['themeCounters'] ?? [],
                    'total' => $catalog['total'] ?? 0,
                    'page' => $catalog['page'] ?? 1,
                    'totalPages' => $catalog['totalPages'] ?? 1,
                ]);
            }

            return $this->render('public/catalog/_results.html.twig', $viewData);
        }

        $homepage = $homepages->findPublishedHomepage() ?? $homepages->findEditableHomepage();

        return $this->render('public/catalog/index.html.twig', $viewData + ['catalogHero' => $heroConfiguration->view($homepage)]);
    }

    #[Route('/donnees-cartes/source/{slug}', name: 'app_data_source_show', methods: ['GET'])]
    #[Route('/admin/catalogue/apercu/{slug}', name: 'admin_catalog_preview', methods: ['GET'])]
    public function dataSourceShow(
        string $slug,
        Request $request,
        DataSourceRepository $repository,
        CatalogAttachmentRepository $attachments,
    ): Response
    {
        $allowedScopes = $this->visibilityScopeResolver->resolveForUser($this->getUser());
        $preview = $request->attributes->get('_route') === 'admin_catalog_preview';
        if ($preview) {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }

        $source = $preview ? $repository->findOneBy(['slug' => $slug]) : $repository->findOnePublishedVisibleBySlug($slug, $allowedScopes);
        if ($source === null) {
            throw $this->createNotFoundException('Source de données introuvable.');
        }
        if ($preview) {
            $scopes = VisibilityScope::all();
            $allowedScopes = array_slice($scopes, 0, (int) array_search($source->getVisibilityScope(), $scopes, true) + 1);
        }

        $primaryAccess = $this->resolveSourcePrimaryAccess(
            $source,
            $allowedScopes,
            $request->getHost(),
        );

        $related = [];
        $interactiveMap = $source->getLinkedInteractiveMap();
        foreach ($attachments->findForEntry($source, $allowedScopes, $preview) as $attachment) {
            if ($attachment->usage === CatalogAttachment::LAYER && ($attachment->getLayerUrl() === null
                || $interactiveMap?->getStatus() !== 'published' || !\in_array($interactiveMap->getVisibilityScope(), $allowedScopes, true))) {
                continue;
            }

            $related[$attachment->usage][] = [
                'source' => $attachment->source,
                'layerName' => $attachment->layerName,
                'access' => $attachment->usage === CatalogAttachment::DOWNLOAD
                    ? $this->resolveSourcePrimaryAccess($attachment->source, $allowedScopes, $request->getHost()) : null,
            ];
        }

        return $this->render('public/catalog/source_show.html.twig', [
            'source' => $source,
            'primaryAccess' => $primaryAccess,
            'related' => $related,
            'preview' => $preview,
            'favoriteMeta' => $preview ? ['enabled' => false] : $this->buildFavoriteMeta(UserFavorite::KIND_DATA_SOURCE, $source->getSlug()),
        ])->setPrivate();
    }

    #[Route('/donnees-cartes/source/{slug}/fichier', name: 'app_data_source_file', methods: ['GET'])]
    public function sourceFile(string $slug, DataSourceRepository $repository): BinaryFileResponse
    {
        $scopes = $this->visibilityScopeResolver->resolveForUser($this->getUser());
        $source = $repository->findOnePublishedVisibleBySlug($slug, $scopes);
        $path = $source === null ? null : $this->privateSourcePath($source);
        if ($path === null) {
            throw $this->createNotFoundException('Fichier introuvable.');
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT);

        return $response->setPrivate();
    }

    #[Route('/cartotheque/{slug}', name: 'app_static_map_show', methods: ['GET'])]
    public function staticShow(string $slug, StaticMapRepository $repository): Response
    {
        $allowedScopes = $this->visibilityScopeResolver->resolveForUser($this->getUser());
        $map = $repository->findOnePublishedVisibleBySlug($slug, $allowedScopes);
        if ($map === null) {
            throw $this->createNotFoundException('Carte introuvable.');
        }

        $visibleDatasets = array_values(array_filter(
            $map->getDatasetResources()->toArray(),
            static fn (DatasetResource $dataset): bool => \in_array($dataset->getVisibilityScope(), $allowedScopes, true),
        ));

        return $this->render('public/cartography/show.html.twig', [
            'map' => $map,
            'visibleDatasets' => $visibleDatasets,
            'favoriteMeta' => $this->buildFavoriteMeta(UserFavorite::KIND_STATIC_MAP, $map->getSlug()),
        ]);
    }

    #[Route('/cartes-interactives/{slug}', name: 'app_interactive_map_show', methods: ['GET'])]
    public function interactiveShow(
        string $slug,
        Request $request,
        InteractiveMapRepository $repository,
        SigHealthcheckService $sigHealthcheckService,
        CatalogAttachmentRepository $attachments,
    ): Response {
        $allowedScopes = $this->visibilityScopeResolver->resolveForUser($this->getUser());
        $map = $repository->findOnePublishedVisibleBySlug(
            $slug,
            $allowedScopes,
        );
        if ($map === null) {
            throw $this->createNotFoundException('Carte interactive introuvable.');
        }

        $health = $sigHealthcheckService->checkAll();
        $isDegradedMode = false;
        foreach ($health as $check) {
            if ($check->available === false) {
                $isDegradedMode = true;
                break;
            }
        }

        $attachedLayers = $attachments->findMapLayers($map, $allowedScopes);
        $request->attributes->set('catalog_map_service_urls', array_column($attachedLayers, 'url'));

        return $this->render('public/interactive/show.html.twig', [
            'map' => $map,
            'healthchecks' => $health,
            'degradedMode' => $isDegradedMode,
            'attachedLayers' => $attachedLayers,
            'favoriteMeta' => $this->buildFavoriteMeta(UserFavorite::KIND_INTERACTIVE_MAP, $map->getSlug()),
        ])->setPrivate();
    }

    /**
     * @return array{enabled: bool, isFavorite: bool}
     */
    private function buildFavoriteMeta(string $kind, string $slug): array
    {
        if (!$this->isGranted('ROLE_EXTERNAL')) {
            return ['enabled' => false, 'isFavorite' => false];
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return ['enabled' => false, 'isFavorite' => false];
        }

        return [
            'enabled' => true,
            'isFavorite' => $this->favoriteRepository->findOneForUserAndResource($user, $kind, $slug) !== null,
        ];
    }

    /**
     * @param list<string> $allowedScopes
     * @return array{url: string, label: string, download?: true}|null
     */
    private function resolveSourcePrimaryAccess(
        DataSource $source,
        array $allowedScopes,
        string $requestHost,
    ): ?array {
        $sourceType = $source->getSourceType();
        $localHosts = [$requestHost, strtolower((string) parse_url($this->portalUri, PHP_URL_HOST))];
        $sourceUrl = $this->normalizeResourceLink($source->getSourceUrl(), $localHosts);
        $filePath = $this->normalizeResourceLink($source->getFilePath(), $localHosts, isFile: true);
        $endpointUrl = $this->normalizeResourceLink($source->getServiceEndpoint()?->getBaseUrl(), $localHosts);

        if ($sourceType === DataSource::TYPE_CARTOGRAPHY_LINK && $sourceUrl !== null) {
            $legacyPrefix = '/uploads/data-sources/cartes-interactives/';
            if (str_starts_with($sourceUrl, $legacyPrefix)) {
                $slug = trim(substr($sourceUrl, strlen($legacyPrefix)), '/');
                if ($slug !== '') {
                    $sourceUrl = '/cartes-interactives/'.$slug;
                }
            }
        }

        $publicSourceUrl = $this->isResourceLinkAvailable($sourceUrl) ? $sourceUrl : null;
        $publicEndpointUrl = $this->isResourceLinkAvailable($endpointUrl) ? $endpointUrl : null;

        if ($sourceType === DataSource::TYPE_CARTOGRAPHY_LINK && $publicSourceUrl === null) {
            $map = $source->getLinkedInteractiveMap();
            if ($map !== null && $map->getStatus() === 'published' && \in_array($map->getVisibilityScope(), $allowedScopes, true)) {
                $mapUrl = $this->generateUrl('app_interactive_map_show', ['slug' => $map->getSlug()]);

                return [
                    'url' => $sourceUrl !== null && str_starts_with($sourceUrl, $mapUrl.'?') ? $sourceUrl : $mapUrl,
                    'label' => 'Ouvrir la carte interactive',
                ];
            }
        }

        if ($sourceType === DataSource::TYPE_DATA_FILE || $sourceType === DataSource::TYPE_STATIC_MAP) {
            if (str_starts_with(trim((string) $source->getFilePath()), 'private:')) {
                return $this->privateSourcePath($source) === null ? null : [
                    'url' => $this->generateUrl('app_data_source_file', ['slug' => $source->getSlug()]),
                    'label' => 'Télécharger le fichier',
                    'download' => true,
                ];
            }
            if ($filePath !== null && $this->isResourceLinkAvailable($filePath)) {
                return [
                    'url' => $filePath,
                    'label' => str_starts_with($filePath, '/') ? 'Télécharger le fichier' : 'Ouvrir le fichier sur le site source',
                    'download' => true,
                ];
            }
            if ($publicSourceUrl !== null) {
                if (str_starts_with($publicSourceUrl, '/')) {
                    return ['url' => $publicSourceUrl, 'label' => 'Télécharger le fichier', 'download' => true];
                }

                return [
                    'url' => $publicSourceUrl,
                    'label' => 'Ouvrir la ressource',
                ];
            }
            if ($publicEndpointUrl !== null) {
                return [
                    'url' => $publicEndpointUrl,
                    'label' => 'Accéder au service',
                ];
            }

            $map = $source->getLinkedStaticMap();
            if ($sourceType === DataSource::TYPE_STATIC_MAP && $map !== null && $map->getStatus() === 'published' && \in_array($map->getVisibilityScope(), $allowedScopes, true)) {
                return [
                    'url' => $this->generateUrl('app_static_map_show', ['slug' => $map->getSlug()]),
                    'label' => 'Consulter la carte',
                ];
            }

            return null;
        }

        if ($publicSourceUrl !== null) {
            return [
                'url' => $publicSourceUrl,
                'label' => match ($sourceType) {
                    DataSource::TYPE_WMS, DataSource::TYPE_WFS => 'Accéder au service',
                    DataSource::TYPE_CARTOGRAPHY_LINK => 'Ouvrir la carte interactive',
                    default => 'Ouvrir la ressource',
                },
            ];
        }

        if ($publicEndpointUrl !== null) {
            return [
                'url' => $publicEndpointUrl,
                'label' => 'Accéder au service',
            ];
        }

        return null;
    }

    private function privateSourcePath(DataSource $source): ?string
    {
        $file = trim((string) $source->getFilePath());
        if (!str_starts_with($file, 'private:') || str_contains($file, "\0")) {
            return null;
        }

        $root = realpath($this->getParameter('kernel.project_dir').'/var/uploads/catalogue');
        $path = $root === false ? false : realpath($root.'/'.substr($file, strlen('private:')));

        return $path !== false && str_starts_with($path, $root.'/') && is_file($path) && is_readable($path) ? $path : null;
    }

    /** @param list<string> $localHosts */
    private function normalizeResourceLink(?string $value, array $localHosts, bool $isFile = false): ?string
    {
        $candidate = trim((string) $value);
        if ($candidate === '') {
            return null;
        }

        $parts = parse_url($candidate);
        if ($parts === false || isset($parts['user'])) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');
            if (!\in_array($scheme, ['http', 'https'], true) || $host === '') {
                return null;
            }
            if (\in_array($host, $localHosts, true)) {
                $path = $parts['path'] ?? '/';

                return $path.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
            }

            return $host !== 'localhost' && !str_ends_with($host, '.local') && filter_var($candidate, FILTER_VALIDATE_URL) !== false
                ? $scheme.substr($candidate, strlen($scheme))
                : null;
        }

        $path = '/'.ltrim($candidate, '/');
        if ($isFile && !str_starts_with($path, '/uploads/') && !str_starts_with($path, '/data/') && !str_starts_with($path, '/files/')) {
            return '/uploads/data-sources'.$path;
        }

        return $path;
    }

    private function isResourceLinkAvailable(?string $url): bool
    {
        return $url !== null && (!str_starts_with($url, '/') || $this->isPublishedLocalPathAvailable($url));
    }

    private function isPublishedLocalPathAvailable(string $url): bool
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        if ($path === '' || str_starts_with($path, '//') || str_contains($path, '\\') || str_contains($path, "\0")
            || \in_array('..', explode('/', $path), true) || preg_match('/\.php(?:\/|$)/i', $path)
        ) {
            return false;
        }

        $projectDir = (string) $this->getParameter('kernel.project_dir');
        $publicDir = $projectDir.'/public';
        $relativePath = ltrim($path, '/');

        $candidates = [
            $publicDir.'/'.$relativePath,
        ];

        if (str_starts_with($path, '/files/')) {
            $relativeFile = ltrim(substr($path, strlen('/files/')), '/');
            if (str_contains($relativeFile, '..')) {
                return false;
            }
            $candidates[] = $publicDir.'/uploads/'.$relativeFile;
            $candidates[] = $publicDir.'/uploads/data-sources/'.basename($relativeFile);
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                return true;
            }
        }

        return false;
    }
}
