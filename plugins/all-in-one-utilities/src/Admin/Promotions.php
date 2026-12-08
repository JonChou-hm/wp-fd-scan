<?php
/**
 * The review/upgrade notice and the plugin screens' footer.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two light-touch asks, both for administrators only:
 *
 * - a notice at the top of every admin screen, from a week after install,
 *   asking for a WordPress.org review (and, while Pro isn't active, pointing to Pro). Each user can
 *   hide it for a week or for good; "Leave a review" hides it for good;
 * - on the plugin's own screens, a footer line asking for a review, and
 *   the plugin version with a support link.
 *
 * Agencies can turn everything here (and the sidebar cards) off with the
 * `aiou_show_promotions` filter.
 */
final class Promotions {

	/**
	 * The plugin's slug on WordPress.org.
	 *
	 * @var string
	 */
	public const WP_ORG_SLUG = 'all-in-one-utilities';

	/**
	 * User meta: 'never', or the timestamp until which the notice is hidden.
	 *
	 * @var string
	 */
	public const META = 'aiou_promo_notice';

	/**
	 * Option: when the plugin was first installed (a timestamp).
	 *
	 * @var string
	 */
	public const INSTALLED_OPTION = 'aiou_installed_at';

	/**
	 * How long after install the notice first appears, so people have used
	 * the plugin before they're asked about it.
	 *
	 * @var int
	 */
	private const NOTICE_DELAY = WEEK_IN_SECONDS;

	/**
	 * The admin-post action that hides the notice.
	 *
	 * @var string
	 */
	public const ACTION = 'aiou_promo_notice';

	/**
	 * Capability needed to see any of this.
	 *
	 * @var string
	 */
	private const CAP = 'manage_options';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_dismiss' ) );
		add_filter( 'admin_footer_text', array( self::class, 'footer_text' ), 30 );
		add_filter( 'update_footer', array( self::class, 'footer_version' ), 30 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_on_plugin_screens' ) );
	}

	/**
	 * The star styles for the footer and sidebar on the plugin's screens.
	 *
	 * @return void
	 */
	public static function enqueue_on_plugin_screens(): void {
		if ( self::enabled() && self::is_plugin_screen() ) {
			wp_enqueue_style( 'aiou-promotions', AIOU_URL . 'assets/css/promotions.css', array( 'dashicons' ), Menu::asset_version( 'assets/css/promotions.css' ) );
		}
	}

	/**
	 * Whether promotions are shown at all.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {

		/**
		 * Filters whether All-in-One Utilities shows its review and upgrade
		 * prompts: the admin notice, the sidebar cards and the footer line.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'aiou_show_promotions', true );
	}

	/**
	 * The WordPress.org review form, with a rating already chosen.
	 *
	 * @param int $stars 1 to 5.
	 * @return string
	 */
	public static function review_url( int $stars = 5 ): string {
		return 'https://wordpress.org/support/plugin/' . self::WP_ORG_SLUG . '/reviews/?rate=' . max( 1, min( 5, $stars ) ) . '#new-post';
	}

	/**
	 * Whether the current screen is one of this plugin's (or its add-ons').
	 *
	 * @return bool
	 */
	public static function is_plugin_screen(): bool {

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen ) {
			return false;
		}

