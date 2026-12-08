<?php
/**
 * Zypento plugin admin — shell + shared API connection panel.
 *
 * Responsibilities:
 *   1. Registers the top-level WP admin menu page `zypento`. The
 *      `! array_key_exists` guard means only the first-loaded
 *      Zypento plugin wins this race. All other Zypento plugins
 *      contribute via the filters/actions exposed below.
 *   2. Renders the three-column shell (partials/admin/zypento.php).
 *   3. Owns the "Dashboard" sidebar group — Dashboard, Connection,
 *      Notifications. The Connection panel is the API-credentials
 *      form; this is the shared panel that always belongs to the
 *      shell plugin regardless of who else is loaded.
 *   4. Owns the /admin-settings REST endpoint that saves the
 *      business_id + api_key pair into the zypento_settings option.
 *
 * Extension contract for other Zypento plugins:
 *   - filter `zypento_admin_nav` — grouped nav structure.
 *   - action `zypento_admin_page_content` — emit your <section>
 *       panels inside the shell. Use priority 10 (default); the
 *       shell-owned panels are at priority 0.
 *   - action `zypento_admin_page_rail` — emit right-rail cards
 *       between the Pro/Learn block and the Need-help card.
 *   - filter `zypento_admin_variables` — inject JS variables.
 *
 * @package    zypento
 * @subpackage zypento/includes
 */

