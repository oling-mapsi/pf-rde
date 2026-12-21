<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Access\VisibilityScope;
use App\Domain\Cartography\Entity\DataCategory;
use App\Domain\Cartography\Entity\DataSource;
use App\Infrastructure\Repository\DataCategoryRepository;
use App\Infrastructure\Repository\DataSourceRepository;
use App\Infrastructure\Repository\TaxonomyTermRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:catalogue:refresh-demo', description: 'Enrichit les ressources identifiées de démonstration du catalogue.')]
final class RefreshCatalogueDemoCommand extends Command
{
    private const IMAGE_ROOT = '/images/catalogue-demo/';
    private const FILE_ROOT = '/files/demo-rdg/';

    // Slugs issus des fixtures et de la migration de données Version20260505113000.
    private const LEGACY = [
        'source-reseau-routier-principal' => ['reseau.webp', 'reseau-routier-a3.pdf', 'pdf', [null]],
        'source-visualisation-reseau' => ['reseau.webp'],
        'source-carto-trafic-temps-reel' => ['circulation.webp'],
        'source-carto-consultation-generale' => ['referentiels.webp'],
        'source-carte-statique-reseau-a3' => ['reseau.webp', 'reseau-routier-a3.pdf', 'pdf', [null, '/files/maps/reseau-routier-principal-a3.pdf']],
        'source-carte-statique-reseau-png-hd' => ['reseau.webp', 'reseau-routier.png', 'png', [null, '/files/maps/reseau-routier-principal.png']],
        'source-service-wms-reseau-principal' => ['reseau.webp'],
        'source-service-wms-orthophoto' => ['milieu.webp'],
        'source-service-wfs-travaux' => ['circulation.webp'],
        'source-service-wfs-equipements' => ['equipements.webp'],
        'source-fichier-geojson-reseau-routier' => ['reseau.webp', 'reseau-routier.geojson', 'geojson', [null, 'https://example.local/datasets/reseau-routier.geojson']],
        'source-fichier-csv-comptages-2026' => ['comptages.webp', 'comptages.csv', 'csv', [null, '/files/datasets/comptages-2026.csv']],
        'source-fichier-gpkg-ouvrages-art' => ['ouvrages.webp', 'ouvrages-art.gpkg', 'gpkg', [null, '/files/datasets/ouvrages-art.gpkg']],
    ];

    private const SERVICE_EXAMPLES = [
        'source-service-wms-reseau-principal' => ['reseau-routier.png', 'Image PNG de carte'],
        'source-service-wms-orthophoto' => ['reseau-routier.png', 'Image PNG de carte'],
        'source-service-wfs-travaux' => ['reseau-routier.geojson', 'Tracés fictifs GeoJSON'],
        'source-service-wfs-equipements' => ['equipements.geojson', 'Points fictifs GeoJSON'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DataSourceRepository $sources,
        private readonly DataCategoryRepository $categories,
        private readonly TaxonomyTermRepository $themes,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Enregistre les changements. Sans option, affiche le bilan prévisionnel.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');

        try {
            $manifest = $this->loadManifest();
            $summary = $apply
                ? $this->entityManager->wrapInTransaction(fn (): array => $this->refresh($manifest, true))
                : $this->refresh($manifest, false);
        } catch (\RuntimeException|\JsonException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%s : %d fiches existantes enrichies, %d fiches créées. %d fiches déjà en place.',
            $apply ? 'Catalogue de démonstration mis à jour' : 'Simulation',
            $summary['updated'],
            $summary['created'],
            $summary['unchanged'],
        ));

        return Command::SUCCESS;
    }

    private function loadManifest(): array
    {
        $path = $this->projectDir.'/src/DataFixtures/catalogue-demo.json';
        $json = file_get_contents($path);
        if ($json === false) {
            throw new \RuntimeException('Le manifeste de démonstration est illisible.');
        }
        $items = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        foreach ($items as $item) {
            $this->requireAsset(self::IMAGE_ROOT.$item['thumbnail']);
            $this->requireAsset(self::FILE_ROOT.$item['filename']);
        }

        foreach (self::LEGACY as $definition) {
            $this->requireAsset(self::IMAGE_ROOT.$definition[0]);
            if (isset($definition[1])) {
                $this->requireAsset(self::FILE_ROOT.$definition[1]);
            }
        }

        foreach (self::SERVICE_EXAMPLES as [$file]) {
            $this->requireAsset(self::FILE_ROOT.$file);
        }
        $this->requireAsset(self::FILE_ROOT.'notice.txt');

        return $items;
    }

    private function requireAsset(string $path): void
    {
        if (!is_file($this->projectDir.'/public'.$path) || !is_readable($this->projectDir.'/public'.$path)) {
            throw new \RuntimeException('Ressource de démonstration manquante : '.$path);
        }
    }

