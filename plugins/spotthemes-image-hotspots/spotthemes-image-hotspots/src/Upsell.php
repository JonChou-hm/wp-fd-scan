<?php
/**
 * The few places WordPress.org allows a Pro mention: a card on this plugin's own settings page,
 * and "Settings" / "Get Pro" / "Live demo" links on the Plugins screen.
 * Plain text and local CSS only: no remote calls, no tracking, no notices elsewhere, nothing locked.
 * All of it is hidden while the Pro add-on is active.
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Upsell {

	const DEMO_URL = 'https://spotthemes.com/hotspots/';
	const BUY_URL  = 'https://spotthemes.com/hotspots/#buy';

	/** Where a click came from (read by spotthemes.com analytics only after a click; nothing is sent from this site). */
	const UTM  = 'wp_hotspots_free';
	const HIDE = 'spotthemes_hs_hide_pro';

	public static function boot() {
		add_filter( 'plugin_action_links_' . plugin_basename( SPOTTHEMES_HS_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes_' . Plugin::CPT, array( __CLASS__, 'add_box' ) );
		add_action( 'admin_post_' . self::HIDE, array( __CLASS__, 'hide_box' ) );
	}

	/** The Pro add-on is active on this site. */
	public static function has_pro() {
		return (bool) apply_filters( 'spotthemes_hs_has_pro', defined( 'SPOTTHEMES_HS_PRO_VERSION' ) );
	}

	private static function link( $url, $text, $class = '' ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $text ) . '</a>';
	}

	/** A spotthemes.com link labelled with where in the plugin it was clicked. */
	private static function url( $base, $place ) {
		return add_query_arg(
			array(
				'utm_source'  => self::UTM,
				'utm_medium'  => 'plugin',
				'utm_content' => $place,
			),
			$base
		);
	}

	public static function action_links( $links ) {
		$add = array( '<a href="' . esc_url( Settings::url() ) . '">' . esc_html__( 'Settings', 'spotthemes-image-hotspots' ) . '</a>' );
		if ( ! self::has_pro() ) {
			$add[] = self::link( self::url( self::BUY_URL, 'plugins-get-pro' ), __( 'Get Pro', 'spotthemes-image-hotspots' ), 'spotthemes-get-pro' );
		}
		return array_merge( $add, (array) $links );
	}

	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( SPOTTHEMES_HS_FILE ) === $file && ! self::has_pro() ) {
			$meta[] = self::link( self::url( self::DEMO_URL, 'plugins-demo' ), __( 'Live demo', 'spotthemes-image-hotspots' ) );
		}
		return $meta;
	}

	public static function assets( $hook ) {
		if ( 'plugins.php' === $hook && ! self::has_pro() ) {
			wp_add_inline_style( 'common', '.plugins .spotthemes-get-pro{font-weight:600;color:#1f8a4c}' );
		}
		if ( false === strpos( (string) $hook, Settings::PAGE ) || self::has_pro() ) {
			return;
		}
		wp_enqueue_style( 'spotthemes-image-hotspots-upsell', SPOTTHEMES_HS_URL . 'assets/css/upsell.css', array(), SPOTTHEMES_HS_VERSION );
	}

	/** Pro features that exist in the Pro add-on (keep in step with its code). */
	private static function rows() {
		return array(
			array( __( 'WooCommerce product cards', 'spotthemes-image-hotspots' ), __( 'Photo, live price and Add to cart on the card', 'spotthemes-image-hotspots' ) ),
			array( __( 'Lookbook, list and tour layouts', 'spotthemes-image-hotspots' ), __( 'Add all to cart, feature lists, step-by-step tours', 'spotthemes-image-hotspots' ) ),
			array( __( 'Shape areas and floors', 'spotthemes-image-hotspots' ), __( 'Rooms and units with sold, reserved and available', 'spotthemes-image-hotspots' ) ),
			array( __( 'Zoom and pan', 'spotthemes-image-hotspots' ), __( 'Plus cards on hover and the night style', 'spotthemes-image-hotspots' ) ),
			array( __( 'JSON import and export', 'spotthemes-image-hotspots' ), __( 'Move hotspots between sites in one file', 'spotthemes-image-hotspots' ) ),
			array( __( 'Elementor widget', 'spotthemes-image-hotspots' ), __( 'Place any hotspot image in Elementor pages', 'spotthemes-image-hotspots' ) ),
		);
	}

	/**
	 * A small box on this plugin's own edit screen: plain text about Pro, one link, and "Hide this box" (remembered per user).
	 * Shown nowhere else, never while Pro is active, nothing in it is locked or clickable except the two links.
	 */
	public static function add_box() {
		if ( self::has_pro() || get_user_meta( get_current_user_id(), self::HIDE, true ) ) {
			return;
		}
		add_meta_box( 'spotthemes-hs-pro', __( 'Pro add-on', 'spotthemes-image-hotspots' ), array( __CLASS__, 'box' ), Plugin::CPT, 'side', 'low' );
	}

	public static function box() {
		echo '<p>' . esc_html__( 'Pro adds WooCommerce product cards, lookbooks, guided tours and shape areas.', 'spotthemes-image-hotspots' ) . '</p><ul style="margin:0 0 12px 1.2em;list-style:disc">';
		foreach ( array_slice( self::rows(), 0, 4 ) as $r ) {
			echo '<li>' . esc_html( $r[0] ) . '</li>';
		}
		echo '</ul>';
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::HIDE ), self::HIDE );
		echo '<p style="display:flex;align-items:center;justify-content:space-between;margin:0">' . wp_kses_post( self::link( self::url( self::BUY_URL, 'edit-box' ), __( 'See Pro', 'spotthemes-image-hotspots' ), 'button' ) );
		echo '<a href="' . esc_url( $hide ) . '">' . esc_html__( 'Hide this box', 'spotthemes-image-hotspots' ) . '</a></p>';
	}

	/** "Hide this box": remembered for this user, so the box never shows again for them. */
	public static function hide_box() {
		check_admin_referer( self::HIDE );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'spotthemes-image-hotspots' ) );
		}
		update_user_meta( get_current_user_id(), self::HIDE, 1 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=' . Plugin::CPT ) );
		exit;
	}

	/** Card on this plugin's own settings page. */
	public static function card() {
		if ( self::has_pro() ) {
			return;
		}
		echo '<section class="spotthemes-upsell" aria-labelledby="spotthemes-upsell-h">';
		echo '<div class="spotthemes-upsell-ch"><span class="ic" aria-hidden="true">◇</span><span id="spotthemes-upsell-h">' . esc_html__( 'Pro', 'spotthemes-image-hotspots' ) . '</span></div>';
		echo '<p class="spotthemes-upsell-story">' . esc_html__( 'Your images, ready to sell.', 'spotthemes-image-hotspots' ) . ' <span>' . esc_html__( 'Pro adds WooCommerce product cards, lookbooks and guided tours.', 'spotthemes-image-hotspots' ) . '</span></p>';
		echo '<ul class="spotthemes-upsell-rows">';
		foreach ( self::rows() as $i => $r ) {
			echo '<li><span class="n">' . esc_html( sprintf( '%02d', $i + 1 ) ) . '</span><span class="t">' . esc_html( $r[0] ) . '</span><span class="d">' . esc_html( $r[1] ) . '</span><span class="ok" aria-hidden="true">✓</span></li>';
		}
		echo '</ul>';
		echo '<p class="spotthemes-upsell-price">' . esc_html__( 'From $49 a year', 'spotthemes-image-hotspots' ) . '<i aria-hidden="true">·</i>' . esc_html__( 'Your hotspots keep working if you stop paying', 'spotthemes-image-hotspots' ) . '</p>';
		echo wp_kses_post( '<p class="spotthemes-upsell-btns">' . self::link( self::url( self::BUY_URL, 'settings-get-pro' ), __( 'Get Pro', 'spotthemes-image-hotspots' ), 'button button-primary' ) . ' ' . self::link( self::url( self::DEMO_URL, 'settings-demo' ), __( 'See live demo', 'spotthemes-image-hotspots' ), 'button' ) . '</p>' );
		echo '</section>';
	}
}
