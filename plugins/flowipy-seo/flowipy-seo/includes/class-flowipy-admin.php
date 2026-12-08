<?php
/**
 * Admin screen: connect, status, sync log.
 *
 * @package flowipy-seo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen for connecting, status and sync log.
 */
class Flowipy_Admin {

	/**
	 * Hook up the admin screen.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_flowipy_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_flowipy_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_flowipy_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	/**
	 * Register the menu entry.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Flowipy SEO', 'flowipy-seo' ),
			__( 'Flowipy SEO', 'flowipy-seo' ),
			'manage_options',
			'flowipy-seo',
			array( __CLASS__, 'render' ),
			'dashicons-edit-page',
			58
		);
	}

	/**
	 * Start a pairing and send the admin to Flowipy for approval.
	 *
	 * @return void
	 */
	public static function handle_connect() {
		self::guard( 'flowipy_connect' );

		$result = Flowipy_Connection::start_pairing();
		if ( is_wp_error( $result ) ) {
			self::redirect_with_notice( 'error', $result->get_error_message() );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=flowipy-seo&flowipy_connect=' . rawurlencode( $result['connect_url'] ) ) );
		exit;
	}

	/**
	 * Poll Flowipy for the current connection state.
	 *
	 * @return void
	 */
	public static function handle_refresh() {
		self::guard( 'flowipy_refresh' );

		$result = Flowipy_Connection::refresh_status();
		if ( is_wp_error( $result ) ) {
			self::redirect_with_notice( 'error', $result->get_error_message() );
		}

		if ( 'connected' === $result['status'] ) {
			self::redirect_with_notice( 'success', __( 'Your site is connected to Flowipy.', 'flowipy-seo' ) );
		}

		self::redirect_with_notice( 'info', __( 'Waiting for approval in Flowipy. Finish the approval, then check again.', 'flowipy-seo' ) );
	}

	/**
	 * Remove the connection.
	 *
	 * @return void
	 */
	public static function handle_disconnect() {
		self::guard( 'flowipy_disconnect' );
		Flowipy_Connection::disconnect();
		self::redirect_with_notice( 'success', __( 'Disconnected from Flowipy.', 'flowipy-seo' ) );
	}

	/**
	 * Capability + nonce check.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'flowipy-seo' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back to the plugin page with a notice.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Message.
	 * @return void
	 */
	private static function redirect_with_notice( $type, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'flowipy-seo',
					'flowipy_notice'  => $type,
					'flowipy_message' => rawurlencode( $message ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Keep the local state in sync with Flowipy without manual clicks.
		Flowipy_Connection::maybe_refresh_status( 30 );

		$connection = Flowipy_Connection::get();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only notice rendering after a redirect.
		$notice      = isset( $_GET['flowipy_notice'] ) ? sanitize_key( wp_unslash( $_GET['flowipy_notice'] ) ) : '';
		$raw_message = isset( $_GET['flowipy_message'] ) ? sanitize_text_field( wp_unslash( $_GET['flowipy_message'] ) ) : '';
		$raw_connect = isset( $_GET['flowipy_connect'] ) ? sanitize_text_field( wp_unslash( $_GET['flowipy_connect'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$message = '' !== $raw_message ? sanitize_text_field( rawurldecode( $raw_message ) ) : '';
		$connect = '' !== $raw_connect ? sanitize_url( rawurldecode( $raw_connect ) ) : '';

		if ( '' !== $connect && 0 !== strpos( $connect, FLOWIPY_SEO_API_BASE ) ) {
			$connect = '';
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Flowipy SEO', 'flowipy-seo' ); ?></h1>
			<p class="description"><?php esc_html_e( 'AI SEO Content & Publishing', 'flowipy-seo' ); ?></p>

			<?php if ( $message ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $notice ? 'error' : ( 'success' === $notice ? 'success' : 'info' ) ); ?>">
					<p><?php echo esc_html( $message ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $connect ) : ?>
				<div class="notice notice-info">
					<p>
						<?php esc_html_e( 'Approve the connection in Flowipy, then come back and press “Check connection”.', 'flowipy-seo' ); ?>
					</p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( $connect ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Open Flowipy to approve', 'flowipy-seo' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<div class="card" style="max-width:760px;">
				<h2><?php esc_html_e( 'Connection', 'flowipy-seo' ); ?></h2>

				<?php if ( Flowipy_Connection::is_connected() ) : ?>
					<p>
						<strong><?php esc_html_e( 'Status:', 'flowipy-seo' ); ?></strong>
						<?php esc_html_e( 'Connected', 'flowipy-seo' ); ?>
						<?php if ( $connection['account_name'] ) : ?>
							— <?php echo esc_html( $connection['account_name'] ); ?>
						<?php endif; ?>
					</p>
					<?php if ( $connection['last_sync'] ) : ?>
						<p>
							<strong><?php esc_html_e( 'Last article received:', 'flowipy-seo' ); ?></strong>
							<?php echo esc_html( $connection['last_sync'] ); ?>
						</p>
					<?php endif; ?>
					<?php if ( '' !== $connection['pending_pairing_code'] ) : ?>
						<p class="description">
							<?php esc_html_e( 'A new connection is waiting for approval in Flowipy. The current connection keeps working until you approve it.', 'flowipy-seo' ); ?>
						</p>
					<?php endif; ?>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( FLOWIPY_SEO_API_BASE . '/dashboard/seo' ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Open Flowipy SEO', 'flowipy-seo' ); ?>
						</a>
						<?php self::action_button( 'flowipy_refresh', __( 'Check connection', 'flowipy-seo' ), 'button' ); ?>
						<?php self::action_button( 'flowipy_disconnect', __( 'Disconnect', 'flowipy-seo' ), 'button' ); ?>
					</p>
				<?php else : ?>
					<p>
						<?php esc_html_e( 'Connect this site to your Flowipy account. Flowipy plans your keywords, writes the articles and sends them here as drafts, scheduled or published posts. No WordPress password is stored.', 'flowipy-seo' ); ?>
					</p>
					<p>
						<?php self::action_button( 'flowipy_connect', __( 'Connect to Flowipy', 'flowipy-seo' ), 'button button-primary' ); ?>
						<?php if ( Flowipy_Connection::has_pending_pairing() ) : ?>
							<?php self::action_button( 'flowipy_refresh', __( 'Check connection', 'flowipy-seo' ), 'button' ); ?>
						<?php endif; ?>
					</p>

					<p class="description">
						<?php
						esc_html_e( 'Flowipy is an external service with its own account and pricing. A Flowipy account is required:', 'flowipy-seo' );
						?>
						<a href="https://flowipy.com" target="_blank" rel="noopener noreferrer">flowipy.com</a>
					</p>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $connection['log'] ) && is_array( $connection['log'] ) ) : ?>
				<div class="card" style="max-width:760px;margin-top:20px;">
					<h2><?php esc_html_e( 'Recent activity', 'flowipy-seo' ); ?></h2>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( $connection['log'] as $entry ) : ?>
							<tr>
								<td style="width:180px;"><?php echo esc_html( $entry['time'] ); ?></td>
								<td><?php echo esc_html( $entry['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a nonce-protected form button.
	 *
	 * @param string $action Admin-post action.
	 * @param string $label  Button label.
	 * @param string $css    CSS classes.
	 * @return void
	 */
	private static function action_button( $action, $label, $css ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:6px;">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="<?php echo esc_attr( $css ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
