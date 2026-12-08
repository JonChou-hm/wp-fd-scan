<?php
/**
 * Compatibility rules. Keys: functions/classes (lowercase), constants (exact case), casts (lowercase
 * cast name), syntax (fixed ids used by the scanner). Each rule: deprecated => version and/or
 * removed => version, replacement => short advice.
 *
 * Every rule is verified against real PHP binaries in tests/ (php-wasm 7.4 → 8.5).
 *
 * @package Versionsafe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$versionsafe_generated = require __DIR__ . '/rules-generated.php';

// Hand-curated rules win over generated ones for the same key (both are verified by tests/rules-oracle).
$versionsafe_hand = array(
	'functions' => array(
		'each'            => array( 'deprecated' => '7.2', 'removed' => '8.0', 'replacement' => 'foreach' ),
		'create_function' => array( 'deprecated' => '7.2', 'removed' => '8.0', 'replacement' => 'an anonymous function: function () { ... }' ),
		'money_format'    => array( 'deprecated' => '7.4', 'removed' => '8.0', 'replacement' => 'NumberFormatter' ),
		'strftime'        => array( 'deprecated' => '8.1', 'replacement' => 'date() or IntlDateFormatter' ),
		'utf8_encode'     => array( 'deprecated' => '8.2', 'replacement' => 'mb_convert_encoding( $s, \'UTF-8\', \'ISO-8859-1\' )' ),
		'utf8_decode'     => array( 'deprecated' => '8.2', 'replacement' => 'mb_convert_encoding( $s, \'ISO-8859-1\', \'UTF-8\' )' ),
	),
	'classes'   => array(),
	'constants' => array(
		'FILTER_SANITIZE_STRING' => array( 'deprecated' => '8.1', 'replacement' => 'htmlspecialchars() or a specific filter' ),
		'E_STRICT'               => array( 'deprecated' => '8.4', 'replacement' => 'remove it — E_STRICT is no longer used' ),
	),
	'casts'     => array(
		'real'    => array( 'deprecated' => '7.4', 'removed' => '8.0', 'replacement' => '(float)' ),
		'unset'   => array( 'deprecated' => '7.2', 'removed' => '8.0', 'replacement' => '= null' ),
		'boolean' => array( 'deprecated' => '8.5', 'replacement' => '(bool)' ),
		'integer' => array( 'deprecated' => '8.5', 'replacement' => '(int)' ),
		'double'  => array( 'deprecated' => '8.5', 'replacement' => '(float)' ),
		'binary'  => array( 'deprecated' => '8.5', 'replacement' => '(string)' ),
	),
	'syntax'    => array(
		'dollar_brace_interpolation' => array( 'deprecated' => '8.2', 'replacement' => 'use {$var} instead of ${var}' ),
		'implicit_nullable'          => array( 'deprecated' => '8.4', 'replacement' => 'make the type explicitly nullable: ?Type $x = null' ),
		'backtick_operator'          => array( 'deprecated' => '8.5', 'replacement' => 'shell_exec()' ),
	),
);

foreach ( $versionsafe_generated as $versionsafe_group => $versionsafe_entries ) {
	$versionsafe_hand[ $versionsafe_group ] = ( isset( $versionsafe_hand[ $versionsafe_group ] ) ? $versionsafe_hand[ $versionsafe_group ] : array() ) + $versionsafe_entries;
}
return $versionsafe_hand;
