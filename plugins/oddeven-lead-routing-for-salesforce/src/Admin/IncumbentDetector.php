<?php
/**
 * Detects another Contact Form 7 to Salesforce plugin running alongside this one.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Reports whether another plugin is also sending this site's forms to Salesforce.
 *
 * The cutover problem, and the reason this exists: a site migrating to Oddeven Lead Routing has
 * the plugin it is replacing still installed and still hooked into the same form.
 * Both fire on the same submission, and Salesforce gets the lead twice. Our own
 * idempotency key cannot help -- it is derived from our own rows, and the other
 * plugin has never heard of it.
 *
 * There is no safe automatic answer. Deactivating another plugin on a live site is
 * not ours to do, and silently declining to send would recreate the failure the
 * client is migrating away from. So this reports, clearly, on the screen where feeds
 * are configured, and the administrator decides when to switch over.
 *
 * Detection reads only what WordPress already knows about installed plugins: the
 * active plugin list, and whether a class or function is defined. It does not read
 * the other plugin's code or its stored configuration.
 */
final class IncumbentDetector {

	/**
	 * Plugin basename fragments that indicate a CF7 to Salesforce integration.
	 *
	 * Matched as substrings of the plugin file path, so a fork or a renamed directory
	 * is still caught.
	 *
	 * @var array<int, string>
	 */
	private const KNOWN_SLUGS = array(
		'cf7-salesforce',
		'contact-form-7-salesforce',
		'salesforce-cf7',
		'wpcf7-salesforce',
		'cf7-to-salesforce',
	);

	/**
	 * Active plugins that also send Contact Form 7 submissions to Salesforce.
	 *
	 * @return array<int, string> Plugin names, empty when none are active.
	 */
	public function conflicting_plugins(): array {
		$found = array();

		foreach ( $this->active_plugins() as $plugin_file ) {
			$haystack = strtolower( $plugin_file );

			foreach ( self::KNOWN_SLUGS as $slug ) {
				if ( false !== strpos( $haystack, $slug ) ) {
					$found[] = $this->plugin_name( $plugin_file );
					break;
				}
			}
		}

		/**
		 * Filters the list of conflicting plugins found.
		 *
		 * A site running a fork under an unrecognised name can declare it here rather
		 * than discovering the duplicate in Salesforce.
		 *
		 * @param array<int, string> $found Plugin names detected as conflicting.
		 */
		$found = apply_filters( 'lbsf_conflicting_plugins', $found );

		return is_array( $found ) ? array_values( array_unique( $found ) ) : array();
	}

	/**
	 * Whether anything else is delivering this site's forms to Salesforce.
	 *
	 * @return bool
	 */
	public function has_conflict(): bool {
		return array() !== $this->conflicting_plugins();
	}

	/**
	 * Active plugin files, including network activated ones.
	 *
	 * @return array<int, string>
	 */
	private function active_plugins(): array {
		$active = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			// Network activated plugins are keyed by file, not listed by value.
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		return array_values( array_filter( $active, 'is_string' ) );
	}

	/**
	 * Human readable name for a plugin file.
	 *
	 * @param string $plugin_file Plugin file, relative to the plugins directory.
	 * @return string
	 */
	private function plugin_name( string $plugin_file ): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			return $plugin_file;
		}

		$path = WP_PLUGIN_DIR . '/' . $plugin_file;

		if ( ! is_readable( $path ) ) {
			return $plugin_file;
		}

		$data = get_plugin_data( $path, false, false );
		$name = isset( $data['Name'] ) && is_string( $data['Name'] ) ? trim( $data['Name'] ) : '';

		return '' !== $name ? $name : $plugin_file;
	}
}
