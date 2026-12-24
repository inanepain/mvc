<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Acl\Acl;
use Inane\Http\Request;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Mvc\Event\RoutingEvent;
use Inane\Routing\Route;
use Inane\Routing\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Tests the access control applied during routing.
 */
final class AclRoutingTest extends TestCase {
    /**
     * Controller providing the routes under test.
     *
     * @return object
     */
    private function controller(): object {
        return new class() {
            #[Route(path: '/open', name: 'open')]
            public function openTask(): void {
            }

            #[Route(path: '/closed', name: 'closed')]
            public function closedTask(): void {
            }

            #[Route(path: '/unlisted', name: 'unlisted')]
            public function unlistedTask(): void {
            }
        };
    }

    /**
     * Creates an application whose denial throws instead of sending.
     *
     * @param Acl|null $acl  Access control list.
     * @param string   $role Current role.
     *
     * @return AbstractWeb
     *
     * @throws Throwable If the routes cannot be read.
     */
    private function app(?Acl $acl, string $role = 'guest'): AbstractWeb {
        $router = new Router([$this->controller()::class]);

        return new class($router, $acl, $role) extends AbstractWeb {
            public function __construct(Router $router, ?Acl $acl, private readonly string $role) {
                // Skip the parent constructor to avoid building services.
                $this->router = $router;
                $this->acl = $acl;
            }

            public function route(RoutingEvent $event): void {
                $this->handleRoutingEvent($event);
            }

            protected function aclRole(): string {
                return $this->role;
            }

            protected function denyAccess(): never {
                throw new RuntimeException('denied');
            }
        };
    }

    /**
     * Guests may only access the open route.
     *
     * @return Acl
     *
     * @throws Throwable If the list cannot be created.
     */
    private function acl(): Acl {
        return new Acl()
            ->addPrivilege('access')
            ->addRole('guest')
            ->addResource('open')
            ->addResource('closed')
            ->allow('guest', 'open', 'access');
    }

    /**
     * Routes a path, optionally with the route already supplied by a listener.
     *
     * @param AbstractWeb $app      Application under test.
     * @param string      $path     Request path.
     * @param bool        $supplied Supply the route on the event.
     *
     * @return RoutingEvent
     *
     * @throws Throwable If routing fails or access is denied.
     */
    private function route(AbstractWeb $app, string $path, bool $supplied): RoutingEvent {
        $request = new Request(method: 'GET', uri: 'http://localhost' . $path);
        $match = $supplied ? new Router([$this->controller()::class])->match($request) : null;
        $event = new RoutingEvent($request, $match);
        $app->route($event);

        return $event;
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function sources(): array {
        return ['matched by router' => [false], 'supplied by listener' => [true]];
    }

    /**
     * Without a list every route is open.
     *
     * @throws Throwable
     */
    #[DataProvider('sources')]
    public function testOpenWithoutAcl(bool $supplied): void {
        self::assertNotNull($this->route($this->app(null), '/closed', $supplied)->routeMatch);
    }

    /**
     * An allowed route is passed on.
     *
     * @throws Throwable
     */
    #[DataProvider('sources')]
    public function testAllowed(bool $supplied): void {
        self::assertSame('open', $this->route($this->app($this->acl()), '/open', $supplied)->routeMatch?->route->getName());
    }

    /**
     * Denied, unregistered and unknown role requests are refused.
     *
     * @throws Throwable
     */
    #[DataProvider('sources')]
    public function testDenied(bool $supplied): void {
        foreach ([['guest', '/closed'], ['guest', '/unlisted'], ['nobody', '/open']] as [$role, $path]) {
            try {
                $this->route($this->app($this->acl(), $role), $path, $supplied);
                self::fail("$role was allowed $path");
            } catch (RuntimeException $e) {
                self::assertSame('denied', $e->getMessage());
            }
        }
    }
}
