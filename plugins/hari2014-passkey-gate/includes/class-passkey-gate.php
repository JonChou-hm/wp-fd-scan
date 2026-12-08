<?php
/**
 * Core: login button, AJAX endpoints, profile management, settings.
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Passkey_Gate {

	const OPT           = 'passkey_gate_settings';
	const META_HANDLE   = 'passkey_gate_user_handle';
	const COOKIE_BID    = 'passkey_gate_bid';
	const CHALLENGE_TTL = 300;
	const MAX_FAILS     = 10;
	const FAIL_WINDOW   = 900;
	const MAX_OPTIONS   = 80;
	const MAX_PW_FAILS  = 5;

	/**
	 * Script already enqueued / config printed.
	 *
	 * @var bool
	 */
	private static $assets_done = false;

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( 'Passkey_Gate_Store', 'maybe_install' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PASSKEY_GATE_FILE ), array( __CLASS__, 'action_links' ) );

		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_assets' ) );
		add_action( 'login_form', array( __CLASS__, 'login_form_button' ) );

		add_action( 'show_user_profile', array( __CLASS__, 'profile_section' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_section' ) );
		add_action( 'delete_user', array( 'Passkey_Gate_Store', 'delete_for_user' ) );
		add_action( 'wpmu_delete_user', array( 'Passkey_Gate_Store', 'delete_for_user' ) );

		foreach ( array( 'login_options', 'login_verify' ) as $a ) {
			add_action( 'wp_ajax_passkey_gate_' . $a, array( __CLASS__, 'ajax_' . $a ) );
			add_action( 'wp_ajax_nopriv_passkey_gate_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
		foreach ( array( 'reg_options', 'reg_verify', 'rename', 'delete' ) as $a ) {
			add_action( 'wp_ajax_passkey_gate_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}

		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	// Settings.

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return (array) apply_filters(
			'passkey_gate_default_settings',
			array(
				'enabled'          => 1,
				'require_uv'       => 1,
				'autofill'         => 1,
				'confirm_password' => 1,
				'max_per_user'     => 10,
				'button_text'      => 'Mit Passkey anmelden',
			)
		);
	}

	/**
	 * Get settings.
	 *
	 * @param string|null $key Key.
	 * @return mixed
	 */
	public static function opt( $key = null ) {
		$o = wp_parse_args( (array) get_option( self::OPT, array() ), self::defaults() );
		return null === $key ? $o : ( $o[ $key ] ?? null );
	}

	/**
	 * Register setting.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'passkey_gate',
			self::OPT,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public static function sanitize_settings( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array(
			'enabled'          => empty( $in['enabled'] ) ? 0 : 1,
			'require_uv'       => empty( $in['require_uv'] ) ? 0 : 1,
			'autofill'         => empty( $in['autofill'] ) ? 0 : 1,
			'confirm_password' => empty( $in['confirm_password'] ) ? 0 : 1,
			'max_per_user'     => min( 50, max( 1, absint( $in['max_per_user'] ?? 10 ) ) ),
			'button_text'      => sanitize_text_field( (string) ( $in['button_text'] ?? '' ) ),
		);
		if ( '' === $out['button_text'] ) {
			$out['button_text'] = 'Mit Passkey anmelden';
		}
		$out = (array) apply_filters( 'passkey_gate_sanitize_settings', $out, $in );
		self::clear_caches();
		return $out;
	}

	/**
	 * Clear page caches after saving (login button may be cached on frontend pages).
	 *
	 * @return void
	 */
	public static function clear_caches() {
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
		}
		wp_cache_flush();
	}

	/**
	 * Admin menu.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		add_options_page( 'Hari2014 Passkey Gate', 'Passkey Gate', 'manage_options', 'passkey-gate', array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Plugin action links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=passkey-gate' ) ) . '">Einstellungen</a>' );
		return $links;
	}

	/**
	 * Settings page.
	 *
	 * @return void
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o      = self::opt();
		$n      = self::OPT;
		$secure = is_ssl() || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( 'Hari2014 Passkey Gate' ); ?> <small style="font-size:13px;color:#646970;">v<?php echo esc_html( PASSKEY_GATE_VERSION ); ?></small></h1>
			<?php if ( ! $secure ) : ?>
				<div class="notice notice-error"><p><strong>Achtung:</strong> Passkeys funktionieren nur über HTTPS. Deine Webseiten-Adresse beginnt nicht mit https://.</p></div>
			<?php endif; ?>
			<p>Relying-Party-ID (Domain der Passkeys): <code><?php echo esc_html( Passkey_Gate_WebAuthn::rp_id() ); ?></code></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'passkey_gate' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Passkey-Anmeldung</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $o['enabled'] ); ?>> Aktiv (Button auf der Login-Seite)</label></td></tr>
					<tr><th scope="row">Automatisch vorschlagen</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[autofill]" value="1" <?php checked( $o['autofill'] ); ?>> Passkeys im Benutzername-Feld anbieten (Autofill)</label></td></tr>
					<tr><th scope="row">Benutzerverifizierung</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[require_uv]" value="1" <?php checked( $o['require_uv'] ); ?>> Fingerabdruck, Gesicht oder PIN verpflichtend (empfohlen)</label></td></tr>
					<tr><th scope="row">Passwort-Bestätigung</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[confirm_password]" value="1" <?php checked( $o['confirm_password'] ); ?>> Vor dem Hinzufügen eines Passkeys das aktuelle Passwort abfragen (empfohlen)</label></td></tr>
					<tr><th scope="row"><label for="pkg-max">Max. Passkeys pro Benutzer</label></th><td><input id="pkg-max" type="number" min="1" max="50" name="<?php echo esc_attr( $n ); ?>[max_per_user]" value="<?php echo esc_attr( $o['max_per_user'] ); ?>" class="small-text"></td></tr>
					<tr><th scope="row"><label for="pkg-btn">Button-Text</label></th><td><input id="pkg-btn" type="text" name="<?php echo esc_attr( $n ); ?>[button_text]" value="<?php echo esc_attr( $o['button_text'] ); ?>" class="regular-text"></td></tr>
					<?php do_action( 'passkey_gate_settings_rows', $o, $n ); ?>
				</table>
				<?php submit_button( 'Speichern' ); ?>
			</form>
			<?php do_action( 'passkey_gate_settings_after', $o ); ?>
			<h2>So funktioniert es</h2>
			<ol>
				<li>Jeder Benutzer öffnet <a href="<?php echo esc_url( admin_url( 'profile.php#passkey-gate' ) ); ?>">Profil → Passkeys</a> und klickt auf „Passkey hinzufügen“.</li>
				<li>Danach erscheint auf der Login-Seite der Button „<?php echo esc_html( $o['button_text'] ); ?>“ – auch wenn du den Login-Pfad (z. B. mit All-In-One Security) umbenannt hast.</li>
				<li>Die Anmeldung mit Benutzername und Passwort bleibt weiterhin möglich.</li>
			</ol>
		</div>
		<?php
	}

	// Helpers.

	/**
	 * Hashed client IP (never stored in clear text).
	 *
	 * @return string
	 */
	public static function ip_hash() {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip   = (string) apply_filters( 'passkey_gate_client_ip', $ip );
		$salt = defined( 'AUTH_SALT' ) ? AUTH_SALT : wp_salt( 'auth' );
		return hash( 'sha256', $ip . '|' . $salt );
	}

	/**
	 * Counter-based rate limit check.
	 *
	 * @param string $bucket Name.
	 * @param int    $max    Max hits.
	 * @param bool   $hit    Increase counter.
	 * @return bool True if limit exceeded.
	 */
	public static function limited( $bucket, $max, $hit = false ) {
		$key = 'passkey_gate_rl_' . substr( hash( 'sha256', $bucket . self::ip_hash() ), 0, 32 );
		$n   = (int) get_transient( $key );
		if ( $hit ) {
			set_transient( $key, $n + 1, self::FAIL_WINDOW );
			++$n;
		}
		return $n > $max || ( ! $hit && $n >= $max );
	}

	/**
	 * Stable per-user handle (random, not the user ID).
	 *
	 * @param int $user_id User ID.
	 * @return string Binary handle.
	 */
	public static function user_handle( $user_id ) {
		$h = get_user_meta( $user_id, self::META_HANDLE, true );
		$b = $h ? Passkey_Gate_WebAuthn::b64u_decode( $h ) : false;
		if ( false === $b || 32 !== strlen( $b ) ) {
			$b = random_bytes( 32 );
			update_user_meta( $user_id, self::META_HANDLE, Passkey_Gate_WebAuthn::b64u_encode( $b ) );
		}
		return $b;
	}

	/**
	 * Data for the WebAuthn Signal API (lets the browser remove deleted passkeys from the device).
	 *
	 * @param int $user_id User ID.
	 * @return array{userId:string,ids:string[]}
	 */
	public static function signal_data( $user_id ) {
		$ids = array();
		foreach ( Passkey_Gate_Store::for_user( $user_id ) as $c ) {
			$ids[] = $c->credential_id;
		}
		return array(
			'userId' => Passkey_Gate_WebAuthn::b64u_encode( self::user_handle( $user_id ) ),
			'ids'    => $ids,
		);
	}

	/**
	 * Read a POST string.
	 *
	 * @param string $key Key.
	 * @param int    $max Max length.
	 * @return string
	 */
	private static function post( $key, $max = 8192 ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce / challenge checked by caller.
		$v = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		return strlen( $v ) > $max ? '' : $v;
	}

	/**
	 * JSON error + exit.
	 *
	 * @param string $msg    Message.
	 * @param int    $status HTTP status.
	 * @param array  $extra  Extra response data.
	 * @return void
	 */
	private static function fail( $msg, $status = 400, $extra = array() ) {
		wp_send_json_error( array_merge( (array) $extra, array( 'message' => $msg ) ), $status );
		wp_die();
	}

	/**
	 * Fire internal event (used for logging / mails).
	 *
	 * @param string $event   Event.
	 * @param int    $user_id User.
	 * @param string $note    Note.
	 * @return void
	 */
	public static function event( $event, $user_id = 0, $note = '' ) {
		do_action( 'passkey_gate_event', $event, (int) $user_id, $note );
	}

	/**
	 * Set browser-binding cookie.
	 *
	 * @return string
	 */
	private static function browser_id() {
		$bid = isset( $_COOKIE[ self::COOKIE_BID ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_BID ] ) ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $bid ) ) {
			$bid = Passkey_Gate_WebAuthn::b64u_encode( random_bytes( 32 ) );
		}
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE_BID,
				$bid,
				array(
					'expires'  => time() + HOUR_IN_SECONDS,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		return $bid;
	}

	// Assets + UI.

	/**
	 * Enqueue the stylesheet (inline CSS on a registered handle).
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		if ( wp_style_is( 'passkey-gate', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'passkey-gate', false, array(), PASSKEY_GATE_VERSION );
		wp_enqueue_style( 'passkey-gate' );
		wp_add_inline_style( 'passkey-gate', self::css() );
	}

	/**
	 * Enqueue JS + config (and the stylesheet).
	 *
	 * @return void
	 */
	public static function enqueue() {
		self::enqueue_style();
		if ( self::$assets_done ) {
			return;
		}
		self::$assets_done = true;
		wp_enqueue_script( 'passkey-gate', plugins_url( 'assets/passkey-gate.js', PASSKEY_GATE_FILE ), array(), PASSKEY_GATE_VERSION, true );
		wp_localize_script(
			'passkey-gate',
			'PasskeyGate',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'passkey_gate_manage' ) : '',
				'autofill' => (int) self::opt( 'autofill' ),
				'rpId'     => Passkey_Gate_WebAuthn::rp_id(),
				'i18n'     => array(
					'unsupported' => 'Dieser Browser unterstützt keine Passkeys.',
					'cancelled'   => 'Vorgang abgebrochen.',
					'failed'      => 'Anmeldung mit Passkey fehlgeschlagen.',
					'wait'        => 'Bitte warten …',
					'added'       => 'Passkey wurde hinzugefügt.',
					'confirmDel'  => 'Diesen Passkey wirklich löschen?',
					'deleted'     => 'Passkey gelöscht.',
					'saved'       => 'Gespeichert.',
					'nameNeeded'  => 'Bitte einen Namen eingeben.',
					'pwNeeded'    => 'Bitte dein aktuelles Passwort eingeben.',
					'exists'      => 'Auf diesem Gerät ist bereits ein gültiger Passkey für dein Konto gespeichert. Du kannst dich direkt damit anmelden – ein zweiter ist nicht nötig.',
					'deviceHint'  => 'Passkey gelöscht. Falls er im Anmeldefenster weiter auftaucht, bitte auch auf dem Gerät entfernen (siehe Tipp unten).',
				),
			)
		);
	}

	/**
	 * Shared CSS rules (double wrapper), added via wp_add_inline_style().
	 *
	 * @return string
	 */
	public static function css() {
		$bg  = (string) apply_filters( 'passkey_gate_button_bg', '#1d2327' );
		$fg  = (string) apply_filters( 'passkey_gate_button_color', '#ffffff' );
		$w   = 'html body .passkey-gate-outer .passkey-gate-wrap';
		$css = "
html body .passkey-gate-outer{all:initial;display:block;width:100%;box-sizing:border-box;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;}
{$w}{display:block;width:100%;box-sizing:border-box;font-size:14px;line-height:1.5;color:#1d2327 !important;-webkit-text-fill-color:#1d2327 !important;background:transparent !important;background-color:transparent !important;margin:0 0 16px 0 !important;}
{$w} *{box-sizing:border-box;}
{$w} .passkey-gate-btn{appearance:none !important;-webkit-appearance:none !important;display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:44px;padding:10px 16px;border:0 !important;border-radius:6px;cursor:pointer;font-size:15px;font-weight:600;background:{$bg} !important;background-color:{$bg} !important;color:{$fg} !important;-webkit-text-fill-color:{$fg} !important;margin:0 !important;}
{$w} .passkey-gate-btn:hover,{$w} .passkey-gate-btn:focus{filter:brightness(1.15);outline:2px solid {$bg};outline-offset:2px;}
{$w} .passkey-gate-btn[disabled]{opacity:.6;cursor:wait;}
{$w} .passkey-gate-btn svg{width:20px;height:20px;flex:0 0 20px;fill:currentColor;}
{$w} .passkey-gate-divider{display:flex;align-items:center;gap:10px;margin:14px 0 !important;color:#646970 !important;-webkit-text-fill-color:#646970 !important;font-size:13px;}
{$w} .passkey-gate-divider:before,{$w} .passkey-gate-divider:after{content:'';flex:1;height:1px;background:#dcdcde !important;background-color:#dcdcde !important;}
{$w} .passkey-gate-msg{margin:10px 0 0 0 !important;padding:8px 12px;border-radius:4px;font-size:13px;background:#fcf0f1 !important;background-color:#fcf0f1 !important;color:#8a2424 !important;-webkit-text-fill-color:#8a2424 !important;border:1px solid #f0b8bc !important;}
{$w} .passkey-gate-msg.is-ok{background:#edfaef !important;background-color:#edfaef !important;color:#1e6b2b !important;-webkit-text-fill-color:#1e6b2b !important;border:1px solid #a7d9b0 !important;}
{$w} table.passkey-gate-table{width:100% !important;border-collapse:collapse !important;margin:0 0 12px 0 !important;background:#fff !important;background-color:#fff !important;}
{$w} table.passkey-gate-table th,{$w} table.passkey-gate-table td{border:1px solid #dcdcde !important;padding:8px 10px !important;text-align:left;vertical-align:middle;color:#1d2327 !important;-webkit-text-fill-color:#1d2327 !important;background:#fff !important;background-color:#fff !important;}
{$w} table.passkey-gate-table th{background:#f6f7f7 !important;background-color:#f6f7f7 !important;font-weight:600;}
{$w} .passkey-gate-small{appearance:none !important;-webkit-appearance:none !important;display:inline-block;padding:4px 10px;margin:2px 4px 2px 0 !important;border:1px solid #c3c4c7 !important;border-radius:4px;cursor:pointer;font-size:13px;background:#f6f7f7 !important;background-color:#f6f7f7 !important;color:#2c3338 !important;-webkit-text-fill-color:#2c3338 !important;}
{$w} .passkey-gate-small.is-danger{border-color:#d63638 !important;color:#b32d2e !important;-webkit-text-fill-color:#b32d2e !important;}
{$w} .passkey-gate-small.is-primary{background:#2271b1 !important;background-color:#2271b1 !important;border-color:#2271b1 !important;color:#fff !important;-webkit-text-fill-color:#fff !important;}
{$w} input.passkey-gate-input{appearance:none !important;-webkit-appearance:none !important;width:100%;max-width:320px;padding:6px 8px;border:1px solid #8c8f94 !important;border-radius:4px;background:#fff !important;background-color:#fff !important;color:#1d2327 !important;-webkit-text-fill-color:#1d2327 !important;margin:0 0 8px 0 !important;font-size:14px;}
{$w} .passkey-gate-add{margin:12px 0 0 0 !important;padding:12px;border:1px solid #dcdcde !important;border-radius:6px;background:#f6f7f7 !important;background-color:#f6f7f7 !important;}
{$w} .passkey-gate-add input.passkey-gate-input{display:block;}
{$w} .passkey-gate-tip{margin:12px 0 0 0 !important;font-size:12px;line-height:1.5;color:#646970 !important;-webkit-text-fill-color:#646970 !important;}
{$w} .passkey-gate-add label{display:block;font-weight:600;margin:0 0 4px 0 !important;}
@media (max-width:768px){
{$w} table.passkey-gate-table,{$w} table.passkey-gate-table tbody,{$w} table.passkey-gate-table tr,{$w} table.passkey-gate-table td{display:block;width:100% !important;}
{$w} table.passkey-gate-table thead{position:absolute;left:-9999px;}
{$w} table.passkey-gate-table tr{margin:0 0 10px 0 !important;border:1px solid #dcdcde !important;border-radius:6px;overflow:hidden;}
{$w} table.passkey-gate-table td{border:0 !important;border-bottom:1px solid #f0f0f1 !important;}
{$w} table.passkey-gate-table td:before{content:attr(data-label);display:block;font-size:12px;font-weight:600;color:#646970 !important;-webkit-text-fill-color:#646970 !important;}
{$w} input.passkey-gate-input{max-width:100%;}
}";
		return wp_strip_all_tags( (string) apply_filters( 'passkey_gate_css', $css ) );
	}

	/**
	 * Passkey icon SVG.
	 *
	 * @return string
	 */
	public static function icon() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 12a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0 2c3.3 0 7 1.6 7 4v2H2v-2c0-2.4 3.7-4 7-4Zm11.5-4.5a2.5 2.5 0 0 1-1.5 2.3V13l.9.9-.9.9.9.9-1.4 1.4-1-1V11.8a2.5 2.5 0 1 1 3-2.3Zm-2.5-.5a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Z"/></svg>';
	}

	/**
	 * Render the login button block.
	 *
	 * @param array $args redirect (url), remember (bool), divider (bool), context.
	 * @return string
	 */
	public static function login_button_html( $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'redirect' => '',
				'remember' => true,
				'divider'  => true,
				'context'  => 'wp-login',
			)
		);
		$args  = (array) apply_filters( 'passkey_gate_button_args', $args );
		$html  = '';
		$html .= '<div class="passkey-gate-outer"><div class="passkey-gate-wrap passkey-gate-login" data-context="' . esc_attr( $args['context'] ) . '" data-redirect="' . esc_url( $args['redirect'] ) . '" data-remember="' . ( $args['remember'] ? '1' : '0' ) . '">';
		$html .= '<button type="button" class="passkey-gate-btn">' . self::icon() . '<span>' . esc_html( self::opt( 'button_text' ) ) . '</span></button>';
		$html .= '<div class="passkey-gate-msg" role="alert" style="display:none"></div>';
		if ( $args['divider'] ) {
			$html .= '<div class="passkey-gate-divider">oder mit Passwort</div>';
		}
		$html .= '</div></div>';
		return $html;
	}

	/**
	 * Login page assets.
	 *
	 * @return void
	 */
	public static function login_assets() {
		if ( self::opt( 'enabled' ) && empty( $GLOBALS['interim_login'] ) ) {
			self::enqueue();
		}
	}

	/**
	 * Output button inside wp-login form (works with renamed login slugs).
	 *
	 * @return void
	 */
	public static function login_form_button() {
		if ( ! self::opt( 'enabled' ) || ! empty( $GLOBALS['interim_login'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$redirect = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		echo self::login_button_html( array( 'redirect' => $redirect ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}

	/**
	 * Render management UI (profile, shortcode, My Account).
	 *
	 * @param int  $user_id  Owner.
	 * @param bool $can_add  Show "add" form (own account only).
	 * @return string
	 */
	public static function manage_html( $user_id, $can_add ) {
		$creds = Passkey_Gate_Store::for_user( $user_id );
		$uid   = 'pkg' . wp_rand( 1000, 999999 );
		$fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$html  = '';
		$html .= '<div class="passkey-gate-outer"><div class="passkey-gate-wrap passkey-gate-manage" id="' . esc_attr( $uid ) . '" data-user="' . (int) $user_id . '"' . ( $can_add ? ' data-signal="' . esc_attr( wp_json_encode( self::signal_data( $user_id ) ) ) . '"' : '' ) . '>';
		$html .= '<div class="passkey-gate-msg" role="alert" style="display:none"></div>';
		$html .= '<table class="passkey-gate-table"><thead><tr><th>Name</th><th>Hinzugefügt</th><th>Zuletzt benutzt</th><th>Aktionen</th></tr></thead><tbody>';
		if ( ! $creds ) {
			$html .= '<tr class="passkey-gate-empty"><td colspan="4">Noch kein Passkey gespeichert.</td></tr>';
		}
		foreach ( $creds as $c ) {
			$html .= '<tr data-id="' . (int) $c->id . '">';
			$html .= '<td data-label="Name"><span class="passkey-gate-name">' . esc_html( $c->name ) . '</span>'
				. '<span class="passkey-gate-edit" style="display:none"><input type="text" class="passkey-gate-input" maxlength="100" value="' . esc_attr( $c->name ) . '" aria-label="Neuer Name"> '
				. '<button type="button" class="passkey-gate-small is-primary" data-act="save">Speichern</button>'
				. '<button type="button" class="passkey-gate-small" data-act="cancel">Abbrechen</button></span></td>';
			$html .= '<td data-label="Hinzugefügt">' . esc_html( get_date_from_gmt( $c->created_at, $fmt ) ) . '</td>';
			$html .= '<td data-label="Zuletzt benutzt">' . esc_html( $c->last_used ? get_date_from_gmt( $c->last_used, $fmt ) : '–' ) . '</td>';
			$html .= '<td data-label="Aktionen"><button type="button" class="passkey-gate-small" data-act="rename">Umbenennen</button>'
				. '<button type="button" class="passkey-gate-small is-danger" data-act="delete">Löschen</button></td>';
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';
		if ( $can_add ) {
			$html .= '<button type="button" class="passkey-gate-btn passkey-gate-open">' . self::icon() . '<span>Passkey hinzufügen</span></button>';
			$html .= '<div class="passkey-gate-add" style="display:none">';
			$html .= '<label for="' . esc_attr( $uid ) . '-name">Name für diesen Passkey</label>';
			$html .= '<input type="text" id="' . esc_attr( $uid ) . '-name" class="passkey-gate-input passkey-gate-newname" maxlength="100" placeholder="z. B. iPhone, Windows-PC" autocomplete="off">';
			if ( self::opt( 'confirm_password' ) ) {
				$html .= '<label for="' . esc_attr( $uid ) . '-pw">Aktuelles Passwort</label>';
				$html .= '<input type="password" id="' . esc_attr( $uid ) . '-pw" class="passkey-gate-input passkey-gate-pw" autocomplete="current-password">';
			}
			$html .= '<button type="button" class="passkey-gate-small is-primary" data-act="create">Passkey jetzt erstellen</button>';
			$html .= '<button type="button" class="passkey-gate-small" data-act="close">Abbrechen</button>';
			$html .= '</div>';
			$html .= '<p class="passkey-gate-tip"><strong>Tipp:</strong> Ein hier gelöschter Passkey bleibt auf dem Gerät gespeichert, bis du ihn dort entfernst: <em>Windows</em> → Einstellungen → Konten → Passkeys · <em>iPhone/Mac</em> → Passwörter-App · <em>Android/Chrome</em> → Google Passwortmanager. Aktuelle Browser räumen veraltete Passkeys automatisch auf.</p>';
		}
		$html .= '</div></div>';
		return $html;
	}

	/**
	 * Profile section.
	 *
	 * @param WP_User $user User being edited.
	 * @return void
	 */
	public static function profile_section( $user ) {
		$own = get_current_user_id() === (int) $user->ID;
		if ( ! $own && ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		self::enqueue();
		echo '<h2 id="passkey-gate">Passkeys</h2>';
		echo '<p class="description">' . esc_html( $own ? 'Melde dich ohne Passwort an – mit Fingerabdruck, Gesichtserkennung, Windows Hello oder Sicherheitsschlüssel.' : 'Passkeys dieses Benutzers. Neue Passkeys kann nur der Benutzer selbst hinzufügen.' ) . '</p>';
		echo self::manage_html( $user->ID, $own ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}

	// AJAX: login.

	/**
	 * Store a challenge.
	 *
	 * @param array $data Data.
	 * @return array{token:string,challenge:string}
	 */
	private static function new_challenge( $data ) {
		$challenge         = random_bytes( 32 );
		$token             = Passkey_Gate_WebAuthn::b64u_encode( random_bytes( 24 ) );
		$data['challenge'] = Passkey_Gate_WebAuthn::b64u_encode( $challenge );
		set_transient( 'passkey_gate_ch_' . hash( 'sha256', $token ), $data, self::CHALLENGE_TTL );
		return array(
			'token'     => $token,
			'challenge' => $data['challenge'],
		);
	}

	/**
	 * Consume (single-use) a challenge.
	 *
	 * @param string $token Token.
	 * @return array|false
	 */
	private static function take_challenge( $token ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{32}$/', $token ) ) {
			return false;
		}
		$key  = 'passkey_gate_ch_' . hash( 'sha256', $token );
		$data = get_transient( $key );
		delete_transient( $key );
		return is_array( $data ) ? $data : false;
	}

	/**
	 * AJAX: login options.
	 *
	 * @return void
	 */
	public static function ajax_login_options() {
		if ( ! self::opt( 'enabled' ) ) {
			self::fail( 'Passkey-Anmeldung ist deaktiviert.', 403 );
		}
		if ( self::limited( 'fail', self::MAX_FAILS ) || self::limited( 'opt', self::MAX_OPTIONS, true ) ) {
			self::fail( 'Zu viele Versuche. Bitte in 15 Minuten erneut probieren.', 429 );
		}
		$bid = self::browser_id();
		$ch  = self::new_challenge(
			array(
				'type' => 'auth',
				'bid'  => $bid,
			)
		);
		wp_send_json_success(
			array(
				'token'     => $ch['token'],
				'publicKey' => array(
					'challenge'        => $ch['challenge'],
					'rpId'             => Passkey_Gate_WebAuthn::rp_id(),
					'timeout'          => 120000,
					'userVerification' => self::opt( 'require_uv' ) ? 'required' : 'preferred',
					'allowCredentials' => array(),
				),
			)
		);
		wp_die();
	}

	/**
	 * AJAX: verify login assertion.
	 *
	 * @return void
	 */
	public static function ajax_login_verify() {
		$generic = 'Anmeldung mit Passkey fehlgeschlagen.';
		if ( ! self::opt( 'enabled' ) ) {
			self::fail( 'Passkey-Anmeldung ist deaktiviert.', 403 );
		}
		if ( self::limited( 'fail', self::MAX_FAILS ) ) {
			self::fail( 'Zu viele Versuche. Bitte in 15 Minuten erneut probieren.', 429 );
		}
		$ch  = self::take_challenge( self::post( 'token', 64 ) );
		$bid = isset( $_COOKIE[ self::COOKIE_BID ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_BID ] ) ) : '';
		if ( ! $ch || 'auth' !== ( $ch['type'] ?? '' ) || '' === $bid || ! hash_equals( (string) $ch['bid'], $bid ) ) {
			self::limited( 'fail', self::MAX_FAILS, true );
			self::fail( 'Sitzung abgelaufen. Bitte erneut versuchen.' );
		}

		$id_b64u = self::post( 'id', 1400 );
		$cdj     = Passkey_Gate_WebAuthn::b64u_decode( self::post( 'clientDataJSON' ) );
		$ad      = Passkey_Gate_WebAuthn::b64u_decode( self::post( 'authenticatorData' ) );
		$sig     = Passkey_Gate_WebAuthn::b64u_decode( self::post( 'signature' ) );
		$uh_raw  = self::post( 'userHandle', 200 );
		$uh      = '' === $uh_raw ? '' : Passkey_Gate_WebAuthn::b64u_decode( $uh_raw );
		if ( false === Passkey_Gate_WebAuthn::b64u_decode( $id_b64u ) || false === $cdj || false === $ad || false === $sig || false === $uh ) {
			self::limited( 'fail', self::MAX_FAILS, true );
			self::fail( $generic );
		}

		$cred = Passkey_Gate_Store::find_by_credential( $id_b64u );
		if ( ! $cred ) {
			// Not counted against the rate limit: no signature is checked, nothing can be guessed.
			self::event( 'login_fail', 0, 'Veralteter/unbekannter Passkey' );
			self::fail(
				'Dieser Passkey-Eintrag ist veraltet (er wurde hier gelöscht, liegt aber noch auf deinem Gerät). Bitte einen anderen Eintrag wählen – der veraltete wird, wenn der Browser es unterstützt, automatisch entfernt.',
				400,
				array( 'code' => 'unknown_credential' )
			);
		}
		$user = get_userdata( (int) $cred->user_id );
		if ( ! $user ) {
			self::limited( 'fail', self::MAX_FAILS, true );
			self::fail( $generic );
		}
		if ( '' !== $uh && ! hash_equals( self::user_handle( $user->ID ), $uh ) ) {
			self::limited( 'fail', self::MAX_FAILS, true );
			self::event( 'login_fail', $user->ID, 'Benutzer-Handle passt nicht' );
			self::fail( $generic );
		}

		try {
			$count = Passkey_Gate_WebAuthn::verify_assertion(
				$cdj,
				$ad,
				$sig,
				Passkey_Gate_WebAuthn::b64u_decode( $ch['challenge'] ),
				$cred->public_key,
				(int) $cred->alg,
				(int) $cred->sign_count,
				(bool) self::opt( 'require_uv' )
			);
		} catch ( Exception $e ) {
			self::limited( 'fail', self::MAX_FAILS, true );
			self::event( 'login_fail', $user->ID, $e->getMessage() );
			self::fail( $generic );
		}

		if ( is_multisite() && ! empty( $user->spam ) ) {
			self::fail( $generic, 403 );
		}
		// Let other plugins (approval, lockout, …) veto the login.
		$check = apply_filters( 'wp_authenticate_user', $user, '' );
		if ( is_wp_error( $check ) ) {
			self::event( 'login_fail', $user->ID, $check->get_error_code() );
			self::fail( wp_strip_all_tags( $check->get_error_message() ), 403 );
		}
		if ( ! apply_filters( 'passkey_gate_allow_login', true, $user ) ) {
			self::fail( $generic, 403 );
		}

		Passkey_Gate_Store::touch( $cred->id, $count );
		$remember = '1' === self::post( 'remember', 1 );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		self::event( 'login_success', $user->ID, (string) $cred->name );

		$requested = self::post( 'redirect', 2000 );
		$redirect  = wp_validate_redirect( esc_url_raw( $requested ), '' );
		$redirect  = apply_filters( 'login_redirect', $redirect ? $redirect : admin_url(), $requested, $user );
		$redirect  = wp_validate_redirect( $redirect, admin_url() );
		if ( ( admin_url() === $redirect || '' === $requested ) && ! $user->has_cap( 'edit_posts' ) ) {
			$redirect = (string) apply_filters( 'passkey_gate_subscriber_redirect', '' === $requested ? home_url( '/' ) : admin_url( 'profile.php' ), $user );
		}
		wp_send_json_success(
			array(
				'redirect' => $redirect,
				'signal'   => self::signal_data( $user->ID ),
			)
		);
		wp_die();
	}

	// AJAX: manage (logged in).

	/**
	 * Check logged-in request.
	 *
	 * @return WP_User
	 */
	private static function require_user() {
		if ( ! is_user_logged_in() ) {
			self::fail( 'Bitte zuerst anmelden.', 401 );
		}
		if ( ! check_ajax_referer( 'passkey_gate_manage', 'nonce', false ) ) {
			self::fail( 'Sicherheitsprüfung fehlgeschlagen. Bitte Seite neu laden.', 403 );
		}
		return wp_get_current_user();
	}

	/**
	 * AJAX: registration options.
	 *
	 * @return void
	 */
	public static function ajax_reg_options() {
		$user  = self::require_user();
		$pname = mb_substr( self::post( 'name', 400 ), 0, 40 );
		$label = $user->user_login . ( '' !== trim( $pname ) ? ' (' . $pname . ')' : '' );
		if ( Passkey_Gate_Store::count_for_user( $user->ID ) >= (int) self::opt( 'max_per_user' ) ) {
			self::fail( 'Maximale Anzahl an Passkeys erreicht. Bitte zuerst einen alten löschen.' );
		}
		if ( self::opt( 'confirm_password' ) ) {
			if ( self::limited( 'pw' . $user->ID, self::MAX_PW_FAILS ) ) {
				self::fail( 'Zu viele falsche Passwörter. Bitte in 15 Minuten erneut probieren.', 429 );
			}
			// Passwords are not sanitized (may contain any character).
			$pw = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
			if ( '' === $pw || ! wp_check_password( $pw, $user->user_pass, $user->ID ) ) {
				self::limited( 'pw' . $user->ID, self::MAX_PW_FAILS, true );
				self::fail( 'Das Passwort ist nicht korrekt.' );
			}
		}
		$ch      = self::new_challenge(
			array(
				'type' => 'reg',
				'user' => $user->ID,
			)
		);
		$exclude = array();
		foreach ( Passkey_Gate_Store::for_user( $user->ID ) as $c ) {
			$exclude[] = array(
				'type' => 'public-key',
				'id'   => $c->credential_id,
			);
		}
		$params = array();
		foreach ( Passkey_Gate_WebAuthn::supported_algs() as $alg ) {
			$params[] = array(
				'type' => 'public-key',
				'alg'  => $alg,
			);
		}
		wp_send_json_success(
			array(
				'token'     => $ch['token'],
				'publicKey' => array(
					'challenge'              => $ch['challenge'],
					'rp'                     => array(
						'id'   => Passkey_Gate_WebAuthn::rp_id(),
						'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					),
					'user'                   => array(
						'id'          => Passkey_Gate_WebAuthn::b64u_encode( self::user_handle( $user->ID ) ),
						'name'        => $label,
						'displayName' => $label,
					),
					'pubKeyCredParams'       => $params,
					'timeout'                => 120000,
					'attestation'            => 'none',
					'excludeCredentials'     => $exclude,
					'authenticatorSelection' => array(
						'residentKey'        => 'required',
						'requireResidentKey' => true,
						'userVerification'   => self::opt( 'require_uv' ) ? 'required' : 'preferred',
					),
				),
			)
		);
		wp_die();
	}

	/**
	 * AJAX: verify registration.
	 *
	 * @return void
	 */
	public static function ajax_reg_verify() {
		$user = self::require_user();
		$ch   = self::take_challenge( self::post( 'token', 64 ) );
		if ( ! $ch || 'reg' !== ( $ch['type'] ?? '' ) || (int) $ch['user'] !== (int) $user->ID ) {
			self::fail( 'Sitzung abgelaufen. Bitte erneut versuchen.' );
		}
		if ( Passkey_Gate_Store::count_for_user( $user->ID ) >= (int) self::opt( 'max_per_user' ) ) {
			self::fail( 'Maximale Anzahl an Passkeys erreicht.' );
		}
		$name = mb_substr( self::post( 'name', 400 ), 0, 100 );
		if ( '' === trim( $name ) ) {
			$name = 'Passkey ' . wp_date( 'd.m.Y' );
		}
		$cdj = Passkey_Gate_WebAuthn::b64u_decode( self::post( 'clientDataJSON' ) );
		$att = Passkey_Gate_WebAuthn::b64u_decode( self::post( 'attestationObject', 24000 ) );
		if ( false === $cdj || false === $att ) {
			self::fail( 'Ungültige Antwort des Geräts.' );
		}
		try {
			$cred = Passkey_Gate_WebAuthn::verify_registration( $cdj, $att, Passkey_Gate_WebAuthn::b64u_decode( $ch['challenge'] ), (bool) self::opt( 'require_uv' ) );
		} catch ( Exception $e ) {
			self::event( 'reg_fail', $user->ID, $e->getMessage() );
			self::fail( 'Passkey konnte nicht geprüft werden: ' . $e->getMessage(), 400, array( 'code' => 'reg_failed' ) );
		}
		if ( Passkey_Gate_Store::find_by_credential( Passkey_Gate_WebAuthn::b64u_encode( $cred['credential_id'] ) ) ) {
			self::fail( 'Dieser Passkey ist bereits gespeichert.' );
		}
		$id = Passkey_Gate_Store::insert( $user->ID, $cred, $name );
		if ( ! $id ) {
			self::event( 'reg_fail', $user->ID, 'Datenbank: Speichern fehlgeschlagen' );
			self::fail( 'Speichern fehlgeschlagen (Datenbank). Bitte die Seite neu laden und erneut versuchen.', 500, array( 'code' => 'reg_failed' ) );
		}
		self::event( 'registered', $user->ID, $name );
		wp_send_json_success( array( 'html' => self::manage_html( $user->ID, true ) ) );
		wp_die();
	}

	/**
	 * Load a credential the current user may change.
	 *
	 * @return object
	 */
	private static function owned_credential() {
		self::require_user();
		$cred = Passkey_Gate_Store::find( absint( self::post( 'id', 20 ) ) );
		if ( ! $cred || ( get_current_user_id() !== (int) $cred->user_id && ! current_user_can( 'edit_user', (int) $cred->user_id ) ) ) {
			self::fail( 'Nicht erlaubt.', 403 );
		}
		return $cred;
	}

	/**
	 * AJAX: rename.
	 *
	 * @return void
	 */
	public static function ajax_rename() {
		$cred = self::owned_credential();
		$name = mb_substr( self::post( 'name', 400 ), 0, 100 );
		if ( '' === trim( $name ) ) {
			self::fail( 'Bitte einen Namen eingeben.' );
		}
		Passkey_Gate_Store::rename( $cred->id, $name );
		wp_send_json_success( array( 'name' => $name ) );
		wp_die();
	}

	/**
	 * AJAX: delete.
	 *
	 * @return void
	 */
	public static function ajax_delete() {
		$cred = self::owned_credential();
		Passkey_Gate_Store::delete( $cred->id );
		self::event( 'deleted', (int) $cred->user_id, (string) $cred->name );
		wp_send_json_success( get_current_user_id() === (int) $cred->user_id ? array( 'signal' => self::signal_data( $cred->user_id ) ) : array() );
		wp_die();
	}

	// Privacy (DSGVO).

	/**
	 * Suggested privacy-policy text.
	 *
	 * @return void
	 */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$txt = '<p>Wenn du auf dieser Webseite einen Passkey anlegst, speichern wir den öffentlichen Schlüssel deines Passkeys, eine zufällige Kennung, den von dir vergebenen Namen sowie Datum der Erstellung und der letzten Nutzung. Biometrische Daten (Fingerabdruck, Gesicht) verlassen dein Gerät nie und werden von uns nicht verarbeitet. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Bereitstellung des Benutzerkontos) bzw. lit. f DSGVO (Schutz des Kontos). Die Daten werden gelöscht, sobald du den Passkey entfernst oder dein Konto gelöscht wird.</p>';
		wp_add_privacy_policy_content( 'Hari2014 Passkey Gate', (string) apply_filters( 'passkey_gate_privacy_text', $txt ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['passkey-gate'] = array(
			'exporter_friendly_name' => 'Passkeys',
			'callback'               => array( __CLASS__, 'export_data' ),
		);
		return $exporters;
	}

	/**
	 * Export personal data.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export_data( $email ) {
		$user  = get_user_by( 'email', $email );
		$items = array();
		if ( $user ) {
			foreach ( Passkey_Gate_Store::for_user( $user->ID ) as $c ) {
				$items[] = array(
					'group_id'    => 'passkey-gate',
					'group_label' => 'Passkeys',
					'item_id'     => 'passkey-' . $c->id,
					'data'        => array(
						array(
							'name'  => 'Name',
							'value' => $c->name,
						),
						array(
							'name'  => 'Hinzugefügt (UTC)',
							'value' => $c->created_at,
						),
						array(
							'name'  => 'Zuletzt benutzt (UTC)',
							'value' => (string) $c->last_used,
						),
						array(
							'name'  => 'Öffentlicher Schlüssel',
							'value' => $c->public_key,
						),
					),
				);
			}
		}
		return array(
			'data' => (array) apply_filters( 'passkey_gate_export_items', $items, $user ),
			'done' => true,
		);
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['passkey-gate'] = array(
			'eraser_friendly_name' => 'Passkeys',
			'callback'             => array( __CLASS__, 'erase_data' ),
		);
		return $erasers;
	}

	/**
	 * Erase personal data.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase_data( $email ) {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user ) {
			$removed = Passkey_Gate_Store::count_for_user( $user->ID ) > 0;
			Passkey_Gate_Store::delete_for_user( $user->ID );
			delete_user_meta( $user->ID, self::META_HANDLE );
			do_action( 'passkey_gate_erase_user', $user->ID );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
