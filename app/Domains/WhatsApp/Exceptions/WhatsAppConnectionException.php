<?php

namespace App\Domains\WhatsApp\Exceptions;

use RuntimeException;

/**
 * A WhatsApp connection problem whose message is written for, and safe to show to, the workspace user.
 */
class WhatsAppConnectionException extends RuntimeException {}
