<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The scheduled campaigns whose date has come go out. Meant for a cron (every minute or five), or a Symfony Scheduler task.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:send-due', description: 'Send the scheduled campaigns whose date has come.')]
final class SendDueCampaignsCommand extends Command
{
    public function __construct(
        private readonly CampaignStore $campaigns,
        private readonly CampaignSender $sender,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $due = $this->campaigns->due(new DateTimeImmutable());
        foreach ($due as $campaign) {
            $this->sender->queue($campaign);
            $output->writeln(sprintf('Campaign %d "%s" queued.', (int) $campaign->getId(), $campaign->getName()));
        }
        if ($due === []) {
            $output->writeln('No campaign is due.');
        }

        return Command::SUCCESS;
    }
}
