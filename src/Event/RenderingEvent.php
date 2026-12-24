<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Routing\RouteMatch;

/**
 * Rendering lifecycle event.
 *
 * @version $Version$
 */
final class RenderingEvent extends MvcEvent {
    /**
     * @param Request       $request    The incoming request.
     * @param RouteMatch    $routeMatch Route matched for the request.
     * @param Response|null $response   Response produced so far, if any.
     */
    public function __construct(
        public readonly Request $request,
        public readonly RouteMatch $routeMatch,
        public private(set) ?Response $response = null,
    ) {}

    /**
     * Sets the rendered response.
     *
     * @param Response $response The response.
     *
     * @return void
     */
    public function setResponse(Response $response): void {
        $this->response = $response;
    }

    /**
     * @inheritDoc
     */
    public function phase(): Phase {
        return Phase::Rendering;
    }
}