    private function refresh(array $items, bool $apply): array
    {
        $summary = ['updated' => 0, 'created' => 0, 'unchanged' => 0];
        $category = $this->categories->findOneBy(['slug' => 'catalogue-demo']);
        if (!$category instanceof DataCategory) {
            $category = (new DataCategory())
                ->setSlug('catalogue-demo')
                ->setName('Démonstration')
                ->setIconKey('clipboard')
                ->setStatus('published')
                ->setPublishedAt(new \DateTimeImmutable());
            if ($apply) {
                $this->entityManager->persist($category);
            }
        }

        foreach (self::LEGACY as $slug => $definition) {
            $source = $this->sources->findOneBy(['slug' => $slug]);
            if (!$source instanceof DataSource || $source->getStatus() !== 'published' || $source->getVisibilityScope() !== VisibilityScope::PUBLIC) {
                continue;
            }

            $changed = $this->refreshLegacy($source, $category, $definition);
            ++$summary[$changed ? 'updated' : 'unchanged'];
        }

        $restricted = [
            ['slug' => 'demo-rdg-extranet', 'title' => 'Ressource de recette réservée à l’Extranet', 'scope' => VisibilityScope::EXTERNAL, 'thumbnail' => 'referentiels.webp'],
            ['slug' => 'demo-rdg-agents', 'title' => 'Ressource de recette réservée aux agents', 'scope' => VisibilityScope::INTERNAL, 'thumbnail' => 'equipements.webp'],
        ];
        foreach ([...$items, ...$restricted] as $item) {
            if ($this->sources->findOneBy(['slug' => $item['slug']]) instanceof DataSource) {
                ++$summary['unchanged'];
                continue;
            }

            if ($apply) {
                $this->entityManager->persist($this->createSource($item, $category));
            }
            ++$summary['created'];
        }

        return $summary;
    }

    private function refreshLegacy(DataSource $source, DataCategory $category, array $definition): bool
    {
        $originalMetadata = $source->getMetadata() ?? [];
        $metadata = $originalMetadata;
        $metadata['demo'] = true;
        $changed = false;

        if (trim((string) $source->getThumbnailPath()) === '') {
            $source->setThumbnailPath(self::IMAGE_ROOT.$definition[0]);
            $changed = true;
        }

        if (isset($definition[1])) {
            $path = self::FILE_ROOT.$definition[1];
            if (\in_array($source->getFilePath(), $definition[3], true)) {
                $source->setFilePath($path)->setFormat($definition[2]);
                $changed = true;
            }
            if ($source->getFilePath() === $path) {
                $metadata['synthetic'] = true;
                $metadata['demoDocumentation'] = self::FILE_ROOT.'notice.txt';
            }
        }

        if (isset(self::SERVICE_EXAMPLES[$source->getSlug()])) {
            [$file, $label] = self::SERVICE_EXAMPLES[$source->getSlug()];
            $metadata['demoExample'] = ['path' => self::FILE_ROOT.$file, 'label' => $label];
        }

        if ($metadata !== $originalMetadata) {
            $source->setMetadata($metadata);
            $changed = true;
        }
        if (!$source->getCategories()->contains($category)) {
            $source->addCategory($category);
            $changed = true;
        }

        return $changed;
    }

    private function createSource(array $item, DataCategory $category): DataSource
    {
        $source = (new DataSource())
            ->setSlug($item['slug'])
            ->setTitle($item['title'])
            ->setSourceType(DataSource::TYPE_DATA_FILE)
            ->setStatus('published')
            ->setPublishedAt(new \DateTimeImmutable())
            ->setVisibilityScope($item['scope'] ?? VisibilityScope::PUBLIC)
            ->setThumbnailPath(self::IMAGE_ROOT.$item['thumbnail'])
            ->addCategory($category);

        if (!isset($item['filename'])) {
            return $source
                ->setSummary('Fiche fictive de recette pour vérifier quels profils peuvent consulter le catalogue.')
                ->setMetadata(['demo' => true]);
        }

        $term = $this->themes->findOneBy(['taxonomy' => 'map_theme', 'slug' => $item['themeSlug'], 'active' => true]);

        return $source
            ->setSummary($item['summary'])
            ->setDescription("Données synthétiques pour la recette du catalogue. Les positions et valeurs sont fictives.\nCommunes illustrées : Baie-Mahault, Le Gosier, Basse-Terre, Sainte-Anne, Petit-Bourg et Le Moule. La notice documente la structure du fichier et le système de coordonnées.")
            ->setTheme($term?->getLabel() ?? $item['theme'])
            ->setKeywords(['démonstration', 'recette', 'Guadeloupe'])
            ->setFormat($item['format'])
            ->setFilePath(self::FILE_ROOT.$item['filename'])
            ->setMetadata(['demo' => true, 'synthetic' => true, 'demoDocumentation' => self::FILE_ROOT.'notice.txt']);
    }
}
