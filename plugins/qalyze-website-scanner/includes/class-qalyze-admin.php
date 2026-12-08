<?php
/**
 * Settings screen (its own top-level Qalyze Scanner menu) for the API key and manual scan.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the settings page where the site owner pastes their API key to
 * unlock premium features, and handles the manual "scan now" action.
 */
class Qalyze_Admin {

	/**
	 * Hook suffix returned by add_menu_page(), used by enqueue_assets() to only
	 * load the plugin's stylesheet on this specific screen (and the dashboard).
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Registers WordPress admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_activation_redirect' ) );
		add_action( 'admin_post_qalyze_manual_scan', array( __CLASS__, 'handle_manual_scan' ) );
	}

	/**
	 * Loads the plugin's admin stylesheet, but only on its own settings page and the
	 * Dashboard (where the widget lives), not on every wp-admin screen.
	 *
	 * @param string $hook_suffix The current admin page, as passed by WordPress.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'index.php' !== $hook_suffix && self::$hook_suffix !== $hook_suffix ) {
			return;
		}
		Qalyze_Render::enqueue_styles();
		Qalyze_Render::enqueue_scripts();
	}

	/**
	 * Flags that the plugin was just activated, so maybe_activation_redirect() can
	 * send the admin to the settings page on their very next request. Runs on
	 * register_activation_hook, so WP_Error handling isn't needed here.
	 *
	 * @return void
	 */
	public static function queue_activation_redirect() {
		// Bulk-activation (Plugins screen "Select bulk action > Activate" on multiple
		// plugins at once) shouldn't redirect — there'd be no single sensible target.
		if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		set_transient( 'qalyze_activation_redirect', true, 30 );
	}

	/**
	 * Performs the one-time post-activation redirect to Settings > Qalyze Scanner.
	 *
	 * @return void
	 */
	public static function maybe_activation_redirect() {
		if ( ! get_transient( 'qalyze_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'qalyze_activation_redirect' );

		// Never redirect during AJAX, cron, REST, network-admin screens, or for users
		// who can't even see the settings page — this is a single-site convenience,
		// not something that should ever interrupt an automated request.
		if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=qalyze-scanner&qalyze_welcome=1' ) );
		exit;
	}

	/**
	 * Adds the plugin's own top-level admin menu item, rather than tucking it away
	 * as a Settings submenu, since the dashboard widget already gives it presence, and
	 * a scan report is the kind of thing a site owner wants to check often, not a
	 * one-off setting to configure once and forget.
	 *
	 * @return void
	 */
	public static function add_settings_page() {
		self::$hook_suffix = add_menu_page(
			__( 'Qalyze Scanner', 'qalyze-website-scanner' ),
			__( 'Qalyze Scanner', 'qalyze-website-scanner' ),
			'manage_options',
			'qalyze-scanner',
			array( __CLASS__, 'render_settings_page' ),
			self::menu_icon_data_uri(),
			100
		);
	}

	/**
	 * Builds a data: URI for the admin menu icon.
	 *
	 * A plain image URL only gets sized correctly because wp-admin's own CSS forces
	 * a 20x20 <img>, which isn't reliable across every admin theme/color-scheme
	 * setup, and was confirmed broken (a hugely oversized, clipped icon bleeding into
	 * neighbouring menu rows) on a real install. Wrapping the same bitmap in a
	 * minimal SVG and passing it as a data:image/svg+xml URI instead makes WordPress
	 * take its dedicated SVG icon code path, which sizes the icon itself via
	 * background-size in CSS rather than trusting an <img> tag's rendered size, and
	 * is what WordPress core documents as the reliable way to set a custom menu icon.
	 *
	 * @return string A data:image/svg+xml;base64,... URI, or the 'dashicons-search'
	 *                fallback if the bundled icon file is somehow missing.
	 */
	private static function menu_icon_data_uri() {
		$png_path = QALYZE_SCANNER_PLUGIN_DIR . 'assets/menu-icon.png';
		if ( ! file_exists( $png_path ) ) {
			return 'dashicons-search';
		}
		$png_base64 = base64_encode( (string) file_get_contents( $png_path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$svg        = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20">'
			. '<image width="20" height="20" href="data:image/png;base64,' . $png_base64 . '"/>'
			. '</svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Handles the settings form submission (API key save + verification).
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! isset( $_POST['qalyze_settings_nonce'] ) ) {
			return;
		}
		if ( ! check_admin_referer( 'qalyze_save_settings', 'qalyze_settings_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_key = isset( $_POST['qalyze_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['qalyze_api_key'] ) ) : '';
		update_option( 'qalyze_api_key', $api_key );

		// Checkboxes are absent from $_POST entirely when unchecked — presence alone
		// is the signal, there's nothing to sanitize.
		update_option( 'qalyze_email_digest_enabled', isset( $_POST['qalyze_email_digest_enabled'] ) );
		update_option( 'qalyze_auto_scan_enabled', isset( $_POST['qalyze_auto_scan_enabled'] ) );

		$country = isset( $_POST['qalyze_country'] ) ? sanitize_text_field( wp_unslash( $_POST['qalyze_country'] ) ) : 'DE';
		update_option( 'qalyze_country', in_array( $country, array( 'DE', 'AT', 'CH', 'HU', 'EU' ), true ) ? $country : 'DE' );

		$language = isset( $_POST['qalyze_language'] ) ? sanitize_text_field( wp_unslash( $_POST['qalyze_language'] ) ) : 'auto';
		update_option( 'qalyze_language', in_array( $language, array( 'auto', 'de', 'en', 'hu' ), true ) ? $language : 'auto' );

		$verify = Qalyze_Api::verify_key( $api_key );

		// A WP_Error here means the request to qalyze.de itself failed (DNS, timeout,
		// qalyze.de temporarily down), so it says nothing about whether the key is
		// actually valid. Treating that the same as an explicit "invalid key" response
		// (the previous behaviour) would silently downgrade a genuinely premium site to
		// free tier, and wipe its agency branding, just because of a momentary network
		// blip during save. So on a connectivity failure, leave qalyze_is_premium and
		// the branding option untouched and tell the admin to retry, instead of acting
		// on an answer the server never actually gave.
		if ( is_wp_error( $verify ) ) {
			add_settings_error(
				'qalyze_scanner',
				'qalyze_settings_saved',
				__( 'Your API key was saved, but Qalyze could not be reached to verify it right now. Your previous premium status was kept; please save again in a moment to confirm it.', 'qalyze-website-scanner' ),
				'warning'
			);
			return;
		}

		$is_valid = is_array( $verify ) && ! empty( $verify['valid'] );
		update_option( 'qalyze_is_premium', $is_valid );
		Qalyze_Branding::save_from_verify( $verify );

		add_settings_error(
			'qalyze_scanner',
			'qalyze_settings_saved',
			$is_valid
				? __( 'API key saved. Premium features are now active.', 'qalyze-website-scanner' )
				: ( empty( $api_key )
					? __( 'API key removed. Running in free mode.', 'qalyze-website-scanner' )
					: __( 'That API key could not be verified. Please check it and try again.', 'qalyze-website-scanner' ) ),
			$is_valid || empty( $api_key ) ? 'success' : 'error'
		);
	}

	/**
	 * Handles the "Scan now" button, triggered via admin-post.php.
	 *
	 * @return void
	 */
	public static function handle_manual_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'qalyze-website-scanner' ) );
		}
		check_admin_referer( 'qalyze_manual_scan' );

