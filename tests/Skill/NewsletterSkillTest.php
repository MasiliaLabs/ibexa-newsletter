<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Skill;

use Masilia\IbexaNewsletter\Skill\NewsletterSkill;
use PHPUnit\Framework\TestCase;

final class NewsletterSkillTest extends TestCase
{
    public function testItNamesTheCapabilityOfThePackageAndWarnsAboutPersonalData(): void
    {
        $skill = new NewsletterSkill();

        self::assertSame('The newsletter', $skill->name());
        self::assertStringContainsString('newsletter.subscribers.list', $skill->instructions());
        self::assertStringContainsString('Personal data', $skill->instructions());
    }
}
