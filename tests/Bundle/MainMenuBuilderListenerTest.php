<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\MenuFactory;
use Masilia\Bundle\IbexaNewsletter\EventListener\MainMenuBuilderListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class MainMenuBuilderListenerTest extends TestCase
{
    private function build(bool $granted, bool $withAdmin = true): ConfigureMenuEvent
    {
        $factory = new MenuFactory();
        $menu = $factory->createItem('root');
        if ($withAdmin) {
            $menu->addChild('main__admin');
        }
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => $granted && $attribute instanceof Attribute && $attribute->module === 'masilia_newsletter' && $attribute->function === 'view_subscribers');
        $event = new ConfigureMenuEvent($factory, $menu);
        (new MainMenuBuilderListener($checker))->onMainMenuBuild($event);

        return $event;
    }

    public function testWhoMaySeeTheSubscribersGetsTheMenuEntryUnderAdmin(): void
    {
        $item = $this->build(true)->getMenu()->getChild('main__admin')?->getChild('main__admin__masilia_newsletter');

        self::assertNotNull($item);
        self::assertSame('menu.newsletter', $item->getLabel());
        self::assertSame('masilia_ibexa_newsletter', $item->getExtra('translation_domain'));
    }

    public function testWhoMayNotSeeThemGetsNothing(): void
    {
        self::assertNull($this->build(false)->getMenu()->getChild('main__admin')?->getChild('main__admin__masilia_newsletter'));
    }

    public function testWithoutTheAdminGroupNothingIsAdded(): void
    {
        self::assertCount(0, $this->build(true, false)->getMenu()->getChildren());
    }
}
