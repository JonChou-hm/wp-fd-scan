<?php
/**
 * Secret-free configuration snapshot.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's own tables during uninstall, when no cache is meaningful.

/**
 * Writes feed and connection configuration to a JSON file, without secrets.
 *
 * Uninstall deletes the plugin's data by default, which is the right default and
 * also an irreversible one. People delete plugins to troubleshoot. This snapshot
 * turns "I deleted it to see if it was the cause" from unrecoverable into
 * inconvenient: the file names every feed, its mapping, and which connection it
 * used, so the configuration can be rebuilt by hand or re-imported later.
 *
 * Secrets are excluded structurally rather than by filtering. The SELECT lists the
 * columns it wants, so no encrypted column can be added to a table later and quietly
 * end up in an export.
 */
final class ConfigSnapshot {

	/**
	 * Build the snapshot as an array.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		global $wpdb;

		$connections = array();
		$feeds       = array();

		if ( Schema::table_exists( $wpdb, Schema::TABLE_CONNECTIONS ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT external_id, label, environment, instance_url, api_version, auth_flow, org_id, status, key_source, created_at FROM %i ORDER BY id ASC',
					Schema::table( Schema::TABLE_CONNECTIONS )
				),
				ARRAY_A
			);

			$connections = is_array( $rows ) ? $rows : array();
		}

		if ( Schema::table_exists( $wpdb, Schema::TABLE_FEEDS ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT name, source, source_form_id, connection_external_id, transport, sobject, org_id, mapping, conditions, options, is_active, created_at FROM %i ORDER BY id ASC',
					Schema::table( Schema::TABLE_FEEDS )
				),
				ARRAY_A
			);

			$feeds = is_array( $rows ) ? $rows : array();
		}

		return array(
			'generated_at' => gmdate( 'c' ),
			'schema'       => Schema::installed_version(),
			'site_url'     => get_site_url(),
			'note'         => 'Secrets are not included. Salesforce credentials must be re-entered after reinstalling.',
			'connections'  => $connections,
			'feeds'        => $feeds,
		);
	}

	/**
	 * Write the snapshot into the uploads directory.
	 *
	 * @return string Absolute path written, or an empty string when nothing could be
	 *                written. Uninstall proceeds either way: failing to write a
	 *                courtesy backup must not block the removal the user asked for.
	 */
	public static function write(): string {
		$uploads = wp_upload_dir();

		if ( ! is_array( $uploads ) || ! isset( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) ) {
			return '';
		}

		$dir = $uploads['basedir'] . '/oddeven-lead-routing';

		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}

		self::protect( $dir );

		$json = wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		if ( ! is_string( $json ) ) {
			return '';
		}

		$path = $dir . '/oddeven-lead-routing-config-' . gmdate( 'Ymd-His' ) . '.json';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Uninstall runs without a UI, so WP_Filesystem would have no credentials to prompt for.
		if ( false === file_put_contents( $path, $json ) ) {
			return '';
		}

		return $path;
	}

	/**
	 * Keep the snapshot directory out of reach of the web.
	 *
	 * The uploads directory is the location the plugin guidelines require for data like
	 * this, and it is also served publicly. A configuration snapshot names connections,
	 * instance URLs and field mappings -- no secrets, but nothing anyone should be able
	 * to fetch by guessing a filename either.
	 *
	 * Both guards are written because neither is sufficient alone: `.htaccess` is
	 * ignored by nginx and by Apache with AllowOverride off, and `index.php` only stops
	 * the directory listing. Failure is silent by design: this runs during uninstall,
	 * where refusing to proceed would leave the user unable to remove the plugin.
	 *
	 * @param string $dir Directory to guard.
	 * @return void
	 */
	private static function protect( string $dir ): void {
		$guards = array(
			'index.php' => '<?php' . PHP_EOL . '// Silence is golden.' . PHP_EOL,
			'.htaccess' => 'Require all denied' . PHP_EOL,
		);

		foreach ( $guards as $name => $contents ) {
			$path = $dir . '/' . $name;

			if ( file_exists( $path ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Uninstall runs without a UI, so WP_Filesystem would have no credentials to prompt for.
			file_put_contents( $path, $contents );
		}
	}
}
