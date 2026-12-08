<?php
/**
 * Privacy Class
 *
 * Wires the WordPress privacy tools so a site owner can export and erase a
 * user's captured notices. Captured notices are stored per-user and can contain
 * personal data emitted by other plugins (names, emails, order details), so the
 * plugin participates in personal-data export and erasure.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy Class
 *
 * @since 1.0.4
 */
class Privacy {

	/**
	 * Register the exporter and eraser callbacks.
	 *
	 * @since 1.0.4
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Register the personal-data exporter.
	 *
	 * @since 1.0.4
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['notice-vault'] = array(
			'exporter_friendly_name' => __( 'Notice Vault captured notices', 'notice-vault' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal-data eraser.
	 *
	 * @since 1.0.4
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['notice-vault'] = array(
			'eraser_friendly_name' => __( 'Notice Vault captured notices', 'notice-vault' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export the captured notices belonging to a user.
	 *
	 * @since 1.0.4
	 * @param string $email_address Email of the user being exported.
	 * @param int    $page          Page number (this exporter returns everything in one page).
	 * @return array
	 */
	public static function export( $email_address, $page = 1 ) {
		unset( $page );
		$user = get_user_by( 'email', $email_address );
		$data = array();

		if ( $user ) {
			foreach ( self::rows_for_user( (int) $user->ID ) as $row ) {
				$data[] = array(
					'group_id'    => 'notice-vault',
					'group_label' => __( 'Notice Vault captured notices', 'notice-vault' ),
					'item_id'     => 'notice-' . $row['notice_id'],
					'data'        => array(
						array(
							'name'  => __( 'Type', 'notice-vault' ),
							'value' => $row['notice_type'],
						),
						array(
							'name'  => __( 'Content', 'notice-vault' ),
							'value' => $row['content'],
						),
						array(
							'name'  => __( 'Captured at (UTC)', 'notice-vault' ),
							'value' => $row['created_at'],
						),
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase the captured notices belonging to a user.
	 *
	 * @since 1.0.4
	 * @param string $email_address Email of the user being erased.
	 * @param int    $page          Page number (this eraser removes everything in one page).
	 * @return array
	 */
	public static function erase( $email_address, $page = 1 ) {
		unset( $page );
		$user    = get_user_by( 'email', $email_address );
		$removed = 0;

		if ( $user ) {
			global $wpdb;
			$removed = (int) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Upgrader::notices_table(),
				array( 'user_id' => (int) $user->ID ),
				array( '%d' )
			);
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Fetch the raw notice rows for a user id.
	 *
	 * @since 1.0.4
	 * @param int $user_id User id.
	 * @return array
	 */
	private static function rows_for_user( $user_id ) {
		global $wpdb;
		$table = Upgrader::notices_table();

		// $table is $wpdb->prefix + a class constant, so it is safe to interpolate.
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT notice_id, notice_type, content, created_at FROM {$table} WHERE user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			),
			ARRAY_A
		);
	}
}
