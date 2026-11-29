<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;

/** The siteaccesses a campaign can speak for, given by the test. */
final readonly class FakeChoices implements SiteAccessChoices
{
    /** @param list<string> $names */
    public function __construct(private array $names = ['site', 'site_fr'])
    {
    }

    public function names(): array
    {
        return $this->names;
    }
}
