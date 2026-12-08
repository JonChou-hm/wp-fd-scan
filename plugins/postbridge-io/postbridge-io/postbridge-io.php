<?php
/**
 * Plugin Name: Postbridge.io AI Marketer
 * Description: Connect your WooCommerce catalog to the AI marketer in Postbridge.io using a native WooCommerce Read key.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC tested up to: 11.3
 * Author: Postbridge
 * Author URI: https://postbridge.io/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: postbridge-io
 *
 * @package PostbridgeConnect
 */

namespace PostbridgeConnect;

defined( 'ABSPATH' ) || exit;

const PAGE = 'postbridge-io';
const KEY_DESCRIPTION = 'Postbridge Connect catalog access';
const CAPABILITY = 'manage_woocommerce';

add_action( 'admin_menu', __NAMESPACE__ . '\\register_page' );
add_action( 'admin_post_postbridge_connect_issue', __NAMESPACE__ . '\\issue_key' );
add_action( 'admin_post_postbridge_connect_revoke', __NAMESPACE__ . '\\revoke_key' );

/**
 * Register the connection screen under WooCommerce.
 */
function register_page() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	add_submenu_page(
		'woocommerce',
		__( 'Postbridge.io AI Marketer', 'postbridge-io' ),
		__( 'Postbridge.io AI Marketer', 'postbridge-io' ),
		CAPABILITY,
		PAGE,
		__NAMESPACE__ . '\\render_page'
	);
}

/**
 * Require a WooCommerce manager on the store's HTTPS admin.
 */
function require_secure_manager() {
	if ( ! class_exists( 'WooCommerce' ) || ! current_user_can( CAPABILITY ) ) {
		wp_die( esc_html__( 'You cannot manage Postbridge keys for this store.', 'postbridge-io' ), '', array( 'response' => 403 ) );
	}

	if ( ! is_ssl() || 0 !== strpos( home_url(), 'https://' ) ) {
		wp_die( esc_html__( 'Use the HTTPS address of your store to manage Postbridge keys.', 'postbridge-io' ), '', array( 'response' => 403 ) );
	}
}

/**
 * Show only metadata. WooCommerce owns the keys and their authentication.
 */
