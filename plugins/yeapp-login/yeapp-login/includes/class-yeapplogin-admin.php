<?php
/**
 * Admin settings page.
 *
 * @package YeappLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page under Settings → Yeapp Login.
 */
class Yeapplogin_Admin {

	const AUTHOR_URL = 'https://yeappdigital.com/';
	const PAGE_SLUG  = 'yeapp-login';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		$self = new self();
		add_action( 'admin_menu', array( $self, 'register_menu' ) );
		add_action( 'admin_init', array( $self, 'register_settings' ) );
		add_action( 'admin_init', array( $self, 'privacy_policy' ) );
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_yeapplogin_clear_lockouts', array( $self, 'handle_clear_lockouts' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( YEAPPLOGIN_FILE ), array( $self, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $self, 'row_meta' ), 10, 2 );
	}

	/**
	 * Address of the settings page.
	 *
	 * @param string $tab Optional tab to open.
	 * @return string
	 */
	public static function page_url( $tab = '' ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		return $tab ? $url . '#' . $tab : $url;
	}

	/**
	 * Adds the settings page.
	 */
	public function register_menu() {
		add_options_page(
			esc_html__( 'Yeapp Login', 'yeapp-login' ),
			esc_html__( 'Yeapp Login', 'yeapp-login' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Links in the plugin list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'yeapp-login' ) . '</a>',
			'<a href="' . esc_url( self::page_url( 'help' ) ) . '">' . esc_html__( 'Help', 'yeapp-login' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Developer link in the plugin list row.
	 *
	 * @param array  $links Existing links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public function row_meta( $links, $file ) {
		if ( plugin_basename( YEAPPLOGIN_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener">Yeapp Digital</a>';
		}
		return $links;
	}

	/**
	 * Suggested text for Settings → Privacy.
	 */
	public function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'Yeapp Login stores answers to secret questions only as password hashes. When failed-login limiting is on, it keeps short-lived counters (WordPress transients) that are named after a hash of the visitor’s IP address and the username that was tried; they expire automatically after the lockout duration. No data is sent to the plugin author or any third party.', 'yeapp-login' );
		wp_add_privacy_policy_content( __( 'Yeapp Login', 'yeapp-login' ), wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Loads the admin assets on the settings page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'yeapplogin-admin-style', YEAPPLOGIN_URL . 'assets/css/admin.css', array(), YEAPPLOGIN_VERSION );
		wp_enqueue_script( 'yeapplogin-admin-script', YEAPPLOGIN_URL . 'assets/js/admin.js', array( 'jquery' ), YEAPPLOGIN_VERSION, true );
		wp_localize_script(
			'yeapplogin-admin-script',
			'yeapploginAdminL10n',
			array(
				'imagesTitle' => __( 'Background Images', 'yeapp-login' ),
				'logosTitle'  => __( 'Logo Images', 'yeapp-login' ),
				'addButton'   => __( 'Add', 'yeapp-login' ),
				'removeLabel' => __( 'Remove', 'yeapp-login' ),
			)
		);
	}

	/**
	 * Registers the setting.
	 */
	public function register_settings() {
		register_setting(
			'yeapplogin_settings_group',
			YEAPPLOGIN_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => yeapplogin_default_settings(),
			)
		);
	}

	/**
	 * Sanitizes and validates all settings input. This is the plugin's most
	 * critical security boundary: nothing reaches the database unchecked.
	 *
	 * @param array $input Raw form data.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		// Only users with manage_options may change settings.
		if ( ! current_user_can( 'manage_options' ) ) {
			add_settings_error( YEAPPLOGIN_OPTION, 'yeapplogin_no_perm', esc_html__( 'You do not have permission to change this setting.', 'yeapp-login' ) );
			return yeapplogin_get_settings();
		}

		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$output = array();

		// Image side: only one of the two allowed values.
		$side           = isset( $input['side'] ) ? sanitize_key( $input['side'] ) : 'right';
		$output['side'] = in_array( $side, array( 'left', 'right' ), true ) ? $side : 'right';

		// Image and logo lists: positive integers that are real image attachments.
		$output['images'] = $this->sanitize_attachment_ids( isset( $input['images'] ) ? $input['images'] : '' );
		$output['logos']  = $this->sanitize_attachment_ids( isset( $input['logos'] ) ? $input['logos'] : '' );

		// Checkboxes.
		$output['kenburns']       = ! empty( $input['kenburns'] ) ? '1' : '0';
		$output['secret_enabled'] = ! empty( $input['secret_enabled'] ) ? '1' : '0';
		$output['rate_limit_on']  = ! empty( $input['rate_limit_on'] ) ? '1' : '0';

		// Numbers: limited to a sensible range.
		$max_attempts              = isset( $input['max_attempts'] ) ? absint( $input['max_attempts'] ) : 5;
		$output['max_attempts']    = max( 1, min( 20, $max_attempts ) );
		$lockout_minutes           = isset( $input['lockout_minutes'] ) ? absint( $input['lockout_minutes'] ) : 15;
		$output['lockout_minutes'] = max( 1, min( 1440, $lockout_minutes ) );

		// Secret questions: every row needs a question text. If the answer is
		// left empty the old hash is kept, otherwise the new answer is hashed.
		// Answers are NEVER stored as plain text.
		$output['questions'] = array();
		if ( ! empty( $input['question_text'] ) && is_array( $input['question_text'] ) ) {
			$texts       = $input['question_text'];
			$new_answers = isset( $input['question_answer'] ) && is_array( $input['question_answer'] ) ? $input['question_answer'] : array();
			$old_hashes  = isset( $input['question_hash'] ) && is_array( $input['question_hash'] ) ? $input['question_hash'] : array();

			foreach ( $texts as $index => $raw_text ) {
				$question_text = sanitize_text_field( (string) $raw_text );
				if ( '' === trim( $question_text ) ) {
					continue; // Skip empty rows.
				}

				// Same normalisation as at login: sanitize, trim, lowercase.
				$new_answer = isset( $new_answers[ $index ] ) ? trim( sanitize_text_field( (string) $new_answers[ $index ] ) ) : '';
				$old_hash   = isset( $old_hashes[ $index ] ) ? preg_replace( '/[^A-Za-z0-9$.\/]/', '', (string) $old_hashes[ $index ] ) : '';

				if ( '' !== $new_answer ) {
					$hash = wp_hash_password( strtolower( $new_answer ) );
				} elseif ( '' !== $old_hash ) {
					$hash = $old_hash;
				} else {
					// Neither a new answer nor an old hash: the question would be unsafe, skip it.
					continue;
				}

				$output['questions'][] = array(
					'question' => $question_text,
					'hash'     => $hash,
				);
			}
		}

		// At most 20 questions (guards against oversized settings data).
		$output['questions'] = array_slice( $output['questions'], 0, 20 );

		return $output;
	}

	/**
	 * Turns a comma-separated ID list into an array of existing image attachment IDs.
	 *
	 * @param string $raw Comma-separated IDs.
	 * @return array<int>
	 */
	private function sanitize_attachment_ids( $raw ) {
		$raw   = is_string( $raw ) ? $raw : '';
		$ids   = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
		$valid = array();
		foreach ( $ids as $id ) {
			if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
				$mime = get_post_mime_type( $id );
				if ( $mime && 0 === strpos( $mime, 'image/' ) ) {
					$valid[] = $id;
				}
			}
		}
		return array_values( array_unique( $valid ) );
	}

	/**
	 * Clears every lockout (admin-post handler).
	 */
	public function handle_clear_lockouts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'yeapp-login' ), 403 );
		}
		check_admin_referer( 'yeapplogin_clear_lockouts' );

		$cleared = Yeapplogin_Login::clear_all_lockouts();

		wp_safe_redirect( add_query_arg( 'yeapplogin_cleared', (int) $cleared, self::page_url( 'security' ) ) );
		exit;
	}

	/**
	 * Renders the settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'yeapp-login' ) );
		}

		$settings = yeapplogin_get_settings();
		$opt      = YEAPPLOGIN_OPTION;

		$cleared = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only count shown after the nonce-protected admin-post action.
		if ( isset( $_GET['yeapplogin_cleared'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$cleared = absint( wp_unslash( $_GET['yeapplogin_cleared'] ) );
		}
		?>
		<div class="wrap yeapplogin-wrap">
			<h1><?php esc_html_e( 'Yeapp Login', 'yeapp-login' ); ?></h1>
			<p><?php esc_html_e( 'Manage the appearance of the wp-login.php page and its login security layers from here.', 'yeapp-login' ); ?></p>

			<nav class="nav-tab-wrapper yeapplogin-tabs-nav">
				<button type="button" class="nav-tab yeapplogin-tab-btn yeapplogin-tab-active nav-tab-active" data-tab="info"><?php esc_html_e( 'General Information', 'yeapp-login' ); ?></button>
				<button type="button" class="nav-tab yeapplogin-tab-btn" data-tab="layout"><?php esc_html_e( 'Layout and Images', 'yeapp-login' ); ?></button>
				<button type="button" class="nav-tab yeapplogin-tab-btn" data-tab="secret"><?php esc_html_e( 'Secret Question & Answer', 'yeapp-login' ); ?></button>
				<button type="button" class="nav-tab yeapplogin-tab-btn" data-tab="security"><?php esc_html_e( 'Security', 'yeapp-login' ); ?></button>
				<button type="button" class="nav-tab yeapplogin-tab-btn" data-tab="help"><?php esc_html_e( 'Help & Setup', 'yeapp-login' ); ?></button>
			</nav>

			<form method="post" action="options.php">
				<?php settings_fields( 'yeapplogin_settings_group' ); ?>

				<div class="yeapplogin-tab-panel yeapplogin-tab-active" data-tab="info">
					<?php $this->render_info_tab(); ?>
				</div>

				<div class="yeapplogin-tab-panel" data-tab="layout">
					<h2><?php esc_html_e( 'Layout', 'yeapp-login' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Which side is the image on?', 'yeapp-login' ); ?></th>
							<td>
								<label>
									<input type="radio" name="<?php echo esc_attr( $opt ); ?>[side]" value="left" <?php checked( $settings['side'], 'left' ); ?> />
									<?php esc_html_e( 'Image on the left, form on the right', 'yeapp-login' ); ?>
								</label><br />
								<label>
									<input type="radio" name="<?php echo esc_attr( $opt ); ?>[side]" value="right" <?php checked( $settings['side'], 'right' ); ?> />
									<?php esc_html_e( 'Image on the right, form on the left', 'yeapp-login' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Ken Burns effect', 'yeapp-login' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[kenburns]" value="1" <?php checked( $settings['kenburns'], '1' ); ?> />
									<?php esc_html_e( 'Apply a slow zoom/pan animation to the background image', 'yeapp-login' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Background Images', 'yeapp-login' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Add multiple images; a random one is shown on each page load.', 'yeapp-login' ); ?></p>
					<input type="hidden" id="yeapplogin-images-ids" name="<?php echo esc_attr( $opt ); ?>[images]" value="<?php echo esc_attr( implode( ',', $settings['images'] ) ); ?>" />
					<div id="yeapplogin-images-preview" class="yeapplogin-media-preview">
						<?php foreach ( $settings['images'] as $id ) : ?>
							<?php $this->render_thumb( $id ); ?>
						<?php endforeach; ?>
					</div>
					<p><button type="button" class="button" id="yeapplogin-select-images"><?php esc_html_e( 'Select / Add Image', 'yeapp-login' ); ?></button></p>

					<h2><?php esc_html_e( 'Logo Variations', 'yeapp-login' ); ?></h2>
					<p class="description"><?php esc_html_e( 'The logo(s) shown above the form. If you add more than one, a random one is chosen on each login. If you don\'t add any, the default Yeapp logo is used.', 'yeapp-login' ); ?></p>
					<input type="hidden" id="yeapplogin-logos-ids" name="<?php echo esc_attr( $opt ); ?>[logos]" value="<?php echo esc_attr( implode( ',', $settings['logos'] ) ); ?>" />
					<div id="yeapplogin-logos-preview" class="yeapplogin-media-preview">
						<?php foreach ( $settings['logos'] as $id ) : ?>
							<?php $this->render_thumb( $id ); ?>
						<?php endforeach; ?>
					</div>
					<p><button type="button" class="button" id="yeapplogin-select-logos"><?php esc_html_e( 'Select / Add Logo', 'yeapp-login' ); ?></button></p>
				</div>

				<div class="yeapplogin-tab-panel" data-tab="secret">
					<h2><?php esc_html_e( 'Secret Question & Answer Layer', 'yeapp-login' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable', 'yeapp-login' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[secret_enabled]" value="1" <?php checked( $settings['secret_enabled'], '1' ); ?> />
									<?php esc_html_e( 'Add an extra secret question-and-answer field to the login form', 'yeapp-login' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Even if the username and password are correct, login is blocked if the answer is wrong. Answers are stored hashed (encrypted) and never appear as plain text.', 'yeapp-login' ); ?></p>
							</td>
						</tr>
					</table>

					<div id="yeapplogin-questions-wrap">
						<?php
						if ( ! empty( $settings['questions'] ) ) {
							foreach ( $settings['questions'] as $q ) {
								$this->render_question_row( $q['question'], $q['hash'] );
							}
						}
						?>
					</div>
					<p><button type="button" class="button" id="yeapplogin-add-question"><?php esc_html_e( '+ Add Question', 'yeapp-login' ); ?></button></p>
				</div>

				<div class="yeapplogin-tab-panel" data-tab="security">
					<h2><?php esc_html_e( 'Failed Login Limiting', 'yeapp-login' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable', 'yeapp-login' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[rate_limit_on]" value="1" <?php checked( $settings['rate_limit_on'], '1' ); ?> />
									<?php esc_html_e( 'Apply failed-attempt limiting per IP address (brute-force protection)', 'yeapp-login' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="yeapplogin-max-attempts"><?php esc_html_e( 'Maximum number of attempts', 'yeapp-login' ); ?></label></th>
							<td><input type="number" min="1" max="20" id="yeapplogin-max-attempts" name="<?php echo esc_attr( $opt ); ?>[max_attempts]" value="<?php echo esc_attr( $settings['max_attempts'] ); ?>" class="small-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="yeapplogin-lockout-minutes"><?php esc_html_e( 'Lockout duration (minutes)', 'yeapp-login' ); ?></label></th>
							<td><input type="number" min="1" max="1440" id="yeapplogin-lockout-minutes" name="<?php echo esc_attr( $opt ); ?>[lockout_minutes]" value="<?php echo esc_attr( $settings['lockout_minutes'] ); ?>" class="small-text" /></td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Login Lockouts', 'yeapp-login' ); ?></h2>
					<?php if ( null !== $cleared ) : ?>
						<div class="notice notice-success inline"><p>
							<?php
							printf(
								/* translators: %d: number of cleared records */
								esc_html__( '%d record(s) cleared. Users can log in right away.', 'yeapp-login' ),
								(int) $cleared
							);
							?>
						</p></div>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'If users get a "Too many failed attempts" error, you can clear all lockouts here.', 'yeapp-login' ); ?></p>
					<p>
						<button type="submit" class="button button-secondary" form="yeapplogin-clear-form">
							<?php esc_html_e( 'Clear All Login Lockouts', 'yeapp-login' ); ?>
						</button>
					</p>
				</div>

				<div class="yeapplogin-tab-panel" data-tab="help">
					<?php $this->render_help_tab(); ?>
				</div>

				<?php submit_button( __( 'Save Settings', 'yeapp-login' ) ); ?>
			</form>

			<form method="post" id="yeapplogin-clear-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="yeapplogin_clear_lockouts" />
				<?php wp_nonce_field( 'yeapplogin_clear_lockouts' ); ?>
			</form>

			<p class="yeapplogin-footer">
				<?php
				printf(
					/* translators: %s: link to Yeapp Digital */
					wp_kses_post( __( 'Developed by %s', 'yeapp-login' ) ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener">Yeapp Digital</a>'
				);
				?>
			</p>
		</div>

		<template id="yeapplogin-question-row-template">
			<?php $this->render_question_row( '', '' ); ?>
		</template>
		<?php
	}

	/**
	 * "General Information" tab: a short, settings-free description.
	 */
	private function render_info_tab() {
		?>
		<div class="yeapplogin-info-box">
			<div class="yeapplogin-info-logo">
				<img src="<?php echo esc_url( YEAPPLOGIN_DEFAULT_LOGO_URL ); ?>" alt="Yeapp Login" width="140" />
			</div>
			<h2><?php esc_html_e( 'What is Yeapp Login?', 'yeapp-login' ); ?></h2>
			<p>
				<?php esc_html_e( 'Yeapp Login is a plugin that transforms the WordPress login page (wp-login.php) into a split-screen design that matches your brand, and adds extra login security layers.', 'yeapp-login' ); ?>
			</p>

			<h3><?php esc_html_e( 'What can it do?', 'yeapp-login' ); ?></h3>
			<ul class="yeapplogin-info-list">
				<li><?php esc_html_e( 'Splits the login page exactly in half — one side an image, the other the form; the image side (left/right) is selectable.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'You can upload multiple background images and logos; a random one is shown on each visit.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Optionally, a slow zoom/pan (Ken Burns) animation is applied to the background image.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'An extra secret question, which must be answered correctly, can be added below the username and password; answers are stored securely (hashed).', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Protects against brute-force attacks by limiting failed login attempts per IP address.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Translation-ready; languages are delivered through translate.wordpress.org.', 'yeapp-login' ); ?></li>
			</ul>

			<h3><?php esc_html_e( 'How is it used?', 'yeapp-login' ); ?></h3>
			<p><?php esc_html_e( 'Use the tabs above: "Layout and Images" for appearance, "Secret Question & Answer" for extra verification questions, and "Security" for failed-attempt limiting. After saving your changes, we recommend testing the wp-login.php page while logged out (in a private/incognito window).', 'yeapp-login' ); ?></p>

			<p class="yeapplogin-info-meta">
				<?php
				printf(
					/* translators: 1: plugin version, 2: developer link */
					esc_html__( 'Version %1$s — Developer: %2$s', 'yeapp-login' ),
					esc_html( YEAPPLOGIN_VERSION ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener noreferrer">Yeapp Digital</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * "Help & Setup" tab.
	 */
	private function render_help_tab() {
		?>
		<div class="yeapplogin-info-box">
			<h2><?php esc_html_e( 'Quick start', 'yeapp-login' ); ?></h2>
			<p><?php esc_html_e( 'Yeapp Login works right after activation: the split-screen design and the failed-login limiting are active with default values. Everything below is optional.', 'yeapp-login' ); ?></p>
			<ol class="yeapplogin-steps">
				<li><?php esc_html_e( 'Open the "Layout and Images" tab, choose which side the image appears on and add one or more background images and logos.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Optional: open "Secret Question & Answer", enable the layer and add at least one question with its answer.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Optional: open "Security" and adjust the maximum number of attempts and the lockout duration.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Click "Save Settings".', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Open wp-login.php in a private/incognito window (while logged out) and test the new login page.', 'yeapp-login' ); ?></li>
			</ol>

			<h2><?php esc_html_e( 'Good to know', 'yeapp-login' ); ?></h2>
			<ul class="yeapplogin-info-list">
				<li><?php esc_html_e( 'Answers are not case-sensitive for the letters A–Z, but accented and Turkish letters (such as ç, ğ, ı, ö, ş, ü, İ) must be typed exactly as saved. Answers are stored only as password hashes, so nobody (including you) can read them back; to change an answer, type a new one.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'The secret question is not real two-factor authentication. It adds an extra obstacle; we recommend also using a trusted 2FA plugin.', 'yeapp-login' ); ?></li>
				<li><?php esc_html_e( 'Failed-login limiting works per IP address and username: one person\'s typos do not lock everybody who shares the same network.', 'yeapp-login' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Troubleshooting', 'yeapp-login' ); ?></h2>

			<details>
				<summary><?php esc_html_e( 'I locked myself out', 'yeapp-login' ); ?></summary>
				<p><?php esc_html_e( 'Lockouts expire on their own (15 minutes by default). To remove them immediately, ask another administrator to use "Clear All Login Lockouts" on the Security tab. If nobody can log in, disable the plugin by renaming the folder wp-content/plugins/yeapp-login through FTP or your hosting file manager (or run "wp plugin deactivate yeapp-login" with WP-CLI), log in, rename it back and clear the lockouts.', 'yeapp-login' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'Everybody gets locked out at once', 'yeapp-login' ); ?></summary>
				<p><?php echo wp_kses_post( __( 'If your site is behind a reverse proxy or CDN (for example Cloudflare), WordPress sees the proxy\'s address instead of the visitor\'s. Use the <code>yeapplogin_client_ip</code> filter to return the real visitor IP from the header your host recommends.', 'yeapp-login' ) ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'My mobile app or REST login is rejected', 'yeapp-login' ); ?></summary>
				<p><?php esc_html_e( 'The secret question is only required on the wp-login.php form. REST API, XML-RPC and WP-CLI logins are not asked for it, but they are still covered by the failed-login limiting.', 'yeapp-login' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'How does the image look on my phone?', 'yeapp-login' ); ?></summary>
				<p><?php esc_html_e( 'On screens narrower than 783 pixels the image is shown as a slim banner above the form and the form uses the full width.', 'yeapp-login' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'The image or logo never changes', 'yeapp-login' ); ?></summary>
				<p><?php esc_html_e( 'A random image is picked on every page load, so a single image or logo is always the same. Also make sure the login page is not cached by a caching plugin or CDN.', 'yeapp-login' ); ?></p>
			</details>
			<details>
				<summary><?php esc_html_e( 'Where did the language selector go?', 'yeapp-login' ); ?></summary>
				<p><?php esc_html_e( 'The language dropdown on the login page is hidden on purpose to keep the split-screen layout clean.', 'yeapp-login' ); ?></p>
			</details>

			<h2><?php esc_html_e( 'Need more help?', 'yeapp-login' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: link to Yeapp Digital */
					wp_kses_post( __( 'Visit %s and get in touch with us. Please include your WordPress and PHP versions and the exact error message.', 'yeapp-login' ) ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener">yeappdigital.com</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Prints one image or logo thumbnail with its remove button.
	 *
	 * @param int $id Attachment ID.
	 */
	private function render_thumb( $id ) {
		$id  = absint( $id );
		$src = wp_get_attachment_image_url( $id, 'thumbnail' );
		if ( ! $src ) {
			return;
		}
		?>
		<span class="yeapplogin-thumb" data-id="<?php echo esc_attr( $id ); ?>">
			<img src="<?php echo esc_url( $src ); ?>" alt="" />
			<button type="button" class="yeapplogin-thumb-remove" aria-label="<?php esc_attr_e( 'Remove', 'yeapp-login' ); ?>">&times;</button>
		</span>
		<?php
	}

	/**
	 * Prints one secret question row.
	 *
	 * @param string $question Question text.
	 * @param string $hash     Existing answer hash, if any.
	 */
	private function render_question_row( $question = '', $hash = '' ) {
		$opt = YEAPPLOGIN_OPTION;
		?>
		<div class="yeapplogin-question-row">
			<p>
				<label>
					<?php esc_html_e( 'Question:', 'yeapp-login' ); ?><br />
					<input type="text" class="regular-text" name="<?php echo esc_attr( $opt ); ?>[question_text][]" value="<?php echo esc_attr( $question ); ?>" placeholder="<?php esc_attr_e( 'E.g.: What is your first pet\'s name?', 'yeapp-login' ); ?>" />
				</label>
			</p>
			<p>
				<label>
					<?php esc_html_e( 'Answer (type to change it, or leave blank to keep it unchanged):', 'yeapp-login' ); ?><br />
					<input type="text" class="regular-text" name="<?php echo esc_attr( $opt ); ?>[question_answer][]" value="" autocomplete="off" />
				</label>
				<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[question_hash][]" value="<?php echo esc_attr( $hash ); ?>" />
			</p>
			<p><button type="button" class="button-link-delete yeapplogin-remove-question"><?php esc_html_e( 'Remove this question', 'yeapp-login' ); ?></button></p>
			<hr />
		</div>
		<?php
	}
}
