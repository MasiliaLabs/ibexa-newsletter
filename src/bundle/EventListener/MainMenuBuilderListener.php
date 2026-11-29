<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * "Newsletter" under the Admin group of the Ibexa sidebar, for those who may see the subscribers.
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public function __construct(private AuthorizationCheckerInterface $authorization)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => 'onMainMenuBuild'];
    }

    public function onMainMenuBuild(ConfigureMenuEvent $event): void
    {
        $admin = $event->getMenu()->getChild('main__admin');
        if (!$admin instanceof ItemInterface || !$this->authorization->isGranted(new Attribute('masilia_newsletter', 'view_subscribers'))) {
            return;
        }

        $admin->addChild('main__admin__masilia_newsletter', ['route' => 'masilia.ibexa_newsletter.list'])
            ->setLabel('menu.newsletter')
            ->setExtra('translation_domain', 'masilia_ibexa_newsletter')
            ->setExtra('icon', 'mail')
            ->setExtra('orderNumber', 156);
    }
}
