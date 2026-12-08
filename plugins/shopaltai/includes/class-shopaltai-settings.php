<?php
/**
 * Settings screen: API key storage and connection test.
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings screen: paste the API key generated on the ShopAltAI
 * dashboard (Settings → WordPress plugin), test the connection, and see
 * the account's remaining credit balance.
 */
class ShopAltAI_Settings {

	const OPTION_KEY   = 'shopaltai_api_key';
	const NONCE_ACTION = 'shopaltai_save_settings';

	/**
	 * Registers this screen's hooks.
	 */
	public static function init() {
		add_action( 'admin_post_shopaltai_save_settings', array( __CLASS__, 'handle_save' ) );
		add_action( 'wp_ajax_shopaltai_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
	}

	/**
	 * Returns the stored ShopAltAI API key, or '' if none is set.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		return get_option( self::OPTION_KEY, '' );
	}

	/**
	 * Handles the Settings form's admin-post.php submission.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'shopaltai' ) );
		}
		check_admin_referer( self::NONCE_ACTION );

		$api_key = isset( $_POST['shopaltai_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['shopaltai_api_key'] ) ) : '';
		update_option( self::OPTION_KEY, $api_key );

		wp_safe_redirect( add_query_arg( 'shopaltai_saved', '1', wp_get_referer() ) );
		exit;
	}

	/**
	 * AJAX handler for the Settings screen's "Test connection" button.
	 *
	 * @return void
	 */
	public static function ajax_test_connection() {
		check_ajax_referer( 'shopaltai_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'shopaltai' ) ) );
		}

		$result = ShopAltAI_Api_Client::verify();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Renders the Settings screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		$api_key    = self::get_api_key();
		$has_key    = ! empty( $api_key );
		$masked_key = $has_key ? substr( $api_key, 0, 12 ) . str_repeat( '•', 8 ) : '';
		?>
		<div class="wrap shopaltai-wrap">
			<?php ShopAltAI_Admin_UI::render_screen_start( __( 'Connect your ShopAltAI account to get started.', 'shopaltai' ) ); ?>
			<h1><?php esc_html_e( 'Settings', 'shopaltai' ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag, not a state change: set by handle_save()'s own wp_safe_redirect() after that action already verified its own nonce (check_admin_referer() above); this just decides whether to show a "Settings saved" notice. ?>
			<?php if ( isset( $_GET['shopaltai_saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'shopaltai' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="shopaltai-card">
				<h2><?php esc_html_e( 'API Key', 'shopaltai' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: link to the ShopAltAI dashboard settings page */
						esc_html__( 'Generate a key on your %s under Settings, then paste it here.', 'shopaltai' ),
						'<a href="https://shopaltai.com/dashboard/settings" target="_blank" rel="noopener noreferrer">' . esc_html__( 'ShopAltAI dashboard', 'shopaltai' ) . '</a>'
					);
					?>
				</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="shopaltai_save_settings" />
					<?php wp_nonce_field( self::NONCE_ACTION ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="shopaltai_api_key"><?php esc_html_e( 'API Key', 'shopaltai' ); ?></label>
							</th>
							<td>
								<input
									type="text"
									id="shopaltai_api_key"
									name="shopaltai_api_key"
									class="regular-text"
									placeholder="<?php echo $has_key ? esc_attr( $masked_key ) : 'sa_wp_...'; ?>"
									value=""
									autocomplete="off"
								/>
								<?php if ( $has_key ) : ?>
									<p class="description"><?php echo esc_html( sprintf( /* translators: masked key */ __( 'Current key: %s. Leave blank to keep it.', 'shopaltai' ), $masked_key ) ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save', 'shopaltai' ) ); ?>
				</form>
			</div>

			<div class="shopaltai-card">
				<h2><?php esc_html_e( 'Connection', 'shopaltai' ); ?></h2>
				<button type="button" class="button" id="shopaltai-test-connection" <?php disabled( ! $has_key ); ?>>
					<?php esc_html_e( 'Test connection', 'shopaltai' ); ?>
				</button>
				<span id="shopaltai-connection-status" class="shopaltai-status"></span>

				<div id="shopaltai-credit-balance" class="shopaltai-credit-balance" style="display:none;">
					<p>
						<strong><?php esc_html_e( 'Plan:', 'shopaltai' ); ?></strong> <span id="shopaltai-plan-tier"></span><br />
						<strong><?php esc_html_e( 'Credits remaining:', 'shopaltai' ); ?></strong> <span id="shopaltai-credits-remaining"></span>
					</p>
				</div>
			</div>
			<?php ShopAltAI_Admin_UI::render_screen_end(); ?>
		</div>
		<?php
		// No inline <script> here — this screen's "Test connection" button
		// is wired up in assets/admin.js (initTestConnectionButton), enqueued
		// globally by ShopAltAI_Plugin::enqueue_assets(). Whether to
		// auto-run on load (this render_page() used to decide with PHP's
		// own $has_key) is passed through as ShopAltAI.hasApiKey instead.
	}
}
