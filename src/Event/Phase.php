<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

/**
 * Lifecycle phases of an MVC request.
 */
enum Phase: string {
    case RequestProcessing = 'request.processing';
    case Routing = 'routing';
    case Rendering = 'rendering';
    case Response = 'response';
}
