<?php
/**
 * One-time welcome screen shown right after activation.
 *
 * The screen is a hidden admin page: it is reachable by URL only, so it does
 * not add clutter to the menu once the user has moved on.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Setup
 */
class Skeduvo_Setup {

	/**
	 * Option flag set on activation and cleared after the first redirect.
	 */
	const REDIRECT_FLAG = 'skeduvo_booking_activation_redirect';

	/**
	 * Hidden page slug.
	 */
	const PAGE = 'skeduvo-setup';

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Setup|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Setup
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
	}

	/**
	 * Register the page without a menu entry.
	 */
	public function add_page() {
		add_submenu_page(
			'',
			__( 'Welcome to Skeduvo Booking', 'skeduvo-booking' ),
			__( 'Welcome to Skeduvo Booking', 'skeduvo-booking' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Send the user to the welcome screen once, right after activation.
	 *
	 * Bulk activation is skipped on purpose: redirecting every plugin in the
	 * list to one screen would be confusing.
	 */
	public function maybe_redirect() {
		if ( ! get_option( self::REDIRECT_FLAG ) ) {
			return;
		}

		delete_option( self::REDIRECT_FLAG );

		if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core sets this flag.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Render the welcome screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings    = get_option( SKEDUVO_BOOKING_OPTION, array() );
		$has_key     = is_array( $settings ) && ! empty( $settings['api_key'] );
		$has_slug    = is_array( $settings ) && ! empty( $settings['slug'] );
		$settings_url = add_query_arg( 'page', 'skeduvo-booking', admin_url( 'admin.php' ) );
		?>
		<div class="wrap skeduvo-wrap">
			<h1><?php esc_html_e( 'Welcome to Skeduvo Booking', 'skeduvo-booking' ); ?></h1>
			<p class="skeduvo-muted">
				<?php esc_html_e( 'The plugin is active. Three steps and your booking page is live.', 'skeduvo-booking' ); ?>
			</p>

			<div class="skeduvo-card">
				<ol class="skeduvo-steps skeduvo-steps--wide">
					<li>
						<strong><?php esc_html_e( 'Connect your Skeduvo workspace', 'skeduvo-booking' ); ?></strong>
						<p><?php esc_html_e( 'Sign in to Skeduvo, open the API Keys page, create a key and paste it into the plugin settings. Then click "Test connection".', 'skeduvo-booking' ); ?></p>
						<p>
							<a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>">
								<?php echo $has_key ? esc_html__( 'Open settings', 'skeduvo-booking' ) : esc_html__( 'Paste your API key', 'skeduvo-booking' ); ?>
							</a>
						</p>
					</li>
					<li>
						<strong><?php esc_html_e( 'Add the booking form to a page', 'skeduvo-booking' ); ?></strong>
						<p><?php esc_html_e( 'Create a page, click "+" in the editor and search for "Skeduvo Booking". The shortcode also works: [skeduvo_booking].', 'skeduvo-booking' ); ?></p>
						<?php if ( $has_slug ) : ?>
							<p>
								<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>">
									<?php esc_html_e( 'Create a page', 'skeduvo-booking' ); ?>
								</a>
							</p>
						<?php endif; ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Review the bookings', 'skeduvo-booking' ); ?></strong>
						<p><?php esc_html_e( 'New reservations appear under Skeduvo → Bookings, where you can approve, decline, complete or mark them as a no-show.', 'skeduvo-booking' ); ?></p>
						<p>
							<a class="button" href="<?php echo esc_url( add_query_arg( 'page', 'skeduvo-bookings', admin_url( 'admin.php' ) ) ); ?>">
								<?php esc_html_e( 'Open Bookings', 'skeduvo-booking' ); ?>
							</a>
						</p>
					</li>
				</ol>

				<p class="skeduvo-muted">
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Skip this page', 'skeduvo-booking' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}
}
