<?php

declare(strict_types=1);

namespace Inane\Mvc;

use Attribute;

/**
 * Marks a class as aware of the current HTTP request.
 *
 * @version $Version$
 */
#[Attribute(Attribute::TARGET_CLASS)]
class RequestAwareAttribute {}
