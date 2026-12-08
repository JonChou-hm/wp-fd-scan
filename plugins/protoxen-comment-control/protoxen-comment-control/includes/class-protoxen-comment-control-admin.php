<?php
/**
 * Admin Governance Settings Module.
 *
 * @package ProtoXen_Comment_Control
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProtoXen_Comment_Control_Admin
 */
class ProtoXen_Comment_Control_Admin {

	/**
	 * Core plugin orchestrator.
	 *
	 * @var ProtoXen_Comment_Control
	 */
	private static $core;

	/**
	 * Settings option name.
	 */
	const OPTION_NAME = 'protoxen_comment_control_settings';

	/**
	 * Initialize module.
	 *
	 * @param ProtoXen_Comment_Control $core Core instance.
	 */
	public static function init( $core ) {
		self::$core = $core;

		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . PROTOXEN_COMMENT_CONTROL_BASENAME, array( __CLASS__, 'add_settings_link' ) );
	}

	/**
	 * Register settings menu page under 'Settings' in WP Admin.
	 */
	public static function register_admin_menu() {
		add_options_page(
			esc_html__( 'ProtoXen Comment Control Settings', 'protoxen-comment-control' ),
			esc_html__( 'Comment Control', 'protoxen-comment-control' ),
			'manage_options',
			'protoxen-comment-control',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register settings in WordPress settings API with validation.
	 */
	public static function register_settings() {
		register_setting(
			'protoxen_comment_control_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::$core->get_defaults(),
			)
		);
	}

	/**
	 * Sanitize and validate all incoming settings securely.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$sanitized = array();
		$defaults  = self::$core->get_defaults();

		// Governance
		$sanitized['disable_comments_globally'] = ! empty( $input['disable_comments_globally'] );
		$sanitized['disable_on_pages']          = ! empty( $input['disable_on_pages'] );
		$sanitized['disable_on_attachments']    = ! empty( $input['disable_on_attachments'] );

		// Custom Post Types
		$sanitized['disabled_post_types'] = array();
		if ( ! empty( $input['disabled_post_types'] ) && is_array( $input['disabled_post_types'] ) ) {
			foreach ( $input['disabled_post_types'] as $cpt ) {
				$clean_cpt = sanitize_key( $cpt );
				if ( post_type_exists( $clean_cpt ) ) {
					$sanitized['disabled_post_types'][] = $clean_cpt;
				}
			}
		}

		$sanitized['auto_close_age_enabled'] = ! empty( $input['auto_close_age_enabled'] );
		$sanitized['auto_close_days']        = isset( $input['auto_close_days'] ) ? absint( $input['auto_close_days'] ) : $defaults['auto_close_days'];

		$sanitized['min_length_enabled'] = ! empty( $input['min_length_enabled'] );
		$sanitized['min_length_chars']   = isset( $input['min_length_chars'] ) ? absint( $input['min_length_chars'] ) : $defaults['min_length_chars'];

		$sanitized['max_length_enabled'] = ! empty( $input['max_length_enabled'] );
		$sanitized['max_length_chars']   = isset( $input['max_length_chars'] ) ? absint( $input['max_length_chars'] ) : $defaults['max_length_chars'];

		// Shield & Anti-Spam
		$sanitized['honeypot_enabled']   = ! empty( $input['honeypot_enabled'] );
		$sanitized['speed_trap_enabled'] = ! empty( $input['speed_trap_enabled'] );
		$sanitized['speed_trap_seconds'] = isset( $input['speed_trap_seconds'] ) ? absint( $input['speed_trap_seconds'] ) : $defaults['speed_trap_seconds'];
		$sanitized['strip_author_url']   = ! empty( $input['strip_author_url'] );

		$sanitized['link_limit_enabled'] = ! empty( $input['link_limit_enabled'] );
		$sanitized['max_links_allowed']  = isset( $input['max_links_allowed'] ) ? absint( $input['max_links_allowed'] ) : $defaults['max_links_allowed'];
		$sanitized['link_action']        = isset( $input['link_action'] ) && in_array( $input['link_action'], array( 'moderate', 'reject' ), true ) ? $input['link_action'] : 'moderate';

		// Privacy & Performance
		$sanitized['anonymize_ip']      = ! empty( $input['anonymize_ip'] );
		$sanitized['clean_replytocom']  = ! empty( $input['clean_replytocom'] );
		$sanitized['disable_gravatars'] = ! empty( $input['disable_gravatars'] );

		return $sanitized;
	}

	/**
	 * Add direct 'Settings' link to plugin entry on Plugins page.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function add_settings_link( $links ) {
		$settings_url  = admin_url( 'options-general.php?page=protoxen-comment-control' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'protoxen-comment-control' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Enqueue admin CSS and JS strictly on plugin settings page.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( 'settings_page_protoxen-comment-control' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'protoxen-comment-control-admin',
			PROTOXEN_COMMENT_CONTROL_URL . 'admin/css/admin.css',
			array(),
			PROTOXEN_COMMENT_CONTROL_VERSION
		);

		wp_enqueue_script(
			'protoxen-comment-control-admin',
			PROTOXEN_COMMENT_CONTROL_URL . 'admin/js/admin.js',
			array(),
			PROTOXEN_COMMENT_CONTROL_VERSION,
			true
		);
	}

	/**
	 * Render plugin settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::$core->get_setting();
		$logo_url = PROTOXEN_COMMENT_CONTROL_URL . 'admin/images/protoxen-logo.webp';
		$icon_url = PROTOXEN_COMMENT_CONTROL_URL . 'admin/images/icon-128x128.png';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_updated = isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'];

		// Get all custom post types (excluding standard core types: post, page, attachment, etc.)
		$custom_post_types = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		);
		?>
		<div class="wrap cctl-wrap">
			<?php if ( $is_updated ) : ?>
				<!-- FLOATING AUTO-DISMISS TOAST NOTIFICATION -->
				<div class="cctl-toast-alert" id="cctl_toast_alert" role="status" aria-live="polite">
					<div class="cctl-toast-icon">
						<span class="dashicons dashicons-yes-alt"></span>
					</div>
					<div class="cctl-toast-body">
						<strong class="cctl-toast-title"><?php esc_html_e( 'Settings saved successfully', 'protoxen-comment-control' ); ?></strong>
						<span class="cctl-toast-sub"><?php esc_html_e( 'Your comment rules and protection policies have been updated.', 'protoxen-comment-control' ); ?></span>
					</div>
					<button type="button" class="cctl-toast-close" id="cctl_toast_close" aria-label="<?php esc_attr_e( 'Close notification', 'protoxen-comment-control' ); ?>">
						<span class="dashicons dashicons-no-alt"></span>
					</button>
				</div>
			<?php endif; ?>

			<div class="cctl-header">
				<div class="cctl-brand">
					<div class="cctl-logo-badge">
						<img src="<?php echo esc_url( $icon_url ); ?>" alt="ProtoXen Comment Control Icon" width="44" height="44" class="cctl-header-icon" />
					</div>
					<div>
						<h1><?php esc_html_e( 'ProtoXen Comment Control Studio', 'protoxen-comment-control' ); ?> <span class="cctl-badge">v<?php echo esc_html( PROTOXEN_COMMENT_CONTROL_VERSION ); ?></span></h1>
						<p class="cctl-subtitle"><?php esc_html_e( 'Zero-bloat comment governance, invisible anti-spam, and privacy optimization.', 'protoxen-comment-control' ); ?></p>
						<?php
						$blocked_count = ProtoXen_Comment_Control_Shield::get_blocked_count();
						if ( $blocked_count > 0 ) :
							?>
							<div class="cctl-stat-pill">
								<span class="dashicons dashicons-shield"></span>
								<span>
									<?php
									printf(
										/* translators: %s: formatted number of blocked spam bots */
										esc_html__( '%s Spam Bots Blocked', 'protoxen-comment-control' ),
										'<strong>' . esc_html( number_format_i18n( $blocked_count ) ) . '</strong>'
									);
									?>
								</span>
							</div>
						<?php endif; ?>
					</div>
				</div>
				<div class="cctl-author-tag">
					<span class="cctl-by-text"><?php esc_html_e( 'Crafted by', 'protoxen-comment-control' ); ?></span>
					<a href="https://protoxen.com/" target="_blank" rel="noopener noreferrer" class="cctl-brand-link">
						<img src="<?php echo esc_url( $logo_url ); ?>" alt="ProtoXen" width="88" height="20" class="cctl-protoxen-logo" />
					</a>
				</div>
			</div>

			<form method="post" action="options.php" class="cctl-form">
				<?php
				settings_fields( 'protoxen_comment_control_group' );
				?>

				<div class="cctl-tabs-nav">
					<button type="button" class="cctl-tab-btn active" data-tab="tab-governance">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Lifecycle & Rules', 'protoxen-comment-control' ); ?>
					</button>
					<button type="button" class="cctl-tab-btn" data-tab="tab-shield">
						<span class="dashicons dashicons-shield"></span>
						<?php esc_html_e( 'Anti-Spam Shield', 'protoxen-comment-control' ); ?>
					</button>
					<button type="button" class="cctl-tab-btn" data-tab="tab-privacy">
						<span class="dashicons dashicons-lock"></span>
						<?php esc_html_e( 'Privacy & Speed', 'protoxen-comment-control' ); ?>
					</button>
				</div>

				<div class="cctl-tabs-content">
					<!-- TAB 1: Governance & Rules -->
					<div class="cctl-tab-pane active" id="tab-governance">
						<div class="cctl-card">
							<h3><?php esc_html_e( 'Global & Post-Type Controls', 'protoxen-comment-control' ); ?></h3>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_comments_globally]" value="1" <?php checked( $settings['disable_comments_globally'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Disable Comments Globally (Killswitch)', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Instantly closes and hides comment forms across your entire WordPress installation.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_on_pages]" value="1" <?php checked( $settings['disable_on_pages'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Disable Comments on Pages', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Automatically closes comments on all WordPress static pages (post_type = page).', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_on_attachments]" value="1" <?php checked( $settings['disable_on_attachments'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Disable Comments on Media / Attachments', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Completely disables discussion support on media attachments to prevent backdoor spam.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<?php if ( ! empty( $custom_post_types ) ) : ?>
								<div class="cctl-sub-section">
									<h4><?php esc_html_e( 'Disable on Custom Post Types', 'protoxen-comment-control' ); ?></h4>
									<div class="cctl-checkbox-grid">
										<?php foreach ( $custom_post_types as $cpt_key => $cpt_obj ) : ?>
											<label class="cctl-checkbox-pill">
												<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disabled_post_types][]" value="<?php echo esc_attr( $cpt_key ); ?>" <?php checked( in_array( $cpt_key, (array) $settings['disabled_post_types'], true ) ); ?> />
												<span><?php echo esc_html( $cpt_obj->label ); ?> (<code><?php echo esc_html( $cpt_key ); ?></code>)</span>
											</label>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endif; ?>
						</div>

						<div class="cctl-card">
							<h3><?php esc_html_e( 'Lifecycle & Length Policies', 'protoxen-comment-control' ); ?></h3>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[auto_close_age_enabled]" value="1" <?php checked( $settings['auto_close_age_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Automatically Close Comments on Old Posts', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Close comments on articles older than the specified number of days.', 'protoxen-comment-control' ); ?></p>
									<div class="cctl-inline-input">
										<label for="cctl_auto_close_days"><?php esc_html_e( 'Close after:', 'protoxen-comment-control' ); ?></label>
										<input type="number" id="cctl_auto_close_days" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[auto_close_days]" value="<?php echo esc_attr( $settings['auto_close_days'] ); ?>" min="1" max="3650" class="small-text" />
										<span><?php esc_html_e( 'days', 'protoxen-comment-control' ); ?></span>
									</div>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[min_length_enabled]" value="1" <?php checked( $settings['min_length_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Enforce Minimum Comment Length', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Stops low-effort spam comments (e.g., "Thanks!", "Nice post!").', 'protoxen-comment-control' ); ?></p>
									<div class="cctl-inline-input">
										<label for="cctl_min_chars"><?php esc_html_e( 'Minimum characters:', 'protoxen-comment-control' ); ?></label>
										<input type="number" id="cctl_min_chars" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[min_length_chars]" value="<?php echo esc_attr( $settings['min_length_chars'] ); ?>" min="1" max="500" class="small-text" />
										<span><?php esc_html_e( 'characters', 'protoxen-comment-control' ); ?></span>
									</div>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[max_length_enabled]" value="1" <?php checked( $settings['max_length_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Enforce Maximum Comment Length', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Prevents massive essay spam dumps and buffer overload attacks.', 'protoxen-comment-control' ); ?></p>
									<div class="cctl-inline-input">
										<label for="cctl_max_chars"><?php esc_html_e( 'Maximum characters:', 'protoxen-comment-control' ); ?></label>
										<input type="number" id="cctl_max_chars" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[max_length_chars]" value="<?php echo esc_attr( $settings['max_length_chars'] ); ?>" min="100" max="20000" class="regular-text" style="max-width:120px;" />
										<span><?php esc_html_e( 'characters', 'protoxen-comment-control' ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- TAB 2: Anti-Spam Shield -->
					<div class="cctl-tab-pane" id="tab-shield">
						<div class="cctl-card">
							<h3><?php esc_html_e( 'Zero-Asset Invisible Anti-Spam Protection', 'protoxen-comment-control' ); ?></h3>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[honeypot_enabled]" value="1" <?php checked( $settings['honeypot_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Semantic Honeypot Shield', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Injects an invisible trap field that only bots fill. Catches automated crawler bots with 0 KB JavaScript.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[speed_trap_enabled]" value="1" <?php checked( $settings['speed_trap_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Cryptographic Speed-Trap', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Blocks submissions that occur faster than human typing speed using encrypted timestamp tokens.', 'protoxen-comment-control' ); ?></p>
									<div class="cctl-inline-input">
										<label for="cctl_speed_sec"><?php esc_html_e( 'Minimum elapsed time:', 'protoxen-comment-control' ); ?></label>
										<input type="number" id="cctl_speed_sec" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[speed_trap_seconds]" value="<?php echo esc_attr( $settings['speed_trap_seconds'] ); ?>" min="1" max="30" class="small-text" />
										<span><?php esc_html_e( 'seconds', 'protoxen-comment-control' ); ?></span>
									</div>
								</div>
							</div>
						</div>

						<div class="cctl-card">
							<h3><?php esc_html_e( 'Link & Backlink Governance', 'protoxen-comment-control' ); ?></h3>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[strip_author_url]" value="1" <?php checked( $settings['strip_author_url'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Remove Author "Website" Field', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Completely strips the author URL input from the comment form, eliminating backlink incentive spammers.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[link_limit_enabled]" value="1" <?php checked( $settings['link_limit_enabled'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Hyperlink Gatekeeper', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Restrict the number of hyperlinks allowed inside comment text.', 'protoxen-comment-control' ); ?></p>
									<div class="cctl-inline-input">
										<label for="cctl_max_links"><?php esc_html_e( 'Maximum links:', 'protoxen-comment-control' ); ?></label>
										<input type="number" id="cctl_max_links" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[max_links_allowed]" value="<?php echo esc_attr( $settings['max_links_allowed'] ); ?>" min="0" max="20" class="small-text" />
										<label for="cctl_link_action" style="margin-left:12px;"><?php esc_html_e( 'Action if exceeded:', 'protoxen-comment-control' ); ?></label>
										<select id="cctl_link_action" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[link_action]">
											<option value="moderate" <?php selected( $settings['link_action'], 'moderate' ); ?>><?php esc_html_e( 'Hold in Moderation Queue', 'protoxen-comment-control' ); ?></option>
											<option value="reject" <?php selected( $settings['link_action'], 'reject' ); ?>><?php esc_html_e( 'Reject Immediately (Error 400)', 'protoxen-comment-control' ); ?></option>
										</select>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- TAB 3: Privacy & Speed -->
					<div class="cctl-tab-pane" id="tab-privacy">
						<div class="cctl-card">
							<h3><?php esc_html_e( 'Privacy & Speed Enhancements', 'protoxen-comment-control' ); ?></h3>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[anonymize_ip]" value="1" <?php checked( $settings['anonymize_ip'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Anonymize Commenter IP Address', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Replaces visitor IP addresses with 127.0.0.1 before saving to the database. Note: commenter names, email addresses, and comment content are still stored by WordPress.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[clean_replytocom]" value="1" <?php checked( $settings['clean_replytocom'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Clean ?replytocom Query Loop (Google Crawl Budget Saver)', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Replaces reply query strings with clean in-page anchors and 301 redirects crawlers to the canonical post URL to save crawl budget.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>

							<div class="cctl-toggle-row">
								<label class="cctl-switch">
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_gravatars]" value="1" <?php checked( $settings['disable_gravatars'] ); ?> />
									<span class="cctl-slider"></span>
								</label>
								<div class="cctl-toggle-text">
									<strong><?php esc_html_e( 'Disable External Gravatars', 'protoxen-comment-control' ); ?></strong>
									<p><?php esc_html_e( 'Prevents 20–100+ external DNS lookups to Gravatar.com on discussion-heavy posts. Massive boost to PageSpeed and Core Web Vitals.', 'protoxen-comment-control' ); ?></p>
								</div>
							</div>
						</div>
					</div>
				</div>

				<div class="cctl-footer-save">
					<?php submit_button( esc_html__( 'Save All Changes', 'protoxen-comment-control' ), 'primary large', 'submit', false ); ?>
				</div>

				<div class="cctl-suite-footer">
					<div class="cctl-suite-text">
						<strong><?php esc_html_e( 'ProtoXen Performance Suite', 'protoxen-comment-control' ); ?></strong>
						<span><?php esc_html_e( 'Elevate your WordPress experience with zero bloat.', 'protoxen-comment-control' ); ?></span>
					</div>
					<div class="cctl-suite-links">
						<a href="https://protoxen.com/products/comment-control/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'protoxen-comment-control' ); ?></a>
						<span class="cctl-dot">•</span>
						<a href="https://protoxen.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'ProtoXen.com', 'protoxen-comment-control' ); ?></a>
					</div>
				</div>
			</form>
		</div>
		<?php
	}
}

// Backward compatibility alias.
if ( ! class_exists( 'Comment_Control_Admin' ) ) {
	class_alias( 'ProtoXen_Comment_Control_Admin', 'Comment_Control_Admin' );
}
