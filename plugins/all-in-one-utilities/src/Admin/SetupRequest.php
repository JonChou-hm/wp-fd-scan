<?php
/**
 * Request Setup: ask WordTenance to install and configure the plugins.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All-In-One Utilities → Request Setup. An administrator who finds the
 * plugins hard to set up picks the installed ones to configure (a tag
 * input over a plain checkbox list, so it works without JavaScript),
 * describes what they need, and agrees to share the site details listed
 * on the page. The request is emailed to WordTenance support
 * (`SupportRequest::support_email()`), with replies to the address they
 * entered. Support replies with an estimate in hours; nothing starts
 * until the admin approves it.
 */
final class SetupRequest {

	public const PAGE = 'aiou-setup-request';

	private const ACTION      = 'aiou_send_setup_request';
	private const MAX_MESSAGE = 5000;
	private const COOLDOWN    = MINUTE_IN_SECONDS;

	/**
	 * The plugin family: plugin file => name.
	 *
	 * @return array<string,string>
	 */
	private static function plugin_family(): array {
		return array(
			'all-in-one-utilities/all-in-one-utilities.php' => 'All-in-One Utilities',
			'all-in-one-utilities-pro/all-in-one-utilities-pro.php' => 'All-in-One Utilities Pro',
			'all-in-one-utilities-woo-addon/all-in-one-utilities-woo-addon.php' => 'All-in-One Utilities Woo Add-on',
			'all-in-one-utilities-tools/all-in-one-utilities-tools.php' => 'All-in-One Utilities Tools',
			'all-in-one-utilities-chat/all-in-one-utilities-chat.php' => 'All-in-One Utilities Chat',
		);
	}

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * The submenu.
	 *
	 * @return void
	 */
	public function menu(): void {
		add_submenu_page(
			Menu::SLUG,
			__( 'Request Setup', 'all-in-one-utilities' ),
			__( 'Request Setup', 'all-in-one-utilities' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * The tag input's script, on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::PAGE ) ) {
			return;
		}

		wp_enqueue_script( 'aiou-setup-request', AIOU_URL . 'assets/js/setup-request.js', array(), Menu::asset_version( 'assets/js/setup-request.js' ), true );
		wp_localize_script(
			'aiou-setup-request',
			'aiouSetupRequest',
			array(
				'placeholder' => __( 'Type to add a plugin…', 'all-in-one-utilities' ),
				/* translators: %s: plugin name */
				'remove'      => __( 'Remove %s', 'all-in-one-utilities' ),
				'none'        => __( 'No more plugins to add.', 'all-in-one-utilities' ),
				'noMatch'     => __( 'No installed plugin matches.', 'all-in-one-utilities' ),
				'required'    => __( 'Choose at least one plugin to configure.', 'all-in-one-utilities' ),
			)
		);
	}

	/**
	 * The family plugins installed on this site.
	 *
	 * @return array<string,array{name:string,version:string,active:bool}> Keyed by a short id.
	 */
	public static function installed(): array {

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		$found   = array();

		foreach ( self::plugin_family() as $plugin_file => $name ) {
			if ( isset( $plugins[ $plugin_file ] ) ) {
				$found[ sanitize_key( dirname( $plugin_file ) ) ] = array(
					'name'    => $name,
					'version' => (string) $plugins[ $plugin_file ]['Version'],
					'active'  => is_plugin_active( $plugin_file ),
				);
			}
		}

		return $found;
	}

	/**
	 * The site details sent with a request -- shown on the page first, so
	 * the admin sees exactly what is shared. No passwords, keys or content.
	 *
	 * @return array<string,string> Label => value.
	 */
	public static function site_details(): array {

		global $wp_version;

		$theme   = wp_get_theme();
		$plugins = array();

		foreach ( self::installed() as $plugin ) {
			$plugins[] = $plugin['name'] . ' ' . $plugin['version'] . ( $plugin['active'] ? '' : ' (' . __( 'inactive', 'all-in-one-utilities' ) . ')' );
		}

		$details = array(
			__( 'Site name', 'all-in-one-utilities' )      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			__( 'Site address', 'all-in-one-utilities' )   => home_url(),
			__( 'WordPress', 'all-in-one-utilities' )      => (string) $wp_version . ( is_multisite() ? ' (' . __( 'multisite', 'all-in-one-utilities' ) . ')' : '' ),
			__( 'PHP', 'all-in-one-utilities' )            => PHP_VERSION,
			__( 'Language', 'all-in-one-utilities' )       => get_locale(),
			__( 'Theme', 'all-in-one-utilities' )          => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			__( 'WooCommerce', 'all-in-one-utilities' )    => defined( 'WC_VERSION' ) ? (string) WC_VERSION : __( 'not active', 'all-in-one-utilities' ),
			__( 'Active plugins', 'all-in-one-utilities' ) => (string) count( (array) get_option( 'active_plugins', array() ) ),
			__( 'Installed plugins', 'all-in-one-utilities' ) => implode( ', ', $plugins ),
		);

		return $details;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {

		$installed = self::installed();
		$user      = wp_get_current_user();
		$notice    = get_transient( 'aiou_setup_notice_' . get_current_user_id() );
		$draft     = is_array( $notice ) && ! empty( $notice['draft'] ) ? (array) $notice['draft'] : array();
		$draft     = wp_parse_args(
			$draft,
			array(
				'name'    => $user->display_name,
				'email'   => $user->user_email,
				'plugins' => array(),
				'message' => '',
				'consent' => false,
			)
		);

		delete_transient( 'aiou_setup_notice_' . get_current_user_id() );

		AdminShell::page_start(
			array(
				'title'       => __( 'Request Setup', 'all-in-one-utilities' ),
				'description' => __( 'Finding the setup hard? Ask us to install and configure the plugins for you. We reply with an estimate of the hours needed, and start only once you approve it.', 'all-in-one-utilities' ),
				'class'       => 'aiou-setup',
			)
		);
		?>
		<?php if ( is_array( $notice ) ) : ?>
			<div id="aiou-setup-notice" class="notice notice-<?php echo esc_attr( (string) $notice['type'] ); ?> inline aiou-setup__notice" role="<?php echo 'error' === $notice['type'] ? 'alert' : 'status'; ?>"><p><?php echo esc_html( (string) $notice['message'] ); ?></p></div>
		<?php endif; ?>

		<section class="aiou-settings-section" aria-labelledby="aiou-setup-title">
			<h2 id="aiou-setup-title"><?php esc_html_e( 'Your request', 'all-in-one-utilities' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: support email address */
					esc_html__( 'Sent to %s. Replies come to the email address below.', 'all-in-one-utilities' ),
					'<strong>' . esc_html( SupportRequest::support_email() ) . '</strong>'
				);
				?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-setup__form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::ACTION ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="aiou-setup-name"><?php esc_html_e( 'Your name', 'all-in-one-utilities' ); ?></label></th>
							<td><input type="text" id="aiou-setup-name" name="name" class="regular-text" maxlength="100" value="<?php echo esc_attr( (string) $draft['name'] ); ?>" required autocomplete="name" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="aiou-setup-email"><?php esc_html_e( 'Your email', 'all-in-one-utilities' ); ?></label></th>
							<td><input type="email" id="aiou-setup-email" name="email" class="regular-text" value="<?php echo esc_attr( (string) $draft['email'] ); ?>" required autocomplete="email" /></td>
						</tr>
						<tr>
							<th scope="row"><span id="aiou-setup-plugins-label"><?php esc_html_e( 'Plugins to configure', 'all-in-one-utilities' ); ?></span></th>
							<td>
								<fieldset class="aiou-setup__plugins" data-aiou-tags aria-labelledby="aiou-setup-plugins-label" aria-describedby="aiou-setup-plugins-help">
									<?php foreach ( $installed as $id => $plugin ) : ?>
										<label class="aiou-setup__plugin">
											<input type="checkbox" name="plugins[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, (array) $draft['plugins'], true ) ); ?> data-label="<?php echo esc_attr( $plugin['name'] ); ?>" />
											<?php echo esc_html( $plugin['name'] ); ?>
											<?php if ( ! $plugin['active'] ) : ?>
												<span class="aiou-muted">(<?php esc_html_e( 'installed, not active', 'all-in-one-utilities' ); ?>)</span>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
								<p class="description" id="aiou-setup-plugins-help"><?php esc_html_e( 'Only the All-in-One Utilities plugins installed on this site are listed.', 'all-in-one-utilities' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aiou-setup-message"><?php esc_html_e( 'What you need', 'all-in-one-utilities' ); ?></label></th>
							<td>
								<textarea id="aiou-setup-message" name="message" rows="8" class="large-text" maxlength="<?php echo esc_attr( (string) self::MAX_MESSAGE ); ?>" required placeholder="<?php esc_attr_e( 'e.g. Set up the custom login page with our logo, limit login attempts, and configure order rewards for our shop.', 'all-in-one-utilities' ); ?>"><?php echo esc_textarea( (string) $draft['message'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'The more detail you give, the more accurate the estimate.', 'all-in-one-utilities' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Site details', 'all-in-one-utilities' ); ?></th>
							<td>
								<p class="description"><?php esc_html_e( 'Sent with your request, so we can estimate the work:', 'all-in-one-utilities' ); ?></p>
								<dl class="aiou-setup__details">
									<?php foreach ( self::site_details() as $label => $value ) : ?>
										<dt><?php echo esc_html( $label ); ?></dt>
										<dd><?php echo esc_html( $value ); ?></dd>
									<?php endforeach; ?>
								</dl>
								<label class="aiou-setup__consent">
									<input type="checkbox" name="consent" value="1" required <?php checked( ! empty( $draft['consent'] ) ); ?> />
									<?php esc_html_e( 'I agree to share the site details above with WordTenance for this request.', 'all-in-one-utilities' ); ?>
								</label>
							</td>
						</tr>
					</tbody>
				</table>
				<div class="aiou-list__footer">
					<button type="submit" class="aiou-btn"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( 'Send request', 'all-in-one-utilities' ); ?></button>
				</div>
			</form>
		</section>
		<?php
		AdminShell::page_aside();
		?>
					<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'How it works', 'all-in-one-utilities' ); ?>">
						<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'How it works', 'all-in-one-utilities' ); ?></h2>
						<div class="aiou-doc-panel__body">
							<ol class="aiou-setup__steps">
								<li><?php esc_html_e( 'Send your request: the plugins and what you need.', 'all-in-one-utilities' ); ?></li>
								<li><?php esc_html_e( 'We reply by email with the hours it needs.', 'all-in-one-utilities' ); ?></li>
								<li><?php esc_html_e( 'You approve the estimate, and we start the work.', 'all-in-one-utilities' ); ?></li>
							</ol>
							<p><?php esc_html_e( 'Nothing is charged or changed on your site until you approve.', 'all-in-one-utilities' ); ?></p>
						</div>
					</aside>
		<?php
		AdminShell::page_end();
	}

	/**
	 * Email the request to support.
	 *
	 * @return void
	 */
	public function handle(): void {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$installed = self::installed();
		$name      = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$email     = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$message   = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$consent   = ! empty( $_POST['consent'] );
		$plugins   = isset( $_POST['plugins'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['plugins'] ) ) : array();
		$plugins   = array_values( array_intersect( $plugins, array_keys( $installed ) ) ); // Only plugins installed here.

		$draft = array(
			'name'    => $name,
			'email'   => $email,
			'plugins' => $plugins,
			'message' => $message,
			'consent' => $consent,
		);

		if ( '' === $name ) {
			$this->back( 'error', __( 'Enter your name.', 'all-in-one-utilities' ), $draft );
		}

		if ( ! is_email( $email ) ) {
			$this->back( 'error', __( 'Enter a valid email address for the reply.', 'all-in-one-utilities' ), $draft );
		}

		if ( ! $plugins ) {
			$this->back( 'error', __( 'Choose at least one plugin to configure.', 'all-in-one-utilities' ), $draft );
		}

		if ( '' === trim( $message ) ) {
			$this->back( 'error', __( 'Describe what you need set up.', 'all-in-one-utilities' ), $draft );
		}

		if ( mb_strlen( $message ) > self::MAX_MESSAGE ) {
			/* translators: %d: maximum number of characters */
			$this->back( 'error', sprintf( __( 'The message is too long (%d characters at most).', 'all-in-one-utilities' ), self::MAX_MESSAGE ), $draft );
		}

		if ( ! $consent ) {
			$this->back( 'error', __( 'Tick the box to agree to share the site details, so we can estimate the work.', 'all-in-one-utilities' ), $draft );
		}

		$lock = 'aiou_setup_sent_' . get_current_user_id();
		if ( get_transient( $lock ) ) {
			$this->back( 'error', __( 'A request was just sent. Please wait a minute before sending another.', 'all-in-one-utilities' ), $draft );
		}

		$names = array();
		foreach ( $plugins as $id ) {
			$names[] = $installed[ $id ]['name'];
		}

		$details = array();
		foreach ( self::site_details() as $label => $value ) {
			$details[] = $label . ': ' . $value;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = implode(
			"\n",
			array(
				'Setup request',
				'',
				'From: ' . $name . ' <' . $email . '>',
				'Plugins to configure: ' . implode( ', ', $names ),
				'',
				'What they need:',
				$message,
				'',
				'-- ',
				'Site details (shared with the requester\'s consent):',
				implode( "\n", $details ),
			)
		);

		$sent = wp_mail(
			SupportRequest::support_email(),
			'[' . $site . '] Setup request: ' . implode( ', ', $names ),
			$body,
			array( 'Reply-To: ' . $name . ' <' . $email . '>' )
		);

		if ( ! $sent ) {
			$this->back( 'error', __( 'The request could not be sent. Check that this site can send email (see the Email Log), then try again.', 'all-in-one-utilities' ), $draft );
		}

		set_transient( $lock, 1, self::COOLDOWN );

		$this->back(
			'success',
			sprintf(
				/* translators: %s: the requester's email address */
				__( 'Request sent. We\'ll reply to %s with an estimate of the hours needed; nothing starts until you approve it.', 'all-in-one-utilities' ),
				$email
			)
		);
	}

	/**
	 * Store a one-time notice (and the draft, after an error) and go back.
	 *
	 * @param string              $type    'success' or 'error'.
	 * @param string              $message Notice text.
	 * @param array<string,mixed> $draft   What was typed, to show again.
	 * @return never
	 */
	private function back( string $type, string $message, array $draft = array() ) {

		set_transient(
			'aiou_setup_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
				'draft'   => $draft,
			),
			5 * MINUTE_IN_SECONDS
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '#aiou-setup-notice' ) );
		exit;
	}
}
