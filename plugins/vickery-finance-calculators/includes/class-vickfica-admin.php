<?php
/**
 * Admin screens for Vickery Finance Calculators: a Settings page holding
 * the opt-in credit toggle, and a History page where administrators
 * review and manage saved calculations.
 *
 * All state-changing actions check a capability and a nonce.
 *
 * @package VickeryFinanceCalculators
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class VICKFICA_Admin {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_history_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Admin CSS on the plugin's own screens only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'vickfica' ) ) {
			return;
		}
		wp_enqueue_style( 'vickfica-admin', VICKFICA_PLUGIN_URL . 'assets/css/vickfica-admin.css', array(), VICKFICA_VERSION );
	}

	/**
	 * Menus: a single "VF Calculators" top-level entry with Settings and
	 * History submenus. No site-wide notices, no dashboard widgets.
	 */
	public static function register_menus() {
		add_menu_page(
			__( 'Vickery Finance Calculators', 'vickery-finance-calculators' ),
			__( 'VF Calculators', 'vickery-finance-calculators' ),
			'manage_options',
			'vickfica-settings',
			array( __CLASS__, 'render_settings_page' ),
			'dashicons-calculator',
			'58'
		);
		add_submenu_page(
			'vickfica-settings',
			__( 'Vickery Finance Calculators — Settings', 'vickery-finance-calculators' ),
			__( 'Settings', 'vickery-finance-calculators' ),
			'manage_options',
			'vickfica-settings',
			array( __CLASS__, 'render_settings_page' )
		);
		add_submenu_page(
			'vickfica-settings',
			__( 'Vickery Finance Calculators — History', 'vickery-finance-calculators' ),
			__( 'History', 'vickery-finance-calculators' ),
			'manage_options',
			'vickfica-history',
			array( __CLASS__, 'render_history_page' )
		);
	}

	/**
	 * Settings API registration.
	 */
	public static function register_settings() {
		register_setting(
			'vickfica_settings_group',
			'vickfica_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(
					'show_credit' => 0,
				),
			)
		);
		add_settings_section(
			'vickfica_display_section',
			__( 'Display', 'vickery-finance-calculators' ),
			array( __CLASS__, 'render_display_section' ),
			'vickfica-settings'
		);
		add_settings_field(
			'vickfica_show_credit',
			__( 'Credit line', 'vickery-finance-calculators' ),
			array( __CLASS__, 'render_credit_field' ),
			'vickfica-settings',
			'vickfica_display_section'
		);
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array Sanitized settings.
	 */
	public static function sanitize_settings( $input ) {
		$clean = array(
			'show_credit' => 0,
		);
		if ( ! is_array( $input ) ) {
			return $clean;
		}
		$clean['show_credit'] = empty( $input['show_credit'] ) ? 0 : 1;
		return $clean;
	}

	/**
	 * Display section intro.
	 */
	public static function render_display_section() {
		echo '<p>' . esc_html__( 'Every feature of this plugin is included and unlocked — all six calculators, print/save reports, and the calculation history. The only setting is the optional credit line below.', 'vickery-finance-calculators' ) . '</p>';
	}

	/**
	 * Credit opt-in checkbox (defaults off, per the plugin directory's
	 * rules on credit links).
	 */
	public static function render_credit_field() {
		$options = get_option( 'vickfica_settings', array() );
		$checked = is_array( $options ) && ! empty( $options['show_credit'] );
		printf(
			'<label><input type="checkbox" name="vickfica_settings[show_credit]" value="1" %s /> %s</label>',
			checked( $checked, true, false ),
			esc_html__( 'Show a small “Calculators by Vickery Finance” line under each calculator (off by default).', 'vickery-finance-calculators' )
		);
	}

	/**
	 * Settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'vickery-finance-calculators' ) );
		}
		?>
		<div class="wrap vickfica-admin">
			<h1><?php esc_html_e( 'Vickery Finance Calculators', 'vickery-finance-calculators' ); ?></h1>
			<p><?php esc_html_e( 'Know your numbers — without the accounting software. Add the calculators to any post or page with the “Vickery Finance Calculators” block, the [vickfica_calculators] shortcode for the full suite, or one shortcode per calculator: [vickfica_rental], [vickfica_freelance_tax], [vickfica_breakeven], [vickfica_mortgage], [vickfica_profit], [vickfica_savings]. Show a visitor their saved calculations with [vickfica_history].', 'vickery-finance-calculators' ); ?></p>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'vickfica_settings_group' );
				do_settings_sections( 'vickfica-settings' );
				submit_button();
				?>
			</form>
			<h2><?php esc_html_e( 'Privacy', 'vickery-finance-calculators' ); ?></h2>
			<p><?php esc_html_e( 'The calculators run entirely in the visitor’s browser. Nothing is tracked, and no data leaves this site. Calculation history entries are stored in this site’s database only when a logged-in user chooses “Save to history”, and they can be deleted from the History page.', 'vickery-finance-calculators' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Handle history delete / clear submissions from the History page.
	 */
	public static function handle_history_actions() {
		if ( ! isset( $_POST['vickfica_history_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'vickfica_history_actions' );
		$action = sanitize_key( wp_unslash( $_POST['vickfica_history_action'] ) );
		if ( 'delete' === $action && isset( $_POST['vickfica_entry_id'] ) ) {
			VICKFICA_History::delete( absint( $_POST['vickfica_entry_id'] ) );
			add_settings_error( 'vickfica_history', 'vickfica_deleted', __( 'History entry deleted.', 'vickery-finance-calculators' ), 'success' );
		} elseif ( 'clear' === $action ) {
			VICKFICA_History::clear_all();
			add_settings_error( 'vickfica_history', 'vickfica_cleared', __( 'Calculation history cleared.', 'vickery-finance-calculators' ), 'success' );
		}
		set_transient( 'vickfica_history_notices', get_settings_errors( 'vickfica_history' ), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=vickfica-history' ) );
		exit;
	}

	/**
	 * History admin page: latest entries across users, with delete.
	 */
	public static function render_history_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'vickery-finance-calculators' ) );
		}
		$notices = get_transient( 'vickfica_history_notices' );
		if ( is_array( $notices ) ) {
			foreach ( $notices as $notice ) {
				printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ), esc_html( $notice['message'] ) );
			}
			delete_transient( 'vickfica_history_notices' );
		}
		$rows = VICKFICA_History::recent( 100 );
		?>
		<div class="wrap vickfica-admin">
			<h1><?php esc_html_e( 'Calculation history', 'vickery-finance-calculators' ); ?></h1>
			<p><?php esc_html_e( 'The 100 most recent calculations saved by logged-in users on this site. Entries exist only because a user clicked “Save to history”.', 'vickery-finance-calculators' ); ?></p>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No saved calculations yet.', 'vickery-finance-calculators' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'When', 'vickery-finance-calculators' ); ?></th>
							<th><?php esc_html_e( 'User', 'vickery-finance-calculators' ); ?></th>
							<th><?php esc_html_e( 'Calculator', 'vickery-finance-calculators' ); ?></th>
							<th><?php esc_html_e( 'Headline result', 'vickery-finance-calculators' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$user    = get_userdata( (int) $row->user_id );
							$results = VICKFICA_History::decode_pairs( $row->results );
							$headline = $results ? $results[0]['label'] . ': ' . $results[0]['value'] : '';
							?>
							<tr>
								<td><?php echo esc_html( $row->created_at ); ?></td>
								<td><?php echo esc_html( $user ? $user->user_login : (string) $row->user_id ); ?></td>
								<td><?php echo esc_html( $row->title ); ?></td>
								<td><?php echo esc_html( $headline ); ?></td>
								<td>
									<form method="post" action="">
										<?php wp_nonce_field( 'vickfica_history_actions' ); ?>
										<input type="hidden" name="vickfica_history_action" value="delete" />
										<input type="hidden" name="vickfica_entry_id" value="<?php echo esc_attr( $row->id ); ?>" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'vickery-finance-calculators' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="" class="vickfica-clear-history">
					<?php wp_nonce_field( 'vickfica_history_actions' ); ?>
					<input type="hidden" name="vickfica_history_action" value="clear" />
					<button type="submit" class="button"><?php esc_html_e( 'Clear all history', 'vickery-finance-calculators' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
