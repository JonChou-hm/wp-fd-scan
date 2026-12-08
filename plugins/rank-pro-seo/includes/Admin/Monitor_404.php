<?php
/**
 * 404 monitor admin.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 404 monitor screen.
 */
final class Monitor_404 {
	/**
	 * Handle row actions.
	 *
	 * @return void
	 */
	public static function handle_actions(): void {
		if ( empty( $_POST['rank_pro_seo_404_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage 404 logs.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_404_actions' );
		global $wpdb;
		$table  = $wpdb->prefix . 'rank_pro_seo_404_logs';
		$id     = absint( $_POST['log_id'] ?? 0 );
		$action = sanitize_key( wp_unslash( $_POST['rank_pro_seo_404_action'] ) );

		if ( $id && 'ignore' === $action ) {
			$wpdb->update( $table, array( 'status' => 'ignored' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}

		if ( $id && 'delete' === $action ) {
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		}

		if ( $id && 'redirect' === $action ) {
			$row  = $wpdb->get_row( $wpdb->prepare( "SELECT requested_url FROM {$table} WHERE id = %d", $id ) );
			$dest = esc_url_raw( wp_unslash( $_POST['destination_url'] ?? '' ) );
			if ( $row && $dest ) {
				$source = wp_parse_url( $row->requested_url, PHP_URL_PATH ) ?: '/';
				$wpdb->insert(
					$wpdb->prefix . 'rank_pro_seo_redirects',
					array(
						'source_url'      => $source,
						'destination_url' => $dest,
						'redirect_type'   => 301,
						'match_type'      => 'exact',
						'status'          => 1,
						'created_at'      => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%d', '%s', '%d', '%s' )
				);
				$wpdb->update( $table, array( 'status' => 'redirected' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
			}
		}
	}

	/**
	 * Render screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		self::handle_actions();
		global $wpdb;
		$table = $wpdb->prefix . 'rank_pro_seo_404_logs';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} WHERE status != 'ignored' ORDER BY last_accessed DESC LIMIT 100" );
		echo '<div class="rank-pro-seo-panel"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Requested URL', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Referrer', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Hits', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'First Detected', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Last Accessed', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Actions', 'rank-pro-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row->requested_url ) . '</td><td>' . esc_html( $row->referrer ) . '</td><td>' . esc_html( (string) $row->hit_count ) . '</td><td>' . esc_html( $row->first_detected ) . '</td><td>' . esc_html( $row->last_accessed ) . '</td><td><form method="post" class="rank-pro-seo-inline-actions">';
			wp_nonce_field( 'rank_pro_seo_404_actions' );
			echo '<input type="hidden" name="log_id" value="' . esc_attr( (string) $row->id ) . '" /><input type="url" name="destination_url" placeholder="' . esc_attr( home_url( '/' ) ) . '" /><button class="button" name="rank_pro_seo_404_action" value="redirect">' . esc_html__( 'Redirect', 'rank-pro-seo' ) . '</button><button class="button" name="rank_pro_seo_404_action" value="ignore">' . esc_html__( 'Ignore', 'rank-pro-seo' ) . '</button><button class="button" name="rank_pro_seo_404_action" value="delete">' . esc_html__( 'Delete', 'rank-pro-seo' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
