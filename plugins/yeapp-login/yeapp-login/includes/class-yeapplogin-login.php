<?php
/**
 * Login page appearance and login security layers.
 *
 * @package YeappLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the look of wp-login.php and the extra login security layers.
 */
class Yeapplogin_Login {

	/**
	 * Settings cache for the current request.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		$self = new self();

		// The language selector is removed on purpose: it is an extra element
		// that would break the two-panel layout.
		add_filter( 'login_display_language_dropdown', '__return_false' );

		add_action( 'login_enqueue_scripts', array( $self, 'enqueue_login_assets' ) );
		add_action( 'login_footer', array( $self, 'render_image_panel' ) );
		add_filter( 'login_headerurl', array( $self, 'filter_header_url' ) );
		add_filter( 'login_headertext', array( $self, 'filter_header_text' ) );
		add_action( 'login_form', array( $self, 'render_secret_question_field' ) );

		// This runs AFTER the core username/password check (priority 20),
		// otherwise core could overwrite the error we return.
		add_filter( 'authenticate', array( $self, 'enforce_security_layers' ), 30, 3 );

		add_action( 'wp_login_failed', array( $self, 'record_failed_attempt' ), 10, 2 );
		add_action( 'wp_login', array( $self, 'clear_failed_attempts' ), 10, 1 );

		// 'wp_login' only fires inside wp_signon(), i.e. on the classic login
		// form. REST or programmatic logins call wp_authenticate(), which fires
		// 'wp_login_failed' on failure but not 'wp_login' on success, so their
		// counters would only ever grow. Clearing at the very end of the
		// 'authenticate' chain covers every channel.
		add_filter( 'authenticate', array( $self, 'clear_on_successful_auth' ), 100, 1 );
	}

	/**
	 * Settings of the current request.
	 *
	 * @return array
	 */
	private function get_settings() {
		if ( null === self::$settings ) {
			self::$settings = yeapplogin_get_settings();
		}
		return self::$settings;
	}

	/* ---------------------------------------------------------------------
	 * Appearance
	 * ------------------------------------------------------------------- */

	/**
	 * Loads the login stylesheet and the per-request image and logo.
	 */
	public function enqueue_login_assets() {
		$settings = $this->get_settings();

		wp_enqueue_style( 'yeapplogin-login-style', YEAPPLOGIN_URL . 'assets/css/login.css', array(), YEAPPLOGIN_VERSION );

		$logo_url  = $this->pick_random_image_url( $settings['logos'] );
		if ( ! $logo_url ) {
			// No custom logo uploaded: use the bundled Yeapp logo.
			$logo_url = YEAPPLOGIN_DEFAULT_LOGO_URL;
		}
		$side     = ( 'left' === $settings['side'] ) ? 'left' : 'right';
		$kenburns = ( '1' === $settings['kenburns'] );

		// #login is always order 2; the image panel gets 1 (left) or 3 (right).
		$image_order = ( 'left' === $side ) ? 1 : 3;

		$css = '';

		$css .= '.yeapplogin-panel{order:' . absint( $image_order ) . ';}' . "\n";

		if ( ! $kenburns ) {
			$css .= '.yeapplogin-panel img{animation:none;}' . "\n";
		}

		if ( $logo_url ) {
			$css .= '#login h1 a{background-image:url("' . esc_url_raw( $logo_url ) . '");}' . "\n";
		}

		wp_add_inline_style( 'yeapplogin-login-style', $css );
	}

	/**
	 * Prints the responsive image panel. A real <img> with srcset/sizes is used
	 * so every device downloads an image of a suitable size and the picture
	 * is always cropped (object-fit: cover) instead of stretched.
	 */
	public function render_image_panel() {
		$settings = $this->get_settings();
		$id       = $this->pick_random_id( $settings['images'] );
		if ( ! $id ) {
			echo '<div class="yeapplogin-panel" aria-hidden="true"></div>';
			return;
		}

		$img = wp_get_attachment_image(
			$id,
			'full',
			false,
			array(
				'alt'      => '',
				'sizes'    => '(max-width: 782px) 100vw, 50vw',
				'loading'  => 'eager',
				'decoding' => 'async',
			)
		);

		echo '<div class="yeapplogin-panel" aria-hidden="true">' . $img . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup generated and escaped by wp_get_attachment_image().
	}

