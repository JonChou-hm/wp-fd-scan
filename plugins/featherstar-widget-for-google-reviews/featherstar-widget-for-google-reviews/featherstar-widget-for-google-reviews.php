<?php
/**
 * Plugin Name:       Featherstar Widget
 * Plugin URI:        https://featherstar.app/guides/google-reviews-wordpress/
 * Description:       Widget and review requests for Google reviews: show your reviews on your site as real, search-engine-readable HTML, and ask customers for a Google review after their WooCommerce order or their appointment (Amelia, Bookly, LatePoint). About 9 KB of script, no cookies, no tracking, no trial.
 * Version:           0.7.7
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Featherstar
 * Author URI:        https://featherstar.app/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       featherstar-widget-for-google-reviews
 *
 * Google is a trademark of Google LLC. Featherstar is not affiliated with Google.
 */

defined( 'ABSPATH' ) || exit;

define( 'FEATHERSTAR_VERSION', '0.7.7' );
define( 'FEATHERSTAR_FILE', __FILE__ );
define( 'FEATHERSTAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'FEATHERSTAR_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'FEATHERSTAR_CDN' ) ) {
	// Overridable in wp-config.php for testing.
	define( 'FEATHERSTAR_CDN', 'https://cdn.featherstar.app' );
}
if ( ! defined( 'FEATHERSTAR_APP' ) ) {
	// Featherstar's dashboard and sign-in, which Featherstar → Reviews widget opens in a window of its own, and the API
	// of a connected account (FEATHERSTAR_API instead, where a test setup reaches it at another address). Overridable
	// for testing.
	define( 'FEATHERSTAR_APP', 'https://admin.featherstar.app' );
}

require_once FEATHERSTAR_DIR . 'includes/class-featherstar-snapshot.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-render.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-account.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-admin.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-review-requests.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-booking-requests.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-review-qr.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-legacy-widget.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-sync.php';
require_once FEATHERSTAR_DIR . 'includes/class-featherstar-abilities.php';

final class Featherstar_Plugin {

