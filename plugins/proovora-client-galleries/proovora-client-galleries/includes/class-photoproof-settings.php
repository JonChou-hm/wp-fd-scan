<?php
/**
 * Settings > photoproof.io: API token, test connection, gallery list.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen. Everything here needs the manage_options capability.
 */
final class Photoproof_Settings {

	const PAGE         = 'photoproof';
	const GROUP        = 'photoproof_settings';
	const ACTION_TEST  = 'photoproof_test_connection';
	const ACTION_FLUSH = 'photoproof_refresh_galleries';
	const CAPABILITY   = 'manage_options';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::ACTION_TEST, array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_' . self::ACTION_FLUSH, array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'update_option_' . Photoproof_API::OPTION_TOKEN, array( 'Photoproof_API', 'flush_cache' ) );
		add_action( 'delete_option_' . Photoproof_API::OPTION_TOKEN, array( 'Photoproof_API', 'flush_cache' ) );
	}

	/**
	 * Add Settings > photoproof.io.
	 *
	 * @return void
	 */
	public static function menu() {
		add_options_page(
			__( 'photoproof.io', 'proovora-client-galleries' ),
			__( 'photoproof.io', 'proovora-client-galleries' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Load the admin stylesheet on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'photoproof-admin', PHOTOPROOF_URL . 'assets/css/admin.css', array(), PHOTOPROOF_VERSION );
		wp_enqueue_style( 'photoproof', PHOTOPROOF_URL . 'assets/css/photoproof.css', array(), PHOTOPROOF_VERSION );
	}

	/**
	 * Register the token option (Settings API: nonce and capability are handled by options.php).
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::GROUP,
			Photoproof_API::OPTION_TOKEN,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_token' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Keep the saved token when the field is left empty, replace it when a new one is pasted, remove it on request.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_token( $value ) {
		$old = Photoproof_API::token();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has verified the settings nonce before this runs.
		$remove_token = isset( $_POST['photoproof_remove_token'] ) ? sanitize_text_field( wp_unslash( $_POST['photoproof_remove_token'] ) ) : '';
		if ( '1' === $remove_token ) {
			add_settings_error( self::GROUP, 'photoproof_removed', __( 'The API token was removed.', 'proovora-client-galleries' ), 'updated' );
			return '';
		}

		$value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
		if ( '' === $value ) {
			return $old;
		}
		if ( ! Photoproof_API::is_valid_token_format( $value ) ) {
			add_settings_error( self::GROUP, 'photoproof_bad_token', __( 'That does not look like a photoproof.io token. It starts with ppk_ and has no spaces. The old token was kept.', 'proovora-client-galleries' ) );
			return $old;
		}
		add_settings_error( self::GROUP, 'photoproof_saved', __( 'API token saved. Use “Test connection” to check it.', 'proovora-client-galleries' ), 'updated' );
		return $value;
	}

	/**
	 * Remember a message for the current user across the redirect.
	 *
	 * @param string $type    'success' or 'error'.
	 * @param string $message Already translated message.
	 * @return void
	 */
	private static function flash( $type, $message ) {
		set_transient(
			'photoproof_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Back to the settings screen.
	 *
	 * @return void
	 */
	private static function back() {
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Run a connection test.
	 *
	 * @return void
	 */
	public static function handle_test() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'proovora-client-galleries' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION_TEST );

		Photoproof_API::flush_cache();
		$result = Photoproof_API::test_connection();
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			self::back();
		}
		$name = '' !== $result['name'] ? $result['name'] : __( 'your account', 'proovora-client-galleries' );
		$plan = '' !== $result['plan'] ? ucfirst( $result['plan'] ) : '';
		self::flash(
			'success',
			'' !== $plan
				/* translators: 1: account name, 2: plan name (Free, Pro, Studio). */
				? sprintf( __( 'Connected as %1$s (%2$s plan).', 'proovora-client-galleries' ), $name, $plan )
				/* translators: %s: account name. */
				: sprintf( __( 'Connected as %s.', 'proovora-client-galleries' ), $name )
		);
		self::back();
	}

	/**
	 * Reload the gallery list now instead of waiting for the cache.
	 *
	 * @return void
	 */
	public static function handle_refresh() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'proovora-client-galleries' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION_FLUSH );

		Photoproof_API::flush_cache();
		$list = Photoproof_API::galleries( true );
		if ( is_wp_error( $list ) ) {
			self::flash( 'error', $list->get_error_message() );
		} else {
			self::flash( 'success', __( 'Gallery list refreshed.', 'proovora-client-galleries' ) );
		}
		self::back();
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'proovora-client-galleries' ), '', array( 'response' => 403 ) );
		}

		$flash_key = 'photoproof_flash_' . get_current_user_id();
		$flash     = get_transient( $flash_key );
		if ( $flash ) {
			delete_transient( $flash_key );
		}
		$token = Photoproof_API::token();
		$hint  = '' !== $token ? substr( $token, -4 ) : '';
		?>
		<div class="wrap photoproof-admin">
			<h1 class="photoproof-admin__brand"><?php echo esc_html( 'photoproof.io' ); ?></h1>
			<p class="photoproof-admin__lead"><?php esc_html_e( 'Show your client galleries on your own site. Add a button, embed a gallery, or give clients a place to enter their gallery link.', 'proovora-client-galleries' ); ?></p>

			<?php settings_errors( self::GROUP ); ?>
			<?php if ( is_array( $flash ) && ! empty( $flash['message'] ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $flash['type'] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( $flash['message'] ); ?></p></div>
			<?php endif; ?>

			<div class="photoproof-card">
				<h2><?php esc_html_e( 'API token', 'proovora-client-galleries' ); ?></h2>
				<p>
					<?php esc_html_e( 'The token lets this plugin read the list of your galleries, so you can pick one instead of pasting a link. It is stored on your server and is never shown to visitors. Create one in your photoproof.io dashboard under Settings → Lightroom & API.', 'proovora-client-galleries' ); ?>
				</p>
				<p class="description"><?php esc_html_e( 'You do not need a token to use a gallery link in a shortcode, block or widget.', 'proovora-client-galleries' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" autocomplete="off">
					<?php settings_fields( self::GROUP ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="photoproof-token"><?php esc_html_e( 'Personal API token', 'proovora-client-galleries' ); ?></label></th>
							<td>
								<input type="password" id="photoproof-token" name="<?php echo esc_attr( Photoproof_API::OPTION_TOKEN ); ?>" class="regular-text" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( '' !== $hint ? '••••••••' . $hint : 'ppk_…' ); ?>" />
								<?php if ( '' !== $hint ) : ?>
									<p class="description">
										<?php
										/* translators: %s: last four characters of the saved token. */
										echo esc_html( sprintf( __( 'A token ending in %s is saved. Leave this empty to keep it.', 'proovora-client-galleries' ), $hint ) );
										?>
									</p>
									<p><label><input type="checkbox" name="photoproof_remove_token" value="1" /> <?php esc_html_e( 'Remove the saved token', 'proovora-client-galleries' ); ?></label></p>
								<?php endif; ?>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save token', 'proovora-client-galleries' ), 'primary photoproof-btn' ); ?>
				</form>

				<?php if ( '' !== $token ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="photoproof-inline">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_TEST ); ?>" />
						<?php wp_nonce_field( self::ACTION_TEST ); ?>
						<?php submit_button( __( 'Test connection', 'proovora-client-galleries' ), 'secondary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<div class="photoproof-card">
				<h2><?php esc_html_e( 'Your galleries', 'proovora-client-galleries' ); ?></h2>
				<?php self::render_galleries(); ?>
			</div>

			<div class="photoproof-card">
				<h2><?php esc_html_e( 'How to use it', 'proovora-client-galleries' ); ?></h2>
				<ul class="photoproof-list">
					<li><code>[photoproof gallery="smith-wedding-ab12cd"]</code> — <?php esc_html_e( 'a “View your gallery” button.', 'proovora-client-galleries' ); ?></li>
					<li><code>[photoproof gallery="smith-wedding-ab12cd" layout="grid" height="800"]</code> — <?php esc_html_e( 'the gallery embedded on the page.', 'proovora-client-galleries' ); ?></li>
					<li><code>[photoproof gallery="smith-wedding-ab12cd" layout="link" label="See the photos"]</code> — <?php esc_html_e( 'a plain text link.', 'proovora-client-galleries' ); ?></li>
					<li><code>[photoproof_login]</code> — <?php esc_html_e( 'a box where your client pastes their gallery link or code.', 'proovora-client-galleries' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'In the block editor, search for “photoproof.io gallery”. In Elementor, drag in the “photoproof.io gallery” widget.', 'proovora-client-galleries' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * The gallery table, or the reason there is none.
	 *
	 * @return void
	 */
	private static function render_galleries() {
		if ( ! Photoproof_API::has_token() ) {
			echo '<p>' . esc_html__( 'Save an API token above to see your galleries here.', 'proovora-client-galleries' ) . '</p>';
			return;
		}
		$list = Photoproof_API::galleries();
		if ( is_wp_error( $list ) ) {
			echo '<p class="photoproof-error">' . esc_html( $list->get_error_message() ) . '</p>';
			return;
		}
		if ( empty( $list ) ) {
			echo '<p>' . esc_html__( 'No galleries yet. Create one in your photoproof.io dashboard.', 'proovora-client-galleries' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped photoproof-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Gallery', 'proovora-client-galleries' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'proovora-client-galleries' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Photos', 'proovora-client-galleries' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'proovora-client-galleries' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $list as $g ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( Photoproof_API::gallery_url( $g['slug'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $g['title'] ); ?></a></td>
					<td><?php echo esc_html( ucfirst( $g['status'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $g['photos'] ) ); ?></td>
					<td><code><?php echo esc_html( '[photoproof gallery="' . $g['slug'] . '"]' ); ?></code></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="photoproof-inline">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_FLUSH ); ?>" />
			<?php wp_nonce_field( self::ACTION_FLUSH ); ?>
			<?php submit_button( __( 'Refresh list', 'proovora-client-galleries' ), 'secondary', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'The list is saved for 5 minutes so your site stays fast.', 'proovora-client-galleries' ); ?></p>
		<?php
	}
}
