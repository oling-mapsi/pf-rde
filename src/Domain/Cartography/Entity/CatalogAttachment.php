<?php

declare(strict_types=1);

namespace App\Domain\Cartography\Entity;

use App\Infrastructure\Repository\CatalogAttachmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: CatalogAttachmentRepository::class)]
#[ORM\Index(name: 'idx_catalog_attachment_source', columns: ['source_id'])]
#[ORM\UniqueConstraint(name: 'uniq_catalog_attachment', columns: ['entry_id', 'source_id', 'usage', 'layer_name'])]
#[UniqueEntity(fields: ['entry', 'source', 'usage', 'layerName'], errorPath: 'source', message: 'Cet objet est déjà associé à la fiche pour cet usage.')]
class CatalogAttachment
{
    public const DOWNLOAD = 'download';
    public const LINK = 'link';
    public const LAYER = 'layer';
    public const USAGES = [
        self::DOWNLOAD => 'Téléchargement',
        self::LINK => 'Lien de consultation',
        self::LAYER => 'Couche de la carte',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private DataSource $entry;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    public ?DataSource $source = null;

    #[ORM\Column(length: 16)]
    #[Assert\Choice(choices: [self::DOWNLOAD, self::LINK, self::LAYER])]
    public string $usage = self::DOWNLOAD;

    #[ORM\Column(length: 180)]
    #[Assert\Length(max: 180)]
    public string $layerName = '';

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    public int $position = 0;

    #[ORM\Column]
    public bool $visibleByDefault = true;

    public function __construct(DataSource $entry)
    {
        $this->entry = $entry;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntry(): DataSource
    {
        return $this->entry;
    }

    public function getLayerUrl(): ?string
    {
        return $this->usage === self::LAYER && $this->source !== null ? $this->resolveLayerUrl($this->source) : null;
    }

    /** @return list<string> */
    public function availableUsages(DataSource $source): array
    {
        $usages = [self::LINK];
        if ($this->isDownload($source)) {
            array_unshift($usages, self::DOWNLOAD);
        }
        if ($this->resolveLayerUrl($source) !== null) {
            $usages[] = self::LAYER;
        }

        return $usages;
    }

    private function isDownload(DataSource $source): bool
    {
        return \in_array($source->getSourceType(), [DataSource::TYPE_DATA_FILE, DataSource::TYPE_STATIC_MAP], true);
    }

    private function resolveLayerUrl(DataSource $source): ?string
    {
        if ($this->entry->getLinkedInteractiveMap() === null
            || !\in_array($source->getSourceType(), [DataSource::TYPE_WMS, DataSource::TYPE_WFS], true)) {
            return null;
        }

        $endpoint = $source->getServiceEndpoint();
        if ($endpoint !== null && (!$endpoint->isEnabled() || $endpoint->getAuthType() !== 'none')) {
            return null;
        }

        $url = trim($source->getSourceUrl() ?: ($endpoint?->getBaseUrl() ?? ''));
        $parts = parse_url($url);

        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->source === null) {
            return;
        }

        if ($this->source === $this->entry) {
            $context->buildViolation('Sélectionnez un objet distinct de la fiche courante.')->atPath('source')->addViolation();
        }

        if ($this->usage === self::DOWNLOAD && !$this->isDownload($this->source)) {
            $context->buildViolation('Sélectionnez un fichier de données ou de carte.')->atPath('source')->addViolation();
        }

        if ($this->usage === self::LAYER) {
            if ($this->getLayerUrl() === null) {
                $context->buildViolation('Une couche nécessite une carte interactive liée et un service WMS ou WFS en HTTPS sans authentification de service.')
                    ->atPath('source')->addViolation();
            }

            if (!preg_match('/^[^,\s]+$/u', $this->layerName)) {
                $context->buildViolation('Saisissez un seul nom technique de couche, par exemple rdg:reseau.')->atPath('layerName')->addViolation();
            }
        }
    }
}
