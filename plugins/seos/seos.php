<?php
/**
 * Plugin Name:       SEOS
 * Plugin URI:        https://seosthemes.com/seos-wordpress-plugin/
 * Description:       SEO toolkit and privacy-friendly visitor statistics: real people vs. bots, countries, IP addresses, pages, Googlebot and AI crawler tracking, AI assistant traffic, 404 errors, Core Web Vitals, homepage meta tags, Open Graph, verification codes, admin notes and sticky notes.
 * Version:           2.2.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            seosbg
 * Author URI:        https://seosthemes.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seos
 * Domain Path:       /languages
 *
 * @package seos
 */

defined( 'ABSPATH' ) || exit;

define( 'SEOS_VER', '2.2.0' );
define( 'SEOS_DB_VER', 4 );
define( 'SEOS_FILE', __FILE__ );
define( 'SEOS_DIR', plugin_dir_path( __FILE__ ) );

require_once SEOS_DIR . 'includes/class-seos-util.php';
require_once SEOS_DIR . 'includes/class-seos-i18n.php';
require_once SEOS_DIR . 'includes/class-seos-ua.php';
require_once SEOS_DIR . 'includes/class-seos-ref.php';
require_once SEOS_DIR . 'includes/class-seos-geo.php';
require_once SEOS_DIR . 'includes/class-seos-recorder.php';
require_once SEOS_DIR . 'includes/class-seos-collector.php';
require_once SEOS_DIR . 'includes/class-seos-tracker.php';
require_once SEOS_DIR . 'includes/class-seos-reports.php';
require_once SEOS_DIR . 'includes/class-seos-cron.php';
require_once SEOS_DIR . 'includes/class-seos-db.php';
require_once SEOS_DIR . 'includes/class-seos-meta.php';
require_once SEOS_DIR . 'includes/class-seos-sticky.php';
require_once SEOS_DIR . 'includes/class-seos-audit.php';

register_activation_hook( __FILE__, array( 'Seos_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Seos_Cron', 'deactivate' ) );

Seos_I18n::init();

// Database upgrades run at `init` (not earlier), so nothing they touch can load translations too early.
add_action( 'init', array( 'Seos_DB', 'maybe_upgrade' ), 1 );

add_action(
	'plugins_loaded',
	static function () {
		Seos_Tracker::init();
		Seos_Collector::init_rest();
		Seos_Cron::init();
		Seos_Meta::init();
		Seos_Sticky::init();
		Seos_Audit::init();
		if ( is_admin() ) {
			require_once SEOS_DIR . 'includes/class-seos-brand.php';
			require_once SEOS_DIR . 'includes/class-seos-admin.php';
			require_once SEOS_DIR . 'includes/class-seos-legacy-admin.php';
			Seos_Brand::init();
			Seos_Admin::init();
			Seos_Legacy_Admin::init();
		}
	}
);

// Real-time screen: refreshed by the browser every few seconds (administrators only).
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'seos/v1',
			'/live',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return current_user_can( apply_filters( 'seos_capability', 'manage_options' ) );
				},
				'args'                => array(
					'full' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => static function ( $request ) {
					require_once SEOS_DIR . 'includes/class-seos-admin.php';
					Seos_I18n::load_for_user();
					if ( $request->get_param( 'full' ) ) {
						$out = Seos_Admin::live_payload();
					} else {
						$n   = Seos_Reports::online_now();
						$out = array(
							'online' => $n,
							'text'   => Seos_Admin::online_text( $n ),
						);
					}
					$res = new WP_REST_Response( $out, 200 );
					$res->header( 'Cache-Control', 'no-store' );
					return $res;
				},
			)
		);
	}
);

add_action(
	'admin_init',
	static function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			$text = 'none' === Seos_Util::ip_mode()
				? __( 'This site collects anonymous visitor statistics with the SEOS plugin. IP addresses are not stored: they are only used in memory to determine the country, and visitors are counted with an anonymous ID that changes every day. It stores the visited page, the referring address, browser/device type and anonymous page speed measurements. The data is stored only in this site’s database and is not shared with third parties. No cookies are used.', 'seos' )
				: __( 'This site collects visitor statistics with the SEOS plugin. It stores the IP address, the country (calculated locally from the IP address), the visited page, the referring address, browser/device type and anonymous page speed measurements. The data is stored only in this site’s database and is not shared with third parties. No cookies are used.', 'seos' );
			wp_add_privacy_policy_content( 'SEOS', '<p>' . esc_html( $text ) . '</p>' );
		}
	}
);
