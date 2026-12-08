<?php
/**
 * Lock_Acquire_Exception.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown by Db_Lock::request() when the named MySQL advisory lock
 * cannot be acquired within the specified timeout.
 */
class Lock_Acquire_Exception extends \RuntimeException {}
