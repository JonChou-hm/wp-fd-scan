<?php
/**
 * IndexNow admin.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manual and automatic URL submission.
 */
final class IndexNow {
	/**
	 * Handle manual submission.
	 *
	 * @return void
	 */
	public static function handle_actions(): void {
		if ( empty( $_POST['rank_pro_seo_indexnow_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to submit URLs.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_indexnow' );
		$action = sanitize_key( wp_unslash( $_POST['rank_pro_seo_indexnow_action'] ) );
		if ( 'settings' === $action ) {
			rank_pro_seo_update_option( 'indexnow_auto_submit', empty( $_POST['indexnow_auto_submit'] ) ? 0 : 1 );
			wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-indexnow' ) ) );
			exit;
		}

		$url = esc_url_raw( wp_unslash( $_POST['rank_pro_seo_indexnow_url'] ?? '' ) );
		if ( $url ) {
			self::submit_url( $url );
		}
		wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-indexnow' ) ) );
		exit;
	}

	/**
	 * Submit URL to IndexNow.
	 *
	 * @param string $url URL.
	 * @return void
	 */
	public static function submit_url( string $url ): void {
		$key      = (string) rank_pro_seo_get_option( 'indexnow_key', '' );
		$endpoint = add_query_arg(
			array(
				'url' => rawurlencode( $url ),
				'key' => $key,
			),
			'https://api.indexnow.org/indexnow'
		);
		$response = wp_remote_get( $endpoint, array( 'timeout' => 8 ) );
		$history  = (array) get_option( 'rank_pro_seo_indexnow_history', array() );
		array_unshift(
			$history,
			array(
				'url'     => $url,
				'date'    => current_time( 'mysql' ),
				'status'  => is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ),
			)
		);
		update_option( 'rank_pro_seo_indexnow_history', array_slice( $history, 0, 50 ), false );
	}

	/**
	 * Render screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		$key     = (string) rank_pro_seo_get_option( 'indexnow_key', '' );
		$history = (array) get_option( 'rank_pro_seo_indexnow_history', array() );
		?>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_indexnow' ); ?>
			<input type="hidden" name="rank_pro_seo_indexnow_action" value="submit" />
			<p><label><?php esc_html_e( 'URL to Submit', 'rank-pro-seo' ); ?><input type="url" name="rank_pro_seo_indexnow_url" value="<?php echo esc_attr( home_url( '/' ) ); ?>" required /></label></p>
			<p><strong><?php esc_html_e( 'API Key', 'rank-pro-seo' ); ?>:</strong> <code><?php echo esc_html( $key ); ?></code></p>
			<p><strong><?php esc_html_e( 'Key Location', 'rank-pro-seo' ); ?>:</strong> <code><?php echo esc_html( home_url( '/' . $key . '.txt' ) ); ?></code></p>
			<?php submit_button( __( 'Submit URL', 'rank-pro-seo' ) ); ?>
		</form>
		<form method="post" class="rank-pro-seo-panel">
			<?php wp_nonce_field( 'rank_pro_seo_indexnow' ); ?>
			<input type="hidden" name="rank_pro_seo_indexnow_action" value="settings" />
			<label><input type="checkbox" name="indexnow_auto_submit" value="1" <?php checked( (int) rank_pro_seo_get_option( 'indexnow_auto_submit', 0 ) ); ?> /> <?php esc_html_e( 'Automatically submit changed published URLs to IndexNow', 'rank-pro-seo' ); ?></label>
			<?php submit_button( __( 'Save IndexNow Settings', 'rank-pro-seo' ) ); ?>
		</form>
		<div class="rank-pro-seo-panel">
			<h2><?php esc_html_e( 'Submission History', 'rank-pro-seo' ); ?></h2>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'URL', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Date', 'rank-pro-seo' ); ?></th><th><?php esc_html_e( 'Status', 'rank-pro-seo' ); ?></th></tr></thead><tbody>
			<?php foreach ( $history as $item ) : ?>
				<tr><td><?php echo esc_html( $item['url'] ?? '' ); ?></td><td><?php echo esc_html( $item['date'] ?? '' ); ?></td><td><?php echo esc_html( (string) ( $item['status'] ?? '' ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}
}
