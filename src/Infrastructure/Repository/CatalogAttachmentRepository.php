<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Cartography\Entity\CatalogAttachment;
use App\Domain\Cartography\Entity\DataSource;
use App\Domain\Cartography\Entity\InteractiveMap;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CatalogAttachment> */
final class CatalogAttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CatalogAttachment::class);
    }

    /**
     * @param list<string>|null $scopes
     * @return list<CatalogAttachment>
     */
    public function findForEntry(DataSource $entry, ?array $scopes = null, bool $preview = false): array
    {
        $query = $this->ordered()->andWhere('a.entry = :entry')->setParameter('entry', $entry);

        return ($scopes === null ? $query : $this->visible($query, $scopes, $preview))->getQuery()->getResult();
    }

    /**
     * @param list<string> $scopes
     * @return list<array{id: string, label: string, serviceType: string, serviceLayerName: string, url: string, visibleByDefault: bool, attribution: string}>
     */
    public function findMapLayers(InteractiveMap $map, array $scopes): array
    {
        $attachments = $this->visible($this->ordered(), $scopes)
            ->andWhere('a.usage = :usage AND entry.linkedInteractiveMap = :map')
            ->setParameter('usage', CatalogAttachment::LAYER)
            ->setParameter('map', $map)
            ->getQuery()->getResult();

        $layers = [];
        foreach ($attachments as $attachment) {
            $url = $attachment->getLayerUrl();
            if ($url === null) {
                continue;
            }

            $source = $attachment->source;
            $attribution = $source->getMetadata()['mapAttribution'] ?? '';
            $key = $source->getId().':'.$attachment->layerName;
            $layers[$key] ??= [
                'id' => 'catalog-'.$attachment->getId(),
                'label' => $source->getTitle(),
                'serviceType' => $source->getSourceType(),
                'serviceLayerName' => $attachment->layerName,
                'url' => $url,
                'visibleByDefault' => $attachment->visibleByDefault,
                'attribution' => is_string($attribution) ? htmlspecialchars($attribution, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '',
            ];
        }

        return array_values($layers);
    }

    private function ordered(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->join('a.source', 'source')->addSelect('source')
            ->join('a.entry', 'entry')
            ->orderBy('a.position', 'ASC')->addOrderBy('a.id', 'ASC');
    }

    /** @param list<string> $scopes */
    private function visible(QueryBuilder $query, array $scopes, bool $preview = false): QueryBuilder
    {
        if (!$preview) {
            $query->andWhere('entry.status = :published');
        }

        return $query
            ->andWhere('source.status = :published')
            ->andWhere('source.visibilityScope IN (:scopes) AND entry.visibilityScope IN (:scopes)')
            ->setParameter('published', 'published')
            ->setParameter('scopes', $scopes);
    }
}
