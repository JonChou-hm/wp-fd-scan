<?php
/**
 * Thrown when a document is rejected.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Document;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Its message is translated and safe to show to the user.
 */
final class ValidationException extends RuntimeException {}