function render_page() {
	require_secure_manager();
	global $wpdb;

	$table = $wpdb->prefix . 'woocommerce_api_keys';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no public key-list API; revocations made in WooCommerce must appear immediately.
	$keys = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT key_id, truncated_key, permissions, last_access FROM %i WHERE user_id = %d AND description = %s ORDER BY key_id DESC',
			$table,
			get_current_user_id(),
			KEY_DESCRIPTION
		)
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Postbridge.io AI Marketer', 'postbridge-io' ); ?></h1>
		<p><?php esc_html_e( 'Connect your WooCommerce catalog to Postbridge.io to ask about products and stock and create marketing drafts.', 'postbridge-io' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'Create a Read key below. Copy both values before leaving the key screen.', 'postbridge-io' ); ?></li>
			<li>
				<a href="https://postbridge.io/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Postbridge', 'postbridge-io' ); ?></a>
				<?php esc_html_e( 'and open Connectors → WooCommerce in your workspace.', 'postbridge-io' ); ?>
			</li>
			<li><?php esc_html_e( 'Enter your store address and the two values in Postbridge.', 'postbridge-io' ); ?></li>
		</ol>
		<p>
			<strong><?php esc_html_e( 'Store address', 'postbridge-io' ); ?></strong>
			<code><?php echo esc_html( untrailingslashit( home_url() ) ); ?></code>
		</p>
		<p>
			<?php esc_html_e( 'Copying the key to Postbridge lets that service read catalog data from your store. The key inherits the WooCommerce Read permissions of your user. Postbridge uses product data and photos. Your Postbridge account and subscription are managed there.', 'postbridge-io' ); ?>
			<a href="https://postbridge.io/privacy"><?php esc_html_e( 'Privacy policy', 'postbridge-io' ); ?></a>
			·
			<a href="https://postbridge.io/terms"><?php esc_html_e( 'Terms', 'postbridge-io' ); ?></a>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="postbridge_connect_issue">
			<?php wp_nonce_field( 'postbridge_connect_issue' ); ?>
			<?php submit_button( __( 'Create Read key', 'postbridge-io' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Your Postbridge keys', 'postbridge-io' ); ?></h2>
		<p><?php esc_html_e( 'Last used reflects the last accepted WooCommerce API request with that key.', 'postbridge-io' ); ?></p>
		<?php if ( ! $keys ) : ?>
			<p><?php esc_html_e( 'You have no Postbridge keys.', 'postbridge-io' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Key ending', 'postbridge-io' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Permission', 'postbridge-io' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last used (UTC)', 'postbridge-io' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'postbridge-io' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $keys as $key ) : ?>
					<tr>
						<td><code><?php echo esc_html( $key->truncated_key ); ?></code></td>
						<td><?php echo esc_html( $key->permissions ); ?></td>
						<td><?php echo $key->last_access ? esc_html( $key->last_access ) : '—'; ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="postbridge_connect_revoke">
								<input type="hidden" name="key_id" value="<?php echo esc_attr( $key->key_id ); ?>">
								<?php wp_nonce_field( 'postbridge_connect_revoke_' . $key->key_id ); ?>
								<?php submit_button( __( 'Revoke key', 'postbridge-io' ), 'delete', 'submit', false ); ?>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p><?php esc_html_e( 'Revoking a key stops new reads from the store. It does not delete drafts already saved in Postbridge. Revoke active keys before uninstalling this plugin.', 'postbridge-io' ); ?></p>
	</div>
	<?php
}

/**
 * Verify a write request before touching any key.
 *
 * @param string $action Nonce action.
 */
function require_post( $action ) {
	require_secure_manager();
	$method = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
	if ( 'post' !== $method ) {
		wp_die( esc_html__( 'Use the form in Postbridge.', 'postbridge-io' ), '', array( 'response' => 405 ) );
	}
	check_admin_referer( $action );
}

/**
 * Issue a native WooCommerce Read key for the current manager.
 */
function issue_key() {
	require_post( 'postbridge_connect_issue' );
	global $wpdb;

	$consumer_key    = 'ck_' . wc_rand_hash();
	$consumer_secret = 'cs_' . wc_rand_hash();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WooCommerce authenticates these native keys from its own table.
	$saved = $wpdb->insert(
		$wpdb->prefix . 'woocommerce_api_keys',
		array(
			'user_id'         => get_current_user_id(),
			'description'     => KEY_DESCRIPTION,
			'permissions'     => 'read',
			'consumer_key'    => wc_api_hash( $consumer_key ),
			'consumer_secret' => $consumer_secret,
			'truncated_key'   => substr( $consumer_key, -7 ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s' )
	);
	if ( 1 !== $saved ) {
		wp_die( esc_html__( 'WooCommerce could not create the key.', 'postbridge-io' ), '', array( 'response' => 500 ) );
	}

	nocache_headers();
	header( 'Cache-Control: no-store, private, max-age=0' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Frame-Options: DENY' );

	ob_start();
	?>
	<p><?php esc_html_e( 'Copy these two values to Postbridge. This screen shows them only when the key is created.', 'postbridge-io' ); ?></p>
	<p><label for="postbridge-consumer-key">Consumer Key</label><br>
		<input class="large-text code" id="postbridge-consumer-key" value="<?php echo esc_attr( $consumer_key ); ?>" readonly autocomplete="off" spellcheck="false">
	</p>
	<p><label for="postbridge-consumer-secret">Consumer Secret</label><br>
		<input class="large-text code" id="postbridge-consumer-secret" value="<?php echo esc_attr( $consumer_secret ); ?>" readonly autocomplete="off" spellcheck="false">
	</p>
	<p><a href="https://postbridge.io/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Postbridge', 'postbridge-io' ); ?></a></p>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . PAGE ) ); ?>"><?php esc_html_e( 'Back to Postbridge', 'postbridge-io' ); ?></a></p>
	<?php
	$message = ob_get_clean();
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All dynamic values are escaped in the template above.
	wp_die( $message, esc_html__( 'Postbridge Read key', 'postbridge-io' ), array( 'response' => 200 ) );
}

/**
 * Delete only the current manager's Postbridge key from WooCommerce.
 */
function revoke_key() {
	// This identifier is covered by the per-key nonce verified below.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- require_post checks the nonce bound to this identifier.
	$key_id = isset( $_POST['key_id'] ) ? absint( $_POST['key_id'] ) : 0;
	require_post( 'postbridge_connect_revoke_' . $key_id );
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Revocation removes the record WooCommerce uses for authentication.
	$removed = $wpdb->delete(
		$wpdb->prefix . 'woocommerce_api_keys',
		array( 'key_id' => $key_id, 'user_id' => get_current_user_id(), 'description' => KEY_DESCRIPTION ),
		array( '%d', '%d', '%s' )
	);
	if ( false === $removed ) {
		wp_die( esc_html__( 'WooCommerce could not revoke the key.', 'postbridge-io' ), '', array( 'response' => 500 ) );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=' . PAGE ), 303 );
	exit;
}
