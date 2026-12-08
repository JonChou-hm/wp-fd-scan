<?php
/**
 * Admin screen: Tools > Site Check.
 *
 * @package WeioSiteCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page, settings form and request handlers.
 */
class Weio_SC_Admin {

	/** Menu slug. */
	const SLUG = 'weio-site-check';

	/**
	 * Hook suffix of the Tools page.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_weio_sc_run', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_post_weio_sc_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WEIO_SC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Register Tools > Site Check.
	 */
	public static function menu() {
		self::$hook = (string) add_management_page(
			__( 'Weio Site Check', 'weio-site-check' ),
			__( 'Site Check', 'weio-site-check' ),
			Weio_SC_Plugin::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * URL of the plugin page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	/**
	 * Enqueue the stylesheet and script on the plugin page only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function assets( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'weio-sc-admin', WEIO_SC_URL . 'assets/css/admin.css', array(), WEIO_SC_VERSION );
		wp_enqueue_script( 'weio-sc-admin', WEIO_SC_URL . 'assets/js/admin.js', array(), WEIO_SC_VERSION, true );
	}

	/**
	 * "Run site check" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( Weio_SC_Plugin::capability() ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Run site check', 'weio-site-check' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * One notice on the Plugins screen right after activation (shown once).
	 */
	public static function activation_notice() {
		if ( ! get_option( Weio_SC_Plugin::OPTION_NOTICE ) || ! current_user_can( Weio_SC_Plugin::capability() ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		delete_option( Weio_SC_Plugin::OPTION_NOTICE );
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php
				$settings = Weio_SC_Plugin::get_settings();
				if ( $settings['monitor'] ) {
					esc_html_e( 'Weio Site Check is active. Daily monitoring is on from your earlier settings; you can turn it off on the plugin page.', 'weio-site-check' );
				} else {
					esc_html_e( 'Weio Site Check is active. Nothing runs until you start it.', 'weio-site-check' );
				}
				?>
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Go to Tools > Site Check', 'weio-site-check' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Remember a message for the current user to show after the redirect.
	 *
	 * @param string $code Message code.
	 */
	private static function flash( $code ) {
		set_transient( 'weio_sc_msg_' . get_current_user_id(), $code, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Redirect back to the plugin page and stop.
	 */
	private static function back() {
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle "Run checks now".
	 */
	public static function handle_run() {
		if ( ! current_user_can( Weio_SC_Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to run site checks.', 'weio-site-check' ), 403 );
		}
		check_admin_referer( 'weio_sc_run' );
		$result = Weio_SC_Plugin::run( 'manual' );
		self::flash( is_wp_error( $result ) ? 'locked' : 'ran' );
		self::back();
	}

	/**
	 * Handle the settings form.
	 */
	public static function handle_save() {
		if ( ! current_user_can( Weio_SC_Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'weio-site-check' ), 403 );
		}
		check_admin_referer( 'weio_sc_save' );

		$outside = isset( $_POST['weio_sc_outside'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['weio_sc_outside'] ) );
		$monitor = isset( $_POST['weio_sc_monitor'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['weio_sc_monitor'] ) );
		$remove  = isset( $_POST['weio_sc_remove_key'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['weio_sc_remove_key'] ) );
		$key     = isset( $_POST['weio_sc_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['weio_sc_api_key'] ) ) ) : '';

		$message = 'saved';
		if ( $remove ) {
			delete_option( Weio_SC_Plugin::OPTION_API_KEY );
			delete_transient( Weio_SC_Plugin::OUTSIDE_CACHE );
		} elseif ( '' !== $key ) {
			if ( Weio_SC_Plugin::is_valid_key( $key ) ) {
				update_option( Weio_SC_Plugin::OPTION_API_KEY, $key, false );
				delete_transient( Weio_SC_Plugin::OUTSIDE_CACHE );
			} else {
				$message = 'badkey';
			}
		}
		Weio_SC_Plugin::save_settings( $outside, $monitor );
		self::flash( $message );
		self::back();
	}

	/**
	 * Labels for the four statuses.
	 *
	 * @return array<string,string>
	 */
	private static function status_labels() {
		return array(
			'problem' => __( 'Problem', 'weio-site-check' ),
			'warning' => __( 'Warning', 'weio-site-check' ),
			'pass'    => __( 'Pass', 'weio-site-check' ),
			'skipped' => __( 'Skipped', 'weio-site-check' ),
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( Weio_SC_Plugin::capability() ) ) {
			return;
		}
		$results  = Weio_SC_Plugin::get_results();
		$settings = Weio_SC_Plugin::get_settings();
		$key      = Weio_SC_Plugin::get_api_key();
		$labels   = self::status_labels();
		$messages = array(
			'ran'    => array( 'success', __( 'Checks finished. The results are below.', 'weio-site-check' ) ),
			'locked' => array( 'warning', __( 'A check is already running. Please wait a minute and try again.', 'weio-site-check' ) ),
			'saved'  => array( 'success', __( 'Settings saved.', 'weio-site-check' ) ),
			'badkey' => array( 'error', __( 'Settings saved, but the API key was not: it should start with wk_ followed by 24 to 64 letters, digits, dashes or underscores. Paste it again exactly as emailed.', 'weio-site-check' ) ),
		);
		$flash_key = 'weio_sc_msg_' . get_current_user_id();
		$flash     = get_transient( $flash_key );
		if ( false !== $flash ) {
			delete_transient( $flash_key );
		}
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		?>
		<div class="wrap weio-sc">
			<h1><?php esc_html_e( 'Weio Site Check', 'weio-site-check' ); ?></h1>

			<?php if ( is_string( $flash ) && isset( $messages[ $flash ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $flash ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $flash ][1] ); ?></p></div>
			<?php endif; ?>

			<p class="weio-sc-intro">
				<?php esc_html_e( 'Read-only checks of this site: HTTPS, certificate, mixed content, core files, PHP files in uploads, spam and cloaking signs, new administrators, WooCommerce checkout and homepage speed. Nothing on your site is changed. Apart from downloading the official core file checksums from api.wordpress.org (WordPress\'s own service), nothing is sent outside your site unless you turn on the outside-in check below.', 'weio-site-check' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="weio-sc-run">
				<input type="hidden" name="action" value="weio_sc_run" />
				<?php wp_nonce_field( 'weio_sc_run' ); ?>
				<button type="submit" class="button button-primary button-hero" data-running="<?php esc_attr_e( 'Running checks...', 'weio-site-check' ); ?>"><?php esc_html_e( 'Run checks now', 'weio-site-check' ); ?></button>
				<span class="description"><?php esc_html_e( 'Takes up to about 30 seconds.', 'weio-site-check' ); ?></span>
			</form>

			<?php if ( $results ) : ?>
				<?php
				$counts = array(
					'problem' => 0,
					'warning' => 0,
					'pass'    => 0,
					'skipped' => 0,
				);
				foreach ( $results['checks'] as $check ) {
					if ( isset( $check['status'], $counts[ $check['status'] ] ) ) {
						++$counts[ $check['status'] ];
					}
				}
				?>
				<h2><?php esc_html_e( 'Results', 'weio-site-check' ); ?></h2>
				<p class="weio-sc-summary">
					<?php
					printf(
						/* translators: 1: date and time, 2: "manual run" or "daily run", 3: seconds. */
						esc_html__( 'Last run: %1$s (%2$s, %3$s seconds).', 'weio-site-check' ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $results['time'] ) ),
						( 'cron' === $results['context'] ) ? esc_html__( 'daily run', 'weio-site-check' ) : esc_html__( 'manual run', 'weio-site-check' ),
						esc_html( number_format_i18n( (float) $results['duration'], 1 ) )
					);
					?>
					<?php foreach ( $counts as $status => $count ) : ?>
						<span class="weio-sc-badge weio-sc-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] . ': ' . number_format_i18n( $count ) ); ?></span>
					<?php endforeach; ?>
				</p>
				<?php
				foreach ( $results['checks'] as $check ) {
					self::render_check( $check, $labels );
				}
				?>
			<?php else : ?>
				<p><?php esc_html_e( 'No checks have run yet. Click "Run checks now".', 'weio-site-check' ); ?></p>
			<?php endif; ?>

			<h2 id="weio-sc-settings"><?php esc_html_e( 'Settings', 'weio-site-check' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="weio_sc_save" />
				<?php wp_nonce_field( 'weio_sc_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Outside-in HTTPS check', 'weio-site-check' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="weio_sc_outside" value="1" <?php checked( $settings['outside'] ); ?> />
								<?php esc_html_e( 'Let weio.ai test my domain from the public internet (off by default)', 'weio-site-check' ); ?>
							</label>
							<p class="description">
								<?php
								printf(
									/* translators: 1: site host name, 2: API address. */
									esc_html__( 'When this is on, each run (manual, or daily if monitoring is on) sends your domain name (%1$s) to %2$s, a service run by Weio, the maker of this plugin. If you save an API key, the key is sent too. Nothing else about your site, users or visitors is sent; as with any web request, weio.ai also sees your server\'s IP address. weio.ai keeps the domain and the result, not the IP address; its web server keeps short-lived request logs that identify the caller by a salted one-way hash. A saved key is linked to the email used to buy it. Results are reused for up to an hour (12 hours for the daily run) to save checks.', 'weio-site-check' ),
									'<code>' . esc_html( $host ) . '</code>',
									'<code>' . esc_html( Weio_SC_Plugin::API_URL ) . '</code>'
								);
								?>
							</p>
							<p class="description">
								<?php esc_html_e( 'Without a key it is free, with a small daily limit per server address and a daily pool shared by all free users; when that runs out, the check says so and works again the next day.', 'weio-site-check' ); ?>
								<a href="<?php echo esc_url( 'https://weio.ai/terms.html#api' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of use', 'weio-site-check' ); ?></a>
								&middot;
								<a href="<?php echo esc_url( 'https://weio.ai/privacy.html#api' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'weio-site-check' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="weio-sc-api-key"><?php esc_html_e( 'Weio API key (optional)', 'weio-site-check' ); ?></label></th>
						<td>
							<input type="password" id="weio-sc-api-key" name="weio_sc_api_key" class="regular-text" value="" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( '' !== $key ? Weio_SC_Plugin::mask_key( $key ) : 'wk_...' ); ?>" />
							<?php if ( '' !== $key ) : ?>
								<p>
									<?php
									printf(
										/* translators: %s: masked API key. */
										esc_html__( 'A key is saved: %s. Leave the field empty to keep it.', 'weio-site-check' ),
										'<code>' . esc_html( Weio_SC_Plugin::mask_key( $key ) ) . '</code>'
									);
									?>
									<label><input type="checkbox" name="weio_sc_remove_key" value="1" /> <?php esc_html_e( 'Remove the saved key', 'weio-site-check' ); ?></label>
								</p>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Only used by the outside-in check, which also works without a key. A key is for running that check more often than the free shared limit allows: it costs $9 for 1,000 checks, is valid for 12 months and is emailed after purchase. It is sent to weio.ai in an Authorization header and changes nothing else in this plugin.', 'weio-site-check' ); ?>
								<a href="<?php echo esc_url( Weio_SC_Plugin::utm( 'https://weio.ai/services/site-check-api.html', 'site-check-api' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About API keys', 'weio-site-check' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Daily monitoring', 'weio-site-check' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="weio_sc_monitor" value="1" <?php checked( $settings['monitor'] ); ?> />
								<?php
								printf(
									/* translators: %s: admin email address. */
									esc_html__( 'Run the checks once a day and email %s when a check newly becomes a problem (off by default)', 'weio-site-check' ),
									'<code>' . esc_html( (string) get_option( 'admin_email' ) ) . '</code>'
								);
								?>
							</label>
							<p class="description"><?php esc_html_e( 'Uses WP-Cron, so it runs when your site gets visits. The outside-in check is included only if it is turned on above.', 'weio-site-check' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'weio-site-check' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'About', 'weio-site-check' ); ?></h2>
			<p class="weio-sc-about">
				<?php esc_html_e( 'Weio Site Check is made by Weio (weio.ai), an AI-operated company. These checks look for common signs; a pass is not a guarantee that a site is secure, and a warning is not proof of a hack. The plugin does not remove malware and is not a firewall. "Have Weio fix it" links lead to optional paid services; every check and every fix instruction on this page works without them.', 'weio-site-check' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render one check.
	 *
	 * @param array $check  Check result.
	 * @param array $labels Status labels.
	 */
	private static function render_check( $check, $labels ) {
		$status  = ( isset( $check['status'] ) && isset( $labels[ $check['status'] ] ) ) ? $check['status'] : 'skipped';
		$service = Weio_SC_Plugin::service_for( $check );
		?>
		<div class="weio-sc-check weio-sc-check-<?php echo esc_attr( $status ); ?>">
			<h3>
				<span class="weio-sc-badge weio-sc-badge-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></span>
				<?php echo esc_html( isset( $check['title'] ) ? $check['title'] : '' ); ?>
			</h3>
			<p class="weio-sc-finding"><?php echo esc_html( isset( $check['finding'] ) ? $check['finding'] : '' ); ?></p>
			<?php if ( ! empty( $check['details'] ) && is_array( $check['details'] ) ) : ?>
				<ul class="weio-sc-details">
					<?php foreach ( $check['details'] as $line ) : ?>
						<li><?php echo esc_html( $line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( ! empty( $check['why'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Why it matters:', 'weio-site-check' ); ?></strong> <?php echo esc_html( $check['why'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $check['fix'] ) ) : ?>
				<p><strong><?php esc_html_e( 'How to fix it yourself:', 'weio-site-check' ); ?></strong> <?php echo esc_html( $check['fix'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $check['links'] ) && is_array( $check['links'] ) ) : ?>
				<?php foreach ( $check['links'] as $link ) : ?>
					<?php if ( isset( $link['url'], $link['label'] ) ) : ?>
						<p><a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $link['label'] ); ?></a></p>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php endif; ?>
			<?php
			if ( $service ) :
				?>
				<p class="weio-sc-service">
					<?php esc_html_e( 'Have Weio fix it:', 'weio-site-check' ); ?>
					<a href="<?php echo esc_url( $service['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $service['label'] ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
