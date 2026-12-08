<?php
/**
 * Redirect admin.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redirect manager screen.
 */
final class Redirects {
	/**
	 * Handle form actions.
	 *
	 * @return void
	 */
	public static function handle_actions(): void {
		if ( empty( $_POST['rank_pro_seo_redirect_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage redirects.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_redirects' );
		global $wpdb;
		$table = $wpdb->prefix . 'rank_pro_seo_redirects';

		$source = '/' . ltrim( sanitize_text_field( wp_unslash( $_POST['source_url'] ?? '' ) ), '/' );
		$dest   = esc_url_raw( wp_unslash( $_POST['destination_url'] ?? '' ) );
		$type   = absint( $_POST['redirect_type'] ?? 301 );
		if ( ! in_array( $type, array( 301, 302, 307, 410, 451 ), true ) ) {
			$type = 301;
		}

		if ( $source && ( $dest || in_array( $type, array( 410, 451 ), true ) ) ) {
			$wpdb->insert(
				$table,
				array(
					'source_url'      => $source,
					'destination_url' => $dest,
					'redirect_type'   => $type,
					'match_type'      => 'exact',
					'status'          => 1,
					'created_at'      => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%d', '%s', '%d', '%s' )
			);
		}
	}

	/**
	 * Render screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_pro_seo_redirects';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100" );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_redirects' ); ?>
			<input type="hidden" name="rank_pro_seo_redirect_action" value="add" />
			<div class="rank-pro-seo-grid-4">
				<p><label><?php esc_html_e( 'Source URL', 'rank-pro-seo' ); ?><input type="text" name="source_url" placeholder="/old-page" required /></label></p>
				<p><label><?php esc_html_e( 'Destination URL', 'rank-pro-seo' ); ?><input type="url" name="destination_url" placeholder="<?php echo esc_attr( home_url( '/new-page/' ) ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Type', 'rank-pro-seo' ); ?><select name="redirect_type"><option>301</option><option>302</option><option>307</option><option>410</option><option>451</option></select></label></p>
				<p><?php submit_button( __( 'Add Redirect', 'rank-pro-seo' ), 'primary', 'submit', false ); ?></p>
			</div>
		</form>
		<div class="rank-pro-seo-panel">
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Source', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Destination', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Type', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Last Accessed', 'rank-pro-seo' ); ?></th></tr></thead><tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr><td><?php echo esc_html( $row->source_url ); ?></td><td><?php echo esc_html( $row->destination_url ); ?></td><td><?php echo esc_html( (string) $row->redirect_type ); ?></td><td><?php echo esc_html( (string) $row->hits ); ?></td><td><?php echo esc_html( (string) $row->last_accessed ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}
}
