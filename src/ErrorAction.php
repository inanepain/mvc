<?php

declare(strict_types=1);

namespace Inane\Mvc;

/**
 * How a web application answers a routing or access error.
 *
 * @version $Version$
 */
enum ErrorAction: string {
    /**
     * Keep the error status and refresh to the home route after a short delay.
     */
    case Refresh = 'refresh';

    /**
     * Redirect to the home route immediately.
     */
    case Redirect = 'redirect';
}
