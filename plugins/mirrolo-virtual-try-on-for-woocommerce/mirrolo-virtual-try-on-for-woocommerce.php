<?php
/**
 * Plugin Name: Mirrolo — AI Virtual Try-On, Product Photos & Shopping Assistant for WooCommerce
 * Plugin URI:  https://tryvue.io
 * Description: AI virtual try-on, AI product photos, AI banners and an AI shopping assistant for WooCommerce. A TryVue product; your account lives at tryvue.io.
 * Version:     2.20.3
 * Author:      TryVue
 * Text Domain: mirrolo-virtual-try-on-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 11.0
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Mirrolo is free software: you can redistribute it and/or modify it under the
 * terms of the GNU General Public License as published by the Free Software
 * Foundation, either version 2 of the License, or (at your option) any later
 * version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details. You should have received a copy of the GNU General Public
 * License along with this program; if not, see
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

define( 'TRYVUE_VERSION', '2.20.3' );









define( 'TRYVUE_FILE', __FILE__ );
define( 'TRYVUE_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRYVUE_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'TRYVUE_API_BASE' ) ) {
	define( 'TRYVUE_API_BASE', 'https://api.tryvue.io/v1' );
}

require_once TRYVUE_PATH . 'includes/class-tryvue-api-client.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-license.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-modules.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-credits.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-service-notice.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-rest.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-frontend.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-page.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-admin.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-studio.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-creative.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-chat-catalog.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-chat-limits.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-chat-sync.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-chat.php';
require_once TRYVUE_PATH . 'includes/class-tryvue-chat-privacy.php';
/**
 * Self-hosted updater — DISTRIBUTION-DEPENDENT, INTENTIONALLY OPTIONAL.
 *
 * Builds downloaded from tryvue.io ship `includes/class-tryvue-updater.php`,
 * which teaches WordPress about our own release manifest so those sites get a
 * normal "Update available" row and the auto-update toggle.
 *
 * The build published on WordPress.org does NOT ship that file: the Plugin
 * Directory guidelines forbid a hosted plugin from updating itself off a
 * third-party server, and WordPress.org serves updates from SVN instead. The
 * file is stripped by `build-wporg.sh`, so this guard is what keeps that build
 * from fatalling on a missing class.
 */
if ( file_exists( TRYVUE_PATH . 'includes/class-tryvue-updater.php' ) ) {
	require_once TRYVUE_PATH . 'includes/class-tryvue-updater.php';
}




/**
 * Main plugin singleton.
 */
final class TryVue {

	/** @var TryVue|null */
	private static $instance = null;

	/** @var TryVue_API_Client */
	public $api;

	/** @var TryVue_License */
	public $license;

	/** @var TryVue_Modules */
	public $modules;

	/** @var TryVue_Credits */
	public $credits;

	/** @var TryVue_Frontend */
	public $frontend;

	/** @var TryVue_Page */
	public $page;

	/** @var TryVue_Studio */
	public $studio;

	/** @var TryVue_Creative */
	public $creative;

	/** @var TryVue_Chat */
	public $chat;

	/** @var TryVue_Chat_Sync */
	public $chat_sync;

	/** @var TryVue_Chat_Privacy */
	public $chat_privacy;

