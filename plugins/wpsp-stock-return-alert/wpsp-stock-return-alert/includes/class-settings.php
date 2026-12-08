<?php
/**
 * Admin menu, Settings API registration, and the settings/opt-ins admin pages.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the plugin's admin menu, settings page, and opt-ins list page.
 *
 * @since 1.0.0
 */
class Settings {

	/**
	 * Registers hooks.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_woocommerce_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueues admin CSS on this plugin's own admin pages only.
	 *
	 * @since  1.0.0
	 * @param  string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( 'toplevel_page_wpsp-stock-return-alert' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpsp-stock-return-alert-admin', plugins_url( 'assets/css/wpsp-stock-return-alert-admin.css', WPSP_STOCK_RETURN_ALERT_FILE ), array(), WPSP_STOCK_RETURN_ALERT_VERSION );

		wp_enqueue_script( 'wpsp-stock-return-alert-admin', plugins_url( 'assets/js/wpsp-stock-return-alert-admin.js', WPSP_STOCK_RETURN_ALERT_FILE ), array(), WPSP_STOCK_RETURN_ALERT_VERSION, true );
	}

	/**
	 * Adds the top-level admin menu item and its Opt-ins submenu.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'WPSP Stock Return Alert', 'wpsp-stock-return-alert' ),
			__( 'WPSP Stock Return Alert', 'wpsp-stock-return-alert' ),
			'manage_options',
			'wpsp-stock-return-alert',
			array( $this, 'render_settings_page' ),
			'dashicons-email-alt',
			80
		);

		add_submenu_page(
			'wpsp-stock-return-alert',
			__( 'Settings', 'wpsp-stock-return-alert' ),
			__( 'Settings', 'wpsp-stock-return-alert' ),
			'manage_options',
			'wpsp-stock-return-alert',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Shows an admin notice when WooCommerce isn't active — this plugin has
	 * nothing to do without it.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function maybe_show_woocommerce_notice(): void {
		if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		// Only where an administrator is looking at the Plugins list or this plugin, not on every screen of the dashboard.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( $screen->id, 'wpsp-stock-return-alert' ) ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' .
			esc_html__( 'WPSP Stock Return Alert requires WooCommerce to be installed and active. The "Notify me" form will not appear on any product until then.', 'wpsp-stock-return-alert' ) .
			'</p></div>';
	}

	/**
	 * Registers the setting, its sections, and its fields.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			Config::OPTION_GROUP,
			Config::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Validator::class, 'sanitize_settings' ),
				'default'           => Config::get_defaults(),
			)
		);

		$sections = array(
			'form'    => array(
				__( 'Form', 'wpsp-stock-return-alert' ),
				array(
					'enabled'                    => array( __( 'Enabled', 'wpsp-stock-return-alert' ), 'checkbox', __( 'Show the "Notify me" form on out-of-stock products', 'wpsp-stock-return-alert' ) ),
					'form_heading'               => array( __( 'Form Heading', 'wpsp-stock-return-alert' ), 'text', '' ),
					'form_message'               => array( __( 'Form Message', 'wpsp-stock-return-alert' ), 'textarea', '' ),
					'email_placeholder'          => array( __( 'Email Field Placeholder', 'wpsp-stock-return-alert' ), 'text', '' ),
					'button_label'               => array( __( 'Button Label', 'wpsp-stock-return-alert' ), 'text', '' ),
					'success_message'            => array( __( 'Success Message', 'wpsp-stock-return-alert' ), 'text', '' ),
					'already_subscribed_message' => array( __( 'Already-Subscribed Message', 'wpsp-stock-return-alert' ), 'text', __( 'Shown only to a logged-in customer who is already on the list with their account email. Everyone else gets the success or confirmation message, so the list cannot be probed.', 'wpsp-stock-return-alert' ) ),
				),
			),
			'confirm' => array(
				__( 'Confirmation', 'wpsp-stock-return-alert' ),
				array(
					'double_optin'    => array( __( 'Confirm Email Addresses', 'wpsp-stock-return-alert' ), 'checkbox', __( 'Email visitors a link they must click before they join the list (recommended)', 'wpsp-stock-return-alert' ) ),
					'confirm_message' => array( __( 'Confirmation Message', 'wpsp-stock-return-alert' ), 'text', __( 'Shown after the form is submitted while confirmation is on. Logged-in customers using their account email skip confirmation.', 'wpsp-stock-return-alert' ) ),
					'confirm_subject' => array( __( 'Confirmation Email Subject', 'wpsp-stock-return-alert' ), 'text', __( 'Available placeholder: {product_name}', 'wpsp-stock-return-alert' ) ),
					'confirm_body'    => array( __( 'Confirmation Email Body', 'wpsp-stock-return-alert' ), 'textarea', __( 'Available placeholders: {product_name}, {confirm_url}', 'wpsp-stock-return-alert' ) ),
				),
			),
			'email'   => array(
				__( 'Notification Email', 'wpsp-stock-return-alert' ),
				array(
					'email_subject' => array( __( 'Notification Email Subject', 'wpsp-stock-return-alert' ), 'text', __( 'Available placeholder: {product_name}', 'wpsp-stock-return-alert' ) ),
					'email_body'    => array( __( 'Notification Email Body', 'wpsp-stock-return-alert' ), 'textarea', __( 'Available placeholders: {product_name}, {product_url}, {unsubscribe_url}. An unsubscribe link is added at the end automatically when the body does not contain one.', 'wpsp-stock-return-alert' ) ),
				),
			),
		);

		foreach ( $sections as $section_id => $section ) {
			add_settings_section( 'wpsp_stock_return_alert_' . $section_id . '_section', $section[0], '__return_false', 'wpsp-stock-return-alert' );

			foreach ( $section[1] as $key => $field ) {
				add_settings_field(
					'wpsp_stock_return_alert_' . $key,
					$field[0],
					array( $this, 'render_field' ),
					'wpsp-stock-return-alert',
					'wpsp_stock_return_alert_' . $section_id . '_section',
					array(
						'label_for'   => 'wpsp-stock-return-alert-' . $key,
						'key'         => $key,
						'type'        => $field[1],
						'description' => $field[2],
					)
				);
			}
		}
	}

	/**
	 * Renders one settings field.
	 *
	 * @since  1.0.0
	 * @param  array<string, string> $args Field arguments: key, type, description, label_for.
	 * @return void
	 */
	public function render_field( array $args ): void {
		$settings = wp_parse_args( get_option( Config::OPTION_SETTINGS, array() ), Config::get_defaults() );
		$key      = $args['key'];
		$name     = Config::OPTION_SETTINGS . '[' . $key . ']';
		$id       = $args['label_for'];
		$value    = $settings[ $key ];

		switch ( $args['type'] ) {
			case 'textarea':
				printf( '<textarea id="%1$s" name="%2$s" class="large-text" rows="4">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			case 'checkbox':
				// An unticked box posts nothing, so a hidden 0 comes first; without it the setting could never be switched off.
				printf(
					'<input type="hidden" name="%2$s" value="0"><label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html( $args['description'] )
				);
				return;
			default:
				printf( '<input type="text" id="%1$s" name="%2$s" class="regular-text" value="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
		}

		if ( '' !== $args['description'] ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Renders the tabbed settings page — same tab chrome as WPSP Stock Return Alert
	 * Pro (Opt-ins | Settings | Support), minus the Pro-only Analytics and
	 * License tabs.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wpsp-stock-return-alert' ) );
		}

		$tabs = array(
			'settings' => __( 'Settings', 'wpsp-stock-return-alert' ),
			'optins'   => __( 'Opt-ins', 'wpsp-stock-return-alert' ),
			'support'  => __( 'Support', 'wpsp-stock-return-alert' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab navigation, no state change.
		$requested   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$current_tab = isset( $tabs[ $requested ] ) ? $requested : 'settings';

		$optins     = array();
		$pagination = null;
		if ( 'optins' === $current_tab ) {
			list( $optins, $pagination ) = $this->get_optins();
		}

		include plugin_dir_path( WPSP_STOCK_RETURN_ALERT_FILE ) . 'includes/views/settings-page.php';
	}

	/**
	 * Fetches one page of opt-in rows for the Opt-ins tab, newest first, with the page links.
	 *
	 * @since  1.1.0
	 * @since  1.4.1 Paged (50 a page) instead of cut off at the newest 200.
	 * @return array{0: object[], 1: string|null} The rows and the ready-made page links.
	 */
	private function get_optins(): array {
		global $wpdb;
		$table    = $wpdb->prefix . Config::OPTINS_TABLE;
		$per_page = 50;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging, no state change.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		$optins = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', $table, $per_page, ( $paged - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		// Load every referenced product in one query instead of one per row.
		_prime_post_caches( array_map( 'intval', wp_list_pluck( $optins, 'product_id' ) ), false, false );

		$pagination = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $paged,
				'total'     => max( 1, (int) ceil( $total / $per_page ) ),
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);

		return array( $optins, $pagination );
	}

	/**
	 * Renders the static Support tab content.
	 *
	 * @since  1.1.0
	 * @return void
	 */
	public function render_support_tab(): void {
		echo '<h2>' . esc_html__( 'Form', 'wpsp-stock-return-alert' ) . '</h2>';
		echo '<p>' . esc_html__( 'The "Notify me" form appears automatically on any out-of-stock product. Customize its heading, message, and button label on the Settings tab.', 'wpsp-stock-return-alert' ) . '</p>';
		echo '<h2>' . esc_html__( 'Notification Email', 'wpsp-stock-return-alert' ) . '</h2>';
		echo '<p>' . esc_html__( 'When a product is restocked, every subscriber for it receives a plain-text email using the subject and body set on the Settings tab.', 'wpsp-stock-return-alert' ) . '</p>';
		echo '<h2>' . esc_html__( 'Opt-ins', 'wpsp-stock-return-alert' ) . '</h2>';
		echo '<p>' . esc_html__( 'The Opt-ins tab lists every restock request and whether it has been notified yet.', 'wpsp-stock-return-alert' ) . '</p>';
		echo '<h2>' . esc_html__( 'Need help?', 'wpsp-stock-return-alert' ) . '</h2>';
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: WordPress.org support forum URL for this plugin */
				__( 'Get help from the community on the <a href="%s" target="_blank" rel="noopener noreferrer">WordPress.org support forum</a>.', 'wpsp-stock-return-alert' ),
				'https://wordpress.org/support/plugin/wpsp-stock-return-alert/'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p>';
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: Pro upgrade link */
				__( 'Want faster support? %s customers get priority support — no forum wait.', 'wpsp-stock-return-alert' ),
				'<a href="https://wpsmallplugins.com/wpsp-stock-return-alert-pro" target="_blank" rel="noopener noreferrer"><strong>' . esc_html__( 'WPSP Stock Return Alert Pro', 'wpsp-stock-return-alert' ) . '</strong></a>'
			),
			array(
				'a'      => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
				'strong' => array(),
			)
		) . '</p>';
	}
}
