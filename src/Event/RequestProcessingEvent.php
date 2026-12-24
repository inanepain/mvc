<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

use Inane\Http\Request;

/**
 * Request-processing lifecycle event.
 *
 * @version $Version$
 */
final class RequestProcessingEvent extends MvcEvent {
    /**
     * @param Request $request The incoming request.
     */
    public function __construct(public private(set) Request $request) {}

    /**
     * Replaces the request.
     *
     * @param Request $request The new request.
     *
     * @return void
     */
    public function setRequest(Request $request): void {
        $this->request = $request;
    }

    /**
     * @inheritDoc
     */
    public function phase(): Phase {
        return Phase::RequestProcessing;
    }
}
