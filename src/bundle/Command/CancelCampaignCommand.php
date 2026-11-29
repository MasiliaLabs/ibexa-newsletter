<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Stops a campaign: what was sent was sent, the people who waited will not get it.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:cancel', description: 'Cancel a campaign that has not gone out, or stop one that is going out.')]
final class CancelCampaignCommand extends Command
{
    public function __construct(
        private readonly CampaignStore $campaigns,
        private readonly CampaignSender $sender,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('campaign', InputArgument::REQUIRED, 'The number of the campaign');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $campaign = $this->campaigns->find((int) $input->getArgument('campaign'));
        if (!$campaign instanceof Campaign) {
            $output->writeln('<error>There is no such campaign.</error>');

            return Command::FAILURE;
        }
        try {
            $skipped = $this->sender->cancel($campaign);
        } catch (InvalidCampaignChange $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Cancelled; %d mail(s) will not go out.', $skipped));

        return Command::SUCCESS;
    }
}
