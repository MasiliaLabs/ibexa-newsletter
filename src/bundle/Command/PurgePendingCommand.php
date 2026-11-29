<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use Masilia\IbexaNewsletter\Privacy\PendingPurge;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Storage limitation: the subscriptions that were never confirmed are erased after a number of days. Meant for a cron.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:purge-pending', description: 'Erase the subscriptions that were never confirmed after a number of days.')]
final class PurgePendingCommand extends Command
{
    public function __construct(private readonly PendingPurge $purge)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', 'd', InputOption::VALUE_REQUIRED, 'Erase the ones that have been pending for more than this many days', '30')
            ->addOption('list', 'l', InputOption::VALUE_REQUIRED, 'Only this list (every list by default)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Say how many would be erased, and erase none');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = (string) $input->getOption('days');
        if (!ctype_digit($days) || (int) $days < 1) {
            $output->writeln('<error>--days must be a whole number of 1 or more.</error>');

            return Command::INVALID;
        }
        $list = $input->getOption('list');
        $dryRun = $input->getOption('dry-run') === true;
        $count = $this->purge->purge((int) $days, is_string($list) && $list !== '' ? $list : null, $dryRun);

        $output->writeln(sprintf($dryRun ? '%d pending subscription(s) older than %s days would be erased.' : '%d pending subscription(s) older than %s days erased.', $count, $days));

        return Command::SUCCESS;
    }
}