	const CRON_HOOK = 'featherstar_refresh_snapshots';
	const OPTION    = 'featherstar_settings';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_action( self::CRON_HOOK, array( 'Featherstar_Snapshot', 'refresh_all' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
		add_action( 'widgets_init', array( 'Featherstar_Legacy_Widget', 'register' ) );
		add_filter( 'widget_types_to_hide_from_legacy_widget_block', array( 'Featherstar_Legacy_Widget', 'hide_in_block_editor' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widget' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_canvas_assets' ) );
		// A block, an Elementor widget or a sidebar widget whose settings were changed: saved to the widget at Featherstar too.
		Featherstar_Sync::init();
		// What AI assistants and automations may read and do on this site (WordPress 6.9+).
		Featherstar_Abilities::init();
		if ( is_admin() ) {
			Featherstar_Admin::init();
		}
		// Google review requests after WooCommerce orders, and the review QR code on packing slips (only with WooCommerce).
		if ( class_exists( 'WooCommerce' ) || in_array( 'woocommerce/woocommerce.php', (array) get_option( 'active_plugins', array() ), true ) ) {
			Featherstar_Review_Requests::init();
			Featherstar_Review_QR::init();
		}
		// Google review requests after appointments (Amelia, Bookly, LatePoint); hooks in only when one of them is active.
		Featherstar_Booking_Requests::init();
	}

	/**
	 * The Elementor widget, registered when Elementor loads its widgets.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor's widget registry.
	 */
	public static function register_elementor_widget( $widgets_manager ) {
		require_once FEATHERSTAR_DIR . 'includes/class-featherstar-elementor-widget.php';
		$widgets_manager->register( new Featherstar_Elementor_Widget() );
		// The editor swaps a widget's HTML in place when its settings change: mount the new markup.
		wp_add_inline_script( 'featherstar', "window.addEventListener('elementor/frontend/init',function(){elementorFrontend.hooks.addAction('frontend/element_ready/featherstar-reviews.default',function(){window.Featherstar&&window.Featherstar.scan();});});", 'before' );
	}

	/**
	 * The block editor: the widget script and its fallback styles in the editor canvas (WordPress 6.3 and later load
	 * enqueue_block_assets there), so the Featherstar Reviews block shows the styled widget, as on the site, instead
	 * of the plain HTML version. The block mounts each new preview (blocks/reviews/index.js).
	 */
	public static function editor_canvas_assets() {
		if ( is_admin() ) {
			wp_enqueue_script( 'featherstar' );
			wp_enqueue_style( 'featherstar-fallback' );
		}
	}

	public static function register() {
		wp_register_script( 'featherstar', FEATHERSTAR_URL . 'assets/featherstar.js', array(), FEATHERSTAR_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_register_style( 'featherstar-fallback', FEATHERSTAR_URL . 'assets/fallback.css', array(), FEATHERSTAR_VERSION );
		add_shortcode( 'featherstar', array( __CLASS__, 'shortcode' ) );
		register_block_type( FEATHERSTAR_DIR . 'blocks/reviews', array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
		if ( is_admin() ) {
			// What the block's settings panel needs before it asks for the account's widgets (rest_widgets()).
			$data = array(
				'siteWidget'  => self::default_widget_id(),
				'connected'   => (bool) Featherstar_Account::get(),
				'canManage'   => current_user_can( 'manage_options' ),
				'settingsUrl' => Featherstar_Admin::url(),
				'langs'       => Featherstar_Admin::LANG_NAMES,
			);
			wp_add_inline_script( 'featherstar-reviews-editor-script', 'window.featherstarBlock = ' . wp_json_encode( $data ) . ';', 'before' );
		}
	}

	/** The route the block editor reads the account's widgets from. */
	public static function rest_routes() {
		register_rest_route(
			'featherstar/v1',
			'/widgets',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_widgets' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		// What the last save of a page did to the widget at Featherstar, for the editors to say (Featherstar_Sync).
		register_rest_route(
			'featherstar/v1',
			'/sync-note',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return rest_ensure_response( Featherstar_Sync::take_note() );
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * For the Featherstar Reviews block's settings: the site's widget and, with a connected Featherstar account, the
	 * account's widgets by ID and name, so the block offers a list instead of an ID field. The list is kept for five
	 * minutes, because the editor asks every time it opens.
	 */
	public static function rest_widgets() {
		$site = self::default_widget_id();
		$snap = '' !== $site ? Featherstar_Snapshot::get( $site ) : null;
		$out  = array(
			'site'      => $site,
			'siteLabel' => is_array( $snap ) ? (string) ( $snap['source']['name'] ?? '' ) : '',
			'connected' => (bool) Featherstar_Account::get(),
			'widgets'   => array(),
		);
		if ( $out['connected'] ) {
			$out['widgets'] = self::account_widget_list();
		}
		return rest_ensure_response( $out );
	}

	/**
	 * The connected Featherstar account's widgets, by ID and name, for the block's and the Elementor widget's lists.
	 * Kept for five minutes, because an editor asks every time it opens. Empty without a connection.
	 *
	 * @param bool $fetch False: only what is already kept, without asking Featherstar (for a visitor's page view).
	 */
	public static function account_widget_list( $fetch = true ) {
		if ( ! Featherstar_Account::get() ) {
			return array();
		}
		$list = get_transient( 'featherstar_block_widgets' );
		if ( is_array( $list ) ) {
			return $list;
		}
		$list = array();
		if ( ! $fetch ) {
			return $list;
		}
		$widgets = Featherstar_Account::widgets();
		if ( ! is_wp_error( $widgets ) ) {
			foreach ( $widgets as $w ) {
				if ( isset( $w['id'] ) && Featherstar_Snapshot::valid_id( $w['id'] ) ) {
					$list[] = array(
						'id'    => (string) $w['id'],
						'label' => Featherstar_Admin::widget_label( $w ),
					);
				}
			}
			set_transient( 'featherstar_block_widgets', $list, 5 * MINUTE_IN_SECONDS );
		}
		return $list;
	}

	/** Default widget id from the settings page. */
	public static function default_widget_id() {
		$s = get_option( self::OPTION, array() );
		return isset( $s['widget_id'] ) ? (string) $s['widget_id'] : '';
	}

	/**
	 * Whether the site owner switched on the "by Featherstar" credit link. Off by default:
	 * WordPress.org guideline 10 allows credit links on the public site only as an opt-in.
	 */
	public static function show_credit() {
		$s = get_option( self::OPTION, array() );
		return ! empty( $s['show_credit'] );
	}

	/**
	 * [featherstar id="w_xxx" layout="grid|list|masonry|carousel|slider|badge|inline|button|popup" theme="light|dark|auto" max="6"
	 *  accent="#b8740f" min_stars="4" sort="newest|best" lang="de" auto_lang="page|visitor|off" only_with_text="yes|no"
	 *  show_reply="yes|no" write_review="yes|no" credit="yes|no"]: the same settings as Look and reviews, for this place only.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array( 'id' => '', 'layout' => '', 'theme' => '', 'max' => '', 'lang' => '', 'auto_lang' => '', 'accent' => '', 'min_stars' => '', 'sort' => '', 'only_with_text' => '', 'show_reply' => '', 'write_review' => '', 'credit' => '' ),
			$atts,
			'featherstar'
		);
		$id = $atts['id'] ? $atts['id'] : self::default_widget_id();
		// lang="de" alone has always meant German and nothing else.
		$atts['fixed_lang'] = true;
		return Featherstar_Render::widget( $id, $atts );
	}

	/**
	 * A Featherstar Reviews block's attributes as Featherstar_Render::placement() names the settings.
	 *
	 * @param array $attributes The block's attributes.
	 */
	public static function block_overrides( $attributes ) {
		$out = array();
		$map = array(
			'layout'         => 'layout',
			'theme'          => 'theme',
			'max'            => 'max',
			'accent'         => 'accent',
			'min_stars'      => 'minStars',
			'sort'           => 'sort',
			'auto_lang'      => 'autoLang',
			'lang'           => 'lang',
			'only_with_text' => 'onlyWithText',
			'show_reply'     => 'showReply',
			'write_review'   => 'writeReview',
			'credit'         => 'credit',
		);
		foreach ( $map as $key => $attribute ) {
			$out[ $key ] = isset( $attributes[ $attribute ] ) && is_scalar( $attributes[ $attribute ] ) ? (string) $attributes[ $attribute ] : '';
		}
		return $out;
	}

	public static function render_block( $attributes ) {
		$id   = ! empty( $attributes['widgetId'] ) ? $attributes['widgetId'] : self::default_widget_id();
		$html = Featherstar_Render::widget( $id, self::block_overrides( $attributes ) );
		if ( '' === $html ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + wp_rand( 300, 3600 ), 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		// Scheduled again on the next admin page load after reactivation, if the requests are on.
		wp_clear_scheduled_hook( Featherstar_Booking_Requests::SWEEP );
	}

	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'This site shows Google reviews using the Featherstar plugin. Review data (reviewer display name, rating, text and date) is downloaded by this site\'s server from cdn.featherstar.app once a day and displayed on our pages. The Featherstar script runs from this site and sets no cookies. Unless privacy mode is enabled, reviewer profile pictures are loaded from Google\'s servers by your browser.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		wp_add_privacy_policy_content( 'Featherstar', wp_kses_post( $content ) );
	}
}

register_activation_hook( __FILE__, array( 'Featherstar_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Featherstar_Plugin', 'deactivate' ) );
Featherstar_Plugin::init();
