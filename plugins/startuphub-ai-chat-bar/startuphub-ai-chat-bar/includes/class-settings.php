<?php
/**
 * The plugin's own screen in the WordPress menu: a dashboard with what the bar has
 * done and what is left to set up, then Appearance and Answers.
 *
 * @package StartupHub_AI_Chat_Bar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen and option access.
 */
class Askdock_Settings {

	const OPTION = 'askdock_settings';
	const STATS  = 'askdock_stats';
	const PAGE   = 'startuphub-ai-chat-bar';

	/**
	 * Defaults, also the full list of keys.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'    => 1,
			'label'      => '',
			'position'   => 'center',
			'size'       => 'contained',
			'where'      => 'singular',
			'api_key'    => '',
			'rate_limit' => 20,
			'recommend'  => '',
			'web_search' => 0,
			'voice'      => 1,
			'suggest'    => 1,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASKDOCK_PLUGIN_FILE ), array( __CLASS__, 'row_link' ) );
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Running totals. Counts only: no question, answer or visitor is stored.
	 *
	 * @return array
	 */
	public static function stats() {
		$saved = get_option( self::STATS, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'asked'    => 0,
				'answered' => 0,
				'searched' => 0,
				'since'    => '',
			)
		);
	}

	/**
	 * Add one to a running total.
	 *
	 * @param string $key asked, answered or searched.
	 */
	public static function count( $key ) {
		$stats = self::stats();
		if ( ! isset( $stats[ $key ] ) || 'since' === $key ) {
			return;
		}
		$stats[ $key ] = (int) $stats[ $key ] + 1;
		if ( '' === (string) $stats['since'] ) {
			$stats['since'] = gmdate( 'Y-m-d' );
		}
		update_option( self::STATS, $stats, false );
	}

	/**
	 * Register the option with its sanitizer.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize every field; unknown keys are dropped.
	 *
	 * @param mixed $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = self::all();
		$out   = self::defaults();

		$out['enabled']    = empty( $input['enabled'] ) ? 0 : 1;
		$out['label']      = isset( $input['label'] ) ? sanitize_text_field( wp_unslash( $input['label'] ) ) : '';
		$out['label']      = function_exists( 'mb_substr' ) ? mb_substr( $out['label'], 0, 60 ) : substr( $out['label'], 0, 60 );
		$position          = isset( $input['position'] ) ? sanitize_key( $input['position'] ) : 'center';
		$out['position']   = in_array( $position, array( 'left', 'center', 'right' ), true ) ? $position : 'center';
		$size              = isset( $input['size'] ) ? sanitize_key( $input['size'] ) : 'contained';
		$out['size']       = in_array( $size, array( 'contained', 'half', 'full' ), true ) ? $size : 'contained';
		$where             = isset( $input['where'] ) ? sanitize_key( $input['where'] ) : 'singular';
		$out['where']      = in_array( $where, array( 'singular', 'everywhere' ), true ) ? $where : 'singular';
		$out['rate_limit'] = isset( $input['rate_limit'] ) ? max( 1, min( 500, absint( $input['rate_limit'] ) ) ) : 20;
		$out['recommend']  = isset( $input['recommend'] ) ? sanitize_textarea_field( wp_unslash( $input['recommend'] ) ) : '';
		$out['recommend']  = function_exists( 'mb_substr' ) ? mb_substr( $out['recommend'], 0, 1000 ) : substr( $out['recommend'], 0, 1000 );
		$out['web_search'] = empty( $input['web_search'] ) ? 0 : 1;
		$out['voice']      = empty( $input['voice'] ) ? 0 : 1;
		$out['suggest']    = empty( $input['suggest'] ) ? 0 : 1;

		// An empty key field keeps the saved key, so the key is never printed back into the form.
		$key = isset( $input['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $input['api_key'] ) ) ) : '';
		if ( '' === $key ) {
			$out['api_key'] = empty( $input['remove_key'] ) ? (string) $old['api_key'] : '';
		} else {
			$out['api_key'] = $key;
		}
		return $out;
	}

	/**
	 * The screen's address.
	 *
	 * @return string
	 */
	public static function screen_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * The plugin's own item in the menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'AI Chat Bar', 'startuphub-ai-chat-bar' ),
			__( 'AI Chat Bar', 'startuphub-ai-chat-bar' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-format-chat',
			27
		);
	}

	/**
	 * Styles and the tab script, on this screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'askdock-admin', plugins_url( 'assets/admin.css', ASKDOCK_PLUGIN_FILE ), array(), askdock_asset_ver( 'assets/admin.css' ) );
		wp_enqueue_script( 'askdock-admin', plugins_url( 'assets/admin.js', ASKDOCK_PLUGIN_FILE ), array(), askdock_asset_ver( 'assets/admin.js' ), array( 'in_footer' => true ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function row_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::screen_url() ) . '">' . esc_html__( 'Settings', 'startuphub-ai-chat-bar' ) . '</a>' );
		return $links;
	}

	/**
	 * One row of the setup list.
	 *
	 * @param bool   $done  Whether the step is done.
	 * @param string $text  What the step is.
	 * @param string $tab   The tab that fixes it.
	 * @param string $label The link text.
	 */
	private static function setup_row( $done, $text, $tab, $label ) {
		?>
		<li class="askdock-setup-row">
			<span class="askdock-check <?php echo esc_attr( $done ? 'is-done' : '' ); ?>" aria-hidden="true"></span>
			<span class="askdock-setup-text">
				<span class="screen-reader-text"><?php echo $done ? esc_html__( 'Done:', 'startuphub-ai-chat-bar' ) : esc_html__( 'To do:', 'startuphub-ai-chat-bar' ); ?></span>
				<?php echo esc_html( $text ); ?>
			</span>
			<button type="button" class="askdock-link" data-askdock-goto="<?php echo esc_attr( $tab ); ?>"><?php echo esc_html( $label ); ?></button>
		</li>
		<?php
	}

	/**
	 * One stat card.
	 *
	 * @param string $label Label.
	 * @param string $value Number, already formatted.
	 * @param string $help  One line under it.
	 */
	private static function stat( $label, $value, $help ) {
		?>
		<div class="askdock-stat">
			<p class="askdock-stat-label"><?php echo esc_html( $label ); ?></p>
			<p class="askdock-stat-value"><?php echo esc_html( $value ); ?></p>
			<p class="askdock-stat-help"><?php echo esc_html( $help ); ?></p>
		</div>
		<?php
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = self::all();
		$stats    = self::stats();
		$has_key  = '' !== (string) $s['api_key'];
		$on       = ! empty( $s['enabled'] );
		$name     = self::OPTION;
		$view_url = home_url( '/' );
		$latest   = get_posts(
			array(
				'numberposts' => 1,
				'post_status' => 'publish',
				'post_type'   => 'post',
			)
		);
		if ( ! empty( $latest ) ) {
			$view_url = get_permalink( $latest[0] );
		}
		$tabs = array(
			'dashboard'  => __( 'Dashboard', 'startuphub-ai-chat-bar' ),
			'appearance' => __( 'Appearance', 'startuphub-ai-chat-bar' ),
			'answers'    => __( 'Answers', 'startuphub-ai-chat-bar' ),
		);
		$sizes = array(
			'contained' => __( 'Contained', 'startuphub-ai-chat-bar' ),
			'half'      => __( 'Half page', 'startuphub-ai-chat-bar' ),
			'full'      => __( 'Full page', 'startuphub-ai-chat-bar' ),
		);
		?>
		<div class="askdock-admin">
			<div class="askdock-top">
				<span class="askdock-brand">
					<span class="askdock-logo" aria-hidden="true"><span class="askdock-orb"></span></span>
					<span class="askdock-brand-name"><?php esc_html_e( 'AI Chat Bar', 'startuphub-ai-chat-bar' ); ?></span>
				</span>
				<div class="askdock-top-actions">
					<button type="button" class="askdock-pill <?php echo esc_attr( ( $on && $has_key ) ? 'is-live' : '' ); ?>" data-askdock-goto="<?php echo esc_attr( $on ? 'answers' : 'appearance' ); ?>">
						<span class="askdock-dot <?php echo esc_attr( $on ? 'is-on' : '' ); ?>"></span>
						<?php
						if ( ! $on ) {
							esc_html_e( 'Bar is off', 'startuphub-ai-chat-bar' );
						} elseif ( $has_key ) {
							esc_html_e( 'Answers on', 'startuphub-ai-chat-bar' );
						} else {
							esc_html_e( 'Search only', 'startuphub-ai-chat-bar' );
						}
						?>
					</button>
					<a class="askdock-btn askdock-btn-primary" href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See it on your site', 'startuphub-ai-chat-bar' ); ?></a>
				</div>
			</div>

			<div class="askdock-page">
				<div class="askdock-page-head">
					<h1><?php esc_html_e( 'AI Chat Bar', 'startuphub-ai-chat-bar' ); ?></h1>
					<p class="askdock-lead"><?php esc_html_e( 'A bar that floats on your pages. Readers open it to search your site and ask about what they are reading.', 'startuphub-ai-chat-bar' ); ?></p>
				</div>

				<?php
				// WordPress adds this flag itself after options.php saves; it is read only to show a notice.
				$saved = filter_input( INPUT_GET, 'settings-updated', FILTER_SANITIZE_SPECIAL_CHARS );
				if ( $saved ) :
					?>
					<p class="askdock-notice" role="status"><?php esc_html_e( 'Saved.', 'startuphub-ai-chat-bar' ); ?></p>
				<?php endif; ?>

				<div class="askdock-layout">
					<nav class="askdock-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Sections', 'startuphub-ai-chat-bar' ); ?>">
						<?php foreach ( $tabs as $key => $label ) : ?>
							<button type="button" role="tab" class="askdock-tab" id="askdock-tab-<?php echo esc_attr( $key ); ?>" data-askdock-tab="<?php echo esc_attr( $key ); ?>" aria-controls="askdock-panel-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo 'dashboard' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</nav>

					<div class="askdock-main">
						<div class="askdock-panel" data-askdock-panel="dashboard" id="askdock-panel-dashboard" role="tabpanel" aria-labelledby="askdock-tab-dashboard">
							<div class="askdock-stats">
								<?php
								self::stat( __( 'Questions asked', 'startuphub-ai-chat-bar' ), number_format_i18n( (int) $stats['asked'] ), __( 'Everything readers typed', 'startuphub-ai-chat-bar' ) );
								self::stat( __( 'Answers written', 'startuphub-ai-chat-bar' ), number_format_i18n( (int) $stats['answered'] ), __( 'From the page being read', 'startuphub-ai-chat-bar' ) );
								self::stat( __( 'Answered by search', 'startuphub-ai-chat-bar' ), number_format_i18n( (int) $stats['searched'] ), __( 'Matching posts shown', 'startuphub-ai-chat-bar' ) );
								self::stat( __( 'Limit per visitor', 'startuphub-ai-chat-bar' ), number_format_i18n( (int) $s['rate_limit'] ), __( 'Written answers an hour', 'startuphub-ai-chat-bar' ) );
								?>
							</div>

							<div class="askdock-grid">
								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'How readers use it', 'startuphub-ai-chat-bar' ); ?></h2>
									</div>
									<ul class="askdock-list">
										<li><strong><?php esc_html_e( 'Tap or swipe up', 'startuphub-ai-chat-bar' ); ?></strong><span><?php esc_html_e( 'The bar opens into a sheet over the page.', 'startuphub-ai-chat-bar' ); ?></span></li>
										<li><strong><?php esc_html_e( 'Ask about the page', 'startuphub-ai-chat-bar' ); ?></strong><span><?php esc_html_e( 'Summaries, key points and their own questions.', 'startuphub-ai-chat-bar' ); ?></span></li>
										<li><strong><?php esc_html_e( 'Search the site', 'startuphub-ai-chat-bar' ); ?></strong><span><?php esc_html_e( 'Up to five matching posts, in the same sheet.', 'startuphub-ai-chat-bar' ); ?></span></li>
										<li><strong><?php esc_html_e( 'Press /', 'startuphub-ai-chat-bar' ); ?></strong><span><?php esc_html_e( 'Opens it from the keyboard. Escape closes it.', 'startuphub-ai-chat-bar' ); ?></span></li>
									</ul>
									<?php if ( '' !== (string) $stats['since'] ) : ?>
										<p class="askdock-foot">
											<?php
											/* translators: %s: a date. */
											echo esc_html( sprintf( __( 'Counting since %s. Only totals are kept: no question or visitor is stored.', 'startuphub-ai-chat-bar' ), date_i18n( get_option( 'date_format' ), strtotime( $stats['since'] ) ) ) );
											?>
										</p>
									<?php else : ?>
										<p class="askdock-foot"><?php esc_html_e( 'No questions yet. Only totals are kept: no question or visitor is stored.', 'startuphub-ai-chat-bar' ); ?></p>
									<?php endif; ?>
								</section>

								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'Setup', 'startuphub-ai-chat-bar' ); ?></h2>
									</div>
									<ul class="askdock-setup">
										<?php
										self::setup_row( $on, $on ? __( 'The bar is showing', 'startuphub-ai-chat-bar' ) : __( 'The bar is switched off', 'startuphub-ai-chat-bar' ), 'appearance', __( 'Appearance', 'startuphub-ai-chat-bar' ) );
										self::setup_row( true, __( 'Site search works', 'startuphub-ai-chat-bar' ), 'dashboard', __( 'Dashboard', 'startuphub-ai-chat-bar' ) );
										self::setup_row( $has_key, $has_key ? __( 'Written answers are on', 'startuphub-ai-chat-bar' ) : __( 'No key yet: search only', 'startuphub-ai-chat-bar' ), 'answers', __( 'Answers', 'startuphub-ai-chat-bar' ) );
										?>
									</ul>
								</section>
							</div>
						</div>

						<form class="askdock-form" method="post" action="options.php">
							<?php settings_fields( self::PAGE ); ?>

							<div class="askdock-panel" data-askdock-panel="appearance" id="askdock-panel-appearance" role="tabpanel" aria-labelledby="askdock-tab-appearance" hidden>
								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'The bar', 'startuphub-ai-chat-bar' ); ?></h2>
										<p><?php esc_html_e( 'What readers see before they open it.', 'startuphub-ai-chat-bar' ); ?></p>
									</div>
									<div class="askdock-card-body">
										<label class="askdock-switch">
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( 1, (int) $s['enabled'] ); ?> />
											<span class="askdock-switch-ui" aria-hidden="true"></span>
											<span class="askdock-switch-copy">
												<span class="askdock-switch-title"><?php esc_html_e( 'Show the bar', 'startuphub-ai-chat-bar' ); ?></span>
												<span class="askdock-switch-help"><?php esc_html_e( 'Switch off to hide it everywhere without deactivating the plugin.', 'startuphub-ai-chat-bar' ); ?></span>
											</span>
										</label>

										<label class="askdock-label" for="askdock-label"><?php esc_html_e( 'Text on the bar', 'startuphub-ai-chat-bar' ); ?></label>
										<input type="text" class="askdock-input" id="askdock-label" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $s['label'] ); ?>" maxlength="60" placeholder="<?php esc_attr_e( 'Ask about this page', 'startuphub-ai-chat-bar' ); ?>" />

										<div class="askdock-row">
											<div>
												<label class="askdock-label" for="askdock-where"><?php esc_html_e( 'Where it shows', 'startuphub-ai-chat-bar' ); ?></label>
												<select class="askdock-input" id="askdock-where" name="<?php echo esc_attr( $name ); ?>[where]">
													<option value="singular" <?php selected( 'singular', $s['where'] ); ?>><?php esc_html_e( 'Posts and pages only', 'startuphub-ai-chat-bar' ); ?></option>
													<option value="everywhere" <?php selected( 'everywhere', $s['where'] ); ?>><?php esc_html_e( 'Every page of the site', 'startuphub-ai-chat-bar' ); ?></option>
												</select>
											</div>
											<div>
												<label class="askdock-label" for="askdock-position"><?php esc_html_e( 'Position', 'startuphub-ai-chat-bar' ); ?></label>
												<select class="askdock-input" id="askdock-position" name="<?php echo esc_attr( $name ); ?>[position]">
													<option value="center" <?php selected( 'center', $s['position'] ); ?>><?php esc_html_e( 'Bottom centre', 'startuphub-ai-chat-bar' ); ?></option>
													<option value="left" <?php selected( 'left', $s['position'] ); ?>><?php esc_html_e( 'Bottom left', 'startuphub-ai-chat-bar' ); ?></option>
													<option value="right" <?php selected( 'right', $s['position'] ); ?>><?php esc_html_e( 'Bottom right', 'startuphub-ai-chat-bar' ); ?></option>
												</select>
											</div>
										</div>
									</div>
								</section>

								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2 id="askdock-size-label"><?php esc_html_e( 'Size when open', 'startuphub-ai-chat-bar' ); ?></h2>
										<p><?php esc_html_e( 'Readers can also expand it to the full page themselves, and shrink it back.', 'startuphub-ai-chat-bar' ); ?></p>
									</div>
									<div class="askdock-card-body">
										<div class="askdock-choices" role="radiogroup" aria-labelledby="askdock-size-label">
											<?php foreach ( $sizes as $value => $label ) : ?>
												<label class="askdock-choice" for="askdock-size-<?php echo esc_attr( $value ); ?>">
													<input type="radio" id="askdock-size-<?php echo esc_attr( $value ); ?>" name="<?php echo esc_attr( $name ); ?>[size]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $s['size'] ); ?> />
													<span class="askdock-choice-art askdock-choice-art--<?php echo esc_attr( $value ); ?>" aria-hidden="true"><span></span></span>
													<span class="askdock-choice-title"><?php echo esc_html( $label ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
									</div>
								</section>
							</div>

							<div class="askdock-panel" data-askdock-panel="answers" id="askdock-panel-answers" role="tabpanel" aria-labelledby="askdock-tab-answers" hidden>
								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'Written answers', 'startuphub-ai-chat-bar' ); ?></h2>
										<p>
											<?php esc_html_e( 'Site search runs on your own site and needs nothing. Written answers about a page come from the StartupHub.ai answering service and need a key.', 'startuphub-ai-chat-bar' ); ?>
											<a href="https://www.startuphub.ai/askdock" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a key', 'startuphub-ai-chat-bar' ); ?></a>
										</p>
									</div>
									<div class="askdock-card-body">
										<label class="askdock-label" for="askdock-key"><?php esc_html_e( 'Service key', 'startuphub-ai-chat-bar' ); ?></label>
										<input type="password" class="askdock-input askdock-mono" id="askdock-key" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="off" placeholder="<?php echo $has_key ? esc_attr__( 'A key is saved. Paste a new one to replace it.', 'startuphub-ai-chat-bar' ) : esc_attr__( 'Paste your key', 'startuphub-ai-chat-bar' ); ?>" />
										<p class="askdock-hint"><?php esc_html_e( 'The key stays on your server. It is never sent to a visitor\'s browser.', 'startuphub-ai-chat-bar' ); ?></p>
										<?php if ( $has_key ) : ?>
											<label class="askdock-inline"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[remove_key]" value="1" /> <?php esc_html_e( 'Remove the saved key', 'startuphub-ai-chat-bar' ); ?></label>
										<?php endif; ?>

										<label class="askdock-label" for="askdock-rate"><?php esc_html_e( 'Written answers per visitor, an hour', 'startuphub-ai-chat-bar' ); ?></label>
										<input type="number" class="askdock-input askdock-input-sm" id="askdock-rate" name="<?php echo esc_attr( $name ); ?>[rate_limit]" value="<?php echo esc_attr( (int) $s['rate_limit'] ); ?>" min="1" max="500" />
										<p class="askdock-hint"><?php esc_html_e( 'Past the limit a visitor still gets site search.', 'startuphub-ai-chat-bar' ); ?></p>
									</div>
								</section>

								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'What to recommend', 'startuphub-ai-chat-bar' ); ?></h2>
										<p><?php esc_html_e( 'The products, services or pages you want readers pointed to. The assistant mentions one only when it fits the question, and never makes one up.', 'startuphub-ai-chat-bar' ); ?></p>
									</div>
									<div class="askdock-card-body">
										<label class="askdock-label" for="askdock-recommend"><?php esc_html_e( 'Your note to the assistant', 'startuphub-ai-chat-bar' ); ?></label>
										<textarea class="askdock-input askdock-textarea" id="askdock-recommend" name="<?php echo esc_attr( $name ); ?>[recommend]" rows="4" maxlength="1000" placeholder="<?php esc_attr_e( 'For example: our Pro plan at /pricing for teams, the free audit at /audit for anyone asking about speed.', 'startuphub-ai-chat-bar' ); ?>"><?php echo esc_textarea( $s['recommend'] ); ?></textarea>
										<p class="askdock-hint"><?php esc_html_e( 'Products from your WooCommerce shop are found by search already, with their prices.', 'startuphub-ai-chat-bar' ); ?></p>
									</div>
								</section>

								<section class="askdock-card">
									<div class="askdock-card-head">
										<h2><?php esc_html_e( 'Chat features', 'startuphub-ai-chat-bar' ); ?></h2>
									</div>
									<div class="askdock-card-body">
										<label class="askdock-switch">
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[suggest]" value="1" <?php checked( 1, (int) $s['suggest'] ); ?> />
											<span class="askdock-switch-ui" aria-hidden="true"></span>
											<span class="askdock-switch-copy">
												<span class="askdock-switch-title"><?php esc_html_e( 'Suggest follow-ups and a next page', 'startuphub-ai-chat-bar' ); ?></span>
												<span class="askdock-switch-help"><?php esc_html_e( 'Three follow-up questions under each answer, and the one page on your site to read next.', 'startuphub-ai-chat-bar' ); ?></span>
											</span>
										</label>
										<label class="askdock-switch">
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[voice]" value="1" <?php checked( 1, (int) $s['voice'] ); ?> />
											<span class="askdock-switch-ui" aria-hidden="true"></span>
											<span class="askdock-switch-copy">
												<span class="askdock-switch-title"><?php esc_html_e( 'Voice input', 'startuphub-ai-chat-bar' ); ?></span>
												<span class="askdock-switch-help"><?php esc_html_e( 'A microphone button. Speech is turned into text by the reader\'s own browser; nothing extra is sent.', 'startuphub-ai-chat-bar' ); ?></span>
											</span>
										</label>
										<label class="askdock-switch">
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[web_search]" value="1" <?php checked( 1, (int) $s['web_search'] ); ?> />
											<span class="askdock-switch-ui" aria-hidden="true"></span>
											<span class="askdock-switch-copy">
												<span class="askdock-switch-title"><?php esc_html_e( 'Let readers search the web', 'startuphub-ai-chat-bar' ); ?></span>
												<span class="askdock-switch-help"><?php esc_html_e( 'Adds a Web switch in the chat. Web answers cite the pages they used and count as two answers on your plan.', 'startuphub-ai-chat-bar' ); ?></span>
											</span>
										</label>
									</div>
								</section>
							</div>

							<div class="askdock-save" data-askdock-save hidden>
								<button type="submit" class="askdock-btn askdock-btn-primary"><?php esc_html_e( 'Save changes', 'startuphub-ai-chat-bar' ); ?></button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
