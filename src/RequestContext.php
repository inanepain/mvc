<?php

declare(strict_types=1);

namespace Inane\Mvc;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Routing\RouteMatch;
use Inane\View\ViewManager;

/**
 * Per-request state a controller reads from the running application.
 *
 * @version $Version$
 */
interface RequestContext {
    /**
     * Route matched for the current request.
     */
    public RouteMatch $routeMatch { get; }

    /**
     * The incoming HTTP request.
     */
    public Request $request { get; }

    /**
     * The HTTP response being built.
     */
    public Response $response { get; }

    /**
     * View manager used to render view models.
     *
     * @return ViewManager The view manager of the application.
     */
    public function viewManager(): ViewManager;
}
