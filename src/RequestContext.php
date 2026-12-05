<?php

declare(strict_types=1);

namespace Inane\Mvc;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Routing\RouteMatch;
use Inane\View\ViewManager;

/**
 * Per-request state a controller reads from the running application.
 */
interface RequestContext {
    public RouteMatch $routeMatch { get; }

    public Request $request { get; }

    public Response $response { get; }

    /**
     * View manager used to render view models.
     *
     * @return ViewManager
     */
    public function viewManager(): ViewManager;
}