	public static function instance(): TryVue {


		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->api     = new TryVue_API_Client();
		$this->license = new TryVue_License( $this->api );
		$this->modules = new TryVue_Modules();
		$this->credits = new TryVue_Credits( $this );

		new TryVue_REST( $this );
		$this->frontend = new TryVue_Frontend( $this );
		$this->page     = new TryVue_Page( $this );
		new TryVue_Admin( $this );
		$this->studio   = new TryVue_Studio( $this );
		// The creative studio shares the studio's admin page and entitlement,
		// but owns its own REST namespace and media-library import path.
		$this->creative = new TryVue_Creative( $this );
		// Chat first: the sync engine asks it whether the assistant is licensed
		// before it does any work, so the module must exist before the engine.
		$this->chat      = new TryVue_Chat( $this );
		$this->chat_sync = new TryVue_Chat_Sync( $this );
		// Subject access + erasure + the policy disclosure. Registered
		// unconditionally, NOT behind the assistant's entitlement: a store that
		// let its plan lapse still has the transcripts it collected while the
		// assistant was live, and that is exactly when a shopper's request must
		// still be answerable.
		$this->chat_privacy = new TryVue_Chat_Privacy( $this, $this->chat );

		// LOW-CREDIT / SERVICE-PAUSE admin notices (top-up warnings + the
		// "customers see a friendly maintenance notice" alert). See
		// class-tryvue-service-notice.php for the full graceful-pause design.
		add_action( 'admin_notices', function () {
			TryVue_Service_Notice::admin_notices( $this );
		} );

		// CRON SELF-HEAL: the heartbeat is the plugin's lifeline to the license
		// server (entitlement, plan, credits). If the scheduled event ever goes
		// missing (crashed cron, cleaned by an optimizer plugin, or deliberately
		// unscheduled to freeze a "valid" cached status), re-schedule it. The
		// stale-status window in TryVue_License::can_generate() is the backstop,
		// but with this in place the window is rarely ever reached.
		add_action( 'init', array( $this, 'ensure_heartbeat_scheduled' ) );

		// HPOS compatibility declaration.
		add_action( 'before_woocommerce_init', function () {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TRYVUE_FILE, true );
			}
		} );
	}

	/** Re-schedule the license heartbeat cron if it ever goes missing. */
	public function ensure_heartbeat_scheduled(): void {
		if ( $this->license->is_active() && ! wp_next_scheduled( 'tryvue_heartbeat' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'twicedaily', 'tryvue_heartbeat' );
		}
	}

	/** Get a plugin setting with default. */
	public function get_setting( string $key, $default = null ) {
		$settings = get_option( 'tryvue_settings', array() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Whether the storefront may show the small "Powered by TryVue AI" credit.
	 *
	 * OPT-IN, and deliberately so. WordPress.org guideline 10 forbids a plugin
	 * from putting credits or external links on the PUBLIC side of a site
	 * unless the administrator asked for them, and "your paid plan removes it"
	 * is not asking — it is the opposite. So the credit is OFF for every store,
	 * free and paid alike, until someone ticks the box in Display & limits. No
	 * plan or entitlement can turn it on, and none can be sold to turn it off.
	 *
	 * @return bool True only when the site owner explicitly turned it on.
	 */
	public function show_branding(): bool {
		return (bool) $this->get_setting( 'show_branding', false );
	}

	/** Update a plugin setting. */
	public function update_setting( string $key, $value ): void {
		$settings         = get_option( 'tryvue_settings', array() );
		$settings[ $key ] = $value;
		update_option( 'tryvue_settings', $settings );
	}
}

/**
 * Self-hosted auto-updater — bootstrapped independently of WooCommerce so the
 * "Update available" notice + "Enable auto-updates" toggle keep working even if
 * WooCommerce is momentarily deactivated. Admin/cron context only (it hooks the
 * update-check transient, which is where WordPress builds the plugins list).
 */
add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'TryVue_Updater' ) ) {
		return; // WordPress.org build — updates come from SVN.
	}
	if ( is_admin() || wp_doing_cron() ) {
		new TryVue_Updater();
	}
}, 4 );

/** Bootstrap after WooCommerce check. */
add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {

		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'TryVue requires WooCommerce to be installed and active.', 'mirrolo-virtual-try-on-for-woocommerce' ) . '</p></div>';
		} );
		return;
	}
	TryVue::instance();
}, 5 );

/** Activation: schedule heartbeat cron + register the landing-page rewrite rule. */
register_activation_hook( __FILE__, function () {
	if ( ! wp_next_scheduled( 'tryvue_heartbeat' ) ) {
		wp_schedule_event( time() + 300, 'twicedaily', 'tryvue_heartbeat' );
	}
	// Register the standalone-page rewrite rule + the My-Account credits endpoint
	// then flush so site.com/{slug} and /my-account/tryvue-credits work immediately.
	if ( class_exists( 'WooCommerce' ) ) {
		$plugin = TryVue::instance();
		$plugin->page->add_rewrite();
		if ( isset( $plugin->credits ) && $plugin->credits instanceof TryVue_Credits ) {
			$plugin->credits->add_account_endpoint();
		}
	}
	if ( class_exists( 'TryVue_Page' ) ) {
		TryVue_Page::flush();
	} else {
		flush_rewrite_rules( false );
	}
} );

/** Deactivation: clear cron + flush rewrite rules to remove the landing endpoint. */
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'tryvue_heartbeat' );
	// Cancel every queued assistant job. A catalog batch left in Action
	// Scheduler would otherwise fire against a deactivated plugin — its hook no
	// longer exists, so the action fails repeatedly and clutters the store's
	// scheduled-actions log with errors nobody can explain.
	if ( class_exists( 'TryVue_Chat_Sync' ) ) {
		TryVue_Chat_Sync::unschedule_all();
	}
	flush_rewrite_rules( false );
} );

