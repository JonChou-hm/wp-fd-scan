<?php
/**
 * Plugin Name:       Power Bank Backup Calculator
 * Plugin URI:        https://www.mobilegeeks.pk/power-bank-calculator/
 * Description:       How many full charges can a power bank really give a phone? English and Urdu calculator with Wh or mAh input, an editable efficiency range, two-bank comparison, flight check and share links. Shortcode: [power_bank_calculator].
 * Version:           1.0.2
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            Mobile Geeks Pakistan
 * Author URI:        https://www.mobilegeeks.pk/
 * Text Domain:       power-bank-backup-calculator
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 *
 * The calculation runs in the visitor's browser (assets/pbbc-core.js, the same file as the standalone demo).
 * No external requests and no tracking. Google Analytics events are off unless the site owner adds analytics="1".
 * No login, nothing stored except a 6-hour cache of shop suggestions.
 *
 * @package PowerBankBackupCalculator
 */

defined( 'ABSPATH' ) || exit;

define( 'PBBC_VERSION', '1.0.2' );
define( 'PBBC_URL', plugin_dir_url( __FILE__ ) );
define( 'PBBC_PATH', plugin_dir_path( __FILE__ ) );

final class PBBC_Plugin {

	const SHORTCODE = 'power_bank_calculator';
	const TRANSIENT = 'pbbc_shop_';
	const KEYS      = 'pbbc_shop_keys';

	/** Script handles in load order. */
	const SCRIPTS = array(
		'pbbc-core'   => 'pbbc-core.js',
		'pbbc-i18n'   => 'pbbc-i18n.js',
		'pbbc-config' => 'pbbc-config.js',
		'pbbc-phones' => 'pbbc-phones.js',
		'pbbc-ui'     => 'pbbc-ui.js',
	);

	private static $schema_done = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_style_early' ), 20 );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );

