<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle;

use Masilia\Bundle\IbexaNewsletter\Controller\AdminApiController;
use Masilia\Bundle\IbexaNewsletter\Controller\CampaignApiController;
use Masilia\Bundle\IbexaNewsletter\EventListener\CsrfTokenSubscriber;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CsrfTokenSubscriberTest extends TestCase
{
    private function event(string $method, ?string $token, string $class = AdminApiController::class): ControllerEvent
    {
        $request = Request::create('/api/masilia/newsletter/subscribers/1', $method);
        if ($token !== null) {
            $request->headers->set(CsrfTokenSubscriber::HEADER, $token);
        }
        $controller = (new ReflectionClass(AdminApiController::class))->newInstanceWithoutConstructor();

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), [$controller, 'delete'], $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function subscriber(): CsrfTokenSubscriber
    {
        $manager = new class implements CsrfTokenManagerInterface {
            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, 'good');
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return $token->getId() === 'rest' && $token->getValue() === 'good';
            }
        };

        return new CsrfTokenSubscriber($manager, 'rest');
    }

    public function testAWriteWithoutAValidTokenIsRefusedBeforeTheControllerRuns(): void
    {
        foreach ([null, 'bad'] as $token) {
            $event = $this->event('DELETE', $token);
            $this->subscriber()->onController($event);

            $response = ($event->getController())();
            self::assertInstanceOf(Response::class, $response);
            self::assertSame(403, $response->getStatusCode());
            self::assertStringContainsString('"csrf"', (string) $response->getContent());
        }
    }

    public function testAWriteWithTheTokenAndAReadWithoutOneGoThrough(): void
    {
        $write = $this->event('DELETE', 'good');
        $this->subscriber()->onController($write);
        self::assertIsArray($write->getController());

        $read = $this->event('GET', null);
        $this->subscriber()->onController($read);
        self::assertIsArray($read->getController());
    }

    public function testTheCampaignsApiIsGuardedToo(): void
    {
        $refused = $this->event('POST', null, CampaignApiController::class);
        $this->subscriber()->onController($refused);
        self::assertSame(403, ($refused->getController())()->getStatusCode());

        $allowed = $this->event('POST', 'good', CampaignApiController::class);
        $this->subscriber()->onController($allowed);
        self::assertIsArray($allowed->getController());
    }
}
