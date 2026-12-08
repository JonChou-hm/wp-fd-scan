<?php
/**
 * The places a shopper can reach WhatsApp phone login from.
 *
 * STAB-WP-004. Before this there was one: an invisible interception of
 * add-to-cart. The placement merchants ask for first — next to the password
 * field on My Account — did not exist, and neither did a shortcode, so a
 * merchant could not put a login button anywhere they chose.
 *
 * All three surfaces here work in EVERY mode, including `manual`. That is the
 * point of `manual`: nothing opens by itself, and the shopper reaches login
 * when they decide to.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the shortcode, the My Account button and the checkout gate.
 */
class Inboxy_OTP_Surfaces {

	/**
	 * Register the hooks, given the settings already in force.
	 *
	 * @param array $settings Validated OTP settings.
	 * @return void
	 */
	public static function init( array $settings ) {
		add_shortcode( 'inboxy_otp_login', array( __CLASS__, 'shortcode' ) );

		if ( ! $settings['enabled'] ) {
			return;
		}

		// The WooCommerce My Account login form. `_end` puts the button under
		// the password field and the Remember me box, which is where a shopper
		// looks for an alternative sign-in.
		add_action( 'woocommerce_login_form_end', array( __CLASS__, 'login_form_button' ) );

		if ( Inboxy_OTP_Settings::MODE_CHECKOUT === $settings['mode'] ) {
			self::init_checkout_gate();
		}
	}

	/**
	 * Gate the checkout for guests.
	 *
	 * TWO CHECKOUTS, ONE NOTICE. WooCommerce ships a shortcode checkout and a
	 * block checkout, and a store can be running either.
	 * `woocommerce_before_checkout_form` fires for both — the block checkout
	 * renders its form in the browser from a React tree we cannot filter, but
	 * it still fires that action around the block. `woocommerce_before_checkout_billing_form`
	 * is the fallback for themes that replace the outer template and lose the
	 * first hook; the static guard below keeps the notice printing once when a
	 * theme fires both.
	 *
	 * The gate is DISPLAY ONLY. It is not, and must not be mistaken for, an
	 * access control: a shopper who disables JavaScript sees the checkout. The
	 * real enforcement of "who is this person" is the OTP verification itself,
	 * server-side, and the order that results carries a verified phone or it
	 * does not.
	 *
	 * @return void
	 */
	private static function init_checkout_gate() {
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'checkout_notice' ), 5 );
		add_action( 'woocommerce_before_checkout_billing_form', array( __CLASS__, 'checkout_notice' ), 5 );
	}

	/**
	 * The "verify to continue" notice above the checkout form.
	 *
	 * @return void
	 */
	public static function checkout_notice() {
		if ( is_user_logged_in() ) {
			return;
		}
		// Both hooks fire on some themes. Print once.
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;

		$settings = Inboxy_OTP_Settings::get();
		?>
		<div class="inboxy-otp-checkout-gate" data-inboxy-otp-gate="1">
			<p><?php esc_html_e( 'Verify your phone number on WhatsApp to place this order.', 'inboxy-for-woocommerce' ); ?></p>
			<?php echo self::button_html( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html() escapes every value it prints; escaping its return again would render the markup as text. ?>
		</div>
		<?php
	}

	/**
	 * `[inboxy_otp_login]` — a login button anywhere a merchant wants one.
	 *
	 * Renders nothing for a signed-in shopper and nothing when the feature is
	 * off, rather than an inert button: a button that does nothing is a support
	 * ticket, and an empty space is not.
	 *
	 * @param array|string $atts Shortcode attributes; `text` overrides the label.
	 * @return string The button markup, or '' when there is nothing to show.
	 */
	public static function shortcode( $atts = array() ) {
		$settings = Inboxy_OTP_Settings::get();

		if ( ! $settings['enabled'] || is_user_logged_in() ) {
			return '';
		}

		$atts = shortcode_atts(
			array( 'text' => '' ),
			is_array( $atts ) ? $atts : array(),
			'inboxy_otp_login'
		);

		return self::button_html( $settings, (string) $atts['text'] );
	}

	/**
	 * Print the button at the end of the WooCommerce login form.
	 *
	 * @return void
	 */
	public static function login_form_button() {
		if ( is_user_logged_in() ) {
			return;
		}

		$settings = Inboxy_OTP_Settings::get();
		?>
		<div class="inboxy-otp-login-form-button">
			<span class="inboxy-otp-or"><?php esc_html_e( 'or', 'inboxy-for-woocommerce' ); ?></span>
			<?php echo self::button_html( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html() escapes every value it prints; escaping its return again would render the markup as text. ?>
		</div>
		<?php
	}

	/**
	 * The button itself.
	 *
	 * A `<button type="button">` rather than a link: it does not navigate, and
	 * a link that does not navigate is wrong for a keyboard and wrong for a
	 * screen reader. `data-inboxy-otp-open` is what the frontend script binds
	 * to, so a merchant can also write their own markup carrying that attribute.
	 *
	 * @param array  $settings  Validated OTP settings.
	 * @param string $label_override Optional label from a shortcode attribute.
	 * @return string Escaped button markup.
	 */
	private static function button_html( array $settings, $label_override = '' ) {
		$label = '' !== trim( $label_override )
			? mb_substr( wp_strip_all_tags( trim( $label_override ) ), 0, 60 )
			: Inboxy_OTP_Settings::button_text( $settings );

		return sprintf(
			'<button type="button" class="inboxy-otp-open-btn" data-inboxy-otp-open="1">%s</button>',
			esc_html( $label )
		);
	}
}
