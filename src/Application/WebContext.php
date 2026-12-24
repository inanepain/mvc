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
 *
 * @version $Version$
 */
final class WebContext implements RequestContext {
    /**
     * Route matched for the current request.
     */
    public RouteMatch $routeMatch {
        get => $this->web->routeMatch;
    }

    /**
     * The incoming HTTP request.
     */
    public Request $request {
        get => $this->web->request;
    }

    /**
     * The HTTP response being built.
     */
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