		$result = Qalyze_Api::trigger_scan();
		if ( ! is_wp_error( $result ) ) {
			update_option( 'qalyze_last_scan_triggered', time() );
			update_option( 'qalyze_scan_id', sanitize_text_field( $result['scanId'] ) );
		}

		wp_safe_redirect( add_query_arg( 'qalyze_scanned', '1', admin_url( 'admin.php?page=qalyze-scanner' ) ) );
		exit;
	}

	/**
	 * Renders the settings page markup.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_key           = get_option( 'qalyze_api_key', '' );
		$is_premium        = (bool) get_option( 'qalyze_is_premium', false );
		$scan_id           = get_option( 'qalyze_scan_id', '' );
		$digest_enabled    = (bool) get_option( 'qalyze_email_digest_enabled', false );
		$auto_scan_enabled = (bool) get_option( 'qalyze_auto_scan_enabled', false );
		$country           = get_option( 'qalyze_country', 'DE' );
		$language          = get_option( 'qalyze_language', 'auto' );
		$is_welcome        = isset( $_GET['qalyze_welcome'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		Qalyze_Notices::clear_flag();
		// Stylesheet is enqueued earlier via admin_enqueue_scripts(), see enqueue_assets().
		?>
		<div class="wrap qalyze-ui">
			<h1 class="qz-header">
				<img src="<?php echo esc_url( Qalyze_Branding::logo_url() ); ?>"
					alt="<?php echo esc_attr( Qalyze_Branding::display_name() ); ?>" />
				<span>
					<?php
					printf(
						/* translators: %s: "Qalyze" or, when white-labeled, the agency's own name */
						esc_html__( '%s Scanner', 'qalyze-website-scanner' ),
						esc_html( Qalyze_Branding::display_name() )
					);
					?>
				</span>
			</h1>

			<?php settings_errors( 'qalyze_scanner' ); ?>

			<?php if ( $is_welcome && empty( $scan_id ) ) : ?>
				<div class="qz-card" style="background:var(--qz-clay-light);border-color:#F3DADA;">
					<span class="qz-eyebrow"><span class="dashicons dashicons-yes-alt" style="font-size:12px;width:12px;height:12px;"></span> <?php esc_html_e( 'Qalyze is active', 'qalyze-website-scanner' ); ?></span>
					<p style="margin:0;font-size:14px;">
						<?php
						echo $auto_scan_enabled
							? esc_html__( "Your first automatic scan runs within 24 hours, or trigger one right now to see your site's score immediately.", 'qalyze-website-scanner' )
							: esc_html__( 'Trigger a scan now to see your score, or turn on automatic scanning below.', 'qalyze-website-scanner' );
						?>
					</p>
					<div class="qz-actions">
						<?php Qalyze_Render::scan_now_button(); ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="qz-card">
				<?php
				echo $is_premium
					? '<span class="qz-eyebrow"><span class="dashicons dashicons-star-filled" style="font-size:12px;width:12px;height:12px;"></span> ' . esc_html__( 'Premium active', 'qalyze-website-scanner' ) . '</span>'
					: '<span class="qz-eyebrow"><span class="dashicons dashicons-search" style="font-size:12px;width:12px;height:12px;"></span> ' . esc_html__( 'Free tier', 'qalyze-website-scanner' ) . '</span>';
				?>
				<h2 style="margin:0 0 4px;font-size:16px;">
					<?php
					echo $is_premium
						? esc_html__( 'Weekly scans and the full unlocked report are active.', 'qalyze-website-scanner' )
						: esc_html__( 'Monthly scan with a limited preview of issues found.', 'qalyze-website-scanner' );
					?>
				</h2>

				<?php if ( empty( $scan_id ) && ! $is_welcome ) : ?>
					<p class="qz-muted">
						<?php
						echo $auto_scan_enabled
							? esc_html__( 'No scan yet. The first automatic scan runs within 24 hours, or trigger one now.', 'qalyze-website-scanner' )
							: esc_html__( 'No scan yet, and automatic scanning is off. Trigger one now, or turn on automatic scanning below.', 'qalyze-website-scanner' );
						?>
					</p>
					<div class="qz-actions"><?php Qalyze_Render::scan_now_button(); ?></div>
				<?php elseif ( ! empty( $scan_id ) ) : ?>
					<?php self::render_scan_results( $scan_id ); ?>
				<?php endif; ?>
			</div>

			<div class="qz-card">
				<h2 style="margin-top:0;font-size:16px;"><?php esc_html_e( 'API Key', 'qalyze-website-scanner' ); ?></h2>
				<form method="post">
					<?php wp_nonce_field( 'qalyze_save_settings', 'qalyze_settings_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="qalyze_api_key"><?php esc_html_e( 'API Key', 'qalyze-website-scanner' ); ?></label>
							</th>
							<td>
								<input type="text" id="qalyze_api_key" name="qalyze_api_key"
									value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" autocomplete="off" />
								<p class="description">
									<?php
									printf(
										/* translators: %s: link to the Qalyze monitoring login */
										esc_html__( 'Already have Qalyze Monitoring or Agency? %s.', 'qalyze-website-scanner' ),
										'<a href="https://qalyze.de/monitoring/login" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get your API key from your dashboard', 'qalyze-website-scanner' ) . '</a>'
									);
									?>
								</p>
								<p class="description" style="margin-top:8px;">
									<?php esc_html_e( "Don't have an account yet? Weekly scans, uptime monitoring, and the full report start at €23/month.", 'qalyze-website-scanner' ); ?>
									<br />
									<a class="qz-btn qz-btn-outline" style="margin-top:8px;" href="https://qalyze.de/pricing#monitoring" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'View Monitoring plans', 'qalyze-website-scanner' ); ?> →
									</a>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Automatic scanning', 'qalyze-website-scanner' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="qalyze_auto_scan_enabled" value="1" <?php checked( $auto_scan_enabled ); ?> />
									<?php esc_html_e( 'Scan this site automatically (weekly for premium, monthly for free)', 'qalyze-website-scanner' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( "Off by default. Turning this on sends this site's public homepage URL to qalyze.de on a recurring schedule to run the scan. You can always trigger a one-off scan yourself with the button above, regardless of this setting.", 'qalyze-website-scanner' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="qalyze_country"><?php esc_html_e( 'Country', 'qalyze-website-scanner' ); ?></label>
							</th>
							<td>
								<select id="qalyze_country" name="qalyze_country">
									<option value="DE" <?php selected( $country, 'DE' ); ?>><?php esc_html_e( 'Germany', 'qalyze-website-scanner' ); ?></option>
									<option value="AT" <?php selected( $country, 'AT' ); ?>><?php esc_html_e( 'Austria', 'qalyze-website-scanner' ); ?></option>
									<option value="CH" <?php selected( $country, 'CH' ); ?>><?php esc_html_e( 'Switzerland', 'qalyze-website-scanner' ); ?></option>
									<option value="HU" <?php selected( $country, 'HU' ); ?>><?php esc_html_e( 'Hungary', 'qalyze-website-scanner' ); ?></option>
									<option value="EU" <?php selected( $country, 'EU' ); ?>><?php esc_html_e( 'EU (general)', 'qalyze-website-scanner' ); ?></option>
								</select>
								<p class="description">
									<?php esc_html_e( 'Where your business operates, used for country-specific legal checks (Impressum, VAT ID, GDPR wording).', 'qalyze-website-scanner' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="qalyze_language"><?php esc_html_e( 'Scan report language', 'qalyze-website-scanner' ); ?></label>
							</th>
							<td>
								<select id="qalyze_language" name="qalyze_language">
									<option value="auto" <?php selected( $language, 'auto' ); ?>><?php esc_html_e( 'Auto (use your own wp-admin language)', 'qalyze-website-scanner' ); ?></option>
									<option value="de" <?php selected( $language, 'de' ); ?>>Deutsch</option>
									<option value="en" <?php selected( $language, 'en' ); ?>>English</option>
									<option value="hu" <?php selected( $language, 'hu' ); ?>>Magyar</option>
								</select>
								<p class="description">
									<?php esc_html_e( 'Language of the scan report and issue descriptions. Auto matches the language you use in wp-admin (Users > Profile), not necessarily the site\'s own front-end language.', 'qalyze-website-scanner' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Notifications', 'qalyze-website-scanner' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="qalyze_email_digest_enabled" value="1" <?php checked( $digest_enabled ); ?> />
									<?php esc_html_e( 'Email me a summary after each scan', 'qalyze-website-scanner' ); ?>
								</label>
								<p class="description">
									<?php
									printf(
										/* translators: %s: WordPress admin email address */
										esc_html__( 'Sent to %s: your score, category breakdown, and top issues.', 'qalyze-website-scanner' ),
										esc_html( get_option( 'admin_email' ) )
									);
									?>
								</p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Settings', 'qalyze-website-scanner' ) ); ?>
				</form>
			</div>

			<div class="qz-card">
				<h2 style="margin-top:0;font-size:16px;"><?php esc_html_e( 'Privacy', 'qalyze-website-scanner' ); ?></h2>
				<p class="qz-muted">
					<?php esc_html_e( "This plugin sends your site's public homepage URL to qalyze.de to run an automated scan. No personal data, page content, files, or credentials are transmitted.", 'qalyze-website-scanner' ); ?>
					<a href="https://qalyze.de/datenschutz" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy Policy', 'qalyze-website-scanner' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the full scan-results section (score, categories, issues, fix-it CTA)
	 * shared layout used on the settings page — the widget has its own, more compact
	 * version of the same data via Qalyze_Render.
	 *
	 * @param string $scan_id Stored scan ID.
	 * @return void
	 */
	private static function render_scan_results( $scan_id ) {
		$scan = Qalyze_Api::get_scan( $scan_id );

		if ( is_wp_error( $scan ) ) {
			echo '<p class="qz-muted">' . esc_html__( 'Could not reach Qalyze right now. Please try again later.', 'qalyze-website-scanner' ) . '</p>';
			echo '<div class="qz-actions">'; Qalyze_Render::scan_now_button(); echo '</div>';
			return;
		}

		if ( 'COMPLETED' !== $scan['status'] ) {
			Qalyze_Render::scan_pending();
			return;
		}

		Qalyze_Digest::maybe_send( $scan_id, $scan );

		$score           = isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0;
		$issues          = isset( $scan['issues'] ) && is_array( $scan['issues'] ) ? $scan['issues'] : array();
		$locked          = isset( $scan['lockedCount'] ) ? (int) $scan['lockedCount'] : 0;
		$report_url      = isset( $scan['reportUrl'] ) ? $scan['reportUrl'] : '';
		$category_scores = isset( $scan['categoryScores'] ) && is_array( $scan['categoryScores'] ) ? $scan['categoryScores'] : array();
		$host            = wp_parse_url( home_url(), PHP_URL_HOST );
		$delta           = Qalyze_Score_History::track( $scan_id, $score );

		Qalyze_Render::score_header( $score, $host, 96, $delta );
		Qalyze_Render::category_grid( $category_scores );
		Qalyze_Render::issues_list( $issues );
		Qalyze_Render::upgrade_cta( $locked );

		if ( ! empty( $issues ) ) {
			Qalyze_Render::fix_it_cta( home_url(), $score, $issues );
		}

		echo '<div class="qz-actions">';
		if ( $report_url ) {
			echo '<a class="qz-btn qz-btn-outline" href="' . esc_url( $report_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View full report', 'qalyze-website-scanner' ) . '</a>';
		}
		Qalyze_Render::scan_now_button();
		echo '</div>';
	}
}
