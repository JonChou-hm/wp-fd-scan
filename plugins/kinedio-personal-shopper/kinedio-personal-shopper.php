<?php
/**
 * Plugin Name:       Kinedio Personal Shopper for WooCommerce
 * Description:       An AI shopping assistant for WooCommerce: customers chat to search products, get recommendations and manage their cart.
 * Version:           0.4.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Elisa Cecchettini
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kinedio-personal-shopper
 * Domain Path:       /languages
 * WC requires at least: 8.2.0
 * WC tested up to:   10.9.4
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

define( 'KINEDIO_PLUGIN_FILE', __FILE__ );
define( 'KINEDIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KINEDIO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Minimum WooCommerce version (must match the "WC requires at least" header and the readme).
define( 'KINEDIO_MIN_WC_VERSION', '8.2.0' );

/**
 * Active WooCommerce version, or '0' when WooCommerce is not loaded yet.
 *
 * @return string
 */
function kinedio_active_wc_version() {
	if ( defined( 'WC_VERSION' ) ) {
		return (string) WC_VERSION;
	}
	if ( function_exists( 'WC' ) && isset( WC()->version ) ) {
		return (string) WC()->version;
	}
	return '0';
}

$kinedio_plugin_data = get_file_data(
	KINEDIO_PLUGIN_FILE,
	array(
		'Version' => 'Version',
	),
	'plugin'
);
define( 'KINEDIO_VERSION', ! empty( $kinedio_plugin_data['Version'] ) ? $kinedio_plugin_data['Version'] : '0.0.0' );

/**
 * Declare compatibility with WooCommerce HPOS (custom order tables).
 * This plugin uses the session cart only and does not read or write orders.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Load plugin after WooCommerce is available.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Kinedio Personal Shopper for WooCommerce requires WooCommerce to be active.', 'kinedio-personal-shopper' );
					echo '</p></div>';
				}
			);
			return;
		}

		if ( version_compare( kinedio_active_wc_version(), KINEDIO_MIN_WC_VERSION, '<' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					printf(
						/* translators: 1: minimum required WooCommerce version, 2: active WooCommerce version. */
						esc_html__( 'Kinedio Personal Shopper for WooCommerce requires WooCommerce %1$s or newer. You are running %2$s.', 'kinedio-personal-shopper' ),
						esc_html( KINEDIO_MIN_WC_VERSION ),
						esc_html( kinedio_active_wc_version() )
					);
					echo '</p></div>';
				}
			);
			return;
		}

		require_once KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-autoload.php';
		Kinedio_Autoload::register();

		Kinedio_Plugin::instance()->init();
	},
	5
);

register_activation_hook(
	__FILE__,
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die( esc_html__( 'WooCommerce is required.', 'kinedio-personal-shopper' ) );
		}
		if ( version_compare( kinedio_active_wc_version(), KINEDIO_MIN_WC_VERSION, '<' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: minimum required WooCommerce version, 2: active WooCommerce version. */
						__( 'Kinedio Personal Shopper for WooCommerce requires WooCommerce %1$s or newer. You are running %2$s.', 'kinedio-personal-shopper' ),
						KINEDIO_MIN_WC_VERSION,
						kinedio_active_wc_version()
					)
				)
			);
		}
		add_option( 'kinedio_search_catalog_limit', 3, '', false );
		add_option( 'kinedio_storefront_cards_max', 3, '', false );
		add_option( 'kinedio_mention_result_counts', 1, '', false );
		add_option( 'kinedio_show_turn_progress', 1, '', false );
		add_option( 'kinedio_support_contact_page_id', 0, '', false );
		add_option( 'kinedio_support_faq_page_id', 0, '', false );
		add_option( 'kinedio_floating_enabled', 0, '', false );
		add_option( 'kinedio_floating_title', '', '', false );
		add_option( 'kinedio_floating_button_text', '', '', false );
		add_option( 'kinedio_floating_placeholder', '', '', false );
		add_option( 'kinedio_floating_welcome_message', '', '', false );
		add_option( 'kinedio_floating_visibility_pages', 'everywhere', '', false );
		add_option( 'kinedio_floating_included_ids', '', '', false );
		add_option( 'kinedio_floating_excluded_ids', '', '', false );
		add_option( 'kinedio_floating_device', 'all', '', false );
		add_option( 'kinedio_floating_users', 'all', '', false );
		add_option( 'kinedio_floating_hide_on_checkout', 1, '', false );

		add_option( 'kinedio_chat_paused', 0, '', false );
		add_option( 'kinedio_autohide_on_credit_error', 1, '', false );
		add_option( 'kinedio_credit_block_state', array(), '', false );
		add_option( 'kinedio_paused_message', '', '', false );

		// Diagnostics defaults + table + daily purge schedule.
		add_option( 'kinedio_diagnostics_enabled', 0, '', false );
		add_option( 'kinedio_diagnostics_retention_days', 30, '', false );
		add_option( 'kinedio_diagnostics_max_rows', 50000, '', false );
		add_option( 'kinedio_turn_logging', 0, '', false );

		add_option( 'kinedio_excluded_taxonomies', array(), '', false );
		add_option( 'kinedio_snapshot_max_categories', 80, '', false );
		add_option( 'kinedio_snapshot_max_tags', 80, '', false );
		add_option( 'kinedio_snapshot_max_attr_terms', 30, '', false );
		add_option( 'kinedio_snapshot_max_custom_tax_terms', 80, '', false );

		require_once KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-autoload.php';
		Kinedio_Autoload::register();
		Kinedio_Diagnostics_Store::install();
		Kinedio_Diagnostics_Store::maybe_schedule_cron();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		require_once KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-autoload.php';
		Kinedio_Autoload::register();
		Kinedio_Diagnostics_Store::clear_cron();
	}
);
