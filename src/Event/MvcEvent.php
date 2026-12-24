<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

use Inane\Event\StoppableEvent;

/**
 * Base class for MVC lifecycle events.
 *
 * @version $Version$
 */
abstract class MvcEvent extends StoppableEvent {
    /**
     * Lifecycle phase this event represents.
     *
     * @return Phase
     */
    abstract public function phase(): Phase;
}
