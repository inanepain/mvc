<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

use Inane\Http\Request;
use Inane\Routing\RouteMatch;

/**
 * Routing lifecycle event.
 *
 * @version $Version$
 */
final class RoutingEvent extends MvcEvent {
    /**
     * @param Request         $request    The incoming request.
     * @param RouteMatch|null $routeMatch Route matched so far, if any.
     */
    public function __construct(
        public readonly Request $request,
        public private(set) ?RouteMatch $routeMatch = null,
    ) {}

    /**
     * Sets the matched route.
     *
     * @param RouteMatch $routeMatch The matched route.
     *
     * @return void
     */
    public function setRouteMatch(RouteMatch $routeMatch): void {
        $this->routeMatch = $routeMatch;
    }

    /**
     * @inheritDoc
     */
    public function phase(): Phase {
        return Phase::Routing;
    }
}
