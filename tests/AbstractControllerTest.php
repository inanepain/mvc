<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\AbstractController;
use Inane\Mvc\RequestContext;
use Inane\Routing\RouteMatch;
use Inane\ServiceManager\ServiceManager;
use Inane\View\ViewManager;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class AbstractControllerTest extends TestCase {
    #[RunInSeparateProcess]
    public function testControllerReadsContext(): void {
        $routeMatch = new RouteMatch([]);
        $context = new class($routeMatch) implements RequestContext {
            public Request $request;
            public Response $response;
            public function __construct(public RouteMatch $routeMatch) {
                $this->request = new Request();
                $this->response = new Response();
            }
            public function viewManager(): ViewManager {
                return new ViewManager();
            }
        };
        ServiceManager::getInstance()->register(RequestContext::class, fn() => $context);

        $controller = new class extends AbstractController {
            public bool $initialised = false;
            protected function initialise(): void { $this->initialised = true; }
            public function route(): RouteMatch { return $this->routeMatch; }
            public function views(): ViewManager { return $this->viewManager(); }
        };

        $this->assertTrue($controller->initialised);
        $this->assertSame($routeMatch, $controller->route());
        $this->assertInstanceOf(ViewManager::class, $controller->views());
    }
}