	/**
	 * Returns a random attachment ID from a list.
	 *
	 * @param array $ids Attachment IDs.
	 * @return int
	 */
	private function pick_random_id( $ids ) {
		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return 0;
		}
		$ids = array_values( $ids );
		$id  = absint( $ids[ array_rand( $ids ) ] );
		return wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * Returns the URL of a random image from a list of attachment IDs. Because
	 * the choice is made on every page request, the image can change on each
	 * visit.
	 *
	 * @param array $ids Attachment IDs.
	 * @return string
	 */
	private function pick_random_image_url( $ids ) {
		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return '';
		}
		$ids = array_values( $ids );
		$id  = $ids[ array_rand( $ids ) ];
		$url = wp_get_attachment_image_url( $id, 'full' );
		return $url ? $url : '';
	}

	/**
	 * Logo link: the site home page.
	 *
	 * @return string
	 */
	public function filter_header_url() {
		return esc_url( home_url( '/' ) );
	}

	/**
	 * Logo link text: the site title.
	 *
	 * @return string
	 */
	public function filter_header_text() {
		return esc_html( get_bloginfo( 'name' ) );
	}

	/* ---------------------------------------------------------------------
	 * Secret question and answer layer
	 * ------------------------------------------------------------------- */

	/**
	 * Prints a random secret question field in the login form.
	 */
	public function render_secret_question_field() {
		$settings = $this->get_settings();

		if ( '1' !== $settings['secret_enabled'] || empty( $settings['questions'] ) ) {
			return;
		}

		$questions = $settings['questions'];
		$index     = array_rand( $questions );
		$question  = $questions[ $index ]['question'];
		?>
		<p class="yeapplogin-secret-question-wrap">
			<label for="yeapplogin_secret_answer"><?php echo esc_html( $question ); ?></label>
			<input type="text" name="yeapplogin_secret_answer" id="yeapplogin_secret_answer" class="input" value="" size="20" autocomplete="off" />
			<input type="hidden" name="yeapplogin_question_index" value="<?php echo esc_attr( $index ); ?>" />
		</p>
		<?php
	}

	/**
	 * Is this request coming from the classic login form?
	 *
	 * The secret question field only exists on the wp-login.php form. REST,
	 * XML-RPC, WP-CLI and programmatic logins cannot submit it.
	 *
	 * @return bool
	 */
	private function is_form_login() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checks whether the field was submitted; no data is processed.
		if ( isset( $_POST['yeapplogin_question_index'] ) || isset( $_POST['yeapplogin_secret_answer'] ) ) {
			return true;
		}

		if ( ! empty( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return true;
		}

		return false;
	}

	/**
	 * Checks the submitted secret answer.
	 *
	 * @return true|WP_Error
	 */
	private function validate_secret_answer() {
		$settings = $this->get_settings();

		if ( '1' !== $settings['secret_enabled'] || empty( $settings['questions'] ) ) {
			return true; // The layer is off.
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- A CSRF nonce is meaningless before login; this field is an authentication input, not a state-changing action.
		$posted_index  = isset( $_POST['yeapplogin_question_index'] ) ? absint( wp_unslash( $_POST['yeapplogin_question_index'] ) ) : -1;
		$posted_answer = isset( $_POST['yeapplogin_secret_answer'] ) ? sanitize_text_field( wp_unslash( $_POST['yeapplogin_secret_answer'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$questions = $settings['questions'];

		if ( ! isset( $questions[ $posted_index ] ) || '' === $posted_answer ) {
			// The core login error box allows basic HTML (<strong>), so __() is used here instead of esc_html__().
			return new WP_Error( 'yeapplogin_secret_missing', __( '<strong>Error</strong>: The security question answer is missing or invalid.', 'yeapp-login' ) );
		}

		$hash       = $questions[ $posted_index ]['hash'];
		$normalized = strtolower( trim( $posted_answer ) );

		if ( empty( $hash ) || ! wp_check_password( $normalized, $hash ) ) {
			return new WP_Error( 'yeapplogin_secret_wrong', __( '<strong>Error</strong>: The security question answer is incorrect.', 'yeapp-login' ) );
		}

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Extra layers in the authentication flow
	 * ------------------------------------------------------------------- */

	/**
	 * Applies the lockout and the secret question to a login attempt.
	 *
	 * @param WP_User|WP_Error|null $user     User or error so far.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public function enforce_security_layers( $user, $username, $password ) {
		// Empty attempt (the page was just opened): leave it alone.
		if ( empty( $username ) && empty( $password ) ) {
			return $user;
		}

		$settings = $this->get_settings();

		// 1) Rate limiting: reject while locked, even with correct credentials.
		if ( '1' === $settings['rate_limit_on'] ) {
			$lockout_remaining = $this->get_lockout_remaining_seconds( $username );
			if ( $lockout_remaining > 0 ) {
				$minutes = ceil( $lockout_remaining / 60 );
				return new WP_Error(
					'yeapplogin_locked_out',
					sprintf(
						/* translators: %d: remaining minutes */
						__( '<strong>Error</strong>: Too many failed attempts. Please try again in %d minutes.', 'yeapp-login' ),
						$minutes
					)
				);
			}
		}

		// 2) Wrong username or password: keep that error.
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		// 3) Secret question: blocks the login when the answer is wrong or
		// missing, even with correct credentials. Applied ONLY on the login
		// form; REST and XML-RPC clients cannot submit the field and would
		// always be rejected otherwise (this breaks mobile apps and SPAs).
		// Those channels remain covered by the rate limiting above.
		if ( $this->is_form_login() ) {
			$secret_check = $this->validate_secret_answer();
			if ( is_wp_error( $secret_check ) ) {
				return $secret_check;
			}
		}

		return $user;
	}

	/* ---------------------------------------------------------------------
	 * Rate limiting (brute-force protection)
	 * ------------------------------------------------------------------- */

	/**
	 * The client IP address.
	 *
	 * REMOTE_ADDR is the most reliable source because the server sets it and
	 * the client cannot forge it. Behind a reverse proxy or CDN (for example
	 * Cloudflare) every request appears to come from the proxy; use the
	 * 'yeapplogin_client_ip' filter to return the real visitor IP from the
	 * header your host recommends.
	 *
	 * @return string
	 */
	private function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client IP used for rate limiting.
		 *
		 * @param string $ip The detected IP address.
		 */
		$ip = (string) apply_filters( 'yeapplogin_client_ip', $ip );

		return $ip ? $ip : 'unknown';
	}

	/**
	 * Attempt counter key: IP + username.
	 *
	 * With an IP-only key, one person's typo would lock everybody behind a
	 * shared public IP (schools, associations, libraries). Adding the username
	 * limits the effect to that account. Distributed attacks are covered by a
	 * separate per-IP total with a much higher threshold.
	 *
	 * @param string $username Username.
	 * @return string
	 */
	private function get_attempts_key( $username = '' ) {
		$username = strtolower( trim( (string) $username ) );

		return 'yeapplogin_attempts_' . md5( $this->get_client_ip() . '|' . $username );
	}

	/**
	 * Lockout key: IP + username.
	 *
	 * @param string $username Username.
	 * @return string
	 */
	private function get_lockout_key( $username = '' ) {
		$username = strtolower( trim( (string) $username ) );

		return 'yeapplogin_lockout_' . md5( $this->get_client_ip() . '|' . $username );
	}

	/**
	 * Per-IP attempt counter key (distributed brute-force protection).
	 *
	 * @return string
	 */
	private function get_ip_attempts_key() {
		return 'yeapplogin_attempts_ip_' . md5( $this->get_client_ip() );
	}

	/**
	 * Per-IP lockout key.
	 *
	 * @return string
	 */
	private function get_ip_lockout_key() {
		return 'yeapplogin_lockout_ip_' . md5( $this->get_client_ip() );
	}

	/**
	 * Remaining lockout time; the account lock is checked first, then the IP lock.
	 *
	 * @param string $username Username.
	 * @return int Remaining seconds (0 = not locked).
	 */
	private function get_lockout_remaining_seconds( $username = '' ) {
		foreach ( array( $this->get_lockout_key( $username ), $this->get_ip_lockout_key() ) as $key ) {
			$until = get_transient( $key );

			if ( false !== $until ) {
				$remaining = (int) $until - time();
				if ( $remaining > 0 ) {
					return $remaining;
				}
			}
		}

		return 0;
	}

	/**
	 * Counts a failed login attempt.
	 *
	 * @param string        $username Username.
	 * @param WP_Error|null $error    Error (unused).
	 */
	public function record_failed_attempt( $username, $error = null ) {
		$settings = $this->get_settings();
		if ( '1' !== $settings['rate_limit_on'] ) {
			return;
		}

		$window_seconds  = max( (int) $settings['lockout_minutes'], 1 ) * MINUTE_IN_SECONDS;
		$lockout_seconds = $window_seconds;
		$max_attempts    = max( absint( $settings['max_attempts'] ), 1 );

		// Per-account counter.
		$key      = $this->get_attempts_key( $username );
		$attempts = (int) get_transient( $key );
		++$attempts;
		set_transient( $key, $attempts, $window_seconds );

		if ( $attempts >= $max_attempts ) {
			set_transient( $this->get_lockout_key( $username ), time() + $lockout_seconds, $lockout_seconds );
			delete_transient( $key );
		}

		// Per-IP counter, for distributed attacks. The threshold is five times
		// the account limit: normal shared-network use (a few typos) does not
		// reach it, an attack trying many accounts does.
		$ip_key      = $this->get_ip_attempts_key();
		$ip_attempts = (int) get_transient( $ip_key );
		++$ip_attempts;
		set_transient( $ip_key, $ip_attempts, $window_seconds );

		if ( $ip_attempts >= $max_attempts * 5 ) {
			set_transient( $this->get_ip_lockout_key(), time() + $lockout_seconds, $lockout_seconds );
			delete_transient( $ip_key );
		}
	}

	/**
	 * Clears the counters after a successful login, so earlier typos leave no trace.
	 *
	 * @param string $user_login Username.
	 */
	public function clear_failed_attempts( $user_login ) {
		delete_transient( $this->get_attempts_key( $user_login ) );
		delete_transient( $this->get_lockout_key( $user_login ) );
		delete_transient( $this->get_ip_attempts_key() );
		delete_transient( $this->get_ip_lockout_key() );
	}

	/**
	 * Clears the counters on any successful authentication.
	 *
	 * Runs at the very end of the 'authenticate' chain (priority 100). A valid
	 * WP_User here means every layer passed, whatever the channel (classic
	 * form, REST, programmatic).
	 *
	 * @param WP_User|WP_Error|null $user User or error.
	 * @return WP_User|WP_Error|null Returned unchanged.
	 */
	public function clear_on_successful_auth( $user ) {
		if ( $user instanceof WP_User ) {
			$this->clear_failed_attempts( $user->user_login );
		}

		return $user;
	}

	/**
	 * Removes every lockout and attempt counter, so an administrator does not
	 * have to wait for a lockout to expire (for example on a shared network).
	 * Counters of the earlier "cld_" prefix are removed as well.
	 *
	 * @return int Number of removed records.
	 */
	public static function clear_all_lockouts() {
		global $wpdb;

		$patterns = array();
		foreach ( array( 'yeapplogin_attempts_', 'yeapplogin_lockout_', 'cld_attempts_', 'cld_lockout_' ) as $prefix ) {
			$patterns[] = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
			$patterns[] = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
		}

		// One placeholder per pattern: 4 prefixes x 2 transient name forms = 8.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Transients cannot be listed through the API; the query only reads names and is fully prepared.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$patterns[0],
				$patterns[1],
				$patterns[2],
				$patterns[3],
				$patterns[4],
				$patterns[5],
				$patterns[6],
				$patterns[7]
			)
		);

		// Delete each transient through the API so only its own cache entries
		// are cleared; the object cache is never flushed as a whole. Leftover
		// timeout rows are then removed one by one.
		$count = 0;
		foreach ( (array) $names as $name ) {
			if ( 0 === strpos( $name, '_transient_timeout_' ) ) {
				continue;
			}
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
			++$count;
		}
		foreach ( (array) $names as $name ) {
			if ( 0 === strpos( $name, '_transient_timeout_' ) ) {
				delete_option( $name );
			}
		}

		return $count;
	}
}
