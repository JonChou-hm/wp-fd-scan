<?php
/**
 * Custom capabilities.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin's granular capabilities.
 *
 * Ten capabilities rather than one, because the people who run these integrations
 * are not always the people who own the Salesforce credentials. An agency can give a
 * marketing manager `lbsf_read_submissions` and `lbsf_replay_submissions` without
 * also handing over the client secret behind `lbsf_edit_connections`.
 *
 * Every admin screen, AJAX handler, REST route and WP-CLI command checks the specific
 * capability it needs. Never a broad one, and never `manage_options` as a stand-in.
 *
 * All ten go to administrator on activation. The role map is filterable so a site can
 * delegate without editing the plugin, and the capabilities are removed on uninstall
 * only — never on deactivation, which would silently drop grants an administrator
 * made to other roles.
 */
final class Capabilities {

	/**
	 * Read feed configuration.
	 */
	public const READ_FEEDS = 'lbsf_read_feeds';

	/**
	 * Create, change and delete feeds.
	 */
	public const EDIT_FEEDS = 'lbsf_edit_feeds';

	/**
	 * View the submission queue and its delivery history.
	 */
	public const READ_SUBMISSIONS = 'lbsf_read_submissions';

	/**
	 * Requeue failed or dead-lettered submissions.
	 */
	public const REPLAY_SUBMISSIONS = 'lbsf_replay_submissions';

	/**
	 * View connections, excluding their secrets, which are never displayed.
	 */
	public const READ_CONNECTIONS = 'lbsf_read_connections';

	/**
	 * Create and change connections, which means supplying Salesforce credentials.
	 */
	public const EDIT_CONNECTIONS = 'lbsf_edit_connections';

	/**
	 * View plugin settings, including encryption and retention state.
	 */
	public const READ_SETTINGS = 'lbsf_read_settings';

	/**
	 * Change plugin settings, including payload logging and retention.
	 */
	public const EDIT_SETTINGS = 'lbsf_edit_settings';

	/**
	 * Export configuration and submission data.
	 */
	public const EXPORT_DATA = 'lbsf_export_data';

	/**
	 * Change whether uninstall destroys the plugin's data.
	 */
	public const UNINSTALL = 'lbsf_uninstall';

	/**
	 * Every capability this plugin defines.
	 *
	 * @return array<int, string>
	 */
	public static function all(): array {
		return array(
			self::READ_FEEDS,
			self::EDIT_FEEDS,
			self::READ_SUBMISSIONS,
			self::REPLAY_SUBMISSIONS,
			self::READ_CONNECTIONS,
			self::EDIT_CONNECTIONS,
			self::READ_SETTINGS,
			self::EDIT_SETTINGS,
			self::EXPORT_DATA,
			self::UNINSTALL,
		);
	}

	/**
	 * Role to capability map applied on activation.
	 *
	 * Administrators get everything. Filter this to delegate a subset, for example to
	 * give an editor read access to the queue:
	 *
	 *     add_filter( 'lbsf_capabilities_role_map', function ( array $map ): array {
	 *         $map['editor'] = array( 'lbsf_read_submissions', 'lbsf_replay_submissions' );
	 *         return $map;
	 *     } );
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function role_map(): array {
		$map = array( 'administrator' => self::all() );

		/**
		 * Filters which roles receive which Oddeven Lead Routing capabilities.
		 *
		 * Applied on activation and whenever capabilities are re-synced. Capabilities
		 * not defined by this plugin are ignored.
		 *
		 * @param array<string, array<int, string>> $map Role name to capability list.
		 */
		$filtered = apply_filters( 'lbsf_capabilities_role_map', $map );

		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * Grant capabilities according to the role map.
	 *
	 * Idempotent, and safe to call on upgrade so that a newly introduced capability
	 * reaches existing sites.
	 *
	 * @return void
	 */
	public static function add(): void {
		$known = self::all();

		foreach ( self::role_map() as $role_name => $capabilities ) {
			$role = get_role( (string) $role_name );

			if ( null === $role || ! is_array( $capabilities ) ) {
				continue;
			}

			foreach ( $capabilities as $capability ) {
				if ( ! is_string( $capability ) || ! in_array( $capability, $known, true ) ) {
					continue;
				}

				if ( ! $role->has_cap( $capability ) ) {
					$role->add_cap( $capability );
				}
			}
		}
	}

	/**
	 * Remove every Oddeven Lead Routing capability from every role.
	 *
	 * Called from uninstall.php only.
	 *
	 * @return void
	 */
	public static function remove(): void {
		$roles = wp_roles();
		$known = self::all();

		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( (string) $role_name );

			if ( null === $role ) {
				continue;
			}

			foreach ( $known as $capability ) {
				if ( $role->has_cap( $capability ) ) {
					$role->remove_cap( $capability );
				}
			}
		}
	}

	/**
	 * Whether the current user holds a capability.
	 *
	 * @param string $capability One of the class constants.
	 * @return bool
	 */
	public static function current_user_can( string $capability ): bool {
		return current_user_can( $capability );
	}
}
