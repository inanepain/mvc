<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Event\Attribute\Listener;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Mvc\Event\RenderingEvent;
use Inane\Mvc\Event\RequestProcessingEvent;
use Inane\Mvc\Event\ResponseEvent;
use Inane\Mvc\Event\RoutingEvent;
use Inane\Routing\Exception\InvalidRouteException;
use Inane\Routing\Route;
use Inane\Routing\Router;
use Inane\Stdlib\Exception\RuntimeException;
use Inane\View\Model\JsonModel;
use Inane\View\ViewManager;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Tests the event pipeline of the web application.
 */
final class WebPipelineTest extends TestCase {
    /**
     * Controller providing the routes under test.
     *
     * @return object
     */
    private function controller(): object {
        return new class() {
            #[Route(path: '/page', name: 'page')]
            public function pageTask(): array {
                return ['title' => 'Page'];
            }

            #[Route(path: '/json', name: 'json')]
            public function jsonTask(): JsonModel {
                return new JsonModel(['ok' => true]);
            }

            #[Route(path: '/raw', name: 'raw')]
            public function rawTask(): string {
                return 'raw';
            }

            #[Route(path: '/direct', name: 'direct')]
            public function directTask(): Response {
                return new Response('direct');
            }
        };
    }

    /**
     * Creates an application for a request path. Nothing is sent, so the test process is not ended.
     *
     * @param string $path Request path.
     *
     * @return AbstractWeb
     *
     * @throws Throwable If the routes cannot be read.
     */
    private function app(string $path = '/page'): AbstractWeb {
        $router = new Router([$this->controller()::class]);
        $request = new Request(method: 'GET', uri: 'http://localhost' . $path);

        return new class($router, $request) extends AbstractWeb {
            /**
             * Stages reached, in order.
             *
             * @var string[]
             */
            public array $stages = [];

            /**
             * @param Router  $router  Router under test.
             * @param Request $request Request under test.
             */
            public function __construct(Router $router, Request $request) {
                // Skip the parent constructor to avoid building services.
                $this->router = $router;
                $this->request = $request;
                $this->viewManager = new ViewManager();
                $this->configureEvents();
            }

            /**
             * Replaces sending, so tests can observe the response.
             *
             * @return never
             *
             * @throws RuntimeException
             */
            protected function responding(): never {
                throw new RuntimeException('responding');
            }

            /**
             * Matches the request to a route, as the routing stage does.
             *
             * @return void
             *
             * @throws Throwable
             */
            public function matchRoute(): void {
                $this->routeMatch = $this->router->match($this->request);
            }

            /**
             * Runs the controller rendering step for the matched route.
             *
             * @return void
             *
             * @throws Throwable
             */
            public function render(): void {
                $this->rendering();
            }
        };
    }

    /**
     * Listeners that stand in for rendering and responding, so nothing is sent.
     *
     * @param AbstractWeb $app Application under test.
     *
     * @return void
     */
    private function answerStages(AbstractWeb $app): void {
        $app->addEventListener(RenderingEvent::class, fn(RenderingEvent $e) => $e->setResponse(new Response('done')), 200);
        $app->addEventListener(ResponseEvent::class, fn(ResponseEvent $e) => $e->markHandled(), 200);
    }

    /**
     * Stages run in order: request, routing, rendering, response.
     *
     * @throws Throwable
     */
    public function testStageOrder(): void {
        $app = $this->app();
        $app->addEventListener(RequestProcessingEvent::class, function () use ($app) { $app->stages[] = 'request'; });
        $app->addEventListener(RoutingEvent::class, function () use ($app) { $app->stages[] = 'routing'; }, -200);
        $app->addEventListener(RenderingEvent::class, function (RenderingEvent $e) use ($app) {
            $app->stages[] = 'rendering';
            $e->setResponse(new Response('done'));
        }, 200);
        $app->addEventListener(ResponseEvent::class, function (ResponseEvent $e) use ($app) {
            $app->stages[] = 'response';
            $e->markHandled();
        }, 200);

        self::assertNull($app->run());
        self::assertSame(['request', 'routing', 'rendering', 'response'], $app->stages);
    }

