<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Privacy\SubscriberEraser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The right to erasure, from the command line: the person with this address is erased from every list, with the proofs of their consent.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:erase-subscriber', description: 'Erase the person with an address from every list, with the proofs of their consent (right to erasure).')]
final class EraseSubscriberCommand extends Command
{
    public function __construct(
        private readonly SubscriberDirectory $directory,
        private readonly SubscriberEraser $eraser,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'The address of the person')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask (needed when there is no terminal)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $found = $this->directory->byEmail((string) $input->getArgument('email'));
        if ($found === []) {
            $io->error('Nobody has this address.');

            return Command::FAILURE;
        }
        if ($input->getOption('force') !== true) {
            if (!$input->isInteractive()) {
                $io->error('Erasing cannot be undone: add --force to do it without a terminal.');

                return Command::FAILURE;
            }
            if (!$io->confirm(sprintf('Erase this person from %d list(s)? This cannot be undone.', count($found)), false)) {
                $io->writeln('Nothing was erased.');

                return Command::SUCCESS;
            }
        }
        foreach ($found as $subscriber) {
            $this->eraser->erase($subscriber, SubscriberEraser::SOURCE_CLI);
        }
        $io->success(sprintf('Erased from %d list(s).', count($found)));

        return Command::SUCCESS;
    }
}
