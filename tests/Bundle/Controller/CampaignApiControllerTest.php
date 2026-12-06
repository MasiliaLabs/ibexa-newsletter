<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Masilia\Bundle\IbexaNewsletter\Controller\CampaignApiController;
use Masilia\IbexaNewsletter\Tests\Support\CampaignWorld;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** The API of the campaigns through its controller: the policy `send` for everything, and what each answer looks like. */
final class CampaignApiControllerTest extends TestCase
{
    private CampaignWorld $world;

    /** @param list<string> $granted */
    private function controller(array $granted): CampaignApiController
    {
        $this->world ??= new CampaignWorld($this->createStub(ContentService::class));
        $controller = new CampaignApiController($this->world->admin, $this->world->dashboard);
        $checker = new readonly class($granted) implements AuthorizationCheckerInterface {
            /** @param list<string> $granted */
            public function __construct(private array $granted)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return $attribute instanceof Attribute && $attribute->module === 'masilia_newsletter' && in_array($attribute->function, $this->granted, true);
            }
        };
        $controller->setContainer(new readonly class($checker) implements ContainerInterface {
            public function __construct(private AuthorizationCheckerInterface $checker)
            {
            }

            public function get(string $id): mixed
            {
                return $this->checker;
            }

            public function has(string $id): bool
            {
                return $id === 'security.authorization_checker';
            }
        });

        return $controller;
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body): Request
    {
        return new Request([], [], [], [], [], [], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function data(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testEverythingNeedsThePolicySendAndViewingTheSubscribersIsNotEnough(): void
    {
        $controller = $this->controller(['view_subscribers', 'manage_subscribers', 'export_subscribers']);

        $this->expectException(AccessDeniedException::class);
        $controller->performAccessCheck();
    }

    public function testACampaignIsMadeShownEditedAndDeleted(): void
    {
        $controller = $this->controller(['send']);

        $created = $controller->create(self::json(CampaignWorld::valid()));
        self::assertSame(201, $created->getStatusCode());
        $id = (int) self::data($created)['id'];

        $list = self::data($controller->list());
        self::assertSame([['name' => 'site', 'list' => 'fr'], ['name' => 'site_fr', 'list' => 'fr']], $list['sites']);
        self::assertArrayNotHasKey('defaultTemplate', $list);
        self::assertCount(1, $list['items']);

        $one = self::data($controller->get($id));
        self::assertSame('draft', $one['status']);
        self::assertArrayHasKey('report', $one);

        self::assertSame('Edited', self::data($controller->update(self::json(['name' => 'Edited'] + CampaignWorld::valid()), $id))['name']);
        self::assertSame(204, $controller->delete($id)->getStatusCode());
        self::assertSame(404, $controller->get($id)->getStatusCode());
    }

    public function testAWrongFormIs422WithItsProblems(): void
    {
        $controller = $this->controller(['send']);

        $response = $controller->create(self::json(['name' => '']));

        self::assertSame(422, $response->getStatusCode());
        self::assertContains('name', array_column(self::data($response)['problems'], 'path'));
        self::assertSame(422, $controller->create(new Request([], [], [], [], [], [], 'not json'))->getStatusCode());
    }

    public function testPreviewTestScheduleAndSendWithTheNumberThePersonSaw(): void
    {
        $controller = $this->controller(['send']);
        $id = (int) self::data($controller->create(self::json(CampaignWorld::valid())))['id'];

        self::assertStringContainsString('News of May', self::data($controller->preview($id))['html']);
        self::assertSame(['sent' => 2], self::data($controller->test(self::json(['addresses' => ['a@example.org', 'b@example.org', 5]]), $id)));
        self::assertSame(422, $controller->test(self::json(['addresses' => []]), $id)->getStatusCode());

        self::assertSame('scheduled', self::data($controller->schedule(self::json(['at' => '2099-01-01T10:00:00+00:00']), $id))['status']);
        self::assertSame('draft', self::data($controller->unschedule($id))['status']);

        $this->world->confirmed('x@example.org');
        self::assertSame(409, $controller->send(self::json(['recipients' => 7]), $id)->getStatusCode(), 'the number the person saw is not the number of people');
        self::assertSame(409, $controller->send(self::json([]), $id)->getStatusCode(), 'no number at all');
        self::assertSame('sending', self::data($controller->send(self::json(['recipients' => 1]), $id))['status']);
    }

    public function testCancelAndRetryAnswerWithTheCampaign(): void
    {
        $controller = $this->controller(['send']);
        $id = (int) self::data($controller->create(self::json(CampaignWorld::valid())))['id'];
        $this->world->confirmed('x@example.org');
        $controller->send(self::json(['recipients' => 1]), $id);

        $cancelled = self::data($controller->cancel($id));

        self::assertSame(['cancelled', 0], [$cancelled['status'], $cancelled['skipped']]);
        self::assertSame(409, $controller->retry($id)->getStatusCode());
        self::assertSame(409, $controller->cancel($id)->getStatusCode());
    }

    public function testTheNumbersOfACampaignAreJsonAndACsvThatCannotRunAsAFormula(): void
    {
        $controller = $this->controller(['send']);
        $id = (int) self::data($controller->create(self::json(['name' => '=cmd|calc'] + CampaignWorld::valid())))['id'];

        $stats = self::data($controller->stats($id));
        self::assertSame($id, $stats['campaign']);
        self::assertSame(0, $stats['mails']['sent']);

        $csv = $controller->statsCsv($id);
        self::assertStringContainsString('attachment; filename="campaign-'.$id.'-stats.csv"', (string) $csv->headers->get('Content-Disposition'));
        self::assertStringStartsWith("metric,value\n", (string) $csv->getContent());
        self::assertStringContainsString("campaign,'=cmd|calc\n", (string) $csv->getContent(), 'a name that starts with = is written as text');
        self::assertSame(404, $controller->stats(999)->getStatusCode());
        self::assertSame(404, $controller->statsCsv(999)->getStatusCode());
    }
}
