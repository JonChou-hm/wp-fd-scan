<?php
/**
 * Settings screen: Settings > TCS Tracking.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Admin
 */
final class PTFT_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'softsquare-parcel-tracking-for-tcs';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_ptft_create_page', array( __CLASS__, 'create_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Add the page under Settings.
	 *
	 * @return void
	 */
	public static function menu() {
		add_options_page(
			__( 'TCS Tracking', 'softsquare-parcel-tracking-for-tcs' ),
			__( 'TCS Tracking', 'softsquare-parcel-tracking-for-tcs' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Tracking card styles, so the test result looks as it will for customers.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'ptft-tracking', PTFT_URL . 'assets/css/tracking.css', array(), PTFT_VERSION );
		}
	}

	/**
	 * Register the single settings option.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'ptft_settings_group',
			PTFT_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => PTFT_Settings::defaults(),
			)
		);
	}

	/**
	 * Clean what was submitted.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = PTFT_Settings::all();
		$out   = PTFT_Settings::defaults();

		// An empty token box keeps the saved token, so it never has to be shown.
		$token               = isset( $input['bearer_token'] ) ? trim( sanitize_text_field( $input['bearer_token'] ) ) : '';
		$out['bearer_token'] = '' !== $token ? $token : $old['bearer_token'];

		if ( ! empty( $input['clear_token'] ) ) {
			$out['bearer_token'] = '';
		}

		$out['environment']   = isset( $input['environment'] ) && 'sandbox' === $input['environment'] ? 'sandbox' : 'production';
		$out['accent']        = isset( $input['accent'] ) && sanitize_hex_color( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : $out['accent'];
		$out['accent_dark']   = isset( $input['accent_dark'] ) && sanitize_hex_color( $input['accent_dark'] ) ? sanitize_hex_color( $input['accent_dark'] ) : $out['accent_dark'];
		$out['cache_minutes'] = isset( $input['cache_minutes'] ) ? max( 1, min( 60, absint( $input['cache_minutes'] ) ) ) : $out['cache_minutes'];
		// The box posts "1". On the very first save WordPress runs this a second time over
		// its own output, where an untouched box reads "no", so only "1" or "yes" mean on.
		$out['show_receiver'] = isset( $input['show_receiver'] ) && in_array( (string) $input['show_receiver'], array( '1', 'yes' ), true ) ? 'yes' : 'no';

		return $out;
	}

	/**
	 * Create a published tracking page with the shortcode.
	 *
	 * @return void
	 */
	public static function create_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		check_admin_referer( 'ptft_create_page' );

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Track Your Parcel', 'softsquare-parcel-tracking-for-tcs' ),
				'post_content' => '<!-- wp:shortcode -->[' . PTFT_Frontend::SHORTCODE . ']<!-- /wp:shortcode -->',
			)
		);

		$args = is_wp_error( $page_id ) || ! $page_id ? array( 'ptft_page' => 'failed' ) : array( 'ptft_page' => (int) $page_id );

		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * The settings screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s         = PTFT_Settings::all();
		$name      = PTFT_Settings::OPTION;
		$has_token = '' !== $s['bearer_token'];

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$created = isset( $_GET['ptft_page'] ) ? sanitize_key( wp_unslash( $_GET['ptft_page'] ) ) : '';
		// phpcs:enable
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SoftSquare Parcel Tracking for TCS', 'softsquare-parcel-tracking-for-tcs' ); ?></h1>

			<?php if ( 'failed' === $created ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The tracking page could not be created.', 'softsquare-parcel-tracking-for-tcs' ); ?></p></div>
			<?php elseif ( $created ) : ?>
				<div class="notice notice-success"><p>
					<?php esc_html_e( 'Tracking page created.', 'softsquare-parcel-tracking-for-tcs' ); ?>
					<a href="<?php echo esc_url( get_permalink( (int) $created ) ); ?>"><?php esc_html_e( 'View it', 'softsquare-parcel-tracking-for-tcs' ); ?></a>
				</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'ptft_settings_group' ); ?>

				<h2><?php esc_html_e( 'TCS connection', 'softsquare-parcel-tracking-for-tcs' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ptft-token"><?php esc_html_e( 'Bearer token', 'softsquare-parcel-tracking-for-tcs' ); ?></label></th>
						<td>
							<input type="password" id="ptft-token" class="regular-text" name="<?php echo esc_attr( $name ); ?>[bearer_token]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $has_token ? __( 'Saved. Leave empty to keep it.', 'softsquare-parcel-tracking-for-tcs' ) : __( 'Paste the token TCS issued you', 'softsquare-parcel-tracking-for-tcs' ) ); ?>" />
							<?php if ( $has_token ) : ?>
								<br /><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_token]" value="1" /> <?php esc_html_e( 'Remove the saved token', 'softsquare-parcel-tracking-for-tcs' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'The bearer token from your TCS API account (TCS ECOM / OCI Connect). It is stored in your WordPress database and only ever sent to TCS.', 'softsquare-parcel-tracking-for-tcs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptft-env"><?php esc_html_e( 'Environment', 'softsquare-parcel-tracking-for-tcs' ); ?></label></th>
						<td>
							<select id="ptft-env" name="<?php echo esc_attr( $name ); ?>[environment]">
								<option value="production" <?php selected( $s['environment'], 'production' ); ?>><?php esc_html_e( 'Live', 'softsquare-parcel-tracking-for-tcs' ); ?></option>
								<option value="sandbox" <?php selected( $s['environment'], 'sandbox' ); ?>><?php esc_html_e( 'Sandbox (testing)', 'softsquare-parcel-tracking-for-tcs' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Tracking page', 'softsquare-parcel-tracking-for-tcs' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Colours', 'softsquare-parcel-tracking-for-tcs' ); ?></th>
						<td>
							<label><input type="color" name="<?php echo esc_attr( $name ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>" /> <?php esc_html_e( 'Accent', 'softsquare-parcel-tracking-for-tcs' ); ?></label>
							&nbsp;
							<label><input type="color" name="<?php echo esc_attr( $name ); ?>[accent_dark]" value="<?php echo esc_attr( $s['accent_dark'] ); ?>" /> <?php esc_html_e( 'Dark accent', 'softsquare-parcel-tracking-for-tcs' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ptft-cache"><?php esc_html_e( 'Remember results for', 'softsquare-parcel-tracking-for-tcs' ); ?></label></th>
						<td>
							<input type="number" id="ptft-cache" min="1" max="60" class="small-text" name="<?php echo esc_attr( $name ); ?>[cache_minutes]" value="<?php echo esc_attr( (string) $s['cache_minutes'] ); ?>" />
							<?php esc_html_e( 'minutes', 'softsquare-parcel-tracking-for-tcs' ); ?>
							<p class="description"><?php esc_html_e( 'Repeat searches for the same number within this time are answered without asking TCS again.', 'softsquare-parcel-tracking-for-tcs' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Receiver name', 'softsquare-parcel-tracking-for-tcs' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_receiver]" value="1" <?php checked( $s['show_receiver'], 'yes' ); ?> /> <?php esc_html_e( 'Show who received the parcel', 'softsquare-parcel-tracking-for-tcs' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off by default: anyone with a consignment number can open the tracking page, and this is a person\'s name.', 'softsquare-parcel-tracking-for-tcs' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Add the tracking page', 'softsquare-parcel-tracking-for-tcs' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: shortcode. */
					esc_html__( 'Put %s on any page, or create one now.', 'softsquare-parcel-tracking-for-tcs' ),
					'<code>[' . esc_html( PTFT_Frontend::SHORTCODE ) . ']</code>'
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ptft_create_page" />
				<?php wp_nonce_field( 'ptft_create_page' ); ?>
				<?php submit_button( __( 'Create tracking page', 'softsquare-parcel-tracking-for-tcs' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Test tracking', 'softsquare-parcel-tracking-for-tcs' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'ptft_test', 'ptft_test_nonce' ); ?>
				<input type="text" name="ptft_test_cn" class="regular-text" placeholder="<?php esc_attr_e( 'Consignment number', 'softsquare-parcel-tracking-for-tcs' ); ?>" />
				<?php submit_button( __( 'Test', 'softsquare-parcel-tracking-for-tcs' ), 'secondary', 'ptft_test', false ); ?>
			</form>
			<?php self::maybe_render_test(); ?>
		</div>
		<?php
	}

	/**
	 * Run a test lookup, uncached, and show the card a customer would see.
	 *
	 * @return void
	 */
	protected static function maybe_render_test() {
		if ( ! isset( $_POST['ptft_test'] ) ) {
			return;
		}

		if ( ! isset( $_POST['ptft_test_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ptft_test_nonce'] ) ), 'ptft_test' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed. Please try again.', 'softsquare-parcel-tracking-for-tcs' ) . '</p></div>';
			return;
		}

		$number = isset( $_POST['ptft_test_cn'] ) ? sanitize_text_field( wp_unslash( $_POST['ptft_test_cn'] ) ) : '';
		$reply  = PTFT_Api::track( $number, false );

		$style = sprintf( '--ptft-accent:%1$s;--ptft-accent-dark:%2$s;', sanitize_hex_color( PTFT_Settings::get( 'accent' ) ), sanitize_hex_color( PTFT_Settings::get( 'accent_dark' ) ) );

		echo '<div class="ptft" style="' . esc_attr( $style ) . ';max-width:640px;margin-top:16px">';

		if ( is_wp_error( $reply ) ) {
			echo wp_kses( PTFT_Render::notice( __( 'Test failed', 'softsquare-parcel-tracking-for-tcs' ), $reply->get_error_message() ), PTFT_Render::allowed_html() );
		} else {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'TCS answered. This is what a customer would see:', 'softsquare-parcel-tracking-for-tcs' ) . '</p></div>';
			echo wp_kses( PTFT_Render::card( $reply, PTFT_Api::clean( $number ) ), PTFT_Render::allowed_html() );
		}

		echo '</div>';
	}
}
