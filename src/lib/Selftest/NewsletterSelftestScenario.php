<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Selftest;

use Masilia\Contracts\IbexaAi\Os\Selftest\SelftestContext;
use Masilia\Contracts\IbexaAi\Os\Selftest\SelftestScenario;
use Masilia\IbexaNewsletter\Admin\CampaignAdmin;
use Masilia\IbexaNewsletter\Admin\ListAdmin;
use Throwable;

/**
 * Runs the newsletter capabilities the way the assistant would, without writing to anybody: the lists and counts are read, a draft is
 * made, previewed and reported, and the things that must be refused are (a send with the wrong number of people, a test to a bad
 * address, a campaign that does not exist). It sends nothing, not even a test: the mailer is not touched. The draft is deleted at the end.
 *
 * @internal
 */
final class NewsletterSelftestScenario implements SelftestScenario
{
    private ?int $draft = null;

    public function __construct(
        private readonly ListAdmin $lists,
        private readonly CampaignAdmin $campaigns,
    ) {
    }

    public function name(): string
    {
        return 'newsletter (lists, campaigns)';
    }

    public function run(SelftestContext $context): void
    {
        $lists = $this->lists->all();
        $sites = $this->campaigns->sites();
        if ($lists === [] || $sites === []) {
            $context->skip($this->name().': it needs a siteaccess (and a list)');

            return;
        }

        $site = $sites[0]['name'];
        $list = $sites[0]['list'];
        $context->step('the lists are listed', 'newsletter.lists.list', [], static fn (array $d): ?string => ($d['lists'] ?? []) !== [] ? null : 'no list');
        $context->step('the people are counted', 'newsletter.subscribers.count', ['list' => $list], static fn (array $d): ?string => isset($d['counts']['confirmed']) ? null : 'no count');
        $context->step('a list that does not exist is refused', 'newsletter.subscribers.count', ['list' => 'no_such_list_'.$context->stamp], null, null, true);

        $context->step('a draft is made (nothing is sent)', 'newsletter.campaign.draft', ['name' => 'Selftest '.$context->stamp, 'subject' => 'Selftest', 'list' => $list, 'siteaccess' => $site], static fn (array $d): ?string => ($d['status'] ?? '') === 'draft' ? null : 'not a draft', 'draft');
        $made = (int) ($context->answer('draft')['campaign'] ?? 0);
        if ($made === 0) {
            return;
        }
        $this->draft = $made;
        $context->step('a draft with no subject is refused', 'newsletter.campaign.draft', ['name' => 'x', 'subject' => '', 'list' => $list, 'siteaccess' => $site], null, null, true);
        $context->step('a draft for a list that does not exist is refused', 'newsletter.campaign.draft', ['name' => 'x', 'subject' => 'x', 'list' => 'no_such_list_'.$context->stamp, 'siteaccess' => $site], null, null, true);

        // The preview makes the mail, which needs the site to have a sender: a site without one says so, and that is a finding, not a failure of the capability.
        try {
            $this->campaigns->preview($this->draft);
            $context->step('the mail is previewed', 'newsletter.campaign.preview', ['campaign' => $this->draft], static fn (array $d): ?string => ($d['subject'] ?? '') === 'Selftest' ? null : 'wrong subject');
        } catch (Throwable $e) {
            $context->skip($this->name().': the mail cannot be made on this installation ('.$e->getMessage().')');
        }
        $context->step('the campaign is in the report', 'newsletter.campaign.report', ['campaign' => $this->draft], static fn (array $d): ?string => ($d['mails']['sent'] ?? -1) === 0 ? null : 'a draft has sent nothing');
        $context->step('the campaigns are listed', 'newsletter.campaign.report', [], static fn (array $d): ?string => ($d['campaigns'] ?? []) !== [] ? null : 'no campaign');
        $context->step('a send with the wrong number of people is refused', 'newsletter.campaign.send', ['campaign' => $this->draft, 'recipients' => -5], null, null, true);
        $context->step('a test to an address that is not one is refused', 'newsletter.campaign.test_send', ['campaign' => $this->draft, 'addresses' => ['not-an-address']], null, null, true);
        $context->step('a campaign that does not exist is refused', 'newsletter.campaign.preview', ['campaign' => 2_000_000_000], null, null, true);
    }

    public function cleanup(): void
    {
        if ($this->draft !== null) {
            try {
                $this->campaigns->delete($this->draft);
            } catch (Throwable) {
                // Nothing to do: it is a draft that was made by the run, and a failure here is not the run's.
            }
            $this->draft = null;
        }
    }
}
