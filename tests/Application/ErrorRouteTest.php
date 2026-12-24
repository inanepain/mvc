<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Config\Config;
use Inane\Config\ConfigManager;
use Inane\Http\HttpStatus;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Routing\Route;
use Inane\Routing\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;
use ValueError;

/**
 * Tests the configurable home route and error responses.
 */
final class ErrorRouteTest extends TestCase {
    /**
     * Creates an application with only a router and configuration.
     *
     * @param array<string, string> $router Router config.
     * @param string                $path   Request path.
     * @param string                $method Request method.
     *
     * @return AbstractWeb
     *
     * @throws Throwable If the routes cannot be read.
     */
    private function app(array $router = [], string $path = '/missing', string $method = 'GET'): AbstractWeb {
        $controller = new class() {
            #[Route(path: '/', name: 'home')]
            public function homeTask(): void {
            }

            #[Route(path: '/start', name: 'start')]
            public function startTask(): void {
            }
        };

        return new class(new Router([$controller::class]), new Config(['router' => $router]), new Request(method: $method, uri: 'http://localhost' . $path)) extends AbstractWeb {
            public function __construct(Router $router, Config $config, Request $request) {
                // Skip the parent constructor to avoid building services.
                $this->configManager = ConfigManager::instance()->setConfig($config);
                $this->router = $router;
                $this->request = $request;
            }

            public function error(HttpStatus $status): Response {
                return $this->errorResponse($status, 'error');
            }
        };
    }

    /**
     * @return array<string, array{HttpStatus}>
     */
    public static function errors(): array {
        return ['not found' => [HttpStatus::NotFound], 'forbidden' => [HttpStatus::Forbidden]];
    }

    /**
     * By default the error status is kept and refreshes to the home route.
     *
     * @throws Throwable
     */
    #[DataProvider('errors')]
    public function testRefreshByDefault(HttpStatus $status): void {
        $response = $this->app()->error($status);

        self::assertSame($status->value, $response->getStatusCode());
        self::assertSame('5; url=/', $response->getHeaderLine('Refresh'));
        self::assertFalse($response->hasHeader('Location'));
    }

    /**
     * The home route name is configurable.
     *
     * @throws Throwable
     */
    public function testCustomHomeRoute(): void {
        $app = $this->app(['home' => 'start']);

        self::assertSame('/start', $app->homeUrl());
        self::assertSame('5; url=/start', $app->error(HttpStatus::NotFound)->getHeaderLine('Refresh'));
    }

    /**
     * Errors can redirect immediately.
     *
     * @throws Throwable
     */
    #[DataProvider('errors')]
    public function testRedirect(HttpStatus $status): void {
        $response = $this->app(['home' => 'start', 'onError' => 'redirect'])->error($status);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/start', $response->getHeaderLine('Location'));
        self::assertFalse($response->hasHeader('Refresh'));
    }

    /**
     * A failing home page is not redirected to itself.
     *
     * @throws Throwable
     */
    public function testNoRedirectLoop(): void {
        $response = $this->app(['onError' => 'redirect'], '/')->error(HttpStatus::Forbidden);

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($response->hasHeader('Location'));

    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeMethods(): array {
        return ['post' => ['POST'], 'put' => ['PUT'], 'patch' => ['PATCH'], 'delete' => ['DELETE']];
    }

    /**
     * Other methods are redirected with a 303, so the client follows with a GET.
     *
     * @throws Throwable
     */
    #[DataProvider('unsafeMethods')]
    public function testRedirectChangesMethodToGet(string $method): void {
        $response = $this->app(['onError' => 'redirect'], '/', $method)->error(HttpStatus::NotFound);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->getHeaderLine('Location'));
    }

    /**
     * A mistyped action is reported.
     *
     * @throws Throwable
     */
    public function testUnknownAction(): void {
        $this->expectException(ValueError::class);

        $this->app(['onError' => 'redirct'])->error(HttpStatus::NotFound);
    }
}