		return 'toplevel_page_' . Menu::SLUG === $screen->id || str_contains( $screen->id, '_page_' . Menu::SLUG . '-' );
	}

	/**
	 * Five star links, each opening the review form at that rating. All
	 * five are filled to start with; hovering one shows that rating.
	 *
	 * @param string $extra_class Extra class.
	 * @return string
	 */
	public static function stars_html( string $extra_class = '' ): string {

		$html = '';

		// Printed 5 → 1: the CSS lays them out reversed, so "this star and
		// the ones before it" is `:hover ~ a`.
		for ( $stars = 5; $stars >= 1; $stars-- ) {
			$html .= sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer" data-aiou-review><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span></a>',
				esc_url( self::review_url( $stars ) ),
				/* translators: %d: number of stars, 1 to 5 */
				esc_html( sprintf( _n( 'Rate %d star on WordPress.org (opens in a new tab)', 'Rate %d stars on WordPress.org (opens in a new tab)', $stars, 'all-in-one-utilities' ), $stars ) )
			);
		}

		return '<span class="aiou-stars ' . esc_attr( $extra_class ) . '">' . $html . '</span>';
	}

	/**
	 * When the plugin was installed. Sites that had it before this was
	 * recorded start counting from the first time this runs.
	 *
	 * @return int Timestamp.
	 */
	public static function installed_at(): int {

		$installed = (int) get_option( self::INSTALLED_OPTION, 0 );

		if ( $installed < 1 ) {
			$installed = time();
			add_option( self::INSTALLED_OPTION, $installed, '', false );
		}

		return $installed;
	}

	/**
	 * Whether the notice should show for the current user right now.
	 *
	 * @return bool
	 */
	private static function notice_due(): bool {

		if ( ! self::enabled() || ! current_user_can( self::CAP ) || is_network_admin() ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// The block editor has no room for classic notices.
		if ( $screen && $screen->is_block_editor() ) {
			return false;
		}

		/**
		 * Filters how long after install the review notice first appears.
		 *
		 * @since 2.0.0
		 *
		 * @param int $seconds Default one week.
		 */
		$delay = (int) apply_filters( 'aiou_promo_notice_delay', self::NOTICE_DELAY );

		if ( time() < self::installed_at() + $delay ) {
			return false;
		}

		$hidden = get_user_meta( get_current_user_id(), self::META, true );

		if ( 'never' === $hidden ) {
			return false;
		}

		return ! ( is_numeric( $hidden ) && (int) $hidden > time() );
	}

	/**
	 * A link that hides the notice.
	 *
	 * @param string $how 'week' or 'never'.
	 * @return string
	 */
	private static function dismiss_url( string $how ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'hide'   => $how,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public static function notice(): void {

		if ( ! self::notice_due() ) {
			return;
		}

		$pro = ! defined( 'AIOU_PRO_VERSION' );

		wp_enqueue_style( 'aiou-promotions', AIOU_URL . 'assets/css/promotions.css', array( 'dashicons' ), Menu::asset_version( 'assets/css/promotions.css' ) );
		wp_enqueue_script( 'aiou-promotions', AIOU_URL . 'assets/js/promotions.js', array(), Menu::asset_version( 'assets/js/promotions.js' ), true );
		?>
		<div class="notice aiou-promo-notice" data-aiou-promo-notice>
			<span class="aiou-promo-notice__logo" aria-hidden="true"><?php echo Menu::ICON_SVG; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant SVG literal. ?></span>
			<div class="aiou-promo-notice__text">
				<p class="aiou-promo-notice__title">
					<strong><?php esc_html_e( 'Enjoying All-in-One Utilities?', 'all-in-one-utilities' ); ?></strong>
					<?php echo self::stars_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars_html(). ?>
				</p>
				<p>
					<?php esc_html_e( 'A quick review on WordPress.org helps other site owners decide to trust it, and keeps it free and maintained.', 'all-in-one-utilities' ); ?>
					<?php if ( $pro ) : ?>
						<?php esc_html_e( 'Need more? Pro adds two-factor login, SMTP, a custom login URL, branded emails and more to the tabs you already use.', 'all-in-one-utilities' ); ?>
					<?php endif; ?>
				</p>
				<p class="aiou-promo-notice__actions">
					<a class="button button-primary" href="<?php echo esc_url( self::review_url() ); ?>" target="_blank" rel="noopener noreferrer" data-aiou-review data-aiou-hide="<?php echo esc_url( self::dismiss_url( 'never' ) ); ?>">
						<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
						<?php esc_html_e( 'Leave a review', 'all-in-one-utilities' ); ?>
					</a>
					<?php if ( $pro ) : ?>
						<a class="button" href="<?php echo esc_url( UpgradeMenu::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Pro', 'all-in-one-utilities' ); ?></a>
					<?php endif; ?>
					<a class="aiou-promo-notice__dismiss" href="<?php echo esc_url( self::dismiss_url( 'week' ) ); ?>" data-aiou-dismiss><?php esc_html_e( 'Remind me in a week', 'all-in-one-utilities' ); ?></a>
					<a class="aiou-promo-notice__dismiss" href="<?php echo esc_url( self::dismiss_url( 'never' ) ); ?>" data-aiou-dismiss><?php esc_html_e( "Don't show again", 'all-in-one-utilities' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Hide the notice for the current user: for a week, or for good. Called
	 * by the links (then back to the page) and by the script (which only
	 * needs the request to land).
	 *
	 * @return void
	 */
	public static function handle_dismiss(): void {

		check_admin_referer( self::ACTION );

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'all-in-one-utilities' ), 403 );
		}

		$hide = isset( $_GET['hide'] ) ? sanitize_key( wp_unslash( $_GET['hide'] ) ) : '';

		update_user_meta( get_current_user_id(), self::META, 'never' === $hide ? 'never' : (string) ( time() + WEEK_IN_SECONDS ) );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Left footer on the plugin's screens: the review ask. An admin's own
	 * custom footer (Admin → Admin Footer) is left alone.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function footer_text( $text ) {

		if ( ! self::enabled() || ! self::is_plugin_screen() || aiou_get_setting( 'admin', 'admin_footer', 'custom_footer', 0 ) ) {
			return $text;
		}

		return '<span id="footer-thankyou" class="aiou-footer-thanks">' . sprintf(
			/* translators: 1: plugin name, 2: five linked stars, 3: "WordPress.org" link */
			esc_html__( 'Enjoying %1$s? Please rate it %2$s on %3$s. It helps others find and trust it. Thank you!', 'all-in-one-utilities' ),
			'<strong>' . esc_html__( 'All-in-One Utilities', 'all-in-one-utilities' ) . '</strong>',
			self::stars_html( 'aiou-stars--small' ),
			'<a href="' . esc_url( self::review_url() ) . '" target="_blank" rel="noopener noreferrer">WordPress.org</a>'
		) . '</span>';
	}

	/**
	 * Right footer on the plugin's screens: the plugin version and a support
	 * link, before WordPress's own version.
	 *
	 * @param string $content Footer content.
	 * @return string
	 */
	public static function footer_version( $content ) {

		if ( ! self::is_plugin_screen() || ! current_user_can( self::CAP ) ) {
			return $content;
		}

		$ours = sprintf(
			/* translators: %s: plugin version */
			esc_html__( 'All-in-One Utilities %s', 'all-in-one-utilities' ),
			esc_html( AIOU_VERSION )
		) . ' &middot; <a href="' . esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-system-report#aiou-support' ) ) . '">' . esc_html__( 'Get support', 'all-in-one-utilities' ) . '</a>';

		return '' !== trim( wp_strip_all_tags( (string) $content ) ) ? $ours . ' &middot; ' . $content : $ours;
	}
}