    /**
     * A listener-supplied route is used and passed on, without matching the request.
     *
     * @throws Throwable
     */
    public function testListenerSuppliedRouteIsUsed(): void {
        $app = $this->app('/json');
        $supplied = new Router([$this->controller()::class])->match(new Request(method: 'GET', uri: 'http://localhost/json'));
        $app->addEventListener(RoutingEvent::class, fn(RoutingEvent $e) => $e->setRouteMatch($supplied), 200);
        $this->answerStages($app);

        self::assertNull($app->run());
        self::assertSame('json', $supplied->route->getName());
    }

    /**
     * A listener-supplied response skips controller rendering.
     *
     * @throws Throwable
     */
    public function testListenerSuppliedResponseSkipsController(): void {
        $app = $this->app('/page');
        $response = new Response('supplied');
        $app->addEventListener(RenderingEvent::class, fn(RenderingEvent $e) => $e->setResponse($response), 200);
        $sent = null;
        $app->addEventListener(ResponseEvent::class, function (ResponseEvent $e) use (&$sent) {
            $sent = $e->response;
            $e->markHandled();
        }, 200);

        self::assertNull($app->run());
        self::assertSame($response, $sent);
    }

    /**
     * A routing listener that stops propagation without a route is an error.
     *
     * @throws Throwable
     */
    public function testRoutingWithoutMatchThrows(): void {
        $app = $this->app();
        $app->addEventListener(RoutingEvent::class, fn(RoutingEvent $e) => $e->stopPropagation(), 200);

        $this->expectException(InvalidRouteException::class);
        $app->run();
    }

    /**
     * A rendering listener that stops propagation without a response is an error.
     *
     * @throws Throwable
     */
    public function testRenderingWithoutResponseThrows(): void {
        $app = $this->app();
        $app->addEventListener(RenderingEvent::class, fn(RenderingEvent $e) => $e->stopPropagation(), 200);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('did not produce an HTTP response');
        $app->run();
    }

    /**
     * A response listener that stops propagation without handling is an error.
     *
     * @throws Throwable
     */
    public function testResponseNotHandledThrows(): void {
        $app = $this->app();
        $app->addEventListener(RenderingEvent::class, fn(RenderingEvent $e) => $e->setResponse(new Response('x')), 200);
        $app->addEventListener(ResponseEvent::class, fn(ResponseEvent $e) => $e->stopPropagation(), 200);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('did not handle');
        $app->run();
    }

    /**
     * Listeners above the core priority run before the built-in response handler.
     *
     * @throws Throwable
     */
    public function testListenersRunBeforeCoreHandler(): void {
        $app = $this->app();
        $order = [];
        $app->addEventListener(RenderingEvent::class, fn(RenderingEvent $e) => $e->setResponse(new Response('x')), 200);
        $app->addEventListener(ResponseEvent::class, function () use (&$order) { $order[] = 'custom'; }, 0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('responding');
        try {
            $app->run();
        } finally {
            self::assertSame(['custom'], $order);
        }
    }

    /**
     * A view model returned by a controller is rendered to the response.
     *
     * @throws Throwable
     */
    public function testViewModelIsRendered(): void {
        $app = $this->app('/json');
        $app->matchRoute();
        $app->render();

        self::assertSame(['ok' => true], json_decode((string) $app->response->getBody(), true));
    }

    /**
     * A response returned by a controller bypasses rendering.
     *
     * @throws Throwable
     */
    public function testDirectResponseIsUsed(): void {
        $app = $this->app('/direct');
        $app->matchRoute();
        $app->render();

        self::assertSame('direct', (string) $app->response->getBody());
    }

    /**
     * Controllers must return a model, array or response.
     *
     * @throws Throwable
     */
    public function testInvalidControllerResultThrows(): void {
        $app = $this->app('/raw');
        $app->matchRoute();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Web controllers must return');
        $app->render();
    }

    /**
     * An attributed listener object is registered.
     *
     * @throws Throwable
     */
    public function testAttributedListenerObject(): void {
        $app = $this->app();
        $this->answerStages($app);
        $listener = new class() {
            public bool $called = false;

            #[Listener(event: ResponseEvent::class, priority: 300)]
            public function onResponse(ResponseEvent $e): void {
                $this->called = true;
            }
        };
        $app->addEventListenerObject($listener);

        self::assertNull($app->run());
        self::assertTrue($listener->called);
    }
}
