<?php
/**
 * Admin menu, settings page and control room page.
 *
 * @package Radio42ControlCenter
 */

defined( 'ABSPATH' ) || exit;

final class R42CC_Admin {

	/** @var string[] Page hooks registered for our admin screens. */
	private static $page_hooks = array();

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		// The token lives in this option: keep it out of the autoloaded options loaded on every request.
		add_action( 'add_option_' . R42CC_Client::OPTION, array( self::class, 'no_autoload' ) );
		add_action( 'update_option_' . R42CC_Client::OPTION, array( self::class, 'no_autoload' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( R42CC_FILE ), array( self::class, 'action_links' ) );
	}

	public static function menu(): void {
		$cap = R42CC_Ajax::capability();
		self::$page_hooks[] = add_menu_page(
			__( 'Radio 42', 'radio-42-control-center' ),
			__( 'Radio 42', 'radio-42-control-center' ),
			$cap,
			'r42cc',
			array( self::class, 'render_control_room' ),
			'dashicons-megaphone',
			58
		);
		add_submenu_page( 'r42cc', __( 'Control room', 'radio-42-control-center' ), __( 'Control room', 'radio-42-control-center' ), $cap, 'r42cc', array( self::class, 'render_control_room' ) );
		self::$page_hooks[] = add_submenu_page( 'r42cc', __( 'Radio 42 settings', 'radio-42-control-center' ), __( 'Settings', 'radio-42-control-center' ), $cap, 'r42cc-settings', array( self::class, 'render_settings' ) );
	}

