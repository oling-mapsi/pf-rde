<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\Access\Entity\User;
use App\Domain\Content\Entity\Page;
use App\Domain\Content\LegalPageCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:content:apply-legal-pages',
    description: 'Met à jour uniquement les pages légales et RGPD.',
)]
final class ApplyLegalPagesCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $repository = $this->entityManager->getRepository(Page::class);
        $admin = $this->entityManager->getRepository(User::class)->findOneBy([], ['id' => 'ASC']);
        $publishedAt = new \DateTimeImmutable();

        foreach (LegalPageCatalog::pages() as $definition) {
            $page = $repository->findOneBy(['slug' => $definition['slug']]) ?? new Page();
            $page
                ->setSlug($definition['slug'])
                ->setTitle($definition['title'])
                ->setSummary($definition['summary'])
                ->setContent($definition['content'])
                ->setLegalType($definition['legalType'])
                ->setSystemPage(true)
                ->setStatus('published')
                ->setPublishedAt($page->getPublishedAt() ?? $publishedAt)
                ->setUpdatedBy($admin);

            if ($page->getId() === null) {
                $page->setCreatedBy($admin);
                $this->entityManager->persist($page);
            }
        }

        $this->entityManager->flush();
        $io->success('Pages légales et RGPD mises à jour.');

        return Command::SUCCESS;
    }
}
