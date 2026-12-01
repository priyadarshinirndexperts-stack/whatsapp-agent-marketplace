<?php

namespace App\Domains\Integrations\Exceptions;

use RuntimeException;

/**
 * An MCP server could not be reached or replied in an unexpected way. Messages are safe to show to the client.
 */
class McpException extends RuntimeException {}
