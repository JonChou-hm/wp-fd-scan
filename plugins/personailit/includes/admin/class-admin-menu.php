<?php
/**
 * Top-level PersoNailit admin menu: registers the wp-admin page and
 * dispatches rendering to whichever tab is active.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skeleton with no hardcoded tabs: this class never knows how many
 * tabs exist or what each one does. Each tab registers itself on the
 * 'personailit_admin_tabs' filter (see
 * PersoNailit_Products::add_product_tab() for the same pattern
 * already used on the product tab), in this format:
 *
 * array(
 *     'label'            => 'Global Settings',   // Link text in the nav-tab-wrapper.
 *     'target'           => 'global-settings',    // Unique slug: used in ?tab= and to know which one is active.
 *     'priority'         => 10,                   // Display order (lower first).
 *     'render_callback'  => array( $instance, 'render' ), // Called (no arguments) to render the content.
 * )
 *
 * With zero tabs registered, the page still shows up, just without
 * the nav-tab-wrapper and with a message instead of content — nothing
 * breaks.
 */
class PersoNailit_Admin_Menu {

	const PAGE_SLUG = 'personailit';

	/**
	 * Hook suffix returned by add_menu_page(), saved so
	 * PersoNailit_Assets can enqueue assets only on this admin page.
	 *
	 * @var string|false
	 */
	private $hook_suffix = false;

	/**
	 * Register WordPress hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	/**
	 * Registers the menu item, right after WooCommerce's "Products".
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'PersoNailit', 'personailit' ),
			__( 'PersoNailit', 'personailit' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-admin-customizer',
			56
		);
	}

	/**
	 * This admin page's hook suffix, for conditional asset enqueuing.
	 * Empty/false before register_menu() runs.
	 *
	 * @return string|false
	 */
	public function get_hook_suffix() {
		return $this->hook_suffix;
	}

	/**
	 * Renders the page: title, tab navigation and the active tab's
	 * content.
	 *
	 * @return void
	 */
	public function render_page() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$tabs = self::get_registered_tabs();

		$requested_tab = isset( $_GET['tab'] ) ? wp_unslash( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab    = self::get_active_tab_slug( $tabs, $requested_tab );

		echo '<div class="wrap personailit-admin-wrap">';
		echo '<h1>' . esc_html__( 'PersoNailit', 'personailit' ) . '</h1>';

		self::render_tab_nav( $tabs, $active_tab );
		self::render_active_tab( $tabs, $active_tab );

		echo '</div>';
	}

	/**
	 * Reads the tabs registered via the 'personailit_admin_tabs' filter,
	 * discards malformed entries (so a badly-written third-party tab
	 * can't make the whole page inaccessible) and sorts by 'priority'.
	 *
	 * Extracted from render_page() so it can be tested without
	 * add_menu_page()/current_user_can()/etc.
	 *
	 * @return array
	 */
	public static function get_registered_tabs() {

		/**
		 * Lets each tab (Global Settings, Element Settings, and in the
		 * future Dashboard) register itself, without this class needing
		 * to know which tabs exist.
		 *
		 * @param array $tabs List of tabs registered so far.
		 */
		$tabs = apply_filters( 'personailit_admin_tabs', array() );

		if ( ! is_array( $tabs ) ) {
			return array();
		}

		$tabs = array_values( array_filter( $tabs, array( __CLASS__, 'is_valid_tab' ) ) );

		usort( $tabs, array( __CLASS__, 'compare_tab_priority' ) );

		return $tabs;
	}

	/**
	 * A tab is only valid if it has a non-empty 'target' and 'label',
	 * and an actually callable 'render_callback'.
	 *
	 * @param mixed $tab Raw entry from the filter.
	 * @return bool
	 */
	private static function is_valid_tab( $tab ) {
		return is_array( $tab )
			&& ! empty( $tab['target'] )
			&& ! empty( $tab['label'] )
			&& isset( $tab['render_callback'] )
			&& is_callable( $tab['render_callback'] );
	}

	/**
	 * Comparison callback for usort(): lower 'priority' first. Tabs
	 * with no 'priority' set default to 10, the same way
	 * PersoNailit_Products::add_product_tab() already does for the
	 * product tab.
	 *
	 * @param array $a First tab.
	 * @param array $b Second tab.
	 * @return int
	 */
	private static function compare_tab_priority( $a, $b ) {

		$priority_a = isset( $a['priority'] ) ? (int) $a['priority'] : 10;
		$priority_b = isset( $b['priority'] ) ? (int) $b['priority'] : 10;

		return $priority_a - $priority_b;
	}

	/**
	 * Resolves which tab should be active: the slug requested in
	 * ?tab=, if it matches a registered tab; otherwise the first
	 * registered tab; otherwise '' (zero tabs registered).
	 *
	 * @param array  $tabs      Already filtered/sorted tabs (get_registered_tabs()).
	 * @param string $requested Raw value of $_GET['tab'] (not yet sanitized).
	 * @return string
	 */
	public static function get_active_tab_slug( $tabs, $requested = '' ) {

		$requested = is_string( $requested ) ? sanitize_key( $requested ) : '';

		foreach ( $tabs as $tab ) {
			if ( $tab['target'] === $requested ) {
				return $requested;
			}
		}

		return isset( $tabs[0]['target'] ) ? $tabs[0]['target'] : '';
	}

	/**
	 * Renders the nav-tab-wrapper. Prints nothing if there are no tabs.
	 *
	 * @param array  $tabs       Registered tabs.
	 * @param string $active_tab Active tab's slug.
	 * @return void
	 */
	private static function render_tab_nav( $tabs, $active_tab ) {

		if ( empty( $tabs ) ) {
			return;
		}

		echo '<h2 class="nav-tab-wrapper">';

		foreach ( $tabs as $tab ) {

			$url = add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => $tab['target'],
				),
				admin_url( 'admin.php' )
			);

			$classes = 'nav-tab' . ( $active_tab === $tab['target'] ? ' nav-tab-active' : '' );

			echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $classes ) . '">';
			echo esc_html( $tab['label'] );
			echo '</a>';
		}

		echo '</h2>';
	}

	/**
	 * Delegates rendering to the active tab. With zero tabs registered,
	 * or if the requested ?tab= no longer matches anything (the filter
	 * changed since, an old bookmarked link, etc.), shows a message
	 * instead of leaving the page blank.
	 *
	 * @param array  $tabs       Registered tabs.
	 * @param string $active_tab Active tab's slug.
	 * @return void
	 */
	private static function render_active_tab( $tabs, $active_tab ) {

		echo '<div class="personailit-admin-tab-content">';

		foreach ( $tabs as $tab ) {

			if ( $tab['target'] !== $active_tab ) {
				continue;
			}

			call_user_func( $tab['render_callback'] );

			echo '</div>';
			return;
		}

		if ( empty( $tabs ) ) {
			echo '<p>' . esc_html__( 'No settings tabs are registered yet.', 'personailit' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'This tab is no longer available.', 'personailit' ) . '</p>';
		}

		echo '</div>';
	}
}
