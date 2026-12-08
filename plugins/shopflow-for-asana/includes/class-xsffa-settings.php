<?php
/**
 * ShopFlow Settings
 *
 * @package shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class XSFFA_Settings
 *
 * Manages the settings for the ShopFlow plugin.
 *
 * @package shopflow-for-asana
 */
class XSFFA_Settings {

	/**
	 * Stores plugin settings options.
	 *
	 * @var array
	 */
	public array $options;

	/**
	 * Stores select field options.
	 *
	 * @var array
	 */
	public array $select_options;

	/**
	 * Default settings for the plugin.
	 */
	public const DEFAULT_OPTIONS = array(
		'auto_sync'             => '1',
		'access_token'          => '',
		'workspace_id'          => '',
		'project_id'            => '',
		'assignee_id'           => '',
		'asana_due_date_offset' => '3',
		'send_customer_info'    => '1',
		'send_product_price'    => '1',
	);

	/**
	 * Settings schema with types.
	 */
	public const SETTINGS_SCHEMA = array(
		'auto_sync'             => 'bool', // Auto sync.
		'access_token'          => 'string', // API key.
		'workspace_id'          => 'select', // Workspace ID.
		'project_id'            => 'select', // Project ID.
		'assignee_id'           => 'select', // Assignee ID.
		'asana_due_date_offset' => 'int', // Assignee ID.
		'send_customer_info'    => 'bool', // Send customer info.
		'send_product_price'    => 'bool', // Send product price.
	);

	/**
	 * Settings schema help texts.
	 */
	public const SETTINGS_SCHEMA_HELP_TEXTS = array(
		'auto_sync'             => 'Enable this to automatically sync WooCommerce orders to Asana.',
		'access_token'          => 'Enter your Asana Personal Access Token. Create a token from the <a href="https://app.asana.com/0/developer-console" target="_blank" rel="noopener noreferrer">Asana Developer Console</a>.',
		'workspace_id'          => 'Choose the Asana Workspace to sync orders into. Required if your Asana account belongs to more than one workspace.',
		'project_id'            => 'Choose the Asana Project where orders should be synced.',
		'assignee_id'           => 'Choose the Asana User who should be assigned to the task.',
		'asana_due_date_offset' => 'Set the number of days after order creation to set the Asana task due date.',
		'send_customer_info'    => 'Include customer details (name, email, phone, address) in the Asana task.',
		'send_product_price'    => 'Include product prices in the Asana task notes.',
	);

	/**
	 * Google Form URLs
	 */
	private const FEATURE_REQUEST_URL = 'https://forms.gle/Gg1jpvDBav4JZhuL8';
	private const HIRE_US_URL         = 'https://forms.gle/5frJ7ZD1Hrd14pRL7';

	/**
	 * Constructor - Initializes settings, admin menus, and dashboard widget.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_plugin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'init', array( $this, 'init_options' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . XSFFA_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_meta_links' ), 10, 2 );

		// Populate options for select fields.
		add_action( 'admin_init', array( $this, 'populate_options' ), 11 );

		add_action( 'wp_ajax_xsffa_get_chart_data', array( $this, 'ajax_get_chart_data' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'xsffa_enqueue_admin_scripts' ) );

		add_action( 'wp_ajax_xsffa_sync_all_orders', array( $this, 'xsffa_sync_all_orders' ) );
		add_action( 'wp_ajax_xsffa_resync_all_orders', array( $this, 'xsffa_resync_all_orders' ) );
		add_action( 'wp_ajax_xsffa_sync_single_order', array( $this, 'xsffa_sync_single_order' ) );
		add_action( 'wp_ajax_xsffa_resync_single_order', array( $this, 'xsffa_resync_single_order' ) );
		add_action( 'wp_ajax_xsffa_get_workspace_dependents', array( $this, 'xsffa_get_workspace_dependents' ) );
	}

	/**
	 * Handles AJAX requests to refresh the Project/Assignee dropdowns when
	 * the selected Workspace changes, before the settings form is saved.
	 *
	 * @return void
	 */
	public function xsffa_get_workspace_dependents() {
		check_ajax_referer( 'xsffa_sync_orders_nonce' );

		$workspace_id = isset( $_POST['workspace_id'] ) ? sanitize_text_field( wp_unslash( $_POST['workspace_id'] ) ) : '';

		if ( ! $workspace_id ) {
			wp_send_json_error( array( 'message' => 'Missing workspace ID.' ) );
		}

		wp_send_json_success(
			array(
				'projects'  => xsffa_core()->asana_api->retrieve_projects( $workspace_id ),
				'assignees' => xsffa_core()->asana_api->retrieve_assignees( $workspace_id ),
			)
		);
	}

