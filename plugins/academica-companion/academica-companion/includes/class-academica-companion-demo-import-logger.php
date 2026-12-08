<?php
/**
 * Keeps the importer library's messages.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The library's logger, with the property it writes to declared (PHP 8.2
 * and later warn about undeclared properties).
 */
class Academica_Companion_Demo_Import_Logger extends \AwesomeMotive\WPContentImporter2\WPImporterLogger {

	/**
	 * Messages: timestamp, level, message, context.
	 *
	 * @var array
	 */
	public $messages = array();
}