	/**
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=r42cc-settings' ) ) . '">' . esc_html__( 'Settings', 'radio-42-control-center' ) . '</a>' );
		return $links;
	}

	public static function register_settings(): void {
		register_setting(
			'r42cc',
			R42CC_Client::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * @param mixed $input Raw submitted settings.
	 * @return array{api_url:string,api_token:string,live_port:int,verify_ssl:bool}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$old   = get_option( R42CC_Client::OPTION, array() );
		$old   = is_array( $old ) ? $old : array();

		// A field that is not submitted (greyed out because wp-config.php defines it) keeps its saved value.
		$url = isset( $input['api_url'] )
			? esc_url_raw( trim( (string) $input['api_url'] ), array( 'http', 'https' ) )
			: ( isset( $old['api_url'] ) ? (string) $old['api_url'] : '' );

		// An empty token field means "keep the current one".
		$token = isset( $input['api_token'] ) ? trim( (string) $input['api_token'] ) : '';
		if ( '' === $token ) {
			$token = isset( $old['api_token'] ) ? (string) $old['api_token'] : '';
		}

		$port = isset( $input['live_port'] ) ? absint( $input['live_port'] ) : ( isset( $old['live_port'] ) ? (int) $old['live_port'] : 8005 );

		$verify = isset( $input['verify_ssl'] ) ? (bool) (int) $input['verify_ssl'] : ( isset( $old['verify_ssl'] ) ? (bool) $old['verify_ssl'] : true );

		return array(
			'api_url'   => untrailingslashit( $url ),
			'api_token' => preg_replace( '/[\x00-\x20\x7F]/', '', $token ), // Only whitespace and control characters are removed: generated secrets may hold any symbol.
			'live_port'  => ( $port >= 1 && $port <= 65535 ) ? $port : 8005,
			'verify_ssl' => $verify,
		);
	}

	/**
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, self::$page_hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'r42cc-admin', R42CC_URL . 'assets/admin.css', array(), R42CC_VERSION );
		wp_enqueue_script( 'r42cc-admin', R42CC_URL . 'assets/admin.js', array(), R42CC_VERSION, array( 'in_footer' => true ) );

		wp_localize_script(
			'r42cc-admin',
			'R42CC',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'r42cc' ),
				'maxUpload' => wp_max_upload_size(),
				'i18n'      => array(
					'live'         => __( 'LIVE', 'radio-42-control-center' ),
					'auto'         => __( 'AUTOMATIC', 'radio-42-control-center' ),
					'liveNote'     => __( 'A host is on air. The playlist resumes when they disconnect.', 'radio-42-control-center' ),
					'autoNote'     => __( 'The playlist is running.', 'radio-42-control-center' ),
					'nothing'      => __( 'Nothing playing yet', 'radio-42-control-center' ),
					'unknownTitle' => __( 'Untitled', 'radio-42-control-center' ),
					'listeners'    => __( 'Listeners', 'radio-42-control-center' ),
					'queueEmpty'   => __( 'The queue is empty. Add a sound from the library below.', 'radio-42-control-center' ),
					'libEmpty'     => __( 'No sound yet. Upload one above.', 'radio-42-control-center' ),
					'noMatch'      => __( 'No sound matches your search.', 'radio-42-control-center' ),
						'showMore'     => __( 'Show more', 'radio-42-control-center' ),
					'enqueue'      => __( 'Play next', 'radio-42-control-center' ),
					'delete'       => __( 'Delete', 'radio-42-control-center' ),
					'removeFrom'   => __( 'Remove from playlist', 'radio-42-control-center' ),
					'putBack'      => __( 'Put back in playlist', 'radio-42-control-center' ),
					'removedMsg'   => __( 'Sound removed from the playlist. It is kept and can be put back.', 'radio-42-control-center' ),
					'restoredMsg'  => __( 'Sound put back in the playlist.', 'radio-42-control-center' ),
					'removedEmpty' => __( 'No sound has been removed from the playlist.', 'radio-42-control-center' ),
					'confirmDel'   => __( 'Delete this sound for good?', 'radio-42-control-center' ),
					'queued'       => __( 'Added to the queue.', 'radio-42-control-center' ),
					'deleted'      => __( 'Sound deleted.', 'radio-42-control-center' ),
					'skipped'      => __( 'Skipping to the next track.', 'radio-42-control-center' ),
					'uploading'    => __( 'Uploading…', 'radio-42-control-center' ),
					'uploaded'     => __( 'uploaded', 'radio-42-control-center' ),
					'tooBig'       =>
						/* translators: %s: maximum upload size, e.g. "64 MB". */
						__( 'File too large for this WordPress (limit: %s).', 'radio-42-control-center' ),
					'coverOne'     => __( 'A cover applies to a single sound: it was ignored.', 'radio-42-control-center' ),
					'error'        => __( 'Something went wrong.', 'radio-42-control-center' ),
					'serverDown'   => __( 'Cannot reach the radio server.', 'radio-42-control-center' ),
					'testing'      => __( 'Testing…', 'radio-42-control-center' ),
				),
			)
		);
	}

	public static function render_control_room(): void {
		if ( ! current_user_can( R42CC_Ajax::capability() ) ) {
			return;
		}

		$settings = R42CC_Client::settings();
		$host     = (string) wp_parse_url( $settings['api_url'], PHP_URL_HOST );
		?>
		<div class="wrap r42cc">
			<h1><?php esc_html_e( 'Radio 42 control room', 'radio-42-control-center' ); ?></h1>

			<?php if ( ! R42CC_Client::is_configured() ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php esc_html_e( 'Connect your radio server first.', 'radio-42-control-center' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=r42cc-settings' ) ); ?>"><?php esc_html_e( 'Open the settings', 'radio-42-control-center' ); ?></a>
					</p>
				</div>
			<?php else : ?>

			<div id="r42cc-message" class="r42cc-message" role="status" aria-live="polite" hidden></div>
				<div id="r42cc-warning" class="notice notice-warning inline" hidden><p></p></div>

			<div class="r42cc-grid">
				<section class="r42cc-card r42cc-onair">
					<h2><?php esc_html_e( 'On air', 'radio-42-control-center' ); ?></h2>
					<div class="r42cc-onair-body">
						<img id="r42cc-cover" class="r42cc-cover" alt="" hidden>
						<div class="r42cc-onair-text">
							<span id="r42cc-mode" class="r42cc-badge">…</span>
							<p id="r42cc-title" class="r42cc-title"></p>
							<p id="r42cc-artist" class="r42cc-artist"></p>
							<p id="r42cc-note" class="description"></p>
							<p id="r42cc-listeners" class="r42cc-listeners"></p>
						</div>
					</div>
					<p><button type="button" class="button button-primary" id="r42cc-skip"><?php esc_html_e( 'Next track', 'radio-42-control-center' ); ?></button></p>
				</section>

				<section class="r42cc-card">
					<h2><?php esc_html_e( 'Up next', 'radio-42-control-center' ); ?></h2>
					<ol id="r42cc-queue" class="r42cc-queue"></ol>
					<p class="description"><?php esc_html_e( 'Queued sounds play between two tracks of the playlist, in order.', 'radio-42-control-center' ); ?></p>
				</section>
			</div>

			<section class="r42cc-card">
				<h2><?php esc_html_e( 'Add sounds', 'radio-42-control-center' ); ?></h2>
				<form id="r42cc-upload" class="r42cc-upload">
					<p>
						<label for="r42cc-file"><strong><?php esc_html_e( 'Sound files', 'radio-42-control-center' ); ?></strong></label><br>
						<input type="file" id="r42cc-file" accept=".mp3,.ogg,.oga,.opus,.flac,.wav,.m4a,.aac,audio/*" multiple>
					</p>
					<p>
						<label for="r42cc-coverfile"><strong><?php esc_html_e( 'Cover (optional, one sound only)', 'radio-42-control-center' ); ?></strong></label><br>
						<input type="file" id="r42cc-coverfile" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
					</p>
					<p><button type="submit" class="button"><?php esc_html_e( 'Upload', 'radio-42-control-center' ); ?></button></p>
					<ul id="r42cc-upload-log" class="r42cc-upload-log"></ul>
				</form>
			</section>

			<section class="r42cc-card">
				<h2><?php esc_html_e( 'Library', 'radio-42-control-center' ); ?></h2>
				<p><input type="search" id="r42cc-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search…', 'radio-42-control-center' ); ?>" aria-label="<?php esc_attr_e( 'Search the library', 'radio-42-control-center' ); ?>"></p>
				<table class="widefat striped r42cc-library">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Sound', 'radio-42-control-center' ); ?></th>
							<th><?php esc_html_e( 'Size', 'radio-42-control-center' ); ?></th>
							<th><?php esc_html_e( 'Added', 'radio-42-control-center' ); ?></th>
							<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'radio-42-control-center' ); ?></span></th>
						</tr>
					</thead>
					<tbody id="r42cc-library"></tbody>
				</table>
			</section>

			<section class="r42cc-card">
				<details id="r42cc-removed-box">
					<summary><?php esc_html_e( 'Removed from the playlist', 'radio-42-control-center' ); ?><span id="r42cc-removed-count"></span></summary>
					<p class="description"><?php esc_html_e( 'These sounds are kept on the server but never played. Put one back to return it to the rotation, or delete it for good.', 'radio-42-control-center' ); ?></p>
					<table class="widefat striped r42cc-library">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Sound', 'radio-42-control-center' ); ?></th>
								<th><?php esc_html_e( 'Size', 'radio-42-control-center' ); ?></th>
								<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'radio-42-control-center' ); ?></span></th>
							</tr>
						</thead>
						<tbody id="r42cc-removed"></tbody>
					</table>
				</details>
			</section>

			<section class="r42cc-card">
				<h2><?php esc_html_e( 'Go live (host)', 'radio-42-control-center' ); ?></h2>
				<p><?php esc_html_e( 'In your audio broadcasting software (BUTT, Mixxx…), choose an Icecast/Shoutcast output with these values. OBS has no Icecast output: it is only used for video, if your server has the video option enabled. The host takes the air immediately and the playlist resumes on disconnect.', 'radio-42-control-center' ); ?></p>
				<table class="r42cc-kv">
					<tr><th><?php esc_html_e( 'Server', 'radio-42-control-center' ); ?></th><td><code><?php echo esc_html( $host ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Port', 'radio-42-control-center' ); ?></th><td><code><?php echo esc_html( (string) $settings['live_port'] ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Mount point', 'radio-42-control-center' ); ?></th><td><code>/live</code></td></tr>
					<tr><th><?php esc_html_e( 'User', 'radio-42-control-center' ); ?></th><td><code>source</code></td></tr>
					<tr><th><?php esc_html_e( 'Password', 'radio-42-control-center' ); ?></th><td><?php esc_html_e( 'The live password chosen when the server was installed.', 'radio-42-control-center' ); ?></td></tr>
				</table>
				<p class="description"><?php esc_html_e( 'Listeners hear the host with a delay of about 10 to 15 seconds: this is normal for Icecast.', 'radio-42-control-center' ); ?></p>
			</section>

			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Keeps the settings (they hold the API token) out of the autoloaded options.
	 */
	public static function no_autoload(): void {
		wp_set_option_autoload( R42CC_Client::OPTION, false );
	}

	/**
	 * True when the URL is plain HTTP towards a public host (token sent in clear text).
	 *
	 * @param string $url API URL.
	 */
	private static function clear_text_risk( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || 'http' !== ( $parts['scheme'] ?? '' ) ) {
			return false;
		}
		$host = (string) $parts['host'];
		if ( 'localhost' === $host ) {
			return false;
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			// Private and reserved ranges are not public Internet.
			return false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		// A bare name without a dot (Docker service, LAN host) is local.
		return false !== strpos( $host, '.' );
	}

	public static function render_settings(): void {
		if ( ! current_user_can( R42CC_Ajax::capability() ) ) {
			return;
		}

		$settings   = R42CC_Client::settings();
		$url_locked = defined( 'R42CC_API_URL' ) && R42CC_API_URL;
		$tok_locked = defined( 'R42CC_API_TOKEN' ) && R42CC_API_TOKEN;
		?>
		<div class="wrap r42cc">
			<h1><?php esc_html_e( 'Radio 42 settings', 'radio-42-control-center' ); ?></h1>
			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'r42cc' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="r42cc-api-url"><?php esc_html_e( 'API URL', 'radio-42-control-center' ); ?></label></th>
						<td>
							<input type="url" id="r42cc-api-url" name="<?php echo esc_attr( R42CC_Client::OPTION ); ?>[api_url]" value="<?php echo esc_attr( $settings['api_url'] ); ?>" class="regular-text code" placeholder="https://radio.example.com:5000" <?php disabled( $url_locked ); ?>>
							<p class="description"><?php esc_html_e( 'Address of the Radio 42 API (port 5000 by default). Use HTTPS if the server is on another machine.', 'radio-42-control-center' ); ?></p>
							<?php if ( self::clear_text_risk( $settings['api_url'] ) ) : ?>
								<p class="notice notice-warning inline"><?php esc_html_e( 'This address uses plain HTTP over the Internet: the API token travels unencrypted. Put the API behind HTTPS (a reverse proxy).', 'radio-42-control-center' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="r42cc-api-token"><?php esc_html_e( 'API token', 'radio-42-control-center' ); ?></label></th>
						<td>
							<input type="password" id="r42cc-api-token" name="<?php echo esc_attr( R42CC_Client::OPTION ); ?>[api_token]" value="" class="regular-text code" autocomplete="new-password" <?php disabled( $tok_locked ); ?> placeholder="<?php echo '' !== $settings['api_token'] ? esc_attr__( '•••••••• (saved, leave empty to keep)', 'radio-42-control-center' ) : ''; ?>">
							<p class="description"><?php esc_html_e( 'The api_secret_key chosen when the server was installed. It stays on this site’s server and is never sent to the browser.', 'radio-42-control-center' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="r42cc-live-port"><?php esc_html_e( 'Host (live) port', 'radio-42-control-center' ); ?></label></th>
						<td>
							<input type="number" id="r42cc-live-port" name="<?php echo esc_attr( R42CC_Client::OPTION ); ?>[live_port]" value="<?php echo esc_attr( (string) $settings['live_port'] ); ?>" min="1" max="65535" class="small-text">
							<p class="description"><?php esc_html_e( 'Only displayed in the control room, to help hosts connect (8005 by default).', 'radio-42-control-center' ); ?></p>
						</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Secure connection', 'radio-42-control-center' ); ?></th>
							<td>
								<input type="hidden" name="<?php echo esc_attr( R42CC_Client::OPTION ); ?>[verify_ssl]" value="0">
								<label><input type="checkbox" name="<?php echo esc_attr( R42CC_Client::OPTION ); ?>[verify_ssl]" value="1" <?php checked( $settings['verify_ssl'] ); ?>> <?php esc_html_e( 'Check the HTTPS certificate', 'radio-42-control-center' ); ?></label>
								<p class="description"><?php esc_html_e( 'Untick only for a self-signed certificate on a server you control.', 'radio-42-control-center' ); ?></p>
						</td>
					</tr>
				</table>
				<?php if ( $url_locked || $tok_locked ) : ?>
					<p class="description"><?php esc_html_e( 'Fields that are greyed out are defined in wp-config.php (R42CC_API_URL, R42CC_API_TOKEN).', 'radio-42-control-center' ); ?></p>
				<?php endif; ?>
				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Connection test', 'radio-42-control-center' ); ?></h2>
			<p><button type="button" class="button" id="r42cc-test"><?php esc_html_e( 'Test the saved connection', 'radio-42-control-center' ); ?></button></p>
			<div id="r42cc-test-result" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
