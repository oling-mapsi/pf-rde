<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\CatalogAttachment;
use App\Domain\Cartography\Entity\DataSource;
use App\Domain\Cartography\Entity\StaticMapAsset;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DataSource>
 */
class DataSourceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DataSource::class);
    }

    /**
     * @param list<string> $themes
     * @param list<string> $categorySlugs
     * @param list<string> $allowedScopes
     *
     * @return list<DataSource>
     */
    public function searchPublishedForDataCatalog(?string $query, array $themes, array $categorySlugs, array $allowedScopes): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.linkedStaticMap', 'staticMap')->addSelect('staticMap')
            ->leftJoin('s.linkedInteractiveMap', 'interactiveMap')->addSelect('interactiveMap')
            ->leftJoin('s.serviceEndpoint', 'endpoint')->addSelect('endpoint')
            ->leftJoin('s.categories', 'category')->addSelect('category')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->orderBy('s.publishedAt', 'DESC')
            ->addOrderBy('s.createdAt', 'DESC');

        if ($query !== null && $query !== '') {
            $em = $this->getEntityManager();
            $attachments = $em->createQueryBuilder()
                ->select('a.id')->from(CatalogAttachment::class, 'a')
                ->join('a.source', 'object')
                ->leftJoin('object.linkedStaticMap', 'objectStatic')
                ->leftJoin('object.linkedInteractiveMap', 'objectInteractive')
                ->leftJoin('object.categories', 'objectCategory', 'WITH', 'objectCategory.status = :status')
                ->andWhere('a.entry = s.id')
                ->andWhere('object.status = :status AND object.visibilityScope IN (:scopes)')
                ->andWhere($qb->expr()->orX(
                    $this->sourceMatches('object', 'objectCategory', 'objectStatic', 'objectInteractive'),
                    'LOWER(a.layerName) LIKE :q',
                ));
            $parentEntries = $em->createQueryBuilder()
                ->select('association.id')->from(CatalogAttachment::class, 'association')
                ->join('association.entry', 'parent')
                ->andWhere('association.source = s.id')
                ->andWhere('parent.status = :status AND parent.visibilityScope IN (:scopes)');
            $ownAttachments = $em->createQueryBuilder()
                ->select('owned.id')->from(CatalogAttachment::class, 'owned')
                ->andWhere('owned.entry = s.id');
            $qb->leftJoin('s.categories', 'searchCategory', 'WITH', 'searchCategory.status = :status')
                ->andWhere($qb->expr()->orX(
                    $qb->expr()->exists($attachments->getDQL()),
                    $qb->expr()->andX(
                        $qb->expr()->orX(
                            $qb->expr()->exists($ownAttachments->getDQL()),
                            $qb->expr()->not($qb->expr()->exists($parentEntries->getDQL())),
                        ),
                        $this->sourceMatches('s', 'searchCategory', 'staticMap', 'interactiveMap'),
                    ),
                ))
                ->setParameter('q', '%'.addcslashes(mb_strtolower($query), '\\%_').'%');
        }

        if ($themes !== []) {
            $qb
                ->andWhere('s.theme IN (:themes)')
                ->setParameter('themes', $themes);
        }

        if ($categorySlugs !== []) {
            $qb
                ->andWhere('category.slug IN (:categorySlugs)')
                ->setParameter('categorySlugs', $categorySlugs);
        }

        /** @var list<DataSource> $items */
        $items = $qb->getQuery()->getResult();

        return $items;
    }

    private function sourceMatches(string $source, string $category, string $staticMap, string $interactiveMap): string
    {
        $fields = array_map(
            static fn (string $field): string => sprintf('LOWER(%s) LIKE :q', $field),
            [
                "$source.title", "$source.slug", "$source.summary", "$source.description", "$source.theme",
                "$source.format", "$source.sourceType", "$source.filePath", "$source.sourceUrl",
                "$category.name", "$category.slug",
            ],
        );
        $em = $this->getEntityManager();
        $asset = $source.'Asset';
        $mapAssets = $em->createQueryBuilder()
            ->select("$asset.id")->from(StaticMapAsset::class, $asset)
            ->andWhere("$asset.staticMap = $staticMap.id")
            ->andWhere("LOWER($asset.label) LIKE :q OR LOWER($asset.filePath) LIKE :q");
        $fields[] = "($staticMap.status = :status AND $staticMap.visibilityScope IN (:scopes) AND
            (LOWER($staticMap.title) LIKE :q OR LOWER($staticMap.theme) LIKE :q OR EXISTS (".$mapAssets->getDQL().')))';
        $fields[] = "($interactiveMap.status = :status AND $interactiveMap.visibilityScope IN (:scopes) AND LOWER($interactiveMap.title) LIKE :q)";

        return implode(' OR ', $fields);
    }

    /** @return list<string> */
    public function findAvailableThemes(array $allowedScopes): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('DISTINCT s.theme as theme')
            ->andWhere('s.theme IS NOT NULL')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->orderBy('s.theme', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_filter(array_map(static fn (array $row): ?string => $row['theme'] ?? null, $rows)));
    }

    public function countPublishedSources(array $allowedScopes = [VisibilityScope::PUBLIC]): int
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPublishedThemes(array $allowedScopes = [VisibilityScope::PUBLIC]): int
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(DISTINCT s.theme)')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->andWhere('s.theme IS NOT NULL')
            ->andWhere('TRIM(s.theme) <> :emptyTheme')
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->setParameter('emptyTheme', '')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<string> $allowedScopes
     */
    public function findOnePublishedVisibleBySlug(string $slug, array $allowedScopes): ?DataSource
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.slug = :slug')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('slug', $slug)
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<string> $allowedScopes
     */
    public function findOnePublishedVisibleByLinkedStaticMapSlug(string $slug, array $allowedScopes): ?DataSource
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.linkedStaticMap', 'm')
            ->andWhere('m.slug = :slug')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('slug', $slug)
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->orderBy('s.publishedAt', 'DESC')
            ->addOrderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<string> $allowedScopes
     */
    public function findOnePublishedVisibleByLinkedInteractiveMapSlug(string $slug, array $allowedScopes): ?DataSource
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.linkedInteractiveMap', 'm')
            ->andWhere('m.slug = :slug')
            ->andWhere('s.status = :status')
            ->andWhere('s.visibilityScope IN (:scopes)')
            ->setParameter('slug', $slug)
            ->setParameter('status', 'published')
            ->setParameter('scopes', $allowedScopes)
            ->orderBy('s.publishedAt', 'DESC')
            ->addOrderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
