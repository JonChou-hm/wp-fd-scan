<?php
/**
 * Main plugin class — singleton entry point.
 *
 * Wires up all hooks, loads sub-modules, and provides a central instance.
 * This is the only class instantiated by the main plugin file.
 *
 * @package DevlinGeoPulse
 */

declare(strict_types=1);

namespace DevlinGeoPulse;

use DevlinGeoPulse\Admin\AdminPage;
use DevlinGeoPulse\Admin\DashboardWidget;
use DevlinGeoPulse\Admin\Settings;
use DevlinGeoPulse\Frontend\TemplateHooks;
use DevlinGeoPulse\API\RestController;
use DevlinGeoPulse\Presence\CountryResolver;
use DevlinGeoPulse\Presence\DeviceResolver;
use DevlinGeoPulse\Presence\PresenceService;
use DevlinGeoPulse\Presence\WpPresenceStore;
use DevlinGeoPulse\Support\Environment;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	private PresenceService $presence_service;

	/**
	 * Get or create the singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor — called once via instance().
	 */
	private function __construct() {
		$this->init_modules();
		$this->register_hooks();
	}

	/**
	 * Initialize sub-modules.
	 */
	private function init_modules(): void {
		$this->presence_service = new PresenceService(
			new WpPresenceStore(),
			null,
			$this->get_presence_ttl()
		);

		// Admin-only modules.
		if ( is_admin() ) {
			new Settings();
			new AdminPage( $this->presence_service );
			new DashboardWidget( $this->presence_service );
		}

		// Frontend modules.
		new TemplateHooks();

		// REST API.
		new RestController(
			$this->presence_service,
			new CountryResolver(),
			new DeviceResolver()
		);
	}

	/**
	 * Register top-level hooks that don't belong to a specific module.
	 */
	private function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'register_privacy_policy_content' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 100 );
		add_action( 'admin_head', array( $this, 'render_admin_bar_styles' ) );
		add_action( 'wp_head', array( $this, 'render_admin_bar_styles' ) );

		// Add plugin action links on the Plugins page.
		add_filter(
			'plugin_action_links_' . DEVLIN_GEO_PULSE_BASENAME,
			array( $this, 'add_plugin_action_links' )
		);
	}

	/**
	 * Enqueue frontend CSS and JS.
	 */
	public function enqueue_frontend_assets(): void {
		if ( get_option( 'devlin_geo_pulse_enable', 'yes' ) !== 'yes' ) {
			return;
		}

		wp_enqueue_style(
			'devlin-geo-pulse-frontend',
			DEVLIN_GEO_PULSE_URL . 'assets/css/frontend.css',
			array(),
			DEVLIN_GEO_PULSE_VERSION
		);

		wp_enqueue_script(
			'devlin-geo-pulse-frontend',
			DEVLIN_GEO_PULSE_URL . 'assets/js/frontend.js',
			array(),
			DEVLIN_GEO_PULSE_VERSION,
			true
		);

		wp_localize_script(
			'devlin-geo-pulse-frontend',
			'liveVisitorGeoPulse',
			array(
				'restUrl'           => esc_url_raw( rest_url( 'devlin-geo-pulse/v1/presence/heartbeat' ) ),
				'nonce'             => wp_create_nonce( 'devlin_geo_pulse_presence' ),
				'heartbeatInterval' => $this->get_heartbeat_interval() * 1000,
				'pageType'          => $this->get_page_type(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS.
	 */
	public function enqueue_admin_assets(): void {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}

		$allowed_screens = array(
			'dashboard',
			'woocommerce_page_devlin-geo-pulse',
			'woocommerce_page_wc-settings',
		);

		if ( ! in_array( $screen->id, $allowed_screens, true ) ) {
			return;
		}

		wp_enqueue_style(
			'devlin-geo-pulse-admin',
			DEVLIN_GEO_PULSE_URL . 'assets/css/admin.css',
			array(),
			DEVLIN_GEO_PULSE_VERSION
		);

		wp_enqueue_script(
			'devlin-geo-pulse-admin',
			DEVLIN_GEO_PULSE_URL . 'assets/js/admin.js',
			array(),
			DEVLIN_GEO_PULSE_VERSION,
			true
		);

		wp_localize_script(
			'devlin-geo-pulse-admin',
			'liveVisitorGeoPulseAdmin',
			array(
				'summaryUrl'         => esc_url_raw( rest_url( 'devlin-geo-pulse/v1/presence/summary' ) ),
				'simulationUrl'      => esc_url_raw( rest_url( 'devlin-geo-pulse/v1/presence/simulation' ) ),
				'ajaxUrl'            => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'dismissGuideNonce'  => wp_create_nonce( 'devlin_geo_pulse_dismiss_guide' ),
				'refreshInterval'    => max( 5, $this->get_heartbeat_interval() ) * 1000,
				'currentScreenId'    => $screen->id,
				'dashboardPageId'    => 'woocommerce_page_devlin-geo-pulse',
				'settingsScreenId'   => 'woocommerce_page_wc-settings',
				'simulationEnabled'  => Environment::is_simulation_enabled(),
				'simulationDefaults' => array(
					'visitorCount' => 8,
					'storageKey'   => 'liveVisitorGeoPulseSimulationState',
				),
				'i18n'               => array(
					'activeVisitorsLabel'  => __( 'Active visitors', 'devlin-geo-pulse' ),
					'deviceBot'            => __( 'Bot', 'devlin-geo-pulse' ),
					'deviceDesktop'        => __( 'Desktop', 'devlin-geo-pulse' ),
					'deviceMixEmpty'       => __( 'No active device data yet.', 'devlin-geo-pulse' ),
					'deviceMobile'         => __( 'Mobile', 'devlin-geo-pulse' ),
					'deviceTablet'         => __( 'Tablet', 'devlin-geo-pulse' ),
					'deviceUnknown'        => __( 'Unknown', 'devlin-geo-pulse' ),
					'liveNow'              => __( 'Live now', 'devlin-geo-pulse' ),
					/* translators: %d: number of minutes since the last dashboard refresh. */
					'minutesAgo'           => __( '%d minutes ago', 'devlin-geo-pulse' ),
					'sampleDataBadge'      => __( 'Sample Data', 'devlin-geo-pulse' ),
					'previewActiveBadge'   => __( 'Preview Active', 'devlin-geo-pulse' ),
					'sampleDataNotice'     => __( 'This tool adds temporary sample visitors so you can preview the dashboard layout. It does not create real shopper activity or store permanent visitor history.', 'devlin-geo-pulse' ),
					'noVisitors'           => __( 'No active visitors right now.', 'devlin-geo-pulse' ),
					/* translators: %d: number of seconds since the last dashboard refresh. */
					'secondsAgo'           => __( '%d seconds ago', 'devlin-geo-pulse' ),
					'startSimulation'      => __( 'Start preview traffic', 'devlin-geo-pulse' ),
					'stopSimulation'       => __( 'Stop preview traffic', 'devlin-geo-pulse' ),
					'clearSimulation'      => __( 'Clear preview traffic now', 'devlin-geo-pulse' ),
					'simulationInactive'   => __( 'Preview traffic is idle. Click start to show short-lived sample visitors on this dashboard. These numbers are not real shoppers.', 'devlin-geo-pulse' ),
					'simulationActive'     => __( 'Preview traffic is active in this browser session. These numbers are sample visitors only.', 'devlin-geo-pulse' ),
					'simulationCleared'    => __( 'Preview traffic has been cleared for this browser session.', 'devlin-geo-pulse' ),
					'simulationError'      => __( 'Unable to update preview traffic right now.', 'devlin-geo-pulse' ),
					'simulationCountLabel' => __( 'Sample visitors', 'devlin-geo-pulse' ),
					'previewCountNone'     => __( 'No sample visitors are currently injected from this browser session.', 'devlin-geo-pulse' ),
					'updatedJustNow'       => __( 'Updated just now', 'devlin-geo-pulse' ),
					/* translators: %d: number of minutes since the last dashboard refresh. */
					'updatedMinutesAgo'    => __( 'Updated %d minutes ago', 'devlin-geo-pulse' ),
					/* translators: %d: number of seconds since the last dashboard refresh. */
					'updatedSecondsAgo'    => __( 'Updated %d seconds ago', 'devlin-geo-pulse' ),
					/* translators: %d: number of sample visitors injected by the current browser session. */
					'previewCountActive'   => __( 'This browser session is currently injecting %d sample visitors into the dashboard preview.', 'devlin-geo-pulse' ),
				),
			)
		);
	}

	/**
	 * Add a live visitor count indicator to the admin toolbar.
	 *
	 * @param \WP_Admin_Bar $admin_bar WordPress admin bar instance.
	 */
	public function add_admin_bar_node( \WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$summary = $this->presence_service->get_summary();
		$count   = isset( $summary['active_visitors'] ) ? (int) $summary['active_visitors'] : 0;

		$admin_bar->add_node(
			array(
				'id'    => 'devlin-geo-pulse',
				'title' => sprintf(
					'<span class="lvgp-ab-dot" aria-hidden="true"></span>%s',
					sprintf(
						/* translators: %d: number of active visitors */
						esc_html__( '%d live', 'devlin-geo-pulse' ),
						$count
					)
				),
				'href'  => admin_url( 'admin.php?page=devlin-geo-pulse' ),
				'meta'  => array(
					'title' => __( 'Live Visitor Geo Pulse — View Dashboard', 'devlin-geo-pulse' ),
				),
			)
		);
	}

	/**
	 * Render minimal inline styles for the admin toolbar indicator.
	 */
	public function render_admin_bar_styles(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<style id="devlin-geo-pulse-admin-bar-css">
			#wp-admin-bar-devlin-geo-pulse > .ab-item { display: flex !important; align-items: center; }
			.lvgp-ab-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #00a32a; margin-right: 6px; flex-shrink: 0; animation: lvgp-ab-pulse 2s infinite; }
			@keyframes lvgp-ab-pulse { 0%,100%{ opacity:1; } 50%{ opacity:0.4; } }
			@media (prefers-reduced-motion: reduce) { .lvgp-ab-dot { animation: none; } }
		</style>
		<?php
	}

	/**
	 * Add Settings link on the Plugins listing page.
	 *
	 * @param array<string> $links Existing action links.
	 * @return array<string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$settings_url  = admin_url( 'admin.php?page=devlin-geo-pulse' );
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Dashboard', 'devlin-geo-pulse' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Register privacy policy guidance for site owners.
	 */
	public function register_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Devlin Geo Pulse', 'devlin-geo-pulse' ),
			wp_kses_post(
				'<p>' . esc_html__(
					'This plugin records only short-lived anonymous presence information to show how many visitors are currently active and their coarse country code. It does not store raw IP addresses, names, emails, or persistent visitor history.',
					'devlin-geo-pulse'
				) . '</p>'
			)
		);
	}

	/**
	 * Get the configured heartbeat interval in seconds.
	 */
	private function get_heartbeat_interval(): int {
		$interval = absint( (string) get_option( 'devlin_geo_pulse_heartbeat_interval', '15' ) );

		return max( 10, $interval );
	}

	/**
	 * Convert the heartbeat interval into a presence TTL.
	 */
	private function get_presence_ttl(): int {
		return $this->get_heartbeat_interval() * 3;
	}

	/**
	 * Resolve a coarse page type for live presence analytics.
	 */
	private function get_page_type(): string {
		if ( function_exists( 'is_product' ) && is_product() ) {
			return 'product';
		}

		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'checkout';
		}

		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'archive';
		}

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			return 'home';
		}

		return 'page';
	}

	/**
	 * Prevent cloning and unserialization.
	 */
	private function __clone() {
	}

	public function __wakeup(): void {
		throw new \RuntimeException( 'Cannot unserialize singleton.' );
	}
}
