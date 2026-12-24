<?php

declare(strict_types=1);

namespace Inane\Mvc\Event;

use Inane\Http\Response;

/**
 * Response lifecycle event.
 *
 * @version $Version$
 */
final class ResponseEvent extends MvcEvent {
    /**
     * Whether a listener has handled the response.
     */
    private bool $handled = false;

    /**
     * @param Response $response The response to send.
     */
    public function __construct(public readonly Response $response) {}

    /**
     * Marks the response as handled by a listener.
     *
     * @return void
     */
    public function markHandled(): void {
        $this->handled = true;
    }

    /**
     * Whether a listener has handled the response.
     *
     * @return bool
     */
    public function isHandled(): bool {
        return $this->handled;
    }

    /**
     * @inheritDoc
     */
    public function phase(): Phase {
        return Phase::Response;
    }
}
