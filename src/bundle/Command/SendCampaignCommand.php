<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Command;

use Masilia\IbexaNewsletter\Campaign\CampaignSender;
use Masilia\IbexaNewsletter\Campaign\CampaignStatus;
use Masilia\IbexaNewsletter\Campaign\InvalidCampaignChange;
use Masilia\IbexaNewsletter\Campaign\SendingSettings;
use Masilia\IbexaNewsletter\Persistence\CampaignStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sends a campaign. The messages are queued (a worker writes the mails); with --inline this process writes them itself, at the pace
 * of the settings, and takes up a campaign that stopped halfway.
 *
 * @internal
 */
#[AsCommand(name: 'masilia:newsletter:send', description: 'Send a campaign (queue it, or with --inline write the mails in this process).')]
final class SendCampaignCommand extends Command
{
    public function __construct(
        private readonly CampaignStore $campaigns,
        private readonly CampaignSender $sender,
        private readonly SendingSettings $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('campaign', InputArgument::REQUIRED, 'The number of the campaign')
            ->addOption('inline', null, InputOption::VALUE_NONE, 'Write the mails in this process instead of queuing them')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask (needed when there is no terminal)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $campaign = $this->campaigns->find((int) $input->getArgument('campaign'));
        if (!$campaign instanceof Campaign) {
            $io->error('There is no such campaign.');

            return Command::FAILURE;
        }
        $people = $this->sender->recipients($campaign);
        $io->writeln(sprintf('Campaign "%s" (%s) goes to the list "%s": %d confirmed people.', $campaign->getName(), $campaign->getStatus()->value, $campaign->getListId(), $people));
        if ($input->getOption('yes') !== true) {
            if (!$input->isInteractive()) {
                $io->error('Sending cannot be undone: add --yes to do it without a terminal.');

                return Command::FAILURE;
            }
            if (!$io->confirm('Send it?', false)) {
                $io->writeln('Nothing was sent.');

                return Command::SUCCESS;
            }
        }

        try {
            $inline = $input->getOption('inline') === true;
            $inline ? $this->sender->markAsGoingOut($campaign) : $this->sender->queue($campaign);
        } catch (InvalidCampaignChange $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if (!$inline) {
            $io->success('Queued: a worker (messenger:consume) writes the mails.');

            return Command::SUCCESS;
        }

        return $this->inline($campaign, $io);
    }

    private function inline(Campaign $campaign, SymfonyStyle $io): int
    {
        $id = (int) $campaign->getId();
        $this->sender->begin($id, false);
        $after = 0;
        $totals = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        do {
            $outcome = $this->sender->processBatch($id, $after);
            $totals['sent'] += $outcome->sent;
            $totals['failed'] += $outcome->failed;
            $totals['skipped'] += $outcome->skipped;
            $after = $outcome->lastId;
            if ($outcome->more) {
                $io->writeln(sprintf('%d sent, %d failed…', $totals['sent'], $totals['failed']));
                usleep($this->settings->delayMilliseconds($outcome->sent + $outcome->failed) * 1000);
            }
        } while ($outcome->more && $this->campaigns->find($id)?->getStatus() === CampaignStatus::Sending);

        $io->success(sprintf('%d sent, %d failed, %d skipped.', $totals['sent'], $totals['failed'], $totals['skipped']));

        return $totals['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