	/**
	 * Adds the plugin settings menu in the WordPress admin.
	 *
	 * @return void
	 */
	public function add_plugin_menu(): void {
		$xsffa_icon = 'data:image/svg+xml;base64,PCEtLSBMaWNlbnNlOiBHUEwuIE1hZGUgYnkgY29yZXVpOiBodHRwczovL2dpdGh1Yi5jb20vY29yZXVpL2NvcmV1aS1pY29ucy8gLS0+Cjxzdmcgd2lkdGg9IjMycHgiIGhlaWdodD0iMzJweCIgdmlld0JveD0iMCAwIDMyIDMyIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIGZpbGw9IiNhN2FhYWQiPgogIDxwYXRoIGQ9Ik0yNS4wNDIgMTYuODdjLTMuODQ0IDAtNi45NjQgMy4xMTUtNi45NjQgNi45NTggMCAzLjg0OSAzLjEyIDYuOTY0IDYuOTY0IDYuOTY0IDMuODM5IDAgNi45NTgtMy4xMiA2Ljk1OC02Ljk2NCAwLTMuODM5LTMuMTE1LTYuOTU4LTYuOTU4LTYuOTU4ek02Ljk1OCAxNi44N2MtMy44MzkgMC02Ljk1OCAzLjExNS02Ljk1OCA2Ljk1OCAwIDMuODQ5IDMuMTIgNi45NjQgNi45NTggNi45NjQgMy44NDQgMCA2Ljk2NC0zLjEyIDYuOTY0LTYuOTY0IDAtMy44MzktMy4xMTUtNi45NTgtNi45NjQtNi45NTh6TTIyLjk1OCA4LjE3MmMwIDMuODQ0LTMuMTE1IDYuOTU4LTYuOTU4IDYuOTU4cy02Ljk1OC0zLjExNS02Ljk1OC02Ljk1OGMwLTMuODQ0IDMuMTE1LTYuOTY0IDYuOTU4LTYuOTY0czYuOTU4IDMuMTIgNi45NTggNi45NjR6Ii8+Cjwvc3ZnPgo=';

		add_menu_page(
			__( 'WooCommerce orders to Asana', 'shopflow-for-asana' ), // Page title.
			__( 'Asana Sync', 'shopflow-for-asana' ), // Menu title.
			'manage_options', // Capability.
			'shopflow-for-asana', // Menu slug.
			array( $this, 'settings_page' ), // Callback function.
			$xsffa_icon, // Icon.
			80 // Position in menu order.
		);
	}

