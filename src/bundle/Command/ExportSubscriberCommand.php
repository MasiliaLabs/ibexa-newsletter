<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Privacy\SubscriberDataExport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The right of access, from the command line: what is kept about the person with this address, as JSON.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:export-subscriber', description: 'Print, as JSON, everything that is kept about the person with an address (right of access).')]
final class ExportSubscriberCommand extends Command
{
    public function __construct(
        private readonly SubscriberDirectory $directory,
        private readonly SubscriberDataExport $export,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'The address of the person');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $found = $this->directory->byEmail((string) $input->getArgument('email'));
        if ($found === []) {
            $output->writeln('<error>Nobody has this address.</error>');

            return Command::FAILURE;
        }
        $output->writeln((string) json_encode(array_map($this->export->for(...), $found), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }
}
