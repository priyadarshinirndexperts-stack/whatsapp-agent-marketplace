<?php

namespace App\Domains\Integrations\Exceptions;

use RuntimeException;

/**
 * A connected calendar could not be read reliably, so availability must not be assumed.
 */
class CalendarUnavailableException extends RuntimeException {}
