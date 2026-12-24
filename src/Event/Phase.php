<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

/**
 * Lifecycle phases of an MVC request.
 *
 * @version $Version$
 */
enum Phase: string {
    /**
     * Request is being prepared before routing.
     */
    case RequestProcessing = 'request.processing';
    /**
     * Request is being matched to a route.
     */
    case Routing = 'routing';
    /**
     * Matched route result is being rendered.
     */
    case Rendering = 'rendering';
    /**
     * Response is ready to be sent.
     */
    case Response = 'response';
}
