<?php
/**
 * Privacy tab data flows and a policy text that follows the enabled features.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data flows and the suggested privacy text.
 */
class Devenzi_Showroom_Privacy {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_policy' ) );
	}

	/** Whether the Amazon Creators API is set up, which brings in Amazon images. */
	private static function amazon_on() {
		$st = Devenzi_Showroom_Amazon::public_state();
		return '' !== (string) $st['id'] && ! empty( $st['hasSecret'] );
	}

	/** Whether a merchant feed is set up. */
	private static function feeds_on() {
		return (bool) apply_filters( 'devenzi_showroom_feeds_on', false );
	}

	/**
	 * External requests of the plugin and whether each is active.
	 *
	 * @return array[] [ icon, what, who, when, data, on, visitors ]
	 */
	public static function flows() {
		$amazon = self::amazon_on();
		/**
		 * The privacy rows Pro adds (e.g. Amazon store by country), same shape as these.
		 *
		 * @param array[] $rows None.
		 */
		$pro = (array) apply_filters( 'devenzi_showroom_privacy_flows', array() );
		return array_merge( array(
			array(
				'icon'     => 'pointer',
				'what'     => __( 'Click statistics', 'devenzi-product-boxes' ),
				'who'      => __( 'Your website only', 'devenzi-product-boxes' ),
				'when'     => Devenzi_Showroom_Settings::get( 'clicksConsent' ) ? __( 'When a visitor who agreed clicks a partner link', 'devenzi-product-boxes' ) : __( 'When a visitor clicks a partner link', 'devenzi-product-boxes' ),
				'data'     => __( 'Daily totals per product, comparison and page – no IP address, no cookie', 'devenzi-product-boxes' ),
				'on'       => (bool) Devenzi_Showroom_Settings::get( 'countClicks' ),
				'visitors' => true,
			),
			array(
				'icon'     => 'image',
				'what'     => __( 'Product images from Amazon', 'devenzi-product-boxes' ),
				'who'      => __( 'Amazon (its image servers)', 'devenzi-product-boxes' ),
				'when'     => __( 'When a page shows a product whose image comes from Amazon – Amazon allows its images only as links', 'devenzi-product-boxes' ),
				'data'     => __( 'The visitor’s IP address and browser data; your own photos avoid this', 'devenzi-product-boxes' ),
				'on'       => $amazon,
				'visitors' => true,
			),
			array(
				'icon'     => 'external',
				'what'     => __( 'After the click', 'devenzi-product-boxes' ),
				'who'      => __( 'Amazon or the shop', 'devenzi-product-boxes' ),
				'when'     => __( 'Only when a visitor clicks a partner link (a normal link)', 'devenzi-product-boxes' ),
				'data'     => __( 'As with any link; the shop sets its own cookies and credits the commission', 'devenzi-product-boxes' ),
				'on'       => true,
				'visitors' => true,
			),
			array(
				'icon'     => 'refresh',
				'what'     => __( 'Prices and data from Amazon', 'devenzi-product-boxes' ),
				'who'      => __( 'Amazon (Creators API)', 'devenzi-product-boxes' ),
				'when'     => __( 'From your server: in the background about every hour, and when you search Amazon', 'devenzi-product-boxes' ),
				'data'     => __( 'Your API access, product numbers and search words – nothing about visitors', 'devenzi-product-boxes' ),
				'on'       => $amazon,
				'visitors' => false,
			),
			array(
				'icon'     => 'rss',
				'what'     => __( 'Merchant feeds', 'devenzi-product-boxes' ),
				'who'      => __( 'The networks and shops whose feeds you added', 'devenzi-product-boxes' ),
				'when'     => __( 'From your server: in the background, at night', 'devenzi-product-boxes' ),
				'data'     => __( 'Only the request for the feed – nothing about visitors', 'devenzi-product-boxes' ),
				'on'       => self::feeds_on(),
				'visitors' => false,
			),
			array(
				'icon'     => 'link',
				'what'     => __( 'Link check', 'devenzi-product-boxes' ),
				'who'      => __( 'The shops your links point to', 'devenzi-product-boxes' ),
				'when'     => __( 'From your server: in the background', 'devenzi-product-boxes' ),
				'data'     => __( 'One request per link, as your website – nothing about visitors', 'devenzi-product-boxes' ),
				'on'       => (bool) Devenzi_Showroom_Settings::get( 'linkCheck' ),
				'visitors' => false,
			),
		), $pro );
	}

	/**
	 * Suggested policy paragraphs; server requests without visitor data are left out.
	 *
	 * @return string[]
	 */
	public static function policy() {
		$parts = array(
			__( 'Our website contains product comparisons with links to partner shops (affiliate links), made with the WordPress plugin Devenzi Product Boxes. If you buy something through such a link, we may receive a commission; the price for you stays the same.', 'devenzi-product-boxes' ),
		);
		if ( Devenzi_Showroom_Settings::get( 'countClicks' ) ) {
			$parts[] = __( 'When you click a partner link in one of our product comparisons, or when our product finder shows you a result, your browser sends a short request to this website. We only store how often this happened per day, per product, per comparison and per page – no IP address, no device data, no cookies, nothing that identifies you. Your IP address is processed only technically for this request, as with every page view (possibly in our host\'s server log).', 'devenzi-product-boxes' );
			$parts[] = __( 'Purpose: to see which recommendations are useful. The daily totals are deleted after 400 days. Legal basis: our legitimate interest (Art. 6(1)(f) GDPR); if we ask for your consent for statistics, counting only happens with it (§ 25(1) TDDDG).', 'devenzi-product-boxes' );
		}
		if ( self::amazon_on() ) {
			$parts[] = __( 'Some product images are loaded directly from Amazon’s servers when a page with such a product is shown, because Amazon only allows its images to be linked. Your browser transmits your IP address and technical data such as the browser type to Amazon. Legal basis: our legitimate interest in showing the products (Art. 6(1)(f) GDPR). More: https://www.amazon.de/gp/help/customer/display.html?nodeId=201909010', 'devenzi-product-boxes' );
		}
		$parts[] = __( 'After the click you are on the shop’s website, for example Amazon. The shop is responsible for what happens there, sets its own cookies and assigns the commission to us; see the shop’s privacy notice.', 'devenzi-product-boxes' );
		return $parts;
	}

	/** Adds the text to WordPress' privacy policy guide. */
	public static function register_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$html = '';
		foreach ( self::policy() as $p ) {
			$html .= '<p>' . esc_html( $p ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Devenzi Product Boxes', 'devenzi-product-boxes' ), wp_kses_post( $html ) );
	}

	/** Data for window.devenziShowroomPrivacy. */
	public static function boot() {
		return array(
			'flows'       => self::flows(),
			'policy'      => self::policy(),
			'guideUrl'    => admin_url( 'options-privacy.php?tab=policyguide' ),
			'settingsUrl' => admin_url( 'admin.php?page=' . Devenzi_Showroom_Admin::APP . '&tab=settings' ),
		);
	}
}
