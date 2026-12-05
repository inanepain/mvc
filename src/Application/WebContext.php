<?php

declare(strict_types=1);

namespace Inane\Mvc\Application;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\RequestContext;
use Inane\Routing\RouteMatch;
use Inane\View\ViewManager;

/**
 * Exposes a web application's per-request state to controllers.
 */
final class WebContext implements RequestContext {
    public RouteMatch $routeMatch {
        get => $this->web->routeMatch;
    }

    public Request $request {
        get => $this->web->request;
    }

    public Response $response {
        get => $this->web->response;
    }

    /**
     * @param AbstractWeb $web Running web application.
     */
    public function __construct(private readonly AbstractWeb $web) {}

    /**
     * @inheritDoc
     */
    public function viewManager(): ViewManager {
        return $this->web->viewManager();
    }
}
