<?php
/**
 * Admin page: WooCommerce → Bundle Discounts.
 *
 * Tabs for discounts, service groups and a cart tester. Saving, deleting and
 * switching discounts on or off is handled on the page's load hook, before any
 * output, and then redirected back to the list.
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Admin
 */
class RISAKSIN_Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'risaksin-bundles';

	/**
	 * Main plugin instance.
	 *
	 * @var RISAKSIN_Plugin
	 */
	protected $plugin;

	/**
	 * Service groups screen.
	 *
	 * @var RISAKSIN_Admin_Groups
	 */
	protected $groups_screen;

	/**
	 * Discounts screen.
	 *
	 * @var RISAKSIN_Admin_Rules
	 */
	protected $rules_screen;

	/**
	 * "Create a bundle" screen.
	 *
	 * @var RISAKSIN_Admin_Quick
	 */
	protected $quick_screen;

	/**
	 * User meta that records a dismissed getting-started notice.
	 */
	const WELCOME_META = 'risaksin_welcome_dismissed';

	/**
	 * Hook suffix of our admin page.
	 *
	 * @var string
	 */
	protected $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param RISAKSIN_Plugin $plugin Main plugin instance.
	 */
	public function __construct( RISAKSIN_Plugin $plugin ) {
		$this->plugin        = $plugin;
		$this->groups_screen = new RISAKSIN_Admin_Groups();
		$this->rules_screen  = new RISAKSIN_Admin_Rules();
		$this->quick_screen  = new RISAKSIN_Admin_Quick();
	}

	/**
	 * Register admin hooks.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_filter( 'plugin_action_links_' . RISAKSIN_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
		add_action( 'admin_notices', array( $this, 'welcome_notice' ) );
		add_action( 'admin_post_risaksin_dismiss_welcome', array( $this, 'dismiss_welcome' ) );
	}

	/**
	 * Getting-started notice only on the Plugins screen, until the
	 * first discount exists or the user dismisses it.
	 */
	public function welcome_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::WELCOME_META, true ) || RISAKSIN_Store::get_rules() ) {
			return;
		}

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=risaksin_dismiss_welcome' ), 'risaksin_dismiss_welcome' );

		echo '<div class="notice notice-info risaksin-welcome">';
		echo '<p>' . esc_html__( 'Manage service bundle discounts under WooCommerce.', 'risaksin-service-bundle-pricing' ) . ' ';
		echo '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Bundle Discounts', 'risaksin-service-bundle-pricing' ) . '</a> · ';
		echo '<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'risaksin-service-bundle-pricing' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Remember that the current user dismissed the getting-started notice.
	 */
	public function dismiss_welcome() {
		check_admin_referer( 'risaksin_dismiss_welcome' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'risaksin-service-bundle-pricing' ), '', array( 'response' => 403 ) );
		}

		update_user_meta( get_current_user_id(), self::WELCOME_META, 1 );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * Register the WooCommerce submenu item.
	 */
	public function register_menu() {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Bundle Discounts', 'risaksin-service-bundle-pricing' ),
			__( 'Bundle Discounts', 'risaksin-service-bundle-pricing' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render_page' )
		);

		if ( '' !== $this->hook_suffix ) {
			add_action( 'load-' . $this->hook_suffix, array( $this, 'handle_actions' ) );
		}
	}

	/**
	 * Load WooCommerce's searchable dropdowns and our CSS on our page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'risaksin-admin', RISAKSIN_PLUGIN_URL . 'assets/css/admin.css', array(), RISAKSIN_VERSION );
	}

	/**
	 * Add a "Settings" link to the plugins list row.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings = '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'risaksin-service-bundle-pricing' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * URL of our admin page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect back to a tab with a message, then stop.
	 *
	 * @param string $tab    Tab slug.
	 * @param string $notice Message key, see render_notice().
	 * @param array  $extra  Extra query arguments.
	 */
	public static function redirect( $tab, $notice, array $extra = array() ) {
		wp_safe_redirect(
			self::page_url(
				array_merge(
					array(
						'tab'             => $tab,
						'risaksin_notice' => $notice,
					),
					$extra
				)
			)
		);
		exit;
	}

	/**
	 * Handle saves, deletes and on/off switches before the page is output.
	 * Each handler checks its own nonce.
	 */
	public function handle_actions() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- Only picks the handler; each handler verifies its nonce.
		$action = '';
		if ( isset( $_POST['risaksin_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['risaksin_action'] ) );
		} elseif ( isset( $_GET['risaksin_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_GET['risaksin_action'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification

		switch ( $action ) {
			case 'save_group':
			case 'delete_group':
				$this->groups_screen->handle( $action );
				break;
			case 'save_quick':
				$this->quick_screen->handle();
				break;
			case 'save_rule':
			case 'delete_rule':
			case 'toggle_rule':
				$this->rules_screen->handle( $action );
				break;
		}
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'risaksin-service-bundle-pricing' ) );
		}

		$tab    = self::current_tab();
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.

		echo '<div class="wrap risaksin-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Bundle Discounts', 'risaksin-service-bundle-pricing' ) . '</h1>';

		if ( 'discounts' === $tab && 'quick' !== $action ) {
			echo ' <a href="' . esc_url( self::page_url( array( 'action' => 'quick' ) ) ) . '" class="page-title-action">' . esc_html__( 'Create a bundle', 'risaksin-service-bundle-pricing' ) . '</a>';
			if ( ! empty( RISAKSIN_Store::get_groups() ) ) {
				echo ' <a href="' . esc_url( self::page_url( array( 'action' => 'new' ) ) ) . '" class="page-title-action">' . esc_html__( 'Add discount', 'risaksin-service-bundle-pricing' ) . '</a>';
			}
		} elseif ( 'groups' === $tab ) {
			echo ' <a href="' . esc_url(
				self::page_url(
					array(
						'tab'    => 'groups',
						'action' => 'new',
					)
				)
			) . '" class="page-title-action">' . esc_html__( 'Add service group', 'risaksin-service-bundle-pricing' ) . '</a>';
		}

		echo '<hr class="wp-header-end">';

		$this->render_notice();
		$this->render_tabs( $tab );

		if ( 'groups' === $tab ) {
			$this->groups_screen->render();
		} elseif ( 'test' === $tab ) {
			$this->render_tester();
		} elseif ( 'discounts' === $tab ) {
			if ( 'quick' === $action ) {
				$this->quick_screen->render();
			} else {
				$this->rules_screen->render();
			}
		} else {
			/**
			 * Render the content of a tab added through the risaksin_admin_tabs filter.
			 *
			 * @since 0.1.0
			 */
			do_action( 'risaksin_admin_tab_' . $tab );
		}

		echo '</div>';
	}

	/**
	 * Current tab.
	 *
	 * @return string discounts, groups or test.
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		return array_key_exists( $tab, self::get_tabs() ) ? $tab : 'discounts';
	}

	/**
	 * Tabs of the admin page, slug => label.
	 *
	 * @return array
	 */
	public static function get_tabs() {
		$tabs = array(
			'discounts' => __( 'Discounts', 'risaksin-service-bundle-pricing' ),
			'groups'    => __( 'Service groups', 'risaksin-service-bundle-pricing' ),
			'test'      => __( 'Test a cart', 'risaksin-service-bundle-pricing' ),
		);

		/**
		 * Filter the tabs of the Bundle Discounts page. Add 'slug' => 'Label' and
		 * print the tab's content on the risaksin_admin_tab_{slug} action.
		 *
		 * @since 0.1.0
		 *
		 * @param array $tabs Tabs, slug => label.
		 */
		$extra = (array) apply_filters( 'risaksin_admin_tabs', array() );
		foreach ( $extra as $slug => $label ) {
			$slug = sanitize_key( $slug );
			if ( '' !== $slug && ! isset( $tabs[ $slug ] ) && is_string( $label ) ) {
				$tabs[ $slug ] = $label;
			}
		}

		return $tabs;
	}

	/**
	 * Render the tab bar.
	 *
	 * @param string $current Current tab.
	 */
	protected function render_tabs( $current ) {
		$tabs = self::get_tabs();

		echo '<nav class="nav-tab-wrapper wp-clearfix" aria-label="' . esc_attr__( 'Bundle discounts sections', 'risaksin-service-bundle-pricing' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			$url   = 'discounts' === $slug ? self::page_url() : self::page_url( array( 'tab' => $slug ) );
			$class = 'nav-tab' . ( $current === $slug ? ' nav-tab-active' : '' );
			echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '"' . ( $current === $slug ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Show the message passed back after a save, delete or switch.
	 */
	protected function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['risaksin_notice'] ) ? sanitize_key( wp_unslash( $_GET['risaksin_notice'] ) ) : '';
		$count  = isset( $_GET['risaksin_count'] ) ? absint( wp_unslash( $_GET['risaksin_count'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$type = 'success';
		switch ( $notice ) {
			case 'group_saved':
				$message = __( 'Service group saved.', 'risaksin-service-bundle-pricing' );
				break;
			case 'group_deleted':
				$message = __( 'Service group deleted.', 'risaksin-service-bundle-pricing' );
				if ( $count > 0 ) {
					$type     = 'warning';
					$message .= ' ' . sprintf(
						/* translators: %d: number of discounts */
						_n(
							'%d discount used this group as a condition and was turned off. Edit it before you turn it back on.',
							'%d discounts used this group as a condition and were turned off. Edit them before you turn them back on.',
							$count,
							'risaksin-service-bundle-pricing'
						),
						$count
					);
				}
				break;
			case 'rule_saved':
				$message = __( 'Discount saved.', 'risaksin-service-bundle-pricing' );
				break;
			case 'bundle_created':
				$message = __( 'Bundle created and turned on. Use the Test a cart tab to check it.', 'risaksin-service-bundle-pricing' );
				break;
			case 'rule_deleted':
				$message = __( 'Discount deleted.', 'risaksin-service-bundle-pricing' );
				break;
			case 'rule_on':
				$message = __( 'Discount turned on.', 'risaksin-service-bundle-pricing' );
				break;
			case 'rule_off':
				$message = __( 'Discount turned off.', 'risaksin-service-bundle-pricing' );
				break;
			case 'rule_incomplete':
				$type    = 'error';
				$message = __( 'This discount cannot be turned on yet: it needs at least one condition and one discount. Edit it first.', 'risaksin-service-bundle-pricing' );
				break;
			case 'not_found':
				$type    = 'error';
				$message = __( 'That item no longer exists.', 'risaksin-service-bundle-pricing' );
				break;
			default:
				return;
		}

		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Test a cart: pick service groups and see which discount would apply.
	 */
	protected function render_tester() {
		$groups = RISAKSIN_Store::get_groups();

		echo '<p class="risaksin-intro">' . esc_html__( 'Tick the services a customer has in their cart to see which discount applies and how much each service gets off. Discounts that are turned off are ignored.', 'risaksin-service-bundle-pricing' ) . '</p>';

		if ( empty( $groups ) ) {
			echo '<div class="risaksin-empty"><p>' . esc_html__( 'There are no service groups yet. Create a bundle first, then test it here.', 'risaksin-service-bundle-pricing' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( self::page_url( array( 'action' => 'quick' ) ) ) . '">' . esc_html__( 'Create a bundle', 'risaksin-service-bundle-pricing' ) . '</a></p></div>';
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only form.
		$submitted = isset( $_GET['risaksin_test'] );
		$selected  = isset( $_GET['groups'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_GET['groups'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$selected = array_values( array_intersect( array_map( 'strval', array_keys( $groups ) ), $selected ) );

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="risaksin-tester">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<input type="hidden" name="tab" value="test">';
		echo '<input type="hidden" name="risaksin_test" value="1">';
		echo '<fieldset class="risaksin-checkboxes"><legend class="screen-reader-text">' . esc_html__( 'Services in the cart', 'risaksin-service-bundle-pricing' ) . '</legend>';
		foreach ( $groups as $slug => $group ) {
			$slug = (string) $slug;
			echo '<label><input type="checkbox" name="groups[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $selected, true ), true, false ) . '> ' . esc_html( $group['label'] ) . '</label>';
		}
		echo '</fieldset>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Check discount', 'risaksin-service-bundle-pricing' ) . '</button></p>';
		echo '</form>';

		if ( ! $submitted ) {
			return;
		}

		$engine = $this->plugin->get_rules_engine();
		$rule   = $engine ? $engine->find_matching_rule( $selected, array( 'source' => 'tester' ) ) : null;

		echo '<div class="risaksin-result">';
		if ( empty( $selected ) ) {
			echo '<p>' . esc_html__( 'Tick at least one service.', 'risaksin-service-bundle-pricing' ) . '</p>';
		} elseif ( null === $rule ) {
			echo '<p><strong>' . esc_html__( 'No discount applies to this combination.', 'risaksin-service-bundle-pricing' ) . '</strong></p>';
		} else {
			$discounts = isset( $rule['discounts'] ) ? (array) $rule['discounts'] : array();
			echo '<p>' . sprintf(
				/* translators: %s: discount name */
				esc_html__( 'This discount applies: %s', 'risaksin-service-bundle-pricing' ),
				'<strong>' . esc_html( isset( $rule['label'] ) ? (string) $rule['label'] : '' ) . '</strong>'
			) . '</p>';
			echo '<table class="widefat striped risaksin-result-table"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Service', 'risaksin-service-bundle-pricing' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Discount', 'risaksin-service-bundle-pricing' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $selected as $slug ) {
				$percent = isset( $discounts[ $slug ] ) ? (float) $discounts[ $slug ] : 0;
				if ( $percent > 0 ) {
					/* translators: %s: discount percentage */
					$text = sprintf( __( '%s%% off', 'risaksin-service-bundle-pricing' ), self::format_percent( $percent ) );
				} else {
					$text = __( 'Full price', 'risaksin-service-bundle-pricing' );
				}

				/**
				 * Filter what the cart tester shows for one service under the winning discount.
				 *
				 * @since 0.1.0
				 *
				 * @param string $text Plain text, such as "10% off" or "Full price".
				 * @param string $slug Service group slug.
				 * @param array  $rule Winning rule.
				 */
				$text = (string) apply_filters( 'risaksin_tester_group_text', $text, $slug, $rule );

				echo '<tr><td>' . esc_html( $groups[ $slug ]['label'] ) . '</td><td>' . esc_html( $text ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Format a percentage without needless decimals.
	 *
	 * @param float $percent Percentage.
	 * @return string
	 */
	public static function format_percent( $percent ) {
		$percent = (float) $percent;
		return number_format_i18n( $percent, floor( $percent ) === $percent ? 0 : 2 );
	}

	/**
	 * Names of service groups, for display.
	 *
	 * @param string[] $slugs  Group slugs.
	 * @param array    $groups All groups.
	 * @return string[]
	 */
	public static function group_names( array $slugs, array $groups ) {
		$names = array();
		foreach ( $slugs as $slug ) {
			$names[] = isset( $groups[ $slug ]['label'] ) ? $groups[ $slug ]['label'] : $slug;
		}
		return $names;
	}
}
