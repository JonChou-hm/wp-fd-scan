<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * A tool could not do what was asked (an MCP tool error, `isError: true`): the message is for the AI
 * app, in plain words, and says what to do instead.
 */
final class ToolError extends \RuntimeException
{
}
