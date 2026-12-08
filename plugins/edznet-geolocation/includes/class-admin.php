<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Admin {

	private $api;

	public function __construct( $api ) {
		$this->api = $api;
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_edznet_geo_test_key', array( $this, 'ajax_test_key' ) );
		add_action( 'wp_ajax_edznet_geo_clear_log', array( $this, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_edznet_geo_clear_debug_log', array( $this, 'ajax_clear_debug_log' ) );
		add_action( 'wp_ajax_edznet_geo_block_ip', array( $this, 'ajax_block_ip' ) );
		add_action( 'wp_ajax_edznet_geo_unblock_ip', array( $this, 'ajax_unblock_ip' ) );
		add_action( 'admin_post_edznet_geo_export_csv', array( $this, 'export_csv' ) );

		if ( edznet_geo_is_network_active() ) {
			add_action( 'network_admin_menu', array( $this, 'add_network_menu' ) );
			add_action( 'network_admin_edit_edznet_geo_network', array( $this, 'save_network_settings' ) );
		}
	}

	public function add_network_menu() {
		add_submenu_page(
			'settings.php',
			'EDZNET Geolocation',
			'EDZNET Geo',
			'manage_network_options',
			'edznet-geo-network',
			array( $this, 'render_network_settings' )
		);
	}

	/**
	 * URL of the screen where the API key is managed, for "add your key" links.
	 *
	 * @return string
	 */
	private function key_settings_url() {
		if ( edznet_geo_is_network_active() ) {
			return network_admin_url( 'settings.php?page=edznet-geo-network' );
		}
		return admin_url( 'admin.php?page=edznet-geo-settings' );
	}

	public function save_network_settings() {
		check_admin_referer( 'edznet_geo_network' );

		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage network options.', 'edznet-geolocation' ), 403 );
		}

		if ( 'constant' !== $this->api->get_key_source() ) {
			$key = isset( $_POST['edznet_geo_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['edznet_geo_api_key'] ) ) : '';
			if ( '' !== $key && '********' !== $key ) {
				$encrypted = $this->api->encrypt_key( $key );
				if ( '' !== $encrypted ) {
					update_site_option( 'edznet_geo_api_key', $encrypted );
				}
			}
		}

		update_site_option( 'edznet_geo_email_alerts', empty( $_POST['edznet_geo_email_alerts'] ) ? 0 : 1 );
		$threshold = isset( $_POST['edznet_geo_email_threshold'] ) ? (int) $_POST['edznet_geo_email_threshold'] : 20;
		update_site_option( 'edznet_geo_email_threshold', min( 100, max( 1, $threshold ) ) );
		$email = isset( $_POST['edznet_geo_alert_email'] ) ? sanitize_email( wp_unslash( $_POST['edznet_geo_alert_email'] ) ) : '';
		update_site_option( 'edznet_geo_alert_email', $email );

		wp_safe_redirect( add_query_arg( 'updated', 'true', network_admin_url( 'settings.php?page=edznet-geo-network' ) ) );
		exit;
	}

	public function render_network_settings() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		$key_source  = $this->api->get_key_source();
		$stats       = $this->api->get_usage_stats();
		$alert_email = edznet_geo_alert_email();
		$threshold   = get_site_option( 'edznet_geo_email_threshold', 20 );
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'EDZNET Geolocation', 'Network settings: one API key for every site' ); ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Network settings saved.</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( network_admin_url( 'edit.php?action=edznet_geo_network' ) ); ?>">
				<?php wp_nonce_field( 'edznet_geo_network' ); ?>

				<div class="edznet-geo-card">
					<h2>API connection</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="edznet_geo_api_key">API Key</label></th>
							<td>
								<?php if ( 'constant' === $key_source ) : ?>
									<p>Set by the <code>EDZNET_GEO_API_KEY</code> constant in <code>wp-config.php</code>.</p>
								<?php else : ?>
									<input type="password" id="edznet_geo_api_key" name="edznet_geo_api_key" value="<?php echo esc_attr( 'network' === $key_source ? '********' : '' ); ?>" class="regular-text" autocomplete="off" />
								<?php endif; ?>
								<button type="button" id="edznet-geo-test-key" class="button">Test API Key</button>
								<span id="edznet-geo-test-result" aria-live="polite"></span>
								<p class="description">
									Used by every site on the network; lookup results are cached once for the whole network.
									<a href="https://edznet.io/api-services" target="_blank" rel="noopener noreferrer">Get a free API key</a>.
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Plan</th>
							<td>
								<?php echo esc_html( $stats['tier'] ? ucfirst( $stats['tier'] ) : '—' ); ?>
								&middot; <?php echo esc_html( number_format_i18n( max( 0, $stats['limit'] - $stats['remaining'] ) ) ); ?> / <?php echo esc_html( number_format_i18n( $stats['limit'] ) ); ?> lookups used
								<?php echo $stats['reset_formatted'] ? ' &middot; resets ' . esc_html( $stats['reset_formatted'] ) : ''; ?>
							</td>
						</tr>
					</table>
				</div>

				<div class="edznet-geo-card">
					<h2>Email alerts</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Low usage alert</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_email_alerts" value="1" <?php checked( get_site_option( 'edznet_geo_email_alerts', 1 ) ); ?> /> Send an email when remaining lookups run low</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_email_threshold">Alert when below</label></th>
							<td>
								<input type="number" id="edznet_geo_email_threshold" name="edznet_geo_email_threshold" value="<?php echo esc_attr( $threshold ); ?>" min="1" max="100" class="small-text" /> % remaining
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_alert_email">Send to</label></th>
							<td>
								<input type="email" id="edznet_geo_alert_email" name="edznet_geo_alert_email" value="<?php echo esc_attr( $alert_email ); ?>" class="regular-text" />
							</td>
						</tr>
					</table>
				</div>

				<p class="description">Logging, blocking rules, the visitor log and debug logging are set per site under EDZNET Geo in each site's dashboard.</p>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public function enqueue_styles( $hook ) {
		if ( false === strpos( $hook, 'edznet-geo' ) ) {
			return;
		}
		wp_enqueue_style(
			'edznet-geo-admin',
			EDZNET_GEO_URL . 'css/admin.css',
			array(),
			EDZNET_GEO_VERSION
		);
	}

	private function render_header( $title, $subtitle = '' ) {
		?>
		<div class="edznet-geo-header">
			<div class="edznet-geo-header-title">
				<span class="dashicons dashicons-location-alt" aria-hidden="true"></span>
				<div>
					<h1><?php echo esc_html( $title ); ?></h1>
					<?php if ( $subtitle ) : ?>
						<p><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<span class="edznet-geo-version">v<?php echo esc_html( EDZNET_GEO_VERSION ); ?></span>
		</div>
		<hr class="wp-header-end">
		<?php
	}

	public function enqueue_scripts( $hook ) {
		if ( false === strpos( $hook, 'edznet-geo' ) ) {
			return;
		}
		wp_enqueue_script(
			'edznet-geo-admin',
			EDZNET_GEO_URL . 'js/admin.js',
			array(),
			EDZNET_GEO_VERSION,
			true
		);
		wp_localize_script( 'edznet-geo-admin', 'edznet_geo_admin', array(
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'testKeyNonce'      => wp_create_nonce( 'edznet_geo_test' ),
			'clearLogNonce'     => wp_create_nonce( 'edznet_geo_clear_log' ),
			'manageIpsNonce'    => wp_create_nonce( 'edznet_geo_manage_ips' ),
			'clearDebugLogNonce' => wp_create_nonce( 'edznet_geo_clear_debug_log' ),
		) );
	}

	public function add_menu() {
		add_menu_page(
			'EDZNET Geolocation',
			'EDZNET Geo',
			'manage_options',
			'edznet-geo',
			array( $this, 'render_dashboard' ),
			'dashicons-location-alt',
			80
		);

		add_submenu_page(
			'edznet-geo',
			'Settings',
			'Settings',
			'manage_options',
			'edznet-geo-settings',
			array( $this, 'render_settings' )
		);

		add_submenu_page(
			'edznet-geo',
			'Visitor Log',
			'Visitor Log',
			'manage_options',
			'edznet-geo-log',
			array( $this, 'render_log' )
		);

		add_submenu_page(
			'edznet-geo',
			'Country Blocking',
			'Blocking',
			'manage_options',
			'edznet-geo-blocking',
			array( $this, 'render_blocking' )
		);

		add_submenu_page(
			'edznet-geo',
			'Debug Log',
			'Debug Log',
			'manage_options',
			'edznet-geo-debug',
			array( $this, 'render_debug' )
		);

		add_submenu_page(
			'edznet-geo',
			'Help & Usage',
			'Help & Usage',
			'manage_options',
			'edznet-geo-help',
			array( $this, 'render_help' )
		);
	}

	public function register_settings() {
		$network = edznet_geo_is_network_active();
		// Network-activated: the key and the low-credit alerts are network settings (Network Admin).
		if ( ! $network ) {
			register_setting( 'edznet_geo_settings', 'edznet_geo_api_key', array( $this, 'sanitize_api_key' ) );
		}
		register_setting( 'edznet_geo_settings', 'edznet_geo_log_enabled', 'intval' );
		register_setting( 'edznet_geo_settings', 'edznet_geo_block_enabled', 'intval' );
		if ( ! $network ) {
			register_setting( 'edznet_geo_settings', 'edznet_geo_email_alerts', 'intval' );
			register_setting( 'edznet_geo_settings', 'edznet_geo_email_threshold', 'intval' );
			register_setting( 'edznet_geo_settings', 'edznet_geo_alert_email', 'sanitize_email' );
		}
		register_setting( 'edznet_geo_settings', 'edznet_geo_debug_enabled', 'intval' );
	}

	public function sanitize_api_key( $value ) {
		if ( empty( $value ) || '********' === $value ) {
			return get_option( 'edznet_geo_api_key', '' );
		}
		return $this->api->encrypt_key( $value );
	}

	public function sanitize_ip_list( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}
		$lines = explode( "\n", $value );
		$ips   = array();
		foreach ( $lines as $line ) {
			$ip = trim( $line );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$ips[] = $ip;
				continue;
			}
			if ( false !== strpos( $ip, '/' ) ) {
				$parts = explode( '/', $ip, 2 );
				$subnet = trim( $parts[0] );
				$bits   = (int) trim( $parts[1] );
				if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && $bits >= 1 && $bits <= 32 ) {
					$ips[] = $subnet . '/' . $bits;
				} elseif ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) && $bits >= 1 && $bits <= 128 ) {
					$ips[] = $subnet . '/' . $bits;
				}
			}
		}
		return $ips;
	}

	public function ajax_test_key() {
		check_ajax_referer( 'edznet_geo_test', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		if ( ! $this->api->has_key() ) {
			wp_send_json_error( array( 'message' => 'No API key configured.' ) );
		}

		$result = $this->api->lookup( '8.8.8.8', true );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array(
			'message' => 'API key is valid!',
			'data'    => $result,
		) );
	}

	public function ajax_clear_log() {
		check_ajax_referer( 'edznet_geo_clear_log', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

	global $wpdb;
	$table = esc_sql( $wpdb->prefix . 'edznet_geo_log' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
	$wpdb->query( "TRUNCATE TABLE $table" );

		wp_send_json_success( array( 'message' => 'Log cleared.' ) );
	}

	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$key_status = $this->api->get_key_status();
		$stats      = $this->api->get_usage_stats();
		$remaining   = isset( $stats['remaining'] ) ? (int) $stats['remaining'] : 0;
		$limit       = isset( $stats['limit'] ) ? (int) $stats['limit'] : 1000;
		$tier        = isset( $stats['tier'] ) ? $stats['tier'] : '';
		$reset_date  = isset( $stats['reset_formatted'] ) ? $stats['reset_formatted'] : '';
		$used        = max( 0, $limit - $remaining );
		$percent     = $limit > 0 ? min( 100, round( ( $used / $limit ) * 100 ) ) : 0;
		$bar_class   = $percent >= 80 ? 'danger' : ( $percent >= 50 ? 'warning' : '' );

		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'edznet_geo_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
		$total_logs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
		$recent     = $wpdb->get_results( "SELECT ip, country, city, flag_url, action, created_at FROM $table ORDER BY created_at DESC LIMIT 5" );

		$blocking_on = (bool) get_option( 'edznet_geo_block_enabled', 0 );
		$logging_on  = (bool) get_option( 'edznet_geo_log_enabled', 1 );
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'EDZNET Geolocation', 'IP geolocation, visitor logging and country blocking' ); ?>

			<?php if ( 'set' !== $key_status ) : ?>
				<div class="edznet-geo-card is-notice">
					<h2>Get started</h2>
					<?php if ( edznet_geo_is_network_active() && ! current_user_can( 'manage_network_options' ) ) : ?>
					<p>No EDZNET Geo API key is set for this network yet. Lookups start once the network administrator adds one.</p>
					<?php else : ?>
					<p>Add your EDZNET Geo API key to enable lookups. The free plan includes 1,000 lookups per month and needs no credit card.</p>
					<div class="edznet-geo-actions">
						<a href="<?php echo esc_url( $this->key_settings_url() ); ?>" class="button button-primary">Add API key</a>
						<a href="https://edznet.io/api-services" target="_blank" rel="noopener noreferrer" class="button">Get a free key</a>
					</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="edznet-geo-stats">
				<div class="edznet-geo-stat">
					<div class="edznet-geo-stat-label"><span class="dashicons dashicons-admin-network" aria-hidden="true"></span> API key</div>
					<span class="edznet-geo-status <?php echo 'set' === $key_status ? 'active' : 'inactive'; ?>">
						<?php echo 'set' === $key_status ? '&#10003; Active' : '&#10007; Not configured'; ?>
					</span>
				</div>
				<div class="edznet-geo-stat">
					<div class="edznet-geo-stat-label"><span class="dashicons dashicons-tag" aria-hidden="true"></span> Plan</div>
					<div class="edznet-geo-stat-value"><?php echo esc_html( $tier ? ucfirst( $tier ) : '—' ); ?></div>
					<div class="edznet-geo-stat-sub"><?php echo esc_html( number_format_i18n( $limit ) ); ?> lookups per month</div>
				</div>
				<div class="edznet-geo-stat">
					<div class="edznet-geo-stat-label"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span> Usage</div>
					<div class="edznet-geo-stat-value"><?php echo esc_html( number_format_i18n( $used ) ); ?> <small>/ <?php echo esc_html( number_format_i18n( $limit ) ); ?></small></div>
					<div class="usage-bar" role="progressbar" aria-valuenow="<?php echo esc_attr( $percent ); ?>" aria-valuemin="0" aria-valuemax="100">
						<div class="usage-bar-fill <?php echo esc_attr( $bar_class ); ?>" style="width:<?php echo esc_attr( $percent ); ?>%"></div>
					</div>
					<div class="edznet-geo-stat-sub">
						<?php echo esc_html( $percent ); ?>% used<?php echo $reset_date ? ' · resets ' . esc_html( $reset_date ) : ''; ?>
					</div>
				</div>
				<div class="edznet-geo-stat">
					<div class="edznet-geo-stat-label"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> Visitor log</div>
					<div class="edznet-geo-stat-value"><?php echo esc_html( number_format_i18n( $total_logs ) ); ?></div>
					<div class="edznet-geo-stat-sub">
						Logging <?php echo $logging_on ? 'on' : 'off'; ?> · Blocking <?php echo $blocking_on ? 'on' : 'off'; ?>
					</div>
				</div>
			</div>

			<div class="edznet-geo-card">
				<div class="edznet-geo-card-head">
					<h2>Recent activity</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-log' ) ); ?>">View full log &rarr;</a>
				</div>
				<?php if ( empty( $recent ) ) : ?>
					<p class="edznet-geo-empty">No visitors logged yet. Entries appear here when someone comments, logs in or registers.</p>
				<?php else : ?>
					<table class="widefat striped log-table">
						<thead>
							<tr><th>IP</th><th>Location</th><th>Action</th><th>Time</th></tr>
						</thead>
						<tbody>
							<?php foreach ( $recent as $row ) : ?>
								<tr>
									<td><code><?php echo esc_html( $row->ip ); ?></code></td>
									<td class="edznet-geo-flag">
										<?php if ( $row->flag_url ) : ?>
											<img src="<?php echo esc_url( $row->flag_url ); ?>" width="20" height="20" alt="" />
										<?php endif; ?>
										<?php echo esc_html( trim( $row->country . ( $row->city ? ', ' . $row->city : '' ), ', ' ) ); ?>
									</td>
									<td><span class="edznet-geo-badge"><?php echo esc_html( ucfirst( $row->action ) ); ?></span></td>
									<td><?php echo esc_html( $row->created_at ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="edznet-geo-actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>" class="button button-primary">Settings</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-blocking' ) ); ?>" class="button">Blocking rules</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-help' ) ); ?>" class="button">Help &amp; Usage</a>
			</div>
		</div>
		<?php
	}

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$network     = edznet_geo_is_network_active();
		$alert_email = get_option( 'edznet_geo_alert_email', get_option( 'admin_email' ) );
		$threshold   = get_option( 'edznet_geo_email_threshold', 20 );
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'Settings', 'API key, logging, alerts and debugging' ); ?>
			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'edznet_geo_settings' ); ?>

				<div class="edznet-geo-card">
					<h2>API connection</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="edznet_geo_api_key">API Key</label></th>
							<td>
								<?php if ( $network ) : ?>
									<p>
										<?php echo 'set' === $this->api->get_key_status() ? 'Configured for the whole network.' : 'Not configured yet.'; ?>
										The API key and low-credit alerts are managed network-wide
										<?php if ( current_user_can( 'manage_network_options' ) ) : ?>
											in <a href="<?php echo esc_url( $this->key_settings_url() ); ?>">Network Admin &rarr; Settings &rarr; EDZNET Geo</a>.
										<?php else : ?>
											by the network administrator.
										<?php endif; ?>
									</p>
								<?php elseif ( 'constant' === $this->api->get_key_source() ) : ?>
									<p>Set by the <code>EDZNET_GEO_API_KEY</code> constant in <code>wp-config.php</code>.</p>
								<?php else : ?>
									<input type="password" id="edznet_geo_api_key" name="edznet_geo_api_key" value="<?php echo esc_attr( $this->api->get_key_status() === 'set' ? '********' : '' ); ?>" class="regular-text" autocomplete="off" />
								<?php endif; ?>
								<button type="button" id="edznet-geo-test-key" class="button">Test API Key</button>
								<span id="edznet-geo-test-result" aria-live="polite"></span>
								<?php if ( ! $network ) : ?>
								<p class="description">
									<a href="https://edznet.io/api-services" target="_blank" rel="noopener noreferrer">Get a free API key</a> — 1,000 lookups/month, no credit card required.
								</p>
								<?php endif; ?>
							</td>
						</tr>
					</table>
				</div>

				<div class="edznet-geo-card">
					<h2>Features</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Logging</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_log_enabled" value="1" <?php checked( get_option( 'edznet_geo_log_enabled', 1 ) ); ?> /> Log visitor locations on comments, logins and registrations</label>
							</td>
						</tr>
						<tr>
							<th scope="row">Country Blocking</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_block_enabled" value="1" <?php checked( get_option( 'edznet_geo_block_enabled', 0 ) ); ?> /> Enable IP, country and continent blocking</label>
								<p class="description">Configure the rules on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-blocking' ) ); ?>">Blocking</a> page.</p>
							</td>
						</tr>
					</table>
				</div>

				<?php if ( ! $network ) : ?>
				<div class="edznet-geo-card">
					<h2>Email alerts</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Low usage alert</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_email_alerts" value="1" <?php checked( get_option( 'edznet_geo_email_alerts', 1 ) ); ?> /> Send an email when remaining lookups run low</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_email_threshold">Alert when below</label></th>
							<td>
								<input type="number" id="edznet_geo_email_threshold" name="edznet_geo_email_threshold" value="<?php echo esc_attr( $threshold ); ?>" min="1" max="100" class="small-text" /> % remaining
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_alert_email">Send to</label></th>
							<td>
								<input type="email" id="edznet_geo_alert_email" name="edznet_geo_alert_email" value="<?php echo esc_attr( $alert_email ); ?>" class="regular-text" />
							</td>
						</tr>
					</table>
				</div>
				<?php endif; ?>

				<div class="edznet-geo-card">
					<h2>Troubleshooting</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Debug Logging</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_debug_enabled" value="1" <?php checked( get_option( 'edznet_geo_debug_enabled', 0 ) ); ?> /> Enable verbose debug logging</label>
								<p class="description">
									Traces every hook fire, IP resolution, API call, and DB insert to the <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-debug' ) ); ?>">Debug Log</a> page. Independent of WordPress's own <code>WP_DEBUG</code> setting — turn this on only while troubleshooting, it adds overhead on every request.
								</p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public function render_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table   = esc_sql( $wpdb->prefix . 'edznet_geo_log' );
		$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter  = isset( $_GET['action_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['action_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 50;
		$offset   = ( $paged - 1 ) * $per_page;

		$where = '';
		if ( ! empty( $filter ) ) {
			$where = $wpdb->prepare( ' WHERE action = %s', $filter );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is derived from $wpdb->prefix and $where is already the output of $wpdb->prepare().
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table $where" );
		$pages  = (int) ceil( $total / $per_page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is derived from $wpdb->prefix and $where is already the output of $wpdb->prepare().
		$logs   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table $where ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is derived from $wpdb->prefix, not user input.
		$actions = $wpdb->get_col( "SELECT DISTINCT action FROM $table ORDER BY action" );

		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=edznet_geo_export_csv' ), 'edznet_geo_export_csv' );
		if ( $filter ) {
			$export_url = add_query_arg( 'action_filter', rawurlencode( $filter ), $export_url );
		}
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'Visitor Log', number_format_i18n( $total ) . ' ' . ( 1 === $total ? 'entry' : 'entries' ) . ' from comments, logins and registrations' ); ?>

			<div class="edznet-geo-card">
				<div class="edznet-geo-toolbar">
					<form method="get">
						<input type="hidden" name="page" value="edznet-geo-log" />
						<label for="edznet-geo-action-filter" class="screen-reader-text">Filter by action</label>
						<select name="action_filter" id="edznet-geo-action-filter">
							<option value="">All actions</option>
							<?php foreach ( $actions as $a ) : ?>
								<option value="<?php echo esc_attr( $a ); ?>" <?php selected( $filter, $a ); ?>><?php echo esc_html( ucfirst( $a ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="button">Filter</button>
					</form>
					<div class="edznet-geo-actions">
						<a href="<?php echo esc_url( $export_url ); ?>" class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span> Export CSV</a>
						<button type="button" id="edznet-geo-clear-log" class="button button-link-delete">Clear Log</button>
					</div>
				</div>

				<table class="widefat striped log-table">
					<thead>
						<tr>
							<th>IP</th>
							<th>Country</th>
							<th>City / Region</th>
							<th class="column-optional">ISP</th>
							<th class="column-optional">Continent</th>
							<th>Action</th>
							<th class="column-optional">User</th>
							<th>Time</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $logs ) ) : ?>
							<tr><td colspan="8" class="edznet-geo-empty">No entries yet.</td></tr>
						<?php else : ?>
							<?php
							$blocked_ips = get_option( 'edznet_geo_ip_blocklist', array() );
							if ( ! is_array( $blocked_ips ) ) {
								$blocked_ips = array();
							}
							?>
							<?php foreach ( $logs as $log ) : ?>
								<?php
								$is_blocked = in_array( $log->ip, $blocked_ips, true );
								$user       = $log->user_id ? get_userdata( $log->user_id ) : false;
								?>
								<tr>
									<td>
										<code><?php echo esc_html( $log->ip ); ?></code>
										<?php if ( $is_blocked ) : ?>
											<span class="edznet-geo-badge is-blocked">Blocked</span>
										<?php endif; ?>
										<br>
										<a href="#" class="edznet-geo-ip-action" data-ip="<?php echo esc_attr( $log->ip ); ?>" data-action="<?php echo esc_attr( $is_blocked ? 'edznet_geo_unblock_ip' : 'edznet_geo_block_ip' ); ?>">
											<?php echo $is_blocked ? 'Unblock' : 'Block IP'; ?>
										</a>
									</td>
									<td class="edznet-geo-flag">
										<?php if ( $log->flag_url ) : ?>
											<img src="<?php echo esc_url( $log->flag_url ); ?>" width="24" height="24" alt="" />
										<?php endif; ?>
										<?php echo esc_html( $log->country ); ?>
									</td>
									<td><?php echo esc_html( $log->city ) . ( $log->region ? ', ' . esc_html( $log->region ) : '' ); ?></td>
									<td class="column-optional"><?php echo esc_html( $log->isp ); ?></td>
									<td class="column-optional"><?php echo esc_html( $log->continent ?? '' ); ?></td>
									<td><span class="edznet-geo-badge"><?php echo esc_html( ucfirst( $log->action ) ); ?></span></td>
									<td class="column-optional"><?php echo $user ? esc_html( $user->display_name ) : ''; ?></td>
									<td><?php echo esc_html( $log->created_at ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<?php if ( $pages > 1 ) : ?>
					<div class="log-pagination">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $pages,
									'prev_text' => '&lsaquo;',
									'next_text' => '&rsaquo;',
								)
							)
						);
						?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Country codes and names, used by the Blocking page and the page builder controls.
	 *
	 * @return array<string,string>
	 */
	public static function countries() {
		return array(
			'AF' => 'Afghanistan', 'AL' => 'Albania', 'DZ' => 'Algeria', 'AD' => 'Andorra', 'AO' => 'Angola',
			'AR' => 'Argentina', 'AM' => 'Armenia', 'AU' => 'Australia', 'AT' => 'Austria', 'AZ' => 'Azerbaijan',
			'BH' => 'Bahrain', 'BD' => 'Bangladesh', 'BY' => 'Belarus', 'BE' => 'Belgium', 'BZ' => 'Belize',
			'BJ' => 'Benin', 'BO' => 'Bolivia', 'BA' => 'Bosnia', 'BW' => 'Botswana', 'BR' => 'Brazil',
			'BN' => 'Brunei', 'BG' => 'Bulgaria', 'BF' => 'Burkina Faso', 'BI' => 'Burundi',
			'KH' => 'Cambodia', 'CM' => 'Cameroon', 'CA' => 'Canada', 'CV' => 'Cape Verde', 'CF' => 'Central African Republic',
			'TD' => 'Chad', 'CL' => 'Chile', 'CN' => 'China', 'CO' => 'Colombia', 'KM' => 'Comoros',
			'CG' => 'Congo', 'CR' => 'Costa Rica', 'HR' => 'Croatia', 'CU' => 'Cuba', 'CY' => 'Cyprus',
			'CZ' => 'Czech Republic', 'DK' => 'Denmark', 'DJ' => 'Djibouti', 'DO' => 'Dominican Republic',
			'EC' => 'Ecuador', 'EG' => 'Egypt', 'SV' => 'El Salvador', 'GQ' => 'Equatorial Guinea', 'ER' => 'Eritrea',
			'EE' => 'Estonia', 'SZ' => 'Eswatini', 'ET' => 'Ethiopia', 'FJ' => 'Fiji', 'FI' => 'Finland',
			'FR' => 'France', 'GA' => 'Gabon', 'GM' => 'Gambia', 'GE' => 'Georgia', 'DE' => 'Germany',
			'GH' => 'Ghana', 'GR' => 'Greece', 'GT' => 'Guatemala', 'GN' => 'Guinea', 'GY' => 'Guyana',
			'HT' => 'Haiti', 'HN' => 'Honduras', 'HK' => 'Hong Kong', 'HU' => 'Hungary', 'IS' => 'Iceland',
			'IN' => 'India', 'ID' => 'Indonesia', 'IR' => 'Iran', 'IQ' => 'Iraq', 'IE' => 'Ireland',
			'IL' => 'Israel', 'IT' => 'Italy', 'CI' => 'Ivory Coast', 'JM' => 'Jamaica', 'JP' => 'Japan',
			'JO' => 'Jordan', 'KZ' => 'Kazakhstan', 'KE' => 'Kenya', 'KW' => 'Kuwait', 'KG' => 'Kyrgyzstan',
			'LA' => 'Laos', 'LV' => 'Latvia', 'LB' => 'Lebanon', 'LS' => 'Lesotho', 'LR' => 'Liberia',
			'LY' => 'Libya', 'LI' => 'Liechtenstein', 'LT' => 'Lithuania', 'LU' => 'Luxembourg',
			'MG' => 'Madagascar', 'MW' => 'Malawi', 'MY' => 'Malaysia', 'MV' => 'Maldives', 'ML' => 'Mali',
			'MT' => 'Malta', 'MR' => 'Mauritania', 'MU' => 'Mauritius', 'MX' => 'Mexico', 'MD' => 'Moldova',
			'MC' => 'Monaco', 'MN' => 'Mongolia', 'ME' => 'Montenegro', 'MA' => 'Morocco', 'MZ' => 'Mozambique',
			'MM' => 'Myanmar', 'NA' => 'Namibia', 'NP' => 'Nepal', 'NL' => 'Netherlands', 'NZ' => 'New Zealand',
			'NI' => 'Nicaragua', 'NE' => 'Niger', 'NG' => 'Nigeria', 'KP' => 'North Korea', 'MK' => 'North Macedonia',
			'NO' => 'Norway', 'OM' => 'Oman', 'PK' => 'Pakistan', 'PA' => 'Panama', 'PG' => 'Papua New Guinea',
			'PY' => 'Paraguay', 'PE' => 'Peru', 'PH' => 'Philippines', 'PL' => 'Poland', 'PT' => 'Portugal',
			'QA' => 'Qatar', 'RO' => 'Romania', 'RU' => 'Russia', 'RW' => 'Rwanda',
			'SA' => 'Saudi Arabia', 'SN' => 'Senegal', 'RS' => 'Serbia', 'SC' => 'Seychelles', 'SL' => 'Sierra Leone',
			'SG' => 'Singapore', 'SK' => 'Slovakia', 'SI' => 'Slovenia', 'SO' => 'Somalia', 'ZA' => 'South Africa',
			'KR' => 'South Korea', 'ES' => 'Spain', 'LK' => 'Sri Lanka', 'SD' => 'Sudan', 'SR' => 'Suriname',
			'SE' => 'Sweden', 'CH' => 'Switzerland', 'SY' => 'Syria', 'TW' => 'Taiwan', 'TJ' => 'Tajikistan',
			'TZ' => 'Tanzania', 'TH' => 'Thailand', 'TL' => 'Timor-Leste', 'TG' => 'Togo', 'TT' => 'Trinidad and Tobago',
			'TN' => 'Tunisia', 'TR' => 'Turkey', 'TM' => 'Turkmenistan', 'UG' => 'Uganda', 'UA' => 'Ukraine',
			'AE' => 'United Arab Emirates', 'GB' => 'United Kingdom', 'US' => 'United States', 'UY' => 'Uruguay',
			'UZ' => 'Uzbekistan', 'VU' => 'Vanuatu', 'VA' => 'Vatican City', 'VE' => 'Venezuela', 'VN' => 'Vietnam',
			'YE' => 'Yemen', 'ZM' => 'Zambia', 'ZW' => 'Zimbabwe',
		);
	}

	public function render_blocking() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$blocked   = get_option( 'edznet_geo_blocked_countries', array() );
		if ( ! is_array( $blocked ) ) {
			$blocked = array();
		}
		$blocked_continents = get_option( 'edznet_geo_blocked_continents', array() );
		if ( ! is_array( $blocked_continents ) ) {
			$blocked_continents = array();
		}
		$restrict_page = get_option( 'edznet_geo_restrict_page', '' );

		$continents = array(
			'AF' => 'Africa',
			'AN' => 'Antarctica',
			'AS' => 'Asia',
			'EU' => 'Europe',
			'NA' => 'North America',
			'OC' => 'Oceania',
			'SA' => 'South America',
		);

		$countries = self::countries();

		$ip_blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		$ip_whitelist = get_option( 'edznet_geo_ip_whitelist', array() );

		if ( ! is_array( $ip_blocklist ) ) {
			$ip_blocklist = array();
		}
		if ( ! is_array( $ip_whitelist ) ) {
			$ip_whitelist = array();
		}

		if ( isset( $_POST['edznet_geo_save_blocking'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'edznet_geo_blocking' ) ) {
				wp_die( 'Invalid nonce.' );
			}

			$selected = isset( $_POST['edznet_geo_blocked'] ) && is_array( $_POST['edznet_geo_blocked'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['edznet_geo_blocked'] ) )
				: array();
			$selected_continents = isset( $_POST['edznet_geo_blocked_continents'] ) && is_array( $_POST['edznet_geo_blocked_continents'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['edznet_geo_blocked_continents'] ) )
				: array();
			$page     = isset( $_POST['edznet_geo_restrict_page'] ) ? sanitize_text_field( wp_unslash( $_POST['edznet_geo_restrict_page'] ) ) : '';

			$new_blocklist = isset( $_POST['edznet_geo_ip_blocklist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['edznet_geo_ip_blocklist'] ) ) : '';
			$new_whitelist = isset( $_POST['edznet_geo_ip_whitelist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['edznet_geo_ip_whitelist'] ) ) : '';

			update_option( 'edznet_geo_blocked_countries', $selected );
			update_option( 'edznet_geo_blocked_continents', $selected_continents );
			update_option( 'edznet_geo_restrict_page', $page );
			update_option( 'edznet_geo_ip_blocklist', $this->sanitize_ip_list( $new_blocklist ) );
			update_option( 'edznet_geo_ip_whitelist', $this->sanitize_ip_list( $new_whitelist ) );
			$new_trusted = isset( $_POST['edznet_geo_trusted_proxies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['edznet_geo_trusted_proxies'] ) ) : '';
			update_option( 'edznet_geo_trusted_proxies', $this->sanitize_ip_list( $new_trusted ) );
			edznet_geo_visitor_ip( true ); // the trusted proxies may change who "you" are below
			$saved = true;

			// Login protection. Checked after the rules above are saved, because the
			// "same rules" mode uses them. Refused if it would lock out the admin saving it.
			$login_mode = isset( $_POST['edznet_geo_login_mode'] ) ? sanitize_key( wp_unslash( $_POST['edznet_geo_login_mode'] ) ) : 'off';
			if ( ! in_array( $login_mode, array( 'off', 'rules', 'allow' ), true ) ) {
				$login_mode = 'off';
			}
			$login_countries = isset( $_POST['edznet_geo_login_countries'] ) && is_array( $_POST['edznet_geo_login_countries'] )
				? array_values( array_intersect( array_map( 'strtoupper', array_map( 'sanitize_text_field', wp_unslash( $_POST['edznet_geo_login_countries'] ) ) ), array_keys( $countries ) ) )
				: array();
			$login_page = ! empty( $_POST['edznet_geo_login_page'] ) ? 1 : 0;

			$check = EDZNET_Geo_Login_Guard::evaluate( EDZNET_Geo_Login_Guard::visitor_ip(), $login_mode, $login_countries );
			if ( $check['blocked'] && ! EDZNET_Geo_Login_Guard::unlocked() ) {
				$login_refused = $check;
			} else {
				update_option( 'edznet_geo_login_mode', $login_mode );
				update_option( 'edznet_geo_login_countries', $login_countries );
				update_option( 'edznet_geo_login_page', $login_page );
			}

			$blocked            = $selected;
			$blocked_continents = $selected_continents;
			$restrict_page      = $page;
			$ip_blocklist       = get_option( 'edznet_geo_ip_blocklist', array() );
			$ip_whitelist       = get_option( 'edznet_geo_ip_whitelist', array() );
		}
		$trusted_proxies = get_option( 'edznet_geo_trusted_proxies', array() );
		if ( ! is_array( $trusted_proxies ) ) {
			$trusted_proxies = array();
		}

		$blocking_on = (bool) get_option( 'edznet_geo_block_enabled', 0 );
		$has_rules   = $blocked || $blocked_continents || $ip_blocklist;

		$login_mode      = EDZNET_Geo_Login_Guard::mode();
		$login_countries = EDZNET_Geo_Login_Guard::allowed_countries();
		$login_page      = (bool) get_option( 'edznet_geo_login_page', 0 );
		$my_ip           = EDZNET_Geo_Login_Guard::visitor_ip();
		$my_check        = 'off' !== $login_mode ? EDZNET_Geo_Login_Guard::evaluate( $my_ip ) : null;
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'Blocking', 'IP, country and continent rules' ); ?>

			<?php if ( ! empty( $login_refused ) ) : ?>
				<div class="notice notice-error">
					<p>
						<strong>Login protection was not changed:</strong> it would block your own login
						(your IP <?php echo esc_html( $my_ip ); ?><?php echo $login_refused['country'] ? ' is in ' . esc_html( $login_refused['country'] ) : ''; ?>).
						Allow your country, or add your IP to the Whitelisted IPs below, then save again. The other blocking settings were saved.
					</p>
				</div>
			<?php elseif ( ! empty( $saved ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Blocking settings saved.</p></div>
			<?php endif; ?>
			<?php if ( EDZNET_Geo_Login_Guard::unlocked() ) : ?>
				<div class="notice notice-warning"><p>Login protection is switched off by <code>EDZNET_GEO_LOGIN_UNLOCK</code> in wp-config.php. Remove it to turn protection back on.</p></div>
			<?php endif; ?>

			<?php if ( ! $blocking_on ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php echo $has_rules ? 'You have blocking rules saved, but blocking is <strong>off</strong>, so they are not being enforced.' : 'Blocking is currently <strong>off</strong>.'; ?>
						Turn it on under <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>">Settings &rarr; Country Blocking</a>.
					</p>
				</div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'edznet_geo_blocking' ); ?>

				<div class="edznet-geo-card">
					<h2>Country &amp; continent blocking</h2>
					<p>Visitors are checked against the continent list first, then the country list. Logged-in administrators always bypass blocking.</p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="edznet_geo_restrict_page">Restricted Page URL</label></th>
							<td>
								<input type="text" id="edznet_geo_restrict_page" name="edznet_geo_restrict_page" value="<?php echo esc_attr( $restrict_page ); ?>" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/restricted' ) ); ?>" />
								<p class="description">Enter a full URL or leave blank to show a default "Access Restricted" message.</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Blocked Continents</th>
							<td class="edznet-geo-continents">
								<?php foreach ( $continents as $code => $name ) : ?>
									<label>
										<input type="checkbox" name="edznet_geo_blocked_continents[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $blocked_continents, true ) ); ?> />
										<?php echo esc_html( $name ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description">Visitors from these continents are blocked regardless of the country selection.</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Blocked Countries</th>
							<td>
								<div class="edznet-geo-country-tools">
									<label for="edznet-geo-country-search" class="screen-reader-text">Search countries</label>
									<input type="search" id="edznet-geo-country-search" placeholder="Search countries&hellip;" />
									<button type="button" class="button" id="edznet-geo-country-clear">Clear selection</button>
									<span class="description"><strong id="edznet-geo-country-count"><?php echo esc_html( count( $blocked ) ); ?></strong> selected</span>
								</div>
								<div class="countries-grid" id="edznet-geo-countries">
									<?php foreach ( $countries as $code => $name ) : ?>
										<label data-name="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>">
											<input type="checkbox" name="edznet_geo_blocked[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $blocked, true ) ); ?> />
											<?php echo esc_html( $name ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
					</table>
				</div>

				<div class="edznet-geo-card">
					<h2>Login protection</h2>
					<p>Country checks on logins: wp-login.php (including renamed login URLs), other login forms such as WooCommerce My Account, XML-RPC and application passwords. Separate from the country blocking above, which only covers the front end of the site. The country is only looked up when someone submits a login, so password-guessing bots use very few lookups.</p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">Protect logins</th>
							<td>
								<fieldset>
									<label><input type="radio" name="edznet_geo_login_mode" value="off" <?php checked( 'off', $login_mode ); ?> /> Off</label><br />
									<label><input type="radio" name="edznet_geo_login_mode" value="rules" <?php checked( 'rules', $login_mode ); ?> /> Use the blocked continents and countries above</label><br />
									<label><input type="radio" name="edznet_geo_login_mode" value="allow" <?php checked( 'allow', $login_mode ); ?> /> Only allow logins from the countries below <span class="description">(recommended: stops nearly all password guessing from abroad)</span></label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row">Countries that can log in</th>
							<td>
								<div class="edznet-geo-country-tools">
									<label for="edznet-geo-login-country-search" class="screen-reader-text">Search countries</label>
									<input type="search" id="edznet-geo-login-country-search" placeholder="Search countries&hellip;" />
									<button type="button" class="button" id="edznet-geo-login-country-clear">Clear selection</button>
									<span class="description"><strong id="edznet-geo-login-country-count"><?php echo esc_html( count( $login_countries ) ); ?></strong> selected</span>
								</div>
								<div class="countries-grid" id="edznet-geo-login-countries">
									<?php foreach ( $countries as $code => $name ) : ?>
										<label data-name="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>">
											<input type="checkbox" name="edznet_geo_login_countries[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $login_countries, true ) ); ?> />
											<?php echo esc_html( $name ); ?>
										</label>
									<?php endforeach; ?>
								</div>
								<p class="description">Only used with &ldquo;Only allow logins from the countries below&rdquo;. If none are ticked, nobody is blocked.</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Login page</th>
							<td>
								<label><input type="checkbox" name="edznet_geo_login_page" value="1" <?php checked( $login_page ); ?> /> Also refuse the login, lost-password and registration pages to visitors who can't log in</label>
								<p class="description">Stops bots before they reach the form, but every new visitor to the login page then uses a lookup.</p>
							</td>
						</tr>
						<tr>
							<th scope="row">You</th>
							<td>
								<p>
									Your IP: <code><?php echo esc_html( $my_ip ); ?></code>
									<?php if ( $my_check ) : ?>
										<?php echo $my_check['country'] ? '&middot; ' . esc_html( $my_check['country'] ) : ''; ?>
										&middot; <?php echo $my_check['blocked'] ? '<strong class="edznet-geo-status-bad">would be blocked</strong>' : '<strong class="edznet-geo-status-good">can log in</strong>'; ?>
									<?php endif; ?>
								</p>
								<p class="description">
									Whitelisted IPs can always log in, and if the lookup fails the login is allowed. If you are ever locked out, add
									<code>define( 'EDZNET_GEO_LOGIN_UNLOCK', true );</code> to wp-config.php.
								</p>
							</td>
						</tr>
					</table>
				</div>

				<div class="edznet-geo-card">
					<h2>IP rules</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="edznet_geo_ip_blocklist">Blocked IPs</label></th>
							<td>
								<textarea id="edznet_geo_ip_blocklist" name="edznet_geo_ip_blocklist" rows="6" class="large-text edznet-geo-iplist"><?php echo esc_textarea( implode( "\n", $ip_blocklist ) ); ?></textarea>
								<p class="description">One IP or CIDR range (e.g. <code>192.168.1.0/24</code>) per line. Blocked regardless of country.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_ip_whitelist">Whitelisted IPs</label></th>
							<td>
								<textarea id="edznet_geo_ip_whitelist" name="edznet_geo_ip_whitelist" rows="6" class="large-text edznet-geo-iplist"><?php echo esc_textarea( implode( "\n", $ip_whitelist ) ); ?></textarea>
								<p class="description">One IP or CIDR range (e.g. <code>10.0.0.0/8</code>) per line. Always allowed through, even if on the blocklist or in a blocked country/continent.</p>
								<?php
								$guard_allow = EDZNET_Geo_Blocker::guard_allowlist();
								if ( $guard_allow ) :
									?>
									<p class="description">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %d: number of addresses or ranges. */
												_n( 'Also allowed: %d address or range from EDZNET Security Guard\'s "Never lock out" list (edit it on EDZNET Guard > Firewall).', 'Also allowed: %d addresses and ranges from EDZNET Security Guard\'s "Never lock out" list (edit it on EDZNET Guard > Firewall).', count( $guard_allow ), 'edznet-geolocation' ),
												count( $guard_allow )
											)
										);
										?>
										<code><?php echo esc_html( implode( ', ', array_slice( $guard_allow, 0, 10 ) ) . ( count( $guard_allow ) > 10 ? ', ...' : '' ) ); ?></code>
									</p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="edznet_geo_trusted_proxies">Trusted proxies</label></th>
							<td>
								<textarea id="edznet_geo_trusted_proxies" name="edznet_geo_trusted_proxies" rows="3" class="large-text edznet-geo-iplist"><?php echo esc_textarea( implode( "\n", $trusted_proxies ) ); ?></textarea>
								<p class="description">Only needed if your site sits behind a proxy, load balancer or CDN other than Cloudflare. Visitor IPs are taken from forwarding headers (X-Forwarded-For, X-Real-IP) only when the request comes from Cloudflare, your own server, or an address listed here, so those headers can&rsquo;t be faked to get round blocking. One IP or CIDR range per line. If every visitor shows the same IP in the Visitor Log, add that IP here.</p>
							</td>
						</tr>
					</table>
				</div>

				<p class="submit">
					<button type="submit" name="edznet_geo_save_blocking" class="button button-primary">Save Blocking</button>
				</p>
			</form>
		</div>
		<?php
	}

	public function render_debug() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled = EDZNET_Geo_Debug::is_enabled();
		$entries = array_reverse( EDZNET_Geo_Debug::get_entries() );
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'Debug Log', 'Newest entries first' ); ?>

			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning"><p>Debug logging is currently off. Enable "Debug Logging" on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>">Settings</a> page to start capturing entries here.</p></div>
			<?php endif; ?>

			<div class="edznet-geo-card">
				<div class="edznet-geo-card-head">
					<h2><?php echo esc_html( number_format_i18n( count( $entries ) ) ); ?> entries</h2>
					<div class="edznet-geo-actions">
						<button type="button" id="edznet-geo-refresh-debug-log" class="button">Refresh</button>
						<button type="button" id="edznet-geo-clear-debug-log" class="button button-link-delete">Clear Debug Log</button>
					</div>
				</div>
				<pre class="edznet-geo-debug-log"><?php echo empty( $entries ) ? 'No debug entries yet.' : esc_html( implode( "\n", $entries ) ); ?></pre>
			</div>
		</div>
		<?php
	}

	public function render_help() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap edznet-geo-wrap">
			<?php $this->render_header( 'Help &amp; Usage', 'Shortcodes, logging, blocking and troubleshooting' ); ?>

			<div class="edznet-geo-help-grid">

			<div class="edznet-geo-card">
				<h2>Shortcode</h2>
				<p>Place <code>[edznet_geo]</code> in any post, page, or widget to display the current visitor's location. You can also use the <strong>EDZNET Geo Gutenberg block</strong> (search for "EDZNET Geo" in the block inserter) or the <strong>EDZNET Geolocation widget</strong> (Appearance → Widgets).</p>

				<p><strong>Attributes:</strong></p>
				<table class="widefat striped">
					<thead><tr><th>Attribute</th><th>Default</th><th>Description</th></tr></thead>
					<tbody>
						<tr><td><code>fields</code></td><td><code>flag,country,city,region,isp,timezone,currency</code></td><td>Comma-separated list of fields to display, in order.</td></tr>
						<tr><td><code>class</code></td><td><em>(none)</em></td><td>Extra CSS class added to the wrapping <code>&lt;div&gt;</code> for custom styling.</td></tr>
					</tbody>
				</table>

				<p><strong>Available fields:</strong> <code>flag</code>, <code>country</code>, <code>city</code>, <code>region</code>, <code>isp</code>, <code>timezone</code>, <code>currency</code>. A field is silently omitted if the API didn't return a value for it.</p>

				<p><strong>Examples</strong></p>
				<p><code>[edznet_geo fields="flag,country"]</code> — just the flag and country name.</p>
				<p><code>[edznet_geo fields="flag,country,city,region,isp,timezone,currency" class="my-geo-box"]</code> — everything, with a custom class.</p>

				<p class="description">The shortcode only renders anything if an API key is configured. Each unique visitor IP is cached for 30 days, so repeat visitors don't count against your usage. Visitor country is also cached in the browser's localStorage (24h TTL) so geo-content shortcodes display instantly on repeat page views without an AJAX call.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Geo-Content Shortcodes</h2>
				<p>Conditionally show or hide content based on the visitor's country. These work with AJAX and survive full-page caching.</p>

				<p><strong><code>[edznet_geo_show]</code></strong> — content is hidden by default, revealed if the visitor's country matches.</p>
				<table class="widefat striped">
					<thead><tr><th>Attribute</th><th>Required</th><th>Description</th></tr></thead>
					<tbody>
						<tr><td><code>country</code></td><td>Yes</td><td>Comma-separated country codes to show content for. <code>country="US,CA"</code></td></tr>
					</tbody>
				</table>
				<p><code>[edznet_geo_show country="US,CA"]Special offer for North America![/edznet_geo_show]</code></p>

				<p><strong><code>[edznet_geo_hide]</code></strong> — content is visible by default, hidden if the visitor's country matches.</p>
				<table class="widefat striped">
					<thead><tr><th>Attribute</th><th>Required</th><th>Description</th></tr></thead>
					<tbody>
						<tr><td><code>country</code></td><td>Yes</td><td>Comma-separated country codes to hide content from. <code>country="RU,CN"</code></td></tr>
					</tbody>
				</table>
				<p><code>[edznet_geo_hide country="RU,CN"]This content is restricted in certain regions.[/edznet_geo_hide]</code></p>

				<p class="description">These shortcodes only work when an API key is configured. If the API lookup fails, <code>[edznet_geo_show]</code> stays hidden and <code>[edznet_geo_hide]</code> stays visible. Inside these shortcodes you can use other shortcodes, HTML, or plain text.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Page Builders</h2>
				<p><strong>Elementor:</strong> add the <strong>EDZNET Geo</strong> widget to show the visitor's location. To show or hide any widget, container, section or column by country, open its Advanced tab and use <strong>EDZNET Geo visibility</strong>.</p>
				<p><strong>Divi:</strong> add the <strong>EDZNET Geo</strong> module, or <strong>EDZNET Geo Content</strong> for text that only shows in (or is hidden in) the countries you choose.</p>
				<p><strong>Any builder or block:</strong> add a CSS class to a section, row, column, module or block:</p>
				<ul style="list-style:disc;padding-left:20px">
					<li><code>edznet-geo-show-za</code> — only visible to visitors in South Africa</li>
					<li><code>edznet-geo-show-gb-ie</code> — only visible in the UK and Ireland (join two-letter codes with <code>-</code>)</li>
					<li><code>edznet-geo-hide-us-ca</code> — hidden from visitors in the US and Canada</li>
				</ul>
				<p class="description">The country is checked in the visitor's browser, so this works with page caching, and everything stays visible while you edit. Each visitor uses one lookup, kept in their browser for a day.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Visitor Logging</h2>
				<p>Recorded automatically on three events — there's nothing to place on a page:</p>
				<ul class="edznet-geo-list">
					<li>A comment is submitted</li>
					<li>A user logs in (via the standard login form)</li>
					<li>A new user registers</li>
				</ul>
				<p>Just browsing the site does not create a log entry — there's no generic "page view" tracking.</p>
				<p>To avoid flooding the log, a new row is only added if the visitor's IP has changed since their last logged entry for that same action. Repeat logins from the same IP won't create duplicate rows.</p>
				<p>Toggle this feature under <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>">Settings → Logging</a>. View entries under <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-log' ) ); ?>">Visitor Log</a>. Each row has a "Block IP" link to instantly add that visitor's IP to the blocklist.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Comment Moderation</h2>
				<p>Country flags appear only in the admin <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-log' ) ); ?>">Visitor Log</a>, next to each logged IP — never on your site's front-end comments.</p>
				<p>On the <a href="<?php echo esc_url( admin_url( 'edit-comments.php' ) ); ?>">Comments</a> screen, every comment row gets a <strong>Block IP</strong> action — click it to instantly add that commenter's IP to the blocklist without leaving the page. A second click unblocks.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Blocking</h2>
				<p><strong>Off by default.</strong> Enable it under <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>">Settings → Country Blocking</a>, then configure rules on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-blocking' ) ); ?>">Blocking</a> page.</p>
				<p>Four layers are checked in order:</p>
				<ol class="edznet-geo-list">
					<li><strong>IP Whitelist</strong> — if the visitor's IP is whitelisted, all blocking is bypassed. Supports individual IPs and CIDR ranges.</li>
					<li><strong>IP Blocklist</strong> — individual IP addresses or CIDR ranges can be blocked, either by entering them on the Blocking page or by clicking "Block IP" from the visitor log.</li>
					<li><strong>Continent Blocking</strong> — visitors from selected continents are blocked.</li>
					<li><strong>Country Blocking</strong> — visitors from selected countries are redirected to your chosen page, or shown a default "Access Restricted" message.</li>
					<li><strong>Login Protection</strong> — only allow logins from chosen countries, or apply the country blocks to logins (wp-login.php, other login forms, XML-RPC, application passwords). Locked out? Add <code>define( 'EDZNET_GEO_LOGIN_UNLOCK', true );</code> to wp-config.php.</li>
				</ol>
				<p>Logged-in users with the <code>manage_options</code> capability (admins) always bypass all blocking, so you can't lock yourself out while testing.</p>
			</div>

			<div class="edznet-geo-card">
				<h2>Troubleshooting</h2>
				<p>If lookups aren't happening where you expect them to, turn on <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-settings' ) ); ?>">Settings → Debug Logging</a> and reproduce the action. The <a href="<?php echo esc_url( admin_url( 'admin.php?page=edznet-geo-debug' ) ); ?>">Debug Log</a> page traces every hook fire, IP resolution, API call, and database insert — it'll show exactly where the process stops. Turn it back off once you're done, as it adds overhead to every request.</p>
			</div>
			</div>
		</div>
		<?php
	}

	public function ajax_clear_debug_log() {
		check_ajax_referer( 'edznet_geo_clear_debug_log', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		EDZNET_Geo_Debug::clear();

		wp_send_json_success( array( 'message' => 'Debug log cleared.' ) );
	}

	public function ajax_block_ip() {
		check_ajax_referer( 'edznet_geo_manage_ips', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.', 403 );
		}

		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			wp_send_json_error( 'Invalid IP address.' );
		}
		$blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		if ( ! is_array( $blocklist ) ) {
			$blocklist = array();
		}
		if ( ! in_array( $ip, $blocklist, true ) ) {
			$blocklist[] = $ip;
			update_option( 'edznet_geo_ip_blocklist', $blocklist );
		}
		wp_send_json_success();
	}

	public function ajax_unblock_ip() {
		check_ajax_referer( 'edznet_geo_manage_ips', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.', 403 );
		}

		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			wp_send_json_error( 'Invalid IP address.' );
		}
		$blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		if ( ! is_array( $blocklist ) ) {
			$blocklist = array();
		}
		$blocklist = array_values( array_filter( $blocklist, function( $b ) use ( $ip ) {
			return $b !== $ip;
		} ) );
		update_option( 'edznet_geo_ip_blocklist', $blocklist );
		wp_send_json_success();
	}

	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Access denied.' );
		}
		check_admin_referer( 'edznet_geo_export_csv' );

		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'edznet_geo_log' );

		$filter = isset( $_GET['action_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['action_filter'] ) ) : '';
		$where  = '';
		if ( ! empty( $filter ) ) {
			$where = $wpdb->prepare( ' WHERE action = %s', $filter );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is derived from $wpdb->prefix and $where is already the output of $wpdb->prepare().
		$rows = $wpdb->get_results( "SELECT * FROM $table $where ORDER BY created_at DESC", ARRAY_A );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=edznet-geo-log.csv' );

		$fh = fopen( 'php://output', 'w' );
		fputcsv( $fh, array( 'ID', 'IP', 'Country', 'Country Code', 'City', 'Region', 'ISP', 'Latitude', 'Longitude', 'Continent', 'Action', 'User ID', 'Created At' ) );
		foreach ( $rows as $row ) {
			fputcsv( $fh, array(
				$row['id'],
				$row['ip'],
				$row['country'],
				$row['country_code'],
				$row['city'],
				$row['region'],
				$row['isp'],
				$row['lat'],
				$row['lon'],
				$row['continent'] ?? '',
				$row['action'],
				$row['user_id'],
				$row['created_at'],
			) );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming to the php://output wrapper for a file download, not a filesystem operation.
		exit;
	}
}