namespace Zypento_Abandoned_Cart\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	/**
	 * Connection-credentials fields (business_id + api_key).
	 * Defined once and reused by render + save paths.
	 *
	 * @var array
	 */
	protected $settings;

	public function __construct() {

		add_action( 'init',                       array( $this, 'set_settings' ) );
		add_action( 'admin_enqueue_scripts',      array( $this, 'admin_enqueue_assets' ) );
		add_action( 'admin_menu',                 array( $this, 'create_admin_pages' ) );
		// Run LAST on this filter so the Dashboard group can always
		// be re-pinned to the top regardless of what other plugins
		// did. PHP_INT_MAX = last in the priority queue.
		add_filter( 'zypento_admin_nav',          array( $this, 'add_default_nav' ), PHP_INT_MAX );
		add_filter( 'zypento_admin_variables',    array( $this, 'add_admin_variables' ) );

		// Canonical credentials group for the Connection panel. Every
		// Zypento plugin pushes the same key; PHP array dedup keeps
		// just one. See render_credentials_group() + the shared
		// partial for the drift-detection contract.
		add_filter( 'zypento_connection_groups', array( $this, 'register_credentials_group' ) );

		add_action( 'rest_api_init',              array( $this, 'register_routes' ) );

		// Shell-owned panels — Dashboard, Connection, Notifications.
		// Priority 0 so they always sit above any plugin-contributed
		// panels in the source order.
		add_action( 'zypento_admin_page_content', array( $this, 'render_owned_panels' ), 0 );

		// Cart-recovery's contribution to the Dashboard panel — the
		// empty-state card + KPI tiles grid. Fired from inside the
		// shared dashboard-panel partial via do_action; any plugin
		// can contribute its own widget here at any priority.
		add_action( 'zypento_admin_dashboard',    array( $this, 'render_dashboard_kpis' ) );

	}

	public function set_settings() {

		$this->settings = array(
			'business_id' => array(
				'label'   => esc_html__( 'Business Id', 'zypento-abandoned-cart-recovery' ),
				'error'   => esc_html__( 'Please enter your Business ID.', 'zypento-abandoned-cart-recovery' ),
				'message' => esc_html__( 'Find it in your Zypento dashboard under Settings → Connect a store.', 'zypento-abandoned-cart-recovery' ),
			),
			'api_key'     => array(
				'label'   => esc_html__( 'API Key', 'zypento-abandoned-cart-recovery' ),
				'error'   => esc_html__( 'Please enter your API key.', 'zypento-abandoned-cart-recovery' ),
				'message' => esc_html__( 'Rotate the key from your dashboard if it has been exposed.', 'zypento-abandoned-cart-recovery' ),
			),
		);

	}

	public function get_settings() {
		return $this->settings;
	}

	public function admin_enqueue_assets( $hook ) {

		$admin_pages = array( 'toplevel_page_zypento' );
		if ( ! in_array( $hook, $admin_pages, true ) ) {
			return;
		}

		$admin_variables = array(
			'userLoggedIn' => false,
			'wpRestNonce'  => '',
			'api'          => array( 'admin' => array() ),
			'labels'       => array(),
		);

		if ( is_user_logged_in() && current_user_can( 'administrator' ) ) {
			// The shared `zypento-admin` nonce lives in add_admin_variables
			// (the filter callback) below, NOT here in the base vars.
			// Reason: cart-recovery's localize fires before quick-view's
			// and wishlist's, so a base-only `nonce` is missing from the
			// LAST plugin's localized blob, and the JS global ends up
			// without it. Putting it in the filter means every plugin's
			// localize chain picks it up. Same pattern as plugin-specific
			// nonces — see architecture/plugin-shell.md sharp-edges note.
			$admin_variables['wpRestNonce']  = esc_html( wp_create_nonce( 'wp_rest' ) );
			$admin_variables['userLoggedIn'] = true;
		}

		$admin_variables = apply_filters( 'zypento_admin_variables', $admin_variables );

		// Shared admin chrome — every Zypento plugin uses this.
		wp_enqueue_style(  'zypento-main', ZYPENTO_AC_PLUGIN_URL . '/assets/css/admin-main.css', array(),         ZYPENTO_AC_VERSION, 'all' );
		wp_enqueue_script( 'zypento-main', ZYPENTO_AC_PLUGIN_URL . '/assets/js/admin-main.js',   array( 'jquery' ), ZYPENTO_AC_VERSION, true );

		// This-plugin admin bundle. Other plugins enqueue their own
		// admin.js with their own handle. The localize_script call
		// here is what actually emits the `<script>var zypentoAdminVariables = …</script>`
		// block — when only cart-recovery is active, this is the
		// SOLE source of the global, so without it the dashboard
		// fetch, the credentials save, and every other JS handler
		// reading `zypentoAdminVariables` get `undefined`.
		wp_enqueue_style(  ZYPENTO_AC_NAME, ZYPENTO_AC_PLUGIN_URL . '/assets/css/admin.css', array(),           ZYPENTO_AC_VERSION, 'all' );
		wp_register_script( ZYPENTO_AC_NAME, ZYPENTO_AC_PLUGIN_URL . '/assets/js/admin.js',  array( 'jquery' ), ZYPENTO_AC_VERSION, true );
		wp_localize_script( ZYPENTO_AC_NAME, 'zypentoAdminVariables', $admin_variables );
		wp_enqueue_script( ZYPENTO_AC_NAME );

		// Credentials-form save handler. Same handle name as every
		// other Zypento plugin so WP dedupes the load to one copy.
		// No `wp_localize_script` here — the plugin-specific bundle
		// above already attached `zypentoAdminVariables` to the page,
		// so api-settings.js can read the global directly. Localizing
		// it again would just emit a redundant <script>var …</script>
		// block and add another redefinition of the global at
		// runtime.
		wp_register_script( 'zypento-api', ZYPENTO_AC_PLUGIN_URL . '/assets/js/api-settings.js', array( 'jquery' ), ZYPENTO_AC_VERSION, true );
		wp_enqueue_script(  'zypento-api' );

	}

	public function create_admin_pages() {

		if ( ! array_key_exists( 'zypento', $GLOBALS['admin_page_hooks'] ) ) {
			add_menu_page(
				__( 'Zypento', 'zypento-abandoned-cart-recovery' ),
				__( 'Zypento', 'zypento-abandoned-cart-recovery' ),
				'manage_options',
				'zypento',
				array( $this, 'admin_page_display' ),
				'dashicons-cart',
				20
			);
			do_action( 'zypento_admin_pages' );
		}

	}

	/**
	 * Render the admin page. Builds the filtered nav array and
	 * includes the shell partial.
	 */
	public function admin_page_display() {

		// Pass an empty seed; the default Dashboard group is added
		// by ::add_default_nav() at default priority via the filter.
		$zypento_nav = apply_filters( 'zypento_admin_nav', array() );

		include ZYPENTO_AC_PLUGIN_PATH . 'partials/admin/zypento.php';

	}

	/**
	 * Register the default "Dashboard" sidebar group AND pin it to
	 * the top of the rendered nav. We hook this filter at
	 * PHP_INT_MAX so we run last; that means whatever order other
	 * plugins inserted their groups in, we re-build the array with
	 * Dashboard first and everything else after.
	 *
	 * @param array $nav Existing nav structure.
	 * @return array
	 */
	public function add_default_nav( $nav ) {

		if ( ! is_array( $nav ) ) {
			$nav = array();
		}

		// Dedup guard — every Zypento plugin runs this filter to pin
		// the Dashboard group, but we only want one of them to do it
		// per request. Global flag wins regardless of which plugin's
		// callback fires first. Every Zypento plugin uses this same
		// flag name; the protocol is part of the shell contract.
		if ( ! empty( $GLOBALS['zypento_default_nav_added'] ) ) {
			return $nav;
		}
		$GLOBALS['zypento_default_nav_added'] = true;

		// Drop any pre-existing 'dashboard' contribution from a
		// plugin so we can re-prepend our canonical version.
		unset( $nav['dashboard'] );

		$dashboard = array(
			'dashboard' => array(
				'title' => esc_html__( 'Dashboard', 'zypento-abandoned-cart-recovery' ),
				'items' => array(
					'dashboard'  => array(
						'title'  => esc_html__( 'Dashboard', 'zypento-abandoned-cart-recovery' ),
						'target' => '.zypento-dashboard',
						'icon'   => 'grid',
					),
					'connection' => array(
						'title'  => esc_html__( 'Connection', 'zypento-abandoned-cart-recovery' ),
						'target' => '.zypento-connection',
						'icon'   => 'settings',
					),
				),
			),
		);

		// Array union with our group first keeps Dashboard at the
		// top of the rendered list regardless of insertion order.
		return $dashboard + $nav;

	}

	/**
	 * Render the three shell-owned panels (Dashboard, Connection,
	 * Notifications) directly into the shell at content-action
	 * priority 0. Other plugins' panels follow at priority 10.
	 *
	 * Dedup guard — every Zypento plugin's class-admin attaches its
	 * own copy of this callback at priority 0 (so any one of them can
	 * act as the shell owner). The global flag ensures only the first
	 * to fire actually renders; subsequent runs no-op. Every Zypento
	 * plugin uses this same flag name; the protocol is part of the
	 * shell contract.
	 */
	public function render_owned_panels() {

		if ( ! empty( $GLOBALS['zypento_owned_panels_rendered'] ) ) {
			return;
		}
		$GLOBALS['zypento_owned_panels_rendered'] = true;

		$settings        = get_option( 'zypento_settings', array() );
		$current_biz     = isset( $settings['business_id'] ) ? (string) $settings['business_id'] : '';
		$current_api_key = isset( $settings['api_key'] )     ? (string) $settings['api_key']     : '';

		// Dashboard panel — chrome (welcome card + widget slot) comes
		// from the shared partial. Cart-recovery's own KPI content
		// (empty-state + stats grid + tiles) is hooked into the
		// `zypento_admin_dashboard` action by `render_dashboard_kpis`,
		// fired from inside the partial.
		$hello_greeting = sprintf( esc_html__( 'Hi, %s 👋', 'zypento-abandoned-cart-recovery' ), wp_get_current_user()->display_name ?: 'there' );
		$hello_subline  = esc_html__( "Welcome to Zypento. Here's a quick look at your store's cart-recovery performance and what to do next.", 'zypento-abandoned-cart-recovery' );
		include ZYPENTO_AC_PLUGIN_PATH . 'partials/admin/shared/dashboard-panel.php';

		?>

		<!-- Connection panel — the shared API credentials form +
		     per-plugin extension groups. Each Zypento plugin pushes
		     into `zypento_connection_groups` keyed by group id; the
		     `credentials` group is the canonical one every plugin
		     contributes with byte-identical content (PHP array dedup
		     handles the collision). Plugin-specific groups use unique
		     keys and own their own form markup, save endpoint, and
		     JS handler. -->
		<section class="zypento-panel" data-panel=".zypento-connection">

			<div class="zypento-panel-head">
				<h1><?php esc_html_e( 'Connection', 'zypento-abandoned-cart-recovery' ); ?></h1>
				<p><?php esc_html_e( 'Link this store to your Zypento account and any per-plugin endpoints.', 'zypento-abandoned-cart-recovery' ); ?></p>
			</div>

			<?php
			// Collect, sort, render. uasort preserves keys, which
			// matters when one group wants to inspect another's
			// presence (rare, but cheap to leave intact).
			$zypento_conn_groups = apply_filters( 'zypento_connection_groups', array() );
			if ( is_array( $zypento_conn_groups ) ) {
				uasort(
					$zypento_conn_groups,
					static function ( $a, $b ) {
						$ao = isset( $a['sort_order'] ) ? (int) $a['sort_order'] : 100;
						$bo = isset( $b['sort_order'] ) ? (int) $b['sort_order'] : 100;
						return $ao - $bo;
					}
				);
				foreach ( $zypento_conn_groups as $zypento_conn_group ) {
					if ( ! empty( $zypento_conn_group['render'] ) && is_callable( $zypento_conn_group['render'] ) ) {
						call_user_func( $zypento_conn_group['render'] );
					}
				}
			}
			?>

		</section>

		<?php

	}

	/**
	 * Cart-recovery's Dashboard widget — empty-state card + stats
	 * grid + tiles. Hooked into `zypento_admin_dashboard` from
	 * inside the shared dashboard-panel partial. Default priority 10
	 * keeps it above any future plugin contributions that don't pick
	 * a priority explicitly; another plugin can use a smaller number
	 * to render above us, or a larger one to render below.
	 *
	 * dashboard.js fetches /dashboard-stats and populates every
	 * `[data-bind="path"]` element via DOM walk + toLocaleString.
	 * Three states:
	 *   - not_connected → empty-state card shows, stats grid hides
	 *   - success       → empty-state hides, stats grid populates
	 *   - error         → stats-msg shows error text
	 */
	public function render_dashboard_kpis() {

		?>
		<!-- Connect-your-store empty state — shown when the
		     /dashboard-stats endpoint returns not_connected.
		     JS toggles its visibility against .zypento-stats-grid. -->
		<div class="zypento-empty-state-card" data-empty="not_connected" hidden>
			<h3><?php esc_html_e( 'Connect your store first', 'zypento-abandoned-cart-recovery' ); ?></h3>
			<p><?php esc_html_e( 'Enter your Business ID and API key on the Connection tab to start tracking abandoned carts and recoveries.', 'zypento-abandoned-cart-recovery' ); ?></p>
			<a class="zypento-btn is-primary" href="#" data-nav-jump=".zypento-connection"><?php esc_html_e( 'Go to Connection', 'zypento-abandoned-cart-recovery' ); ?></a>
		</div>

		<!-- Stats grid — populated by dashboard.js after fetching
		     /wp-json/zypento/v1/dashboard-stats. Initial state is
		     a "loading…" mood; once data arrives JS replaces the
		     [data-bind] slots. -->
		<div class="zypento-tile-row" data-stats-grid hidden>
			<div class="zypento-tile">
				<h3>
					<?php esc_html_e( 'Recovery this week', 'zypento-abandoned-cart-recovery' ); ?>
					<a class="zypento-tile-more" href="https://zypento.com/dashboard" target="_blank" rel="noopener"><?php esc_html_e( 'Full report', 'zypento-abandoned-cart-recovery' ); ?></a>
				</h3>
				<div class="zypento-kpi-block">
					<div class="zypento-kpi-num"        data-bind="cart_recovery.revenue_7d_fmt">—</div>
					<div class="zypento-kpi-cap"        data-bind="cart_recovery.recoveries_7d_label"></div>
				</div>
				<div class="zypento-kpi-block zypento-kpi-block-sub">
					<div class="zypento-kpi-num zypento-kpi-num-sm" data-bind="cart_recovery.carts_tracked_24h">—</div>
					<div class="zypento-kpi-cap"><?php esc_html_e( 'carts tracked · last 24h', 'zypento-abandoned-cart-recovery' ); ?></div>
				</div>
			</div>

			<div class="zypento-tile">
				<h3><?php esc_html_e( 'Cart status mix', 'zypento-abandoned-cart-recovery' ); ?></h3>
				<div class="zypento-legend">
					<div class="zypento-legend-row"><span class="zypento-legend-dot is-recovered"></span> <?php esc_html_e( 'Recovered', 'zypento-abandoned-cart-recovery' ); ?> · <strong data-bind="cart_recovery.status_mix.recovered_pct">—</strong></div>
					<div class="zypento-legend-row"><span class="zypento-legend-dot is-inflight"></span> <?php esc_html_e( 'Nudge in flight', 'zypento-abandoned-cart-recovery' ); ?> · <strong data-bind="cart_recovery.status_mix.in_flight_pct">—</strong></div>
					<div class="zypento-legend-row"><span class="zypento-legend-dot is-awaiting"></span> <?php esc_html_e( 'Awaiting nudge', 'zypento-abandoned-cart-recovery' ); ?> · <strong data-bind="cart_recovery.status_mix.awaiting_pct">—</strong></div>
					<div class="zypento-legend-row"><span class="zypento-legend-dot is-cooled"></span> <?php esc_html_e( 'Cooled off', 'zypento-abandoned-cart-recovery' ); ?> · <strong data-bind="cart_recovery.status_mix.cooled_pct">—</strong></div>
				</div>
				<p class="zypento-tile-foot">
					<?php esc_html_e( 'Total tracked (30d):', 'zypento-abandoned-cart-recovery' ); ?>
					<strong data-bind="cart_recovery.status_total">—</strong>
				</p>
			</div>
		</div>

		<!-- Generic error/loading slot above the grid -->
		<p class="zypento-stats-msg" data-stats-msg hidden></p>
		<?php

	}

	/**
	 * Push the canonical `credentials` group into the
	 * `zypento_connection_groups` filter.
	 *
	 * Every Zypento plugin that needs Business ID + API key pushes
	 * the same key (`credentials`) with the same render callback
	 * shape. The first plugin's contribution wins position in the
	 * array; the last to fire wins the render callback (PHP array
	 * key assignment overwrites). Because each plugin's render
	 * delegates to the byte-identical shared partial at
	 * partials/admin/shared/connection-credentials.php, the rendered
	 * HTML is the same regardless of which plugin's callback runs.
	 *
	 * @param array $groups Existing groups.
	 * @return array
	 */
	public function register_credentials_group( $groups ) {

		if ( ! is_array( $groups ) ) {
			$groups = array();
		}

		$groups['credentials'] = array(
			// `sort_order` is a plain int; lower renders first.
			// `credentials` sits at 0 so it always leads the panel.
			// Plugin-specific groups pick numbers above this.
			'sort_order' => 0,
			'render'     => array( $this, 'render_credentials_group' ),
		);

		return $groups;

	}

	/**
	 * Render the credentials group form. Delegates to the shared
	 * partial — see the partial's header for the drift-detection
	 * protocol.
	 */
	public function render_credentials_group() {

		$settings        = get_option( 'zypento_settings', array() );
		$current_biz     = isset( $settings['business_id'] ) ? (string) $settings['business_id'] : '';
		$current_api_key = isset( $settings['api_key'] )     ? (string) $settings['api_key']     : '';

		$field_labels = array(
			'business_id' => array(
				'label'   => isset( $this->settings['business_id']['label'] )   ? (string) $this->settings['business_id']['label']   : esc_html__( 'Business Id', 'zypento' ),
				'message' => isset( $this->settings['business_id']['message'] ) ? (string) $this->settings['business_id']['message'] : '',
			),
			'api_key'     => array(
				'label'   => isset( $this->settings['api_key']['label'] )   ? (string) $this->settings['api_key']['label']   : esc_html__( 'API Key', 'zypento' ),
				'message' => isset( $this->settings['api_key']['message'] ) ? (string) $this->settings['api_key']['message'] : '',
			),
		);

		include ZYPENTO_AC_PLUGIN_PATH . 'partials/admin/shared/connection-credentials.php';

	}

	/* ---------------------------------------------------------------- *
	 *  REST routes — connection-credentials save + miscellaneous
	 * ---------------------------------------------------------------- */

	public function register_routes() {

		global $zypento_ac_objects;

		// Dashboard stats proxy. The JS fetches THIS route, not the
		// platform directly — so the api_key stays in WP options and
		// never lands in DevTools. 5-minute transient cache keyed by
		// business_id absorbs page-refresh storms.
		register_rest_route(
			ZYPENTO_AC_NAMESPACE,
			'/dashboard-stats',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'dashboard_stats' ),
					'permission_callback' => function () { return current_user_can( 'manage_options' ); },
				),
			)
		);

		register_rest_route(
			ZYPENTO_AC_NAMESPACE,
			'/admin-settings',
			array(
				array(
					'methods'             => 'GET, POST',
					'callback'            => array( $this, 'process_settings' ),
					'args'                => array(
						'action' => array(
							'description'       => esc_html__( 'Action.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'validate_callback' => array( $zypento_ac_objects['rest'], 'validate_string' ),
							'sanitize_callback' => array( $zypento_ac_objects['rest'], 'sanitize_string' ),
							'required'          => true,
							'default'           => '',
						),
						'value'  => array(
							'description'       => esc_html__( 'Value.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'validate_callback' => array( $zypento_ac_objects['rest'], 'validate_string' ),
							'sanitize_callback' => array( $zypento_ac_objects['rest'], 'sanitize_string' ),
							'required'          => false,
							'default'           => '',
						),
						'nonce'  => array(
							'description'       => esc_html__( 'Nonce.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'bool',
							'sanitize_callback' => function ( $value ) { return (bool) $value; },
							'validate_callback' => function ( $value ) { return wp_verify_nonce( $value, 'zypento-admin' ); },
							'required'          => true,
							'default'           => false,
						),
					),
					'permission_callback' => function () { return current_user_can( 'manage_options' ); },
				),
				'schema' => array( $zypento_ac_objects['rest'], 'get_schema' ),
			)
		);

		register_rest_route(
			ZYPENTO_AC_NAMESPACE,
			'/manage',
			array(
				array(
					'methods'             => 'GET, POST',
					'callback'            => array( $this, 'process_manage' ),
					'args'                => array(
						'action' => array(
							'description'       => esc_html__( 'Action.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'validate_callback' => array( $zypento_ac_objects['rest'], 'validate_string' ),
							'sanitize_callback' => array( $zypento_ac_objects['rest'], 'sanitize_string' ),
							'required'          => true,
							'default'           => '',
						),
						'value'  => array(
							'description'       => esc_html__( 'Value.', 'zypento-abandoned-cart-recovery' ),
							'type'              => 'string',
							'validate_callback' => array( $zypento_ac_objects['rest'], 'validate_string' ),
							'sanitize_callback' => array( $zypento_ac_objects['rest'], 'sanitize_string' ),
							'required'          => false,
							'default'           => '',
						),
					),
					'permission_callback' => array( $this, 'check_validation' ),
				),
				'schema' => array( $zypento_ac_objects['rest'], 'get_schema' ),
			)
		);

	}

	/**
	 * GET /wp-json/zypento/v1/dashboard-stats handler.
	 *
	 * Reads credentials from zypento_settings. If missing, returns
	 * a "not_connected" reason so the dashboard JS shows the
	 * Connect-your-store empty state instead of zeros.
	 *
	 * Cache: 5-minute transient keyed by md5(business_id). On hit,
	 * we don't even open a connection to the platform.
	 *
	 * @return array
	 */
	public function dashboard_stats() {

		$settings    = get_option( 'zypento_settings', array() );
		$business_id = isset( $settings['business_id'] ) ? (string) $settings['business_id'] : '';
		$api_key     = isset( $settings['api_key'] )     ? (string) $settings['api_key']     : '';

		if ( '' === $business_id || '' === $api_key ) {
			return rest_ensure_response( array(
				'result' => false,
				'reason' => esc_html__( 'not_connected', 'zypento-abandoned-cart-recovery' ),
			) );
		}

		$cache_key = 'zypento_dashboard_stats_' . md5( $business_id );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			$cached['cached'] = true;
			return rest_ensure_response( $cached );
		}

		$stats = $this->fetch_platform_stats( $business_id, $api_key );

		if ( ! is_array( $stats ) || empty( $stats['result'] ) ) {
			// Platform errored. Don't cache failures — the next
			// dashboard open should retry rather than wait 5
			// minutes for a stale "down" answer.
			return rest_ensure_response( is_array( $stats ) ? $stats : array(
				'result' => false,
                'reason' => esc_html__( 'platform_unreachable', 'zypento-abandoned-cart-recovery' ),
			) );
		}

		set_transient( $cache_key, $stats, 5 * MINUTE_IN_SECONDS );
		$stats['cached'] = false;
		return rest_ensure_response( $stats );

	}

	/**
	 * Blocking POST to the platform's wp/stats endpoint. Returns
	 * the decoded response array on success, null on transport
	 * failure. Caller decides what to do on null.
	 *
	 * Unlike Providers\Zypento::request (which is fire-and-forget
	 * for cart-tracking pings), this call needs the response body,
	 * so we use a separate code path with a longer timeout.
	 */
	private function fetch_platform_stats( $business_id, $api_key ) {

		$response = wp_remote_post(
			ZYPENTO_AC_API_BASE . 'wp/stats',
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'httpversion' => '1.1',
				'blocking'    => true,
				'body'        => array(
					'business_id' => $business_id,
					'api_key'     => $api_key,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 || '' === $body ) {
			return null;
		}

		$decoded = json_decode( $body, true );
		return is_array( $decoded ) ? $decoded : null;

	}

	public function process_settings( $request ) {

		global $zypento_ac_objects;

		$proceed  = true;
		$data     = $zypento_ac_objects['rest']->setup_response_data();
		$data     = $this->process_data( $data, $proceed, $request );
		$response = $zypento_ac_objects['rest']->prepare( $data, $request );

		return $response;

	}

	public function process_data( $data, &$proceed, $request ) {

		global $zypento_ac_objects;

		$nonce = isset( $request['nonce'] ) ? $request['nonce'] : '';

		$value = '';
		if ( isset( $request['value'] ) && '' !== $request['value'] ) {
			$value = json_decode( $request['value'], true );
		}

		if ( ! ( $nonce && $zypento_ac_objects['rest']->role() && is_array( $value ) ) ) {
			return $data;
		}

		$settings = $this->parse_settings( $value, $data, $proceed );

		if ( ! $proceed ) {
			return $data;
		}

		delete_transient( 'zypento_api_keys' );
		delete_option( 'zypento_settings' );
		$update = update_option( 'zypento_settings', $settings );

		if ( ! $update ) {
			$data['data']['reason'] = esc_html__( 'Something went wrong saving connection settings.', 'zypento-abandoned-cart-recovery' );
			return $data;
		}

		$data['result']         = true;
		$data['data']['reason'] = '';

		return $data;

	}

	public function parse_settings( $value, &$data, &$proceed ) {

		$settings = array();

		if ( ! is_array( $data['data']['reason'] ) ) {
			$data['data']['reason'] = array();
		}

		foreach ( $this->settings as $key => $meta ) {

			if ( array_key_exists( $key, $value ) && ! empty( $value[ $key ] ) ) {
				$settings[ $key ] = wp_strip_all_tags( $value[ $key ] );
				continue;
			}

			$data['data']['reason'][ $key ] = $meta['error'];
			$proceed                        = false;

		}

		return $settings;

	}

	public function process_manage( $request ) {

		global $zypento_ac_objects;

		$data   = $zypento_ac_objects['rest']->setup_response_data();
		$action = isset( $request['action'] ) ? $request['action'] : '';

		if ( 'coupon' === $action ) { $data = array_merge( $data, $this->process_coupon( $request, $data ) ); }
		if ( 'mail'   === $action ) { $data = array_merge( $data, $this->process_mail(   $request, $data ) ); }

		return $zypento_ac_objects['rest']->prepare( $data, $request );

	}

	public function check_validation( $request ) {

		$value = '';
		if ( isset( $request['value'] ) ) {
			$value = sanitize_text_field( $request['value'] );
		}

		$value = json_decode( $value, true );

		$api_key = is_array( $value ) && array_key_exists( 'api_key', $value ) ? $value['api_key'] : '';
		if ( '' === $api_key ) { return false; }

		$settings = get_option( 'zypento_settings', array() );
		if ( ! is_array( $settings ) || ! array_key_exists( 'api_key', $settings ) || $settings['api_key'] !== $api_key ) {
			return false;
		}

		return true;

	}

	public function process_coupon( $request, $data ) {

		global $zypento_ac_objects;

		$value = isset( $request['value'] ) ? sanitize_text_field( $request['value'] ) : '';
		$value = json_decode( $value, true );

		$zypento_ac_objects['coupon']->add( $data, $value );

		return $data;

	}

	public function process_mail( $request, $data ) {

		global $zypento_ac_objects;

		$value = isset( $request['value'] ) ? sanitize_text_field( $request['value'] ) : '';
		$value = json_decode( $value, true );

		if ( ! is_array( $value ) || ! array_key_exists( 'mail', $value ) || ! is_array( $value['mail'] ) ) {
			return $data;
		}

		$zypento_ac_objects['mail']->send_abandoned_email( $data, $value['mail'] );

		return $data;

	}

	/**
	 * Expose JS variables to the admin bundle. Includes the
	 * /admin-settings save URL (used by api-settings.js) and the
	 * label strings used by all save handlers.
	 */
	public function add_admin_variables( $variables ) {

		if ( ! is_array( $variables ) ) {
			$variables = array();
		}
		if ( ! isset( $variables['api'] )          || ! is_array( $variables['api'] ) )          { $variables['api'] = array(); }
		if ( ! isset( $variables['api']['admin'] ) || ! is_array( $variables['api']['admin'] ) ) { $variables['api']['admin'] = array(); }
		if ( ! isset( $variables['labels'] )       || ! is_array( $variables['labels'] ) )       { $variables['labels'] = array(); }

		// Shared `zypento-admin` nonce — used by api-settings.js for
		// the credentials save against /admin-settings. Any plugin
		// that needs a Zypento platform connection consumes this same
		// nonce; the action name is intentionally generic.
		// Plugin-specific nonces (abandonedCartNonce below,
		// wishlistNonce in wishlist's class-admin, quickViewNonce in
		// quick-view's) cover plugin-owned endpoints.
		// Lives in the filter (not base vars) so every plugin's
		// localized blob picks it up — the global gets redefined per
		// script-data block and last block wins.
		if ( ! isset( $variables['nonce'] ) && ! empty( $variables['userLoggedIn'] ) ) {
			$variables['nonce'] = esc_html( wp_create_nonce( 'zypento-admin' ) );
		}

		// Cart-recovery's plugin-specific nonce — used by
		// cart-settings.js for the Privacy & capture save against
		// /cart-recovery-settings. Same filter-not-base-vars pattern.
		if ( ! isset( $variables['abandonedCartNonce'] ) && ! empty( $variables['userLoggedIn'] ) ) {
			$variables['abandonedCartNonce'] = esc_html( wp_create_nonce( 'zypento-abandoned-cart' ) );
		}

		$variables['api']['admin']['settings']       = get_rest_url( null, ZYPENTO_AC_NAMESPACE . '/admin-settings' );
		$variables['api']['admin']['dashboardStats'] = get_rest_url( null, ZYPENTO_AC_NAMESPACE . '/dashboard-stats' );

		$variables['labels']['settings']            = array();
		$variables['labels']['settings']['custom']  = esc_html__( 'Please enter only spaces and Alphanumeric characters.', 'zypento-abandoned-cart-recovery' );
		$variables['labels']['settings']['success'] = esc_html__( 'Settings saved.', 'zypento-abandoned-cart-recovery' );
		$variables['labels']['settings']['errors']  = $this->settings;
		$variables['labels']['settings']['wait']    = esc_html__( 'Please wait...', 'zypento-abandoned-cart-recovery' );
		$variables['labels']['settings']['error']   = esc_html__( 'Something went wrong, Please try again...', 'zypento-abandoned-cart-recovery' );
		$variables['labels']['settings']['all']     = esc_html__( 'Please fix all errors and try again...', 'zypento-abandoned-cart-recovery' );

		return $variables;

	}

}
