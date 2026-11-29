<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Persistence;

use Masilia\IbexaNewsletter\Persistence\DoctrineListSiteStore;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ListSiteStoreTest extends TestCase
{
    private DoctrineListSiteStore $store;

    protected function setUp(): void
    {
        $this->store = new DoctrineListSiteStore(TestDatabase::entityManager());
    }

    public function testASiteaccessHasOneListAndLinkingItToAnotherTakesItFromTheFirst(): void
    {
        $this->store->replace('imal', ['site', 'site_fr']);
        $this->store->replace('africa', ['site_fr', 'africa_integrates']);

        self::assertSame(['africa_integrates' => 'africa', 'site' => 'imal', 'site_fr' => 'africa'], $this->sorted());
        self::assertSame('africa', $this->store->listOf('site_fr'));
        self::assertNull($this->store->listOf('nope'));
    }

    public function testTheSiteaccessesOfAListAreExactlyTheOnesGiven(): void
    {
        $this->store->replace('imal', ['site', 'site_fr', 'site_ar']);
        $this->store->replace('imal', ['site']);

        self::assertSame(['site' => 'imal'], $this->sorted());
        $this->store->replace('imal', []);
        self::assertSame([], $this->store->all());
    }

    public function testForgettingAListLetsItsSitesGo(): void
    {
        $this->store->replace('imal', ['site']);
        $this->store->replace('africa', ['africa_integrates']);

        $this->store->forget('imal');

        self::assertSame(['africa_integrates' => 'africa'], $this->store->all());
    }

    /** @return array<string, string> */
    private function sorted(): array
    {
        $all = $this->store->all();
        ksort($all);

        return $all;
    }
}
