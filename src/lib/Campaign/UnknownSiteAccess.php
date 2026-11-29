<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use RuntimeException;

/**
 * A campaign names a siteaccess that does not exist (it was renamed or removed since).
 *
 * @internal
 */
final class UnknownSiteAccess extends RuntimeException
{
}