		// WP Rocket: the calculator draws its HTML with JavaScript, so its CSS must not be stripped by "Remove unused CSS"
		// and its scripts must not wait for a tap ("Delay JavaScript execution").
		add_filter( 'rocket_rucss_external_exclusions', array( __CLASS__, 'rocket_css_exclusions' ) );
		add_filter( 'rocket_rucss_safelist', array( __CLASS__, 'rocket_safelist' ) );
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'rocket_js_exclusions' ) );

		// Shop suggestions: forget the cached list when a product changes.
		add_action( 'woocommerce_update_product', array( __CLASS__, 'forget_shop' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'forget_shop' ) );
	}

	public static function register() {
		wp_register_style( 'pbbc', PBBC_URL . 'assets/pbbc.css', array(), PBBC_VERSION );
		$prev = array();
		foreach ( self::SCRIPTS as $handle => $file ) {
			wp_register_script( $handle, PBBC_URL . 'assets/' . $file, $prev, PBBC_VERSION, true );
			$prev = array( $handle );
		}
	}

	/** Put the stylesheet in <head> on posts and pages that contain the shortcode (no flash of unstyled content). */
	public static function enqueue_style_early() {
		if ( is_singular() ) {
			$post = get_post();
			if ( $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
				wp_enqueue_style( 'pbbc' );
			}
		}
	}

	/** nowprocket + data-no-optimize keep caching plugins from delaying or merging the calculator's scripts. */
	public static function script_tag( $tag, $handle ) {
		if ( isset( self::SCRIPTS[ $handle ] ) && false === strpos( $tag, 'nowprocket' ) ) {
			$tag = str_replace( '<script ', '<script nowprocket data-no-optimize="1" data-no-defer="1" ', $tag );
		}
		return $tag;
	}

	public static function rocket_css_exclusions( $list ) {
		$list   = (array) $list;
		$list[] = '/power-bank-backup-calculator/assets/pbbc.css';
		return $list;
	}

	public static function rocket_safelist( $list ) {
		$list   = (array) $list;
		$list[] = '.pbbc-(.*)';
		return $list;
	}

	public static function rocket_js_exclusions( $list ) {
		$list   = (array) $list;
		$list[] = '/power-bank-backup-calculator/assets/(.*).js';
		return $list;
	}

	/**
	 * [power_bank_calculator lang="en|ur" share_base="https://…" shop_category="power-banks" schema="1"]
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'lang'          => 'en',
				'share_base'    => '',
				'shop_category' => '',
				'schema'        => '1',
				'analytics'     => '0',
			),
			$atts,
			self::SHORTCODE
		);

		wp_enqueue_style( 'pbbc' );
		wp_enqueue_script( 'pbbc-ui' );

		$lang  = 'ur' === $atts['lang'] ? 'ur' : 'en';
		$share = $atts['share_base'] ? esc_url_raw( $atts['share_base'] ) : '';
		if ( ! $share && is_singular() ) {
			$share = get_permalink();
		}

		$attrs = ' data-lang="' . esc_attr( $lang ) . '"';
		if ( $share ) {
			$attrs .= ' data-share-base="' . esc_url( $share ) . '"';
		} else {
			// Not a single post or page: shared links open the page the visitor is on.
			$attrs .= ' data-share-here="1"';
		}
		if ( '1' === (string) $atts['analytics'] ) {
			$attrs .= ' data-analytics="1"';
		}
		$cat = sanitize_title( $atts['shop_category'] );
		if ( $cat ) {
			$shop = self::shop( $cat );
			if ( ! empty( $shop['items'] ) ) {
				$attrs .= " data-shop='" . esc_attr( wp_json_encode( $shop, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . "'";
			}
		}

		$html  = '<div class="pbbc-root"' . $attrs . '>';
		$html .= '<noscript><p class="pbbc-noscript">' . esc_html__( 'This calculator needs JavaScript. The formula: full charges = power bank Wh × efficiency (about 60–75%) ÷ phone battery Wh.', 'power-bank-backup-calculator' ) . '</p>';
		$html .= '<p class="pbbc-noscript" dir="rtl" lang="ur">اس کیلکولیٹر کے لیے JavaScript ضروری ہے۔ فارمولا: پورے چارج = پاور بینک Wh × افادیت (تقریباً 60–75%) ÷ فون بیٹری Wh۔</p></noscript>';
		$html .= '</div>';

		if ( '1' === (string) $atts['schema'] && ! self::$schema_done && is_singular() ) {
			self::$schema_done = true;
			$html             .= self::schema( $share ? $share : home_url( '/' ) );
		}
		return $html;
	}

	public static function schema( $url ) {
		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'WebApplication',
			'name'                => 'Power Bank Backup Calculator',
			'alternateName'       => 'پاور بینک بیک اپ کیلکولیٹر',
			'url'                 => $url,
			'description'         => 'Free calculator in English and Urdu: estimated full phone charges from a power bank, using watt-hours and an editable efficiency range, with a two-bank comparison and flight check.',
			'applicationCategory' => 'UtilitiesApplication',
			'operatingSystem'     => 'Any',
			'inLanguage'          => array( 'en', 'ur' ),
			'isAccessibleForFree' => true,
			'softwareVersion'     => PBBC_VERSION,
			'offers'              => array( '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'PKR' ),
			'publisher'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
		);
		return wp_get_inline_script_tag( wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
	}

	// --- Shop suggestions (WooCommerce, optional) ---------------------------------------------------------------------------

	/** "20,000mAh", "10000 mAh" => 20000; "PD-10K" => 10000 when there is no mAh. 0 when there is none. */
	public static function mah_from_name( $name ) {
		if ( preg_match( '/(\d{1,2}(?:[,.]\d{3})|\d{4,5})\s*m\s*a\s*h/i', (string) $name, $m ) ) {
			return (int) preg_replace( '/[^0-9]/', '', $m[1] );
		}
		if ( preg_match( '/\b(\d{1,2})\s?k\b/i', (string) $name, $m ) && (int) $m[1] >= 5 ) {
			return (int) $m[1] * 1000;
		}
		return 0;
	}

	/** Highest wattage in the name ("130W ... 100W" => 130). */
	public static function watts_from_name( $name ) {
		$best = 0.0;
		if ( preg_match_all( '/(\d{2,3}(?:\.\d)?)\s*w(?:att)?\b/i', (string) $name, $m ) ) {
			foreach ( $m[1] as $w ) {
				$best = max( $best, (float) $w );
			}
		}
		return $best;
	}

	/** In-stock, visible products in the category with a capacity in their name. Cached 6 hours. */
	public static function shop( $category ) {
		$key    = self::TRANSIENT . md5( $category );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array( 'items' => array(), 'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '' );
		if ( 'PKR' === ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '' ) ) {
			$out['currency'] = 'Rs';
		}
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $out;
		}
		$products = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'instock',
				'category'     => array( $category ),
				'limit'        => 300,
				'return'       => 'objects',
			)
		);
		foreach ( $products as $p ) {
			if ( ! $p->is_visible() || ! $p->is_purchasable() ) {
				continue;
			}
			$name = wp_strip_all_tags( html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ) );
			$mah  = self::mah_from_name( $name );
			if ( $mah < 4000 || $mah > 60000 ) {
				continue;
			}
			$img            = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ) : '';
			$out['items'][] = array(
				'name'  => $name,
				'mah'   => $mah,
				'w'     => self::watts_from_name( $name ),
				'price' => (float) $p->get_price(),
				'url'   => get_permalink( $p->get_id() ),
				'img'   => $img ? $img : '',
				'sales' => (int) $p->get_total_sales(),
			);
		}
		set_transient( $key, $out, 6 * HOUR_IN_SECONDS );
		$keys = (array) get_option( self::KEYS, array() );
		if ( ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
			update_option( self::KEYS, $keys, false );
		}
		return $out;
	}

	public static function forget_shop() {
		foreach ( (array) get_option( self::KEYS, array() ) as $key ) {
			delete_transient( $key );
		}
	}

	/** Deactivation and uninstall: remove the cached shop lists and the list of cache keys. */
	public static function cleanup() {
		self::forget_shop();
		delete_option( self::KEYS );
	}
}

PBBC_Plugin::init();
register_deactivation_hook( __FILE__, array( 'PBBC_Plugin', 'cleanup' ) );
register_uninstall_hook( __FILE__, array( 'PBBC_Plugin', 'cleanup' ) );
