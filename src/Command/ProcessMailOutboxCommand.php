<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Notification\MailOutboxProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:mail:process', description: 'Traite les notifications email en attente dans PostgreSQL.')]
final class ProcessMailOutboxCommand extends Command
{
    public function __construct(private readonly MailOutboxProcessor $processor)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre maximal de notifications', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->processor->processPending((int) $input->getOption('limit'));
        $output->writeln(sprintf('%d notification(s) traitée(s).', $count));
        return Command::SUCCESS;
    }
}
