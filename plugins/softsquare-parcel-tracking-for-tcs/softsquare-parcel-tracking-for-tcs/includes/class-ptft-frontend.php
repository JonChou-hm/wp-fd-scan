<?php
/**
 * Shortcode, assets and the public lookup.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Frontend
 */
final class PTFT_Frontend {

	/**
	 * Shortcode tag.
	 */
	const SHORTCODE = 'tcs_parcel_tracking';

	/**
	 * Lookups one visitor may make in ten minutes.
	 */
	const RATE_LIMIT = 30;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_ajax_ptft_track', array( __CLASS__, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_ptft_track', array( __CLASS__, 'ajax_track' ) );
	}

	/**
	 * Register the assets; they load only where the shortcode is used.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'ptft-tracking', PTFT_URL . 'assets/css/tracking.css', array(), PTFT_VERSION );
		wp_register_script( 'ptft-tracking', PTFT_URL . 'assets/js/tracking.js', array(), PTFT_VERSION, true );
		wp_localize_script(
			'ptft-tracking',
			'ptftTracking',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ptft_track' ),
				'i18n'    => array(
					'working' => __( 'Looking up your parcel...', 'softsquare-parcel-tracking-for-tcs' ),
					'empty'   => __( 'Please enter your consignment number.', 'softsquare-parcel-tracking-for-tcs' ),
					'error'   => __( 'We could not track that parcel right now. Please try again in a moment.', 'softsquare-parcel-tracking-for-tcs' ),
				),
			)
		);
	}

	/**
	 * [tcs_parcel_tracking] - the tracking form and result.
	 *
	 * @param array $atts Attributes: title, intro, button.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'  => __( 'Track your parcel', 'softsquare-parcel-tracking-for-tcs' ),
				'intro'  => __( 'Enter the TCS consignment number from your shipping SMS or email.', 'softsquare-parcel-tracking-for-tcs' ),
				'button' => __( 'Track parcel', 'softsquare-parcel-tracking-for-tcs' ),
			),
			$atts,
			self::SHORTCODE
		);

		wp_enqueue_style( 'ptft-tracking' );
		wp_enqueue_script( 'ptft-tracking' );

		// A shared link such as /track/?cn=123 fills the box and searches straight away.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only prefill.
		$prefill = isset( $_GET['cn'] ) ? PTFT_Api::clean( sanitize_text_field( wp_unslash( $_GET['cn'] ) ) ) : '';
		$style   = sprintf( '--ptft-accent:%1$s;--ptft-accent-dark:%2$s;', sanitize_hex_color( PTFT_Settings::get( 'accent' ) ), sanitize_hex_color( PTFT_Settings::get( 'accent_dark' ) ) );
		$id      = wp_unique_id( 'ptft-cn-' );

		ob_start();
		?>
		<div class="ptft" style="<?php echo esc_attr( $style ); ?>">
			<?php if ( '' !== $atts['title'] || '' !== $atts['intro'] ) : ?>
				<div class="ptft-head">
					<?php if ( '' !== $atts['title'] ) : ?>
						<h2 class="ptft-title"><?php echo esc_html( $atts['title'] ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $atts['intro'] ) : ?>
						<p class="ptft-intro"><?php echo esc_html( $atts['intro'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<form class="ptft-form" novalidate>
				<div class="ptft-field">
					<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Consignment number', 'softsquare-parcel-tracking-for-tcs' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>" name="cn" value="<?php echo esc_attr( $prefill ); ?>" placeholder="<?php esc_attr_e( 'e.g. 779412326902', 'softsquare-parcel-tracking-for-tcs' ); ?>" autocomplete="off" inputmode="numeric" maxlength="30" />
				</div>
				<button type="submit" class="ptft-button"><span class="ptft-button-label"><?php echo esc_html( $atts['button'] ); ?></span><span class="ptft-spinner" aria-hidden="true"></span></button>
			</form>
			<div class="ptft-result" aria-live="polite"></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Public lookup. Only the rendered card goes back to the browser: the raw
	 * TCS reply names the sender and recipient.
	 *
	 * @return void
	 */
	public static function ajax_track() {
		// Logged-in pages are never served from a page cache, so their nonce is
		// always fresh. A cached public page can carry a nonce for days, longer
		// than a nonce lives, so visitors are not checked: the lookup only reads
		// public tracking, changes nothing, and is rate limited below.
		if ( is_user_logged_in() ) {
			check_ajax_referer( 'ptft_track', 'nonce' );
		}

		if ( self::over_limit() ) {
			wp_send_json_error( array( 'html' => PTFT_Render::notice( __( 'Too many lookups', 'softsquare-parcel-tracking-for-tcs' ), __( 'Please wait a few minutes and try again.', 'softsquare-parcel-tracking-for-tcs' ) ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only public lookup, see above.
		$number = isset( $_POST['cn'] ) ? PTFT_Api::clean( sanitize_text_field( wp_unslash( $_POST['cn'] ) ) ) : '';
		$reply  = PTFT_Api::track( $number );

		if ( is_wp_error( $reply ) ) {
			wp_send_json_error( array( 'html' => PTFT_Render::notice( __( 'Tracking unavailable', 'softsquare-parcel-tracking-for-tcs' ), $reply->get_error_message() ) ) );
		}

		wp_send_json_success( array( 'html' => PTFT_Render::card( $reply, $number ) ) );
	}

	/**
	 * Simple per-visitor limit, so the page cannot be used to hammer TCS.
	 *
	 * @return bool
	 */
	protected static function over_limit() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'ptft_rate_' . md5( $ip );
		$hit = (int) get_transient( $key );

		/**
		 * Lookups one visitor may make in ten minutes.
		 *
		 * @param int $limit Default 30.
		 */
		if ( $hit >= (int) apply_filters( 'ptft_rate_limit', self::RATE_LIMIT ) ) {
			return true;
		}

		set_transient( $key, $hit + 1, 10 * MINUTE_IN_SECONDS );

		return false;
	}
}