	/**
	 * Registers the plugin settings in WordPress.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		// Register the settings group.
		register_setting(
			'xsffa_settings', // Option group.
			'xsffa_settings', // Option name.
			'xsffa_sanitize_settings' // Sanitization callback.
		);

		// Add settings section.
		add_settings_section(
			'xsffa_main', // Section ID.
			esc_html__( 'Settings', 'shopflow-for-asana' ), // Section title.
			'', // Callback (empty string for no callback).
			'xsffa_settings' // Page slug.
		);

		// Define translated labels for settings.
		$labels = array(
			'auto_sync'             => esc_html__( 'Auto Sync', 'shopflow-for-asana' ),
			'access_token'          => esc_html__( 'Personal Access Token', 'shopflow-for-asana' ),
			'workspace_id'          => esc_html__( 'Workspace', 'shopflow-for-asana' ),
			'project_id'            => esc_html__( 'Project ID', 'shopflow-for-asana' ),
			'assignee_id'           => esc_html__( 'Assignee ID', 'shopflow-for-asana' ),
			'asana_due_date_offset' => esc_html__( 'Due Date Offset', 'shopflow-for-asana' ),
			'send_customer_info'    => esc_html__( 'Send Customer Info', 'shopflow-for-asana' ),
			'send_product_price'    => esc_html__( 'Send Product Price', 'shopflow-for-asana' ),
		);

		// Add settings fields.
		foreach ( self::SETTINGS_SCHEMA as $key => $type ) {
			$help_text = self::SETTINGS_SCHEMA_HELP_TEXTS[ $key ] ?? '';

			add_settings_field(
				$key, // Field ID.
				$labels[ $key ] ?? '', // Field label.
				array( $this, 'render_setting_field' ), // Callback to render the field.
				'xsffa_settings', // Page slug.
				'xsffa_main', // Section ID.
				array( // Additional arguments passed to the callback.
					'key'       => $key,
					'type'      => $type,
					'help_text' => $help_text,
				)
			);
		}
	}

	/**
	 * Renders the setting fields dynamically based on type with help text.
	 *
	 * @param array $args Field arguments.
	 *
	 * @return void
	 */
	public function render_setting_field( array $args ): void {
		$key       = $args['key'];
		$type      = $args['type'];
		$help_text = $args['help_text'];
		$value     = $this->options[ $key ] ?? self::DEFAULT_OPTIONS[ $key ];

		// Is the field disabled?.
		$disabled = $this->is_field_disabled( $key ) ? 'disabled' : '';

		// Is the field required?.
		$required = $this->is_field_required( $key ) ? 'required' : '';

		// Handle different field types dynamically.
		switch ( $type ) {
			case 'int': // Numeric input.
				printf(
					'<input type="text" class="regular-text" name="xsffa_settings[%s]" value="%s" %s /><p class="description">%s</p>',
					esc_attr( $key ),
					esc_attr( $value ),
					esc_attr( $disabled ),
					wp_kses_post( $help_text )
				);
				break;

			case 'bool': // Checkbox input.
				printf(
					'<input type="checkbox" name="xsffa_settings[%s]" value="1" %s %s /> <p class="description">%s</p>',
					esc_attr( $key ),
					esc_attr( $value ? 'checked' : '' ),
					esc_attr( $disabled ),
					wp_kses_post( $help_text )
				);
				break;

			case 'text': // Text input.
				printf(
					'<input type="text" class="regular-text" name="xsffa_settings[%s]" value="%s" %s /> <p class="description">%s</p>',
					esc_attr( $key ),
					esc_attr( $value ),
					esc_attr( $disabled ),
					wp_kses_post( $help_text )
				);
				break;

			case 'textarea': // Textarea field.
				printf(
					'<textarea name="xsffa_settings[%s]" %s>%s</textarea><p class="description">%s</p>',
					esc_attr( $key ),
					esc_attr( $disabled ),
					esc_textarea( $value ),
					wp_kses_post( $help_text )
				);
				break;

			case 'select': // Single-select dropdown.
				if ( isset( $this->select_options[ $key ] ) && is_array( $this->select_options[ $key ] ) ) {
					printf(
						'<select id="xsffa-field-%s" %s required name="xsffa_settings[%s]">',
						esc_attr( $key ),
						esc_attr( $disabled ),
						esc_attr( $key )
					);

					printf(
						'<option selected disabled value="">%s</option>',
						esc_html__( 'Select an option', 'shopflow-for-asana' )
					);

					foreach ( $this->select_options[ $key ] as $option_value => $label ) {
						$selected = '';
						if ( (string) $value === (string) $option_value ) {
							$selected = ' selected="selected"';
						}
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $option_value ),
							esc_attr( $selected ),
							esc_html( $label )
						);
					}

					echo '</select>';

					if ( ! empty( $help_text ) ) {
						printf(
							'<p class="description">%s</p>',
							wp_kses_post( $help_text )
						);
					}
				}
				break;

