<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertHub_Settings {

	private $plugin_name;
	private $version;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;

		add_action( 'admin_post_alerthub_test_alert', array( $this, 'process_test_alert' ) );
	}

	public function add_plugin_admin_menu() {
		add_management_page(
			'AlertHub Settings',
			'AlertHub',
			'manage_options',
			$this->plugin_name,
			array( $this, 'display_plugin_setup_page' )
		);
	}

	public function register_settings() {
		register_setting( 
			$this->plugin_name, 
			'alerthub_project_key', 
			array(
				'sanitize_callback' => 'sanitize_text_field'
			)
		);
		register_setting( 
			$this->plugin_name, 
			'alerthub_source', 
			array( 
				'default' => get_bloginfo( 'name' ),
				'sanitize_callback' => 'sanitize_text_field'
			) 
		);
	}

	public function process_test_alert() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

		// Verify nonce
		check_admin_referer( 'alerthub_test_alert_action', 'alerthub_test_nonce' );
        
        // Use a dummy ID for test
		AlertHub_API::send_alert( 'TEST-ALERT', 'Test Alert', 'This is a test alert from your WordPress settings.', 'info' );

		// Redirect back with success message using safe redirect
		wp_safe_redirect( add_query_arg( array( 'page' => 'alerthub', 'tab' => 'settings', 'test_sent' => '1' ), admin_url( 'tools.php' ) ) );
		exit;
	}

	public function display_plugin_setup_page() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'settings';
		?>
		<div class="wrap">
			<h2><?php echo esc_html( get_admin_page_title() ); ?></h2>
			
			<h2 class="nav-tab-wrapper">
				<a href="?page=alerthub&tab=settings" class="nav-tab <?php echo $active_tab == 'settings' ? 'nav-tab-active' : ''; ?>">Settings</a>
				<a href="?page=alerthub&tab=alerts" class="nav-tab <?php echo $active_tab == 'alerts' ? 'nav-tab-active' : ''; ?>">Alerts</a>
				<a href="?page=alerthub&tab=history" class="nav-tab <?php echo $active_tab == 'history' ? 'nav-tab-active' : ''; ?>">History</a>
			</h2>

			<?php if ( $active_tab == 'settings' ) : ?>
				
				<?php if ( isset( $_GET['test_sent'] ) ) : ?>
					<div class="notice notice-success is-dismissible"><p>Test alert sent! Check your AlertHub dashboard.</p></div>
				<?php endif; ?>

				<form action="options.php" method="post">
					<?php
					settings_fields( $this->plugin_name );
					do_settings_sections( $this->plugin_name );
					?>
					<table class="form-table">
						<tr valign="top">
							<th scope="row"><label for="alerthub_project_key">Project Key</label></th>
							<td>
								<input type="text" class="regular-text" id="alerthub_project_key" name="alerthub_project_key" value="<?php echo esc_attr( get_option( 'alerthub_project_key' ) ); ?>" required />
								<p class="description">Enter your AlertHub Project Key. You can find it in your <a href="https://app.thealerthub.com/projects/" target="_blank">AlertHub project settings</a>.</p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row"><label for="alerthub_source">Shared Source</label></th>
							<td>
								<input type="text" class="regular-text" id="alerthub_source" name="alerthub_source" value="<?php echo esc_attr( get_option( 'alerthub_source', get_bloginfo('name') ) ); ?>" />
								<p class="description">Identifier for this source (e.g., "Main Blog", "Shop"). Defaults to Site Name.</p>
							</td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>
				
				<hr>
				<h3>Test Configuration</h3>
				<form action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" method="post">
					<input type="hidden" name="action" value="alerthub_test_alert">
					<?php wp_nonce_field( 'alerthub_test_alert_action', 'alerthub_test_nonce' ); ?>
					<?php submit_button('Send Test Alert', 'secondary'); ?>
				</form>

			<?php else : ?>
				<?php
					// Render Alerts Page content
					if ( class_exists( 'AlertHub_Alerts' ) && $active_tab == 'alerts' ) {
						$alerts_manager = new AlertHub_Alerts( $this->plugin_name, $this->version );
						$alerts_manager->display_alerts_content();
					} elseif ( class_exists( 'AlertHub_Logs' ) && $active_tab == 'history' ) {
						$logs_manager = new AlertHub_Logs( $this->plugin_name, $this->version );
						$logs_manager->display_logs_content();
					}  else {
						// Fallback or error
					}
				?>
			<?php endif; ?>
		</div>
		<?php
	}

}
