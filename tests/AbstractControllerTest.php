<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\AbstractController;
use Inane\Mvc\RequestContext;
use Inane\Routing\RouteMatch;
use Inane\ServiceManager\ServiceManager;
use Inane\Stdlib\Exception\RuntimeException;
use Inane\View\ViewManager;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the controller base class.
 */
final class AbstractControllerTest extends TestCase {
    /**
     * The controller initialises itself and reads the request context.
     *
     * @return void
     * @throws RuntimeException
     */
    #[RunInSeparateProcess]
    public function testControllerReadsContext(): void {
        $routeMatch = new RouteMatch([]);
        $context = new class($routeMatch) implements RequestContext {
            /**
             * The incoming request.
             */
            public Request $request;

            /**
             * The response being built.
             */
            public Response $response;

            /**
             * @param RouteMatch $routeMatch Route matched for the request.
             */
            public function __construct(public RouteMatch $routeMatch) {
                $this->request = new Request();
                $this->response = new Response();
            }
            /**
             * @inheritDoc
             */
            public function viewManager(): ViewManager {
                return new ViewManager();
            }
        };
        // Controllers resolve the context from the service manager.
        ServiceManager::getInstance()->register(RequestContext::class, fn() => $context);

        $controller = new class extends AbstractController {
            /**
             * Whether initialise() has run.
             */
            public bool $initialised = false;

            /**
             * @inheritDoc
             */
            protected function initialise(): void { $this->initialised = true; }

            /**
             * @return RouteMatch The route match read from the context.
             */
            public function route(): RouteMatch { return $this->routeMatch; }

            /**
             * @return ViewManager The view manager read from the context.
             */
            public function views(): ViewManager { return $this->viewManager(); }
        };

        $this->assertTrue($controller->initialised);
        $this->assertSame($routeMatch, $controller->route());
        $this->assertInstanceOf(ViewManager::class, $controller->views());
    }
}
