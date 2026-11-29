<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Ibexa\Core\MVC\Symfony\Event\ScopeChangeEvent;
use Ibexa\Core\MVC\Symfony\MVCEvents;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The way Ibexa changes the scope of its configuration for a preview: a scope-change event, then the restore. What the settings
 * provider remembered of the site it was asked about is forgotten on the way in and on the way out.
 *
 * @internal
 */
final readonly class EventScopeRunner implements ScopeRunner
{
    public function __construct(
        private SiteAccessServiceInterface $siteAccesses,
        private EventDispatcherInterface $events,
        private NewsletterSettingsProvider $settings,
    ) {
    }

    public function run(string $siteaccess, callable $callback): mixed
    {
        if (!$this->siteAccesses->exists($siteaccess)) {
            throw new UnknownSiteAccess(sprintf('There is no siteaccess "%s".', $siteaccess));
        }
        $event = new ScopeChangeEvent($this->siteAccesses->get($siteaccess));
        $this->events->dispatch($event, MVCEvents::CONFIG_SCOPE_CHANGE);
        $this->settings->reset();
        try {
            return $callback();
        } finally {
            $this->events->dispatch($event, MVCEvents::CONFIG_SCOPE_RESTORE);
            $this->settings->reset();
        }
    }
}