			case 'multiselect': // Multi-select dropdown.
				if ( isset( $this->select_options[ $key ] ) && is_array( $this->select_options[ $key ] ) ) {
					echo '<select name="xsffa_settings[' . esc_attr( $key ) . '][]" multiple>';
					foreach ( $this->select_options[ $key ] as $option_value => $label ) {
						$selected = in_array( (string) $option_value, (array) $value, true ) ? 'selected' : '';
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $option_value ),
							esc_attr( $selected ),
							esc_html( $label )
						);
					}
					echo '</select>';
					echo '<p class="description">' . wp_kses_post( $help_text ) . '</p>';
				}
				break;

			default: // Default to a text field for unknown types.
				printf(
					'<input type="text" class="regular-text" name="xsffa_settings[%s]" value="%s" %s /> <p class="description">%s</p>',
					esc_attr( $key ),
					esc_attr( $value ),
					esc_attr( $disabled ),
					wp_kses_post( $help_text )
				);
				break;
		}
	}

	/**
	 * Checks if a field should be disabled dynamically.
	 *
	 * @param string $key Setting key.
	 * @return bool True if the field should be disabled, false otherwise.
	 */
	private function is_field_disabled( string $key ): bool {
		if ( method_exists( $this, "disable_check_{$key}" ) ) {
			return (bool) $this->{"disable_check_{$key}"}();
		}
		return false;
	}

	/**
	 * Disables the "Project ID" setting if the Asana access token is not set.
	 *
	 * This ensures that users cannot configure the project ID if the integration is not authenticated.
	 *
	 * @return bool True if the setting should be disabled, false otherwise.
	 */
	private function disable_check_project_id(): bool {
		return empty( $this->options['access_token'] ) || empty( $this->options['workspace_id'] );
	}

	/**
	 * Disables the "Workspace" setting if the Asana access token is not set.
	 *
	 * @return bool True if the setting should be disabled, false otherwise.
	 */
	private function disable_check_workspace_id(): bool {
		return empty( $this->options['access_token'] );
	}

	/**
	 * Disables the "Assignee ID" setting if the Asana access token is not set.
	 *
	 * This ensures that users cannot configure the project ID if the integration is not authenticated.
	 *
	 * @return bool True if the setting should be disabled, false otherwise.
	 */
	private function disable_check_assignee_id(): bool {
		return empty( $this->options['access_token'] ) || empty( $this->options['workspace_id'] );
	}

	/**
	 * Disables the "Send Customer Info" setting if the Asana access token is not set.
	 *
	 * This prevents sending customer details to Asana if authentication is not configured.
	 *
	 * @return bool True if the setting should be disabled, false otherwise.
	 */
	private function disable_check_send_customer_info(): bool {
		return empty( $this->options['access_token'] );
	}

	/**
	 * Disables the "Send Product Price" setting if the Asana access token is not set.
	 *
	 * This ensures that product pricing details cannot be sent to Asana unless authentication is set up.
	 *
	 * @return bool True if the setting should be disabled, false otherwise.
	 */
	private function disable_check_send_product_price(): bool {
		return empty( $this->options['access_token'] );
	}

	/**
	 * Initializes stored plugin options or sets defaults.
	 *
	 * @return void
	 */
	public function init_options(): void {
		$this->options = (array) get_option( 'xsffa_settings', self::DEFAULT_OPTIONS );
	}

	/**
	 * Adds a widget to the WordPress admin dashboard.
	 *
	 * @return void
	 */
	public function dashboard_widget(): void {
		wp_add_dashboard_widget(
			'xsffa_widget',
			'ShopFlow Statistics',
			array(
				$this,
				'dashboard_widget_content',
			)
		);
	}

	/**
	 * Displays the content inside the admin dashboard widget.
	 *
	 * @return void
	 */
	public function dashboard_widget_content(): void {
		$this->statistics_table();
	}

	/**
	 * Retrieves authentication statistics.
	 *
	 * @return array An array containing login statistics.
	 */
	private function get_stats() {
		return get_option(
			'xsffa_stats',
			array(
				'successful_sync_orders' => 0,
				'failed_sync_orders'     => 0,
			)
		);
	}

	/**
	 * Updates authentication statistics by incrementing counters.
	 *
	 * @param string $type The type of statistic to increment. Options: 'successful_logins', 'failed_attempts'.
	 * @return void
	 */
	public function set_stats( string $type ): void {
		// Get current statistics.
		$stats = $this->get_stats();

		// Ensure the type exists in the stats array.
		if ( isset( $stats[ $type ] ) ) {
			$stats[ $type ] += 1;
		} else {
			// If the type doesn't exist, initialize it.
			$stats[ $type ] = 1;
		}

		// Update the statistics in the database.
		update_option( 'xsffa_stats', $stats );
	}

	/**
	 * Displays the plugin settings page with tabs.
	 *
	 * @return void
	 */
	public function settings_page(): void {
		if ( ! xsffa_core()->is_plugin_page() ) {
			return;
		}

		$current_tab = empty( $_GET['tab'] ) ? 'settings' : sanitize_title( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Asana Sync Settings', 'shopflow-for-asana' ); ?></h1>

			<!-- Tab Navigation -->
			<nav class="nav-tab-wrapper">
				<a href="?page=shopflow-for-asana&tab=settings" class="nav-tab <?php echo 'settings' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Settings', 'shopflow-for-asana' ); ?>
				</a>
				<a href="?page=shopflow-for-asana&tab=orders" class="nav-tab <?php echo 'orders' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Orders', 'shopflow-for-asana' ); ?>
				</a>
				<a href="?page=shopflow-for-asana&tab=statistics" class="nav-tab <?php echo 'statistics' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Statistics', 'shopflow-for-asana' ); ?>
				</a>
			</nav>

			<!-- Tab Content -->
			<div class="tab-content">
				<?php
				switch ( $current_tab ) {
					case 'settings':
						$this->render_settings_tab();
						break;
					case 'orders':
						$this->render_orders_tab();
						break;
					case 'statistics':
						$this->render_statistics_tab();
						break;
					default:
						$this->render_settings_tab();
						break;
				}
				?>
			</div>

			<!-- Footer Section with Links -->
			<div class="postbox" style="margin-top: 30px; padding: 15px;">
				<h2 style="margin-top: 0;"><?php esc_html_e( 'Need Help?', 'shopflow-for-asana' ); ?></h2>
				<p style="font-size: 14px; color: #555;">
					<?php esc_html_e( '💡 Have ideas or need customization? Let us know!', 'shopflow-for-asana' ); ?>
				</p>
				<p>
					<a href="<?php echo esc_url( self::FEATURE_REQUEST_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
						<?php esc_html_e( '🚀 Request a Feature', 'shopflow-for-asana' ); ?>
					</a>
					<a href="<?php echo esc_url( self::HIRE_US_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
						<?php esc_html_e( '💼 Hire Us', 'shopflow-for-asana' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Settings tab content.
	 *
	 * @return void
	 */
	private function render_settings_tab(): void {
		?>
		<form method="post" action="options.php">
			<?php
			settings_fields( 'xsffa_settings' );
			do_settings_sections( 'xsffa_settings' );
			submit_button();
			?>
		</form>
		<?php
	}

	/**
	 * Renders the Orders tab.
	 */
	public function render_orders_tab() {
		$orders_table = new XSFFA_Orders_Table();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">
				<?php esc_html_e( 'WooCommerce Orders', 'shopflow-for-asana' ); ?>
			</h1>

			<!-- Sync All and Resync All Buttons -->
			<div class="actions">
				<button id="xsffa-sync-all" class="button button-primary tips" title="Sync orders that haven't been synced with Asana yet">
					<?php esc_html_e( 'Sync All', 'shopflow-for-asana' ); ?>
				</button>
				<button id="xsffa-resync-all" class="button button-secondary tips" title="Re-Sync All Orders with Asana that have already been synced">
					<?php esc_html_e( 'Resync All', 'shopflow-for-asana' ); ?>
				</button>
			</div>

			<!-- Progress Bar -->
			<div id="xsffa-progress-container" style="display: none;">
				<div id="xsffa-progress-bar" style="background: #f1f1f1; border: 1px solid #ddd; height: 20px; width: 100%; margin-top: 10px;">
					<div id="xsffa-progress" style="background: #0073aa; height: 100%; width: 0%;"></div>
				</div>
				<p id="xsffa-progress-status" style="margin: 5px 0;"></p>
			</div>

			<?php $orders_table->prepare_items(); ?>

			<form method="get">
				<input type="hidden" name="page" value="shopflow-for-asana"/>
				<input type="hidden" name="tab" value="orders"/>
				<?php $orders_table->search_box( esc_html__( 'Search Orders', 'shopflow-for-asana' ), 'order' ); ?>
			</form>

			<?php $orders_table->display(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the Statistics tab.
	 *
	 * @return void
	 */
	private function render_statistics_tab() {
		wp_enqueue_script(
			'chart-js',
			XSFFA_PLUGIN_URL . 'assets/js/xsffa-chart-js.js',
			array(),
			xsffa_core()->version,
			true
		);

		wp_enqueue_script(
			'xsffa-chart',
			XSFFA_PLUGIN_URL . 'assets/js/xsffa-chart.js',
			array( 'chart-js', 'jquery' ),
			xsffa_core()->version,
			true
		);

		// Localize script to pass data from PHP to JavaScript.
		wp_localize_script(
			'xsffa-chart',
			'xsffa_data',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'xsffa_nonce' ),
			)
		);

		?>
		<div class="wrap">
			<h2><?php esc_html_e( 'Order Statistics', 'shopflow-for-asana' ); ?></h2>

			<!-- Date Filter Form -->
			<form id="xsffaDateFilter" method="post" style="margin-bottom: 20px;">
				<label for="start_date"><?php esc_html_e( 'Start Date:', 'shopflow-for-asana' ); ?></label>
				<input type="date" id="start_date" name="start_date">

				<label for="end_date"><?php esc_html_e( 'End Date:', 'shopflow-for-asana' ); ?></label>
				<input type="date" id="end_date" name="end_date">

				<input type="submit" value="<?php esc_attr_e( 'Filter', 'shopflow-for-asana' ); ?>" class="button button-primary">
			</form>

			<!-- Chart Canvas -->
			<canvas id="xsffaChart" width="400" height="200"></canvas>
		</div>
		<?php
	}

	/**
	 * Displays a table with authentication statistics.
	 *
	 * @return void
	 */
	private function statistics_table(): void {
		$stats = $this->get_stats();
		?>
		<div class="shopflow-for-asana-widget-content">
			<h3>📊 <?php esc_html_e( 'Orders Statistics', 'shopflow-for-asana' ); ?></h3>
			<table class="form-table">
				<tr>
					<th><?php esc_attr_e( 'Total Successful Sync Orders', 'shopflow-for-asana' ); ?></th>
					<td><?php echo esc_html( $stats['successful_sync_orders'] ); ?></td>
				</tr>
				<tr>
					<th><?php esc_attr_e( 'Failed Sync Orders', 'shopflow-for-asana' ); ?></th>
					<td><?php echo esc_html( $stats['failed_sync_orders'] ); ?></td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Adds custom links (Settings) to the plugin row on the Plugins page.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified plugin action links.
	 */
	public function add_plugin_action_links( array $links ) {
		// Create the settings link.
		$settings_link = '<a href="admin.php?page=shopflow-for-asana">' . esc_html__( 'Settings', 'shopflow-for-asana' ) . '</a>';

		// Add the settings link to the plugin row actions.
		$links[] = $settings_link;

		return $links;
	}

	/**
	 * Adds additional plugin row meta-information.
	 *
	 * @param array  $plugin_meta Existing metadata.
	 * @param string $plugin_file The plugin file path.
	 * @return array Modified metadata array.
	 */
	public function add_plugin_meta_links( array $plugin_meta, string $plugin_file ): array {
		// Check if this is our plugin.
		if ( strpos( $plugin_file, 'shopflow-for-asana.php' ) !== false ) {
			// Request a Feature link with icon.
			$feature_request_link = '<a href="' . esc_url( self::FEATURE_REQUEST_URL ) . '" target="_blank" rel="noopener noreferrer" style="color: #0073aa; font-weight: 600;">🚀 ' . esc_html__( 'Request a Feature', 'shopflow-for-asana' ) . '</a>';

			// Hire Us link with icon.
			$hire_us_link = '<a href="' . esc_url( self::HIRE_US_URL ) . '" target="_blank" rel="noopener noreferrer" style="color: #ff5722; font-weight: 600;">💼 ' . esc_html__( 'Hire Us', 'shopflow-for-asana' ) . '</a>';

			// Append new metadata.
			$plugin_meta[] = $feature_request_link;
			$plugin_meta[] = $hire_us_link;
		}

		return $plugin_meta;
	}

	/**
	 * Populates options for select fields dynamically.
	 *
	 * @return void
	 */
	public function populate_options(): void {
		if ( ! xsffa_core()->is_plugin_page() ) {
			return;
		}

		$select_fields = array_filter(
			self::SETTINGS_SCHEMA,
			static function ( $value ) {
				return 'select' === $value;
			},
			ARRAY_FILTER_USE_BOTH
		);

		foreach ( $select_fields as $key => $type ) {
			// If a method exists to fetch select options, call it.
			if ( method_exists( $this, "get_options_{$key}" ) ) {
				$this->select_options[ $key ] = $this->{"get_options_{$key}"}();
			} else {
				// Otherwise, set default options.
				$this->select_options[ $key ] = $this->select_options[ $key ] ?? self::DEFAULT_OPTIONS[ $key ];
			}
		}
	}

	/**
	 * Retrieves workspaces from Asana API.
	 *
	 * @return array List of workspaces or an empty array on failure.
	 */
	private function get_options_workspace_id(): array {
		return xsffa_core()->asana_api->retrieve_workspaces();
	}

	/**
	 * Retrieves projects from Asana API.
	 *
	 * @return array List of projects or an empty array on failure.
	 */
	private function get_options_project_id(): array {
		return xsffa_core()->asana_api->retrieve_projects();
	}

	/**
	 * Retrieves assignees from Asana API.
	 *
	 * @return array List of assignees or an empty array on failure.
	 */
	private function get_options_assignee_id(): array {
		return xsffa_core()->asana_api->retrieve_assignees();
	}

	/**
	 * Handles AJAX requests for fetching chart data.
	 *
	 * @return void
	 */
	public function ajax_get_chart_data() {
		check_ajax_referer( 'xsffa_nonce', '_ajax_nonce' );

		$start_date = ! empty( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date   = ! empty( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

		// Fetch all orders in a single query.
		$orders = $this->get_orders_in_range( $start_date, $end_date );

		// Process order data for the chart.
		$all_orders    = array();
		$synced_orders = array();

		foreach ( $orders as $order ) {
			$date = $order->get_date_created()->date( 'Y-m-d' );

			if ( ! isset( $all_orders[ $date ] ) ) {
				$all_orders[ $date ]    = 0;
				$synced_orders[ $date ] = 0;
			}

			++$all_orders[ $date ];

			// Check if the order is synced (has an Asana task ID).
			if ( XSFFA_Asana_Api::get_synced_task_id( $order ) ) {
				++$synced_orders[ $date ];
			}
		}

		// Format chart data.
		$labels        = array_keys( $all_orders );
		$all_counts    = array_values( $all_orders );
		$synced_counts = array_values( $synced_orders );

		wp_send_json_success(
			array(
				'labels'        => $labels,
				'all_orders'    => $all_counts,
				'synced_orders' => $synced_counts,
			)
		);
	}

	/**
	 * Retrieve all WooCommerce orders within a date range.
	 *
	 * @param string $start_date Optional start date.
	 * @param string $end_date Optional end date.
	 * @return WC_Order[] Array of WooCommerce order objects.
	 */
	private function get_orders_in_range( $start_date = '', $end_date = '' ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$args = array(
			'limit'  => -1, // Fetch all matching orders.
			'return' => 'objects', // Return WC_Order objects.
			'type'   => 'shop_order', // Only get standard orders (exclude refunds).
		);

		if ( ! empty( $start_date ) && ! empty( $end_date ) ) {
			$args['date_created'] = $start_date . '...' . $end_date;
		}

		return wc_get_orders( $args );
	}

	/**
	 * Checks if a field should be required dynamically.
	 *
	 * @param string $key Setting key.
	 * @return bool True if the field should be required, false otherwise.
	 */
	private function is_field_required( string $key ): bool {
		if ( method_exists( $this, "require_check_{$key}" ) ) {
			return (bool) $this->{"require_check_{$key}"}();
		}
		return false;
	}

	/**
	 * Enqueues admin scripts.
	 *
	 * @return void
	 */
	public function xsffa_enqueue_admin_scripts() {
		// Load only on the plugin's admin page.
		if ( ! xsffa_core()->is_plugin_page() ) {
			return;
		}

		wp_enqueue_script(
			'xsffa-admin-js',
			XSFFA_PLUGIN_URL . 'assets/js/xsffa-admin.js',
			array( 'jquery' ),
			xsffa_core()->version,
			true
		);

		// Localize script to pass PHP variables to JavaScript.
		wp_localize_script(
			'xsffa-admin-js',
			'xsffa_ajax',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'xsffa_sync_orders_nonce' ),
				'project_id' => xsffa_core()->settings->options['project_id'],
			)
		);
	}

	/**
	 * Handles AJAX requests for syncing all orders.
	 *
	 * @return void
	 */
	public function xsffa_sync_all_orders() {
		check_ajax_referer( 'xsffa_sync_orders_nonce' );

		// Get the offset from the AJAX request.
		$offset = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;

		// Sync orders in bulk.
		$result = xsffa_core()->asana_api->sync_all_orders( $offset );

		// Prepare the response.
		$response = array(
			'success' => true,
			'data'    => array(
				'processed' => $result['processed'],
				'remaining' => $result['remaining'],
			),
		);

		wp_send_json( $response );
	}

	/**
	 * Handles AJAX requests for resyncing all orders.
	 *
	 * @return void
	 */
	public function xsffa_resync_all_orders() {
		check_ajax_referer( 'xsffa_sync_orders_nonce' );

		// Get the offset from the AJAX request.
		$offset = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;

		// Resync orders in bulk.
		$result = xsffa_core()->asana_api->resync_all_orders( $offset );

		// Prepare the response.
		$response = array(
			'success' => true,
			'data'    => array(
				'processed' => $result['processed'],
				'remaining' => $result['remaining'],
			),
		);

		wp_send_json( $response );
	}

	/**
	 * Handles AJAX requests for syncing a single order.
	 *
	 * @return void
	 */
	public function xsffa_sync_single_order() {
		check_ajax_referer( 'xsffa_sync_orders_nonce' );

		$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => 'Invalid order ID.' ) );
		}

		// Logic to sync the order to Asana.
		$task_id = xsffa_core()->asana_api->sync_order( $order_id );

		if ( $task_id ) {
			wp_send_json_success( array( 'task_id' => $task_id ) );
		} else {
			$reason = xsffa_core()->asana_api->get_last_error();
			wp_send_json_error( array( 'message' => $reason ? "Failed to sync order: {$reason}" : 'Failed to sync order.' ) );
		}
	}

	/**
	 * Handles AJAX requests for resyncing a single order.
	 *
	 * @return void
	 */
	public function xsffa_resync_single_order() {
		check_ajax_referer( 'xsffa_sync_orders_nonce' );

		$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		if ( ! $order_id ) {
			wp_send_json_error( array( 'message' => 'Invalid order ID.' ) );
		}

		// Logic to resync the order to Asana.
		$task_id = xsffa_core()->asana_api->resync_order( $order_id );

		if ( $task_id ) {
			wp_send_json_success( array( 'task_id' => $task_id ) );
		} else {
			$reason = xsffa_core()->asana_api->get_last_error();
			wp_send_json_error( array( 'message' => $reason ? "Failed to resync order: {$reason}" : 'Failed to resync order.' ) );
		}
	}
}
