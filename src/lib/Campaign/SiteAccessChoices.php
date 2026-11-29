<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * The siteaccesses a campaign may speak for: the sites that visitors see, not the ones of the admin.
 *
 * @internal
 */
interface SiteAccessChoices
{
    /** @return list<string> */
    public function names(): array;
}
