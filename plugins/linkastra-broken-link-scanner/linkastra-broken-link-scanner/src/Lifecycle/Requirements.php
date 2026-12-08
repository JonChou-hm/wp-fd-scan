<?php
/**
 * Minimum PHP / WordPress version guard.
 *
 * Kept free of PHP 7+ syntax on purpose: it must be able to run and report
 * a friendly message on the very environments it rejects.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks the runtime against the plugin's minimum requirements.
 */
final class Requirements {

	const MIN_PHP = '7.4';
	const MIN_WP  = '5.9';

	/**
	 * PHP version under test.
	 *
	 * @var string
	 */
	private $php_version;

	/**
	 * WordPress version under test.
	 *
	 * @var string
	 */
	private $wp_version;

	/**
	 * Constructor. Defaults to the running environment.
	 *
	 * @param string|null $php_version PHP version, or null for PHP_VERSION.
	 * @param string|null $wp_version  WordPress version, or null for the global $wp_version.
	 */
	public function __construct( $php_version = null, $wp_version = null ) {
		if ( null === $wp_version ) {
			$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '0';
		}

		$this->php_version = null === $php_version ? PHP_VERSION : (string) $php_version;
		$this->wp_version  = (string) $wp_version;
	}

	/**
	 * Whether every requirement is met.
	 *
	 * @return bool
	 */
	public function met() {
		return array() === $this->failures();
	}

	/**
	 * Machine-readable list of unmet requirements: 'php' and/or 'wp'.
	 *
	 * Does not translate anything, so it is safe to call while the plugin file
	 * loads (before `init`, when calling __() would trigger a notice in WP 6.7+).
	 *
	 * @return string[]
	 */
	public function failures() {
		$failures = array();

		if ( version_compare( $this->php_version, self::MIN_PHP, '<' ) ) {
			$failures[] = 'php';
		}

		if ( version_compare( $this->wp_version, self::MIN_WP, '<' ) ) {
			$failures[] = 'wp';
		}

		return $failures;
	}

	/**
	 * Human-readable, translated list of unmet requirements.
	 *
	 * @return string[]
	 */
	public function errors() {
		$errors   = array();
		$failures = $this->failures();

		if ( in_array( 'php', $failures, true ) ) {
			$errors[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'Linkastra - Broken Link Scanner requires PHP %1$s or later. This site runs PHP %2$s.', 'linkastra-broken-link-scanner' ),
				self::MIN_PHP,
				$this->php_version
			);
		}

		if ( in_array( 'wp', $failures, true ) ) {
			$errors[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'Linkastra - Broken Link Scanner requires WordPress %1$s or later. This site runs WordPress %2$s.', 'linkastra-broken-link-scanner' ),
				self::MIN_WP,
				$this->wp_version
			);
		}

		return $errors;
	}

	/**
	 * Print an admin notice listing unmet requirements (hooked to admin_notices).
	 *
	 * @return void
	 */
	public function render_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$errors = $this->errors();

		if ( array() === $errors ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Linkastra - Broken Link Scanner is inactive.', 'linkastra-broken-link-scanner' ) . '</strong></p><ul>';

		foreach ( $errors as $error ) {
			echo '<li>' . esc_html( $error ) . '</li>';
		}

		echo '</ul></div>';
	}
}
