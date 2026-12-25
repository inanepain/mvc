<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Http\Request;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Mvc\Application\WebContext;
use Inane\Mvc\RequestContext;
use Inane\Routing\RouteMatch;
use Inane\Routing\Router;
use Inane\View\ViewManager;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Tests the request context backed by a web application.
 */
final class WebContextTest extends TestCase {
    /**
     * Creates a web application with a matched route, without sending anything.
     *
     * @return AbstractWeb
     *
     * @throws Throwable If the routes cannot be read.
     */
    private function web(): AbstractWeb {
        $controller = new class() {
            #[\Inane\Routing\Route(path: '/page', name: 'page')]
            public function pageTask(): void {
            }
        };
        $router = new Router([$controller::class]);
        $request = new Request(method: 'GET', uri: 'http://localhost/page');

        return new class($router, $request) extends AbstractWeb {
            /**
             * @param Router  $router  Router under test.
             * @param Request $request Request under test.
             *
             * @throws Throwable
             */
            public function __construct(Router $router, Request $request) {
                // Skip the parent constructor to avoid building services.
                $this->router = $router;
                $this->request = $request;
                $this->viewManager = new ViewManager();
                $this->routeMatch = $router->match($request);
            }
        };
    }

    /**
     * The context exposes the application state.
     *
     * @return void
     * @throws Throwable
     */
    public function testExposesApplicationState(): void {
        $web = $this->web();
        $context = new WebContext($web);

        $this->assertInstanceOf(RequestContext::class, $context);
        $this->assertSame($web->routeMatch, $context->routeMatch);
        $this->assertInstanceOf(RouteMatch::class, $context->routeMatch);
        $this->assertSame('page', $context->routeMatch->route->getName());
        $this->assertSame($web->request, $context->request);
        $this->assertSame($web->response, $context->response);
    }

    /**
     * The context returns the application view manager.
     *
     * @return void
     * @throws Throwable
     */
    public function testViewManagerIsShared(): void {
        $web = $this->web();

        $this->assertSame($web->viewManager(), new WebContext($web)->viewManager());
    }
}
