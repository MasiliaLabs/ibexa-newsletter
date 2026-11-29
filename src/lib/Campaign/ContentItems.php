<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;

/**
 * The contents of a campaign, made ready for its template. A content that is not published, or is hidden, or was deleted, is left
 * out (a mail must not show what the site does not).
 *
 * @internal
 */
interface ContentItems
{
    /** @return list<ContentItem> In the order of the campaign; call it inside the scope of the campaign's siteaccess */
    public function for(Campaign $campaign): array;
}
