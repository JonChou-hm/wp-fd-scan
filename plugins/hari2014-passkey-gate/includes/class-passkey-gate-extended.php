<?php
/**
 * Extended features: shortcodes, WooCommerce, passkey-only roles, admin overview,
 * login log (auto-deleted), e-mail alerts, design options, setup reminder.
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extended features module.
 */
class Passkey_Gate_Extended {

	const LOG_DB_VERSION = '1.0';
	const CRON           = 'passkey_gate_log_cleanup';
	const META_NAG       = 'passkey_gate_nag_dismissed';
	const ADMIN_CSS      = 'html body .passkey-gate-outer .passkey-gate-wrap .passkey-gate-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:14px 0 !important;}html body .passkey-gate-outer .passkey-gate-wrap .passkey-gate-tabs a{display:inline-block;padding:8px 16px;border-radius:6px;text-decoration:none;border:1px solid #c3c4c7 !important;background:#f6f7f7 !important;background-color:#f6f7f7 !important;color:#2c3338 !important;-webkit-text-fill-color:#2c3338 !important;}html body .passkey-gate-outer .passkey-gate-wrap .passkey-gate-tabs a.is-active{background:#2271b1 !important;background-color:#2271b1 !important;border-color:#2271b1 !important;color:#fff !important;-webkit-text-fill-color:#fff !important;}html body .passkey-gate-outer .passkey-gate-wrap .passkey-gate-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 10px 0 !important;}html body .passkey-gate-outer .passkey-gate-wrap .passkey-gate-flag{background:#fcf0f1 !important;background-color:#fcf0f1 !important;}';

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'passkey_gate_default_settings', array( __CLASS__, 'defaults' ) );
		add_filter( 'passkey_gate_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 2 );
		add_action( 'passkey_gate_settings_rows', array( __CLASS__, 'settings_rows' ), 10, 2 );
		add_action( 'passkey_gate_settings_after', array( __CLASS__, 'settings_after' ) );
		add_filter( 'passkey_gate_button_bg', array( __CLASS__, 'button_bg' ) );
		add_filter( 'passkey_gate_button_color', array( __CLASS__, 'button_color' ) );
		add_filter( 'passkey_gate_button_args', array( __CLASS__, 'button_args' ) );

		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( self::CRON, array( __CLASS__, 'cleanup_log' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );

		add_shortcode( 'passkey_gate_login', array( __CLASS__, 'sc_login' ) );
		add_shortcode( 'passkey_gate_manage', array( __CLASS__, 'sc_manage' ) );

		add_filter( 'authenticate', array( __CLASS__, 'enforce' ), 50, 1 );
		add_action( 'passkey_gate_event', array( __CLASS__, 'on_event' ), 10, 3 );
		add_action( 'passkey_gate_erase_user', array( __CLASS__, 'erase_user_log' ) );
		add_action( 'delete_user', array( __CLASS__, 'erase_user_log' ) );

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'wp_ajax_passkey_gate_admin_delete', array( __CLASS__, 'ajax_admin_delete' ) );
		add_action( 'wp_ajax_passkey_gate_admin_rename', array( __CLASS__, 'ajax_admin_rename' ) );
		add_action( 'wp_ajax_passkey_gate_log_delete', array( __CLASS__, 'ajax_log_delete' ) );
		add_action( 'wp_ajax_passkey_gate_nag', array( __CLASS__, 'ajax_nag' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'users_column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'users_column_value' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'nag' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );

		// WooCommerce.
		add_action( 'init', array( __CLASS__, 'woo_endpoint' ) );
		add_action( 'woocommerce_login_form_start', array( __CLASS__, 'woo_login_button' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'woo_menu' ) );
		add_action( 'woocommerce_account_passkeys_endpoint', array( __CLASS__, 'woo_tab' ) );
	}

	// Settings.

	/**
	 * Extended defaults.
	 *
	 * @param array $d Defaults.
	 * @return array
	 */
	public static function defaults( $d ) {
		return array_merge(
			$d,
			array(
				'btn_bg'        => '#1d2327',
				'btn_color'     => '#ffffff',
				'divider'       => 1,
				'enforce_roles' => array(),
				'notify_mail'   => 1,
				'log_enabled'   => 1,
				'log_days'      => 30,
				'woo'           => 1,
				'nag'           => 1,
			)
		);
	}

	/**
	 * Sanitize extended fields.
	 *
	 * @param array $out Sanitized core fields.
	 * @param array $in  Raw input (already unslashed by WP for options.php).
	 * @return array
	 */
	public static function sanitize( $out, $in ) {
		$roles = array();
		foreach ( (array) ( $in['enforce_roles'] ?? array() ) as $r ) {
			$r = sanitize_key( $r );
			if ( get_role( $r ) ) {
				$roles[] = $r;
			}
		}
		$bg      = sanitize_hex_color( $in['btn_bg'] ?? '' );
		$fg      = sanitize_hex_color( $in['btn_color'] ?? '' );
		$was_woo = (int) Passkey_Gate::opt( 'woo' );
		$out     = array_merge(
			$out,
			array(
				'btn_bg'        => $bg ? $bg : '#1d2327',
				'btn_color'     => $fg ? $fg : '#ffffff',
				'divider'       => empty( $in['divider'] ) ? 0 : 1,
				'enforce_roles' => $roles,
				'notify_mail'   => empty( $in['notify_mail'] ) ? 0 : 1,
				'log_enabled'   => empty( $in['log_enabled'] ) ? 0 : 1,
				'log_days'      => min( 365, max( 1, absint( $in['log_days'] ?? 30 ) ) ),
				'woo'           => empty( $in['woo'] ) ? 0 : 1,
				'nag'           => empty( $in['nag'] ) ? 0 : 1,
			)
		);
		if ( $was_woo !== $out['woo'] ) {
			update_option( 'passkey_gate_flush', 1, false );
		}
		return $out;
	}

	/**
	 * Button colours.
	 *
	 * @return string
	 */
	public static function button_bg() {
		return (string) Passkey_Gate::opt( 'btn_bg' );
	}

	/**
	 * Button text colour.
	 *
	 * @return string
	 */
	public static function button_color() {
		return (string) Passkey_Gate::opt( 'btn_color' );
	}

	/**
	 * Divider toggle.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public static function button_args( $args ) {
		if ( ! Passkey_Gate::opt( 'divider' ) ) {
			$args['divider'] = false;
		}
		return $args;
	}

	/**
	 * Extra settings rows.
	 *
	 * @param array  $o Options.
	 * @param string $n Option name.
	 * @return void
	 */
	public static function settings_rows( $o, $n ) {
		$roles = wp_roles()->get_names();
		?>
		<tr><th colspan="2"><h2 style="margin:10px 0 0;">Erweiterte Funktionen</h2></th></tr>
		<tr><th scope="row">Button-Farben</th><td>
			<label>Hintergrund <input type="color" name="<?php echo esc_attr( $n ); ?>[btn_bg]" value="<?php echo esc_attr( $o['btn_bg'] ); ?>"></label>
			&nbsp; <label>Schrift <input type="color" name="<?php echo esc_attr( $n ); ?>[btn_color]" value="<?php echo esc_attr( $o['btn_color'] ); ?>"></label>
		</td></tr>
		<tr><th scope="row">Trennlinie</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[divider]" value="1" <?php checked( $o['divider'] ); ?>> „oder mit Passwort“ unter dem Button anzeigen</label></td></tr>
		<tr><th scope="row">Nur Passkey erlauben für</th><td>
			<?php foreach ( $roles as $slug => $label ) : ?>
				<label style="display:inline-block;margin:0 14px 6px 0;"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enforce_roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $o['enforce_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $label ) ); ?></label>
			<?php endforeach; ?>
			<p class="description">Benutzer dieser Rollen können sich <strong>nicht mehr mit Passwort</strong> anmelden, sobald sie mindestens einen Passkey haben. Benutzer ohne Passkey sind nicht betroffen (kein Aussperren).<br>Notfall-Schalter in der wp-config.php: <code>define( 'PASSKEY_GATE_DISABLE_ENFORCEMENT', true );</code></p>
		</td></tr>
		<tr><th scope="row">Sicherheits-E-Mail</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[notify_mail]" value="1" <?php checked( $o['notify_mail'] ); ?>> Benutzer per E-Mail informieren, wenn ein neuer Passkey hinzugefügt wurde</label></td></tr>
		<tr><th scope="row">Anmelde-Protokoll</th><td>
			<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[log_enabled]" value="1" <?php checked( $o['log_enabled'] ); ?>> Passkey-Anmeldungen protokollieren</label><br>
			<label>Automatisch löschen nach <input type="number" min="1" max="365" class="small-text" name="<?php echo esc_attr( $n ); ?>[log_days]" value="<?php echo esc_attr( $o['log_days'] ); ?>"> Tagen</label>
			<p class="description">DSGVO: IP-Adressen werden nur als nicht umkehrbarer Hash (SHA-256 + Salt) gespeichert.</p>
		</td></tr>
		<tr><th scope="row">WooCommerce</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[woo]" value="1" <?php checked( $o['woo'] ); ?>> Passkey-Button im WooCommerce-Login und Reiter „Passkeys“ unter „Mein Konto“</label></td></tr>
		<tr><th scope="row">Erinnerung</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[nag]" value="1" <?php checked( $o['nag'] ); ?>> Benutzern ohne Passkey im Dashboard einen Hinweis zum Einrichten zeigen</label></td></tr>
		<?php
	}

	/**
	 * Shortcode help below the settings form.
	 *
	 * @return void
	 */
	public static function settings_after() {
		?>
		<h2>Shortcodes</h2>
		<table class="widefat striped" style="max-width:900px;">
			<thead><tr><th>Shortcode</th><th>Funktion</th></tr></thead>
			<tbody>
				<tr><td><code>[passkey_gate_login]</code></td><td>Passkey-Login-Button auf einer beliebigen Seite. Optional: <code>redirect="https://…"</code>, <code>divider="0"</code></td></tr>
				<tr><td><code>[passkey_gate_manage]</code></td><td>Eigene Passkeys im Frontend verwalten (hinzufügen, umbenennen, löschen)</td></tr>
			</tbody>
		</table>
		<p><a class="button" href="<?php echo esc_url( admin_url( 'users.php?page=passkey-gate-overview' ) ); ?>">Alle Passkeys &amp; Protokoll ansehen</a></p>
		<?php
	}

	// Install / cron.

	/**
	 * Log table.
	 *
	 * @return string
	 */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'passkey_gate_log';
	}

	/**
	 * Create log table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::log_table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				event varchar(20) NOT NULL,
				note varchar(190) NOT NULL DEFAULT '',
				ip_hash char(64) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY user_id (user_id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'passkey_gate_log_db_version', self::LOG_DB_VERSION, false );
	}

	/**
	 * Self-healing.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		global $wpdb;
		$t = self::log_table();
		if ( get_option( 'passkey_gate_log_db_version' ) !== self::LOG_DB_VERSION
			|| $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::install();
		}
	}

	/**
	 * Activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();
		self::ensure_cron();
		update_option( 'passkey_gate_flush', 1, false );
	}

	/**
	 * Deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules();
	}

	/**
	 * Schedule cleanup.
	 *
	 * @return void
	 */
	public static function ensure_cron() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Delete old log entries.
	 *
	 * @return void
	 */
	public static function cleanup_log() {
		global $wpdb;
		$t     = self::log_table();
		$limit = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) Passkey_Gate::opt( 'log_days' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_at < %s", $limit ) ); // phpcs:ignore WordPress.DB
	}

	// Events: log + mail.

	/**
	 * Handle core events.
	 *
	 * @param string $event   Event.
	 * @param int    $user_id User.
	 * @param string $note    Note.
	 * @return void
	 */
	public static function on_event( $event, $user_id, $note ) {
		global $wpdb;
		if ( Passkey_Gate::opt( 'log_enabled' ) ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::log_table(),
				array(
					'user_id'    => (int) $user_id,
					'event'      => substr( sanitize_key( $event ), 0, 20 ),
					'note'       => mb_substr( sanitize_text_field( $note ), 0, 190 ),
					'ip_hash'    => Passkey_Gate::ip_hash(),
					'created_at' => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);
		}
		if ( 'registered' === $event && Passkey_Gate::opt( 'notify_mail' ) ) {
			$user = get_userdata( $user_id );
			if ( $user && $user->user_email ) {
				$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				$body = "Hallo {$user->display_name},\n\n"
					. "zu deinem Konto auf {$site} wurde soeben ein neuer Passkey hinzugefügt: \"{$note}\".\n\n"
					. "Warst du das nicht? Dann melde dich sofort an, lösche den Passkey unter Profil → Passkeys und ändere dein Passwort:\n"
					. admin_url( 'profile.php#passkey-gate' ) . "\n\n"
					. "Diese E-Mail wurde automatisch versendet.\n";
				wp_mail( $user->user_email, '[' . $site . '] Neuer Passkey hinzugefügt', $body );
			}
		}
	}

	/**
	 * Remove a user's log entries.
	 *
	 * @param int $user_id User.
	 * @return void
	 */
	public static function erase_user_log( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::log_table(), array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	// Passkey-only roles.

	/**
	 * Block password login for enforced roles once a passkey exists.
	 *
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function enforce( $user ) {
		if ( ! $user instanceof WP_User || ( defined( 'PASSKEY_GATE_DISABLE_ENFORCEMENT' ) && PASSKEY_GATE_DISABLE_ENFORCEMENT ) ) {
			return $user;
		}
		$roles = (array) Passkey_Gate::opt( 'enforce_roles' );
		if ( ! $roles || ! array_intersect( $roles, (array) $user->roles ) ) {
			return $user;
		}
		if ( Passkey_Gate_Store::count_for_user( $user->ID ) < 1 ) {
			return $user;
		}
		Passkey_Gate::event( 'pw_blocked', $user->ID, 'Passwort-Login blockiert' );
		return new WP_Error( 'passkey_gate_required', '<strong>Hinweis:</strong> Für dieses Konto ist nur die Anmeldung per Passkey erlaubt. Bitte den Button „' . esc_html( Passkey_Gate::opt( 'button_text' ) ) . '“ verwenden.' );
	}

	// Shortcodes + WooCommerce.

	/**
	 * [passkey_gate_login].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function sc_login( $atts ) {
		$atts = shortcode_atts(
			array(
				'redirect' => '',
				'divider'  => '0',
			),
			$atts,
			'passkey_gate_login'
		);
		if ( ! Passkey_Gate::opt( 'enabled' ) ) {
			return '';
		}
		if ( is_user_logged_in() ) {
			return '<p>Du bist bereits angemeldet.</p>';
		}
		Passkey_Gate::enqueue();
		$redirect = $atts['redirect'] ? $atts['redirect'] : get_permalink();
		return Passkey_Gate::login_button_html(
			array(
				'redirect' => esc_url_raw( (string) $redirect ),
				'divider'  => '1' === (string) $atts['divider'],
				'context'  => 'shortcode',
			)
		);
	}

	/**
	 * [passkey_gate_manage].
	 *
	 * @return string
	 */
	public static function sc_manage() {
		if ( ! is_user_logged_in() ) {
			return '<p>Bitte <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">anmelden</a>, um deine Passkeys zu verwalten.</p>';
		}
		Passkey_Gate::enqueue();
		return Passkey_Gate::manage_html( get_current_user_id(), true );
	}

	/**
	 * Register My Account endpoint.
	 *
	 * @return void
	 */
	public static function woo_endpoint() {
		if ( Passkey_Gate::opt( 'woo' ) && class_exists( 'WooCommerce' ) ) {
			add_rewrite_endpoint( 'passkeys', EP_ROOT | EP_PAGES );
		}
		if ( get_option( 'passkey_gate_flush' ) ) {
			delete_option( 'passkey_gate_flush' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Button in WooCommerce login form.
	 *
	 * @return void
	 */
	public static function woo_login_button() {
		if ( ! Passkey_Gate::opt( 'woo' ) || ! Passkey_Gate::opt( 'enabled' ) ) {
			return;
		}
		Passkey_Gate::enqueue();
		$redirect = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		$html     = Passkey_Gate::login_button_html(
			array(
				'redirect' => $redirect,
				'context'  => 'woocommerce',
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}

	/**
	 * My Account menu item.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	public static function woo_menu( $items ) {
		if ( ! Passkey_Gate::opt( 'woo' ) ) {
			return $items;
		}
		$out = array();
		foreach ( $items as $k => $v ) {
			if ( 'customer-logout' === $k ) {
				$out['passkeys'] = 'Passkeys';
			}
			$out[ $k ] = $v;
		}
		if ( ! isset( $out['passkeys'] ) ) {
			$out['passkeys'] = 'Passkeys';
		}
		return $out;
	}

	/**
	 * My Account tab content.
	 *
	 * @return void
	 */
	public static function woo_tab() {
		Passkey_Gate::enqueue();
		echo '<h2>Passkeys</h2><p>Melde dich ohne Passwort an – mit Fingerabdruck, Gesichtserkennung, Windows Hello oder Sicherheitsschlüssel.</p>';
		echo Passkey_Gate::manage_html( get_current_user_id(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}

	// Admin: users column, reminder, overview.

	/**
	 * Users list column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function users_column( $cols ) {
		$cols['passkey_gate'] = 'Passkeys';
		return $cols;
	}

	/**
	 * Users list column value.
	 *
	 * @param string $out     Output.
	 * @param string $col     Column.
	 * @param int    $user_id User.
	 * @return string
	 */
	public static function users_column_value( $out, $col, $user_id ) {
		if ( 'passkey_gate' !== $col ) {
			return $out;
		}
		$n = Passkey_Gate_Store::count_for_user( $user_id );
		return $n ? '<span style="color:#1e6b2b;font-weight:600;">✔ ' . (int) $n . '</span>' : '<span style="color:#8c8f94;">–</span>';
	}

	/**
	 * Setup reminder for users without a passkey.
	 *
	 * @return void
	 */
	public static function nag() {
		if ( ! Passkey_Gate::opt( 'nag' ) || ! Passkey_Gate::opt( 'enabled' ) || ! is_user_logged_in() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'profile' ), true ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( get_user_meta( $uid, self::META_NAG, true ) || Passkey_Gate_Store::count_for_user( $uid ) > 0 ) {
			return;
		}
		?>
		<div class="notice notice-info is-dismissible" id="passkey-gate-nag">
			<p><strong>Schneller und sicherer anmelden:</strong> Richte jetzt einen Passkey ein – danach brauchst du kein Passwort mehr. <a href="<?php echo esc_url( admin_url( 'profile.php#passkey-gate' ) ); ?>">Passkey einrichten</a></p>
		</div>
		<?php
	}

	/**
	 * Admin script (overview page + reminder on dashboard/profile).
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'users_page_passkey-gate-overview', 'index.php', 'profile.php', 'user-edit.php' ), true ) ) {
			return;
		}
		Passkey_Gate::enqueue_style();
		if ( 'users_page_passkey-gate-overview' === $hook ) {
			wp_add_inline_style( 'passkey-gate', self::ADMIN_CSS );
		}
		wp_enqueue_script( 'passkey-gate-admin', plugins_url( 'assets/passkey-gate-admin.js', PASSKEY_GATE_FILE ), array(), PASSKEY_GATE_VERSION, true );
		wp_localize_script(
			'passkey-gate-admin',
			'PasskeyGateAdmin',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nagNonce' => wp_create_nonce( 'passkey_gate_nag' ),
			)
		);
	}

	/**
	 * Dismiss reminder.
	 *
	 * @return void
	 */
	public static function ajax_nag() {
		if ( ! is_user_logged_in() || ! check_ajax_referer( 'passkey_gate_nag', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
			wp_die();
		}
		update_user_meta( get_current_user_id(), self::META_NAG, 1 );
		wp_send_json_success();
		wp_die();
	}

	/**
	 * Admin page under Users.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		add_users_page( 'Passkeys', 'Passkeys', 'list_users', 'passkey-gate-overview', array( __CLASS__, 'overview_page' ) );
	}

	/**
	 * Overview page with tabs.
	 *
	 * @return void
	 */
	public static function overview_page() {
		if ( ! current_user_can( 'list_users' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tab    = isset( $_GET['tab'] ) && 'log' === $_GET['tab'] && current_user_can( 'manage_options' ) ? 'log' : 'keys';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$base = admin_url( 'users.php?page=passkey-gate-overview' );
		?>
		<div class="wrap"><h1>Passkeys</h1>
		<div class="passkey-gate-outer"><div class="passkey-gate-wrap passkey-gate-admin" data-nonce="<?php echo esc_attr( wp_create_nonce( 'passkey_gate_admin' ) ); ?>">
			<div class="passkey-gate-tabs">
				<a href="<?php echo esc_url( $base ); ?>" class="<?php echo 'keys' === $tab ? 'is-active' : ''; ?>">Alle Passkeys</a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', 'log', $base ) ); ?>" class="<?php echo 'log' === $tab ? 'is-active' : ''; ?>">Protokoll</a>
				<?php endif; ?>
			</div>
			<div class="passkey-gate-msg" role="alert" style="display:none"></div>
			<?php
			if ( 'log' === $tab ) {
				self::render_log( $paged, $base );
			} else {
				self::render_keys( $paged, $search, $base );
			}
			?>
		</div></div></div>
		<?php
	}

	/**
	 * All passkeys table.
	 *
	 * @param int    $paged  Page.
	 * @param string $search Search.
	 * @param string $base   Base URL.
	 * @return void
	 */
	private static function render_keys( $paged, $search, $base ) {
		$per  = 30;
		$data = Passkey_Gate_Store::all( $paged, $per, $search );
		$fmt  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<form method="get" class="passkey-gate-bar">
			<input type="hidden" name="page" value="passkey-gate-overview">
			<input type="search" name="s" class="passkey-gate-input" style="margin:0 !important;" value="<?php echo esc_attr( $search ); ?>" placeholder="Benutzer, E-Mail oder Name">
			<button type="submit" class="passkey-gate-small">Suchen</button>
			<button type="button" class="passkey-gate-small is-danger" data-act="bulk-keys">Markierte löschen</button>
			<span><?php echo esc_html( number_format_i18n( $data['total'] ) ); ?> Passkeys</span>
		</form>
		<table class="passkey-gate-table">
			<thead><tr><th><input type="checkbox" class="passkey-gate-all" aria-label="Alle markieren"></th><th>Benutzer</th><th>Name</th><th>Hinzugefügt</th><th>Zuletzt benutzt</th><th>Aktionen</th></tr></thead>
			<tbody>
			<?php if ( ! $data['rows'] ) : ?>
				<tr><td colspan="6">Keine Passkeys gefunden.</td></tr>
			<?php endif; ?>
			<?php foreach ( $data['rows'] as $r ) : ?>
				<?php $never = ! $r->last_used && strtotime( $r->created_at . ' UTC' ) < time() - 90 * DAY_IN_SECONDS; ?>
				<tr data-id="<?php echo (int) $r->id; ?>" class="<?php echo $never ? 'passkey-gate-flag' : ''; ?>">
					<td data-label="Auswahl"><input type="checkbox" class="passkey-gate-sel" value="<?php echo (int) $r->id; ?>"></td>
					<td data-label="Benutzer"><?php echo $r->user_login ? '<a href="' . esc_url( get_edit_user_link( (int) $r->user_id ) ) . '">' . esc_html( $r->user_login ) . '</a><br><small>' . esc_html( $r->user_email ) . '</small>' : '<em>gelöscht</em>'; ?></td>
					<td data-label="Name"><span class="passkey-gate-name"><?php echo esc_html( $r->name ); ?></span>
						<span class="passkey-gate-edit" style="display:none"><input type="text" class="passkey-gate-input" maxlength="100" value="<?php echo esc_attr( $r->name ); ?>" aria-label="Neuer Name"> <button type="button" class="passkey-gate-small is-primary" data-act="save">Speichern</button><button type="button" class="passkey-gate-small" data-act="cancel">Abbrechen</button></span></td>
					<td data-label="Hinzugefügt"><?php echo esc_html( get_date_from_gmt( $r->created_at, $fmt ) ); ?></td>
					<td data-label="Zuletzt benutzt"><?php echo esc_html( $r->last_used ? get_date_from_gmt( $r->last_used, $fmt ) : ( $never ? 'nie (über 90 Tage)' : '–' ) ); ?></td>
					<td data-label="Aktionen"><button type="button" class="passkey-gate-small" data-act="rename">Umbenennen</button><button type="button" class="passkey-gate-small is-danger" data-act="del-key">Löschen</button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( $data['total'], $per, $paged, $search ? add_query_arg( 's', rawurlencode( $search ), $base ) : $base );
	}

	/**
	 * Log table.
	 *
	 * @param int    $paged Page.
	 * @param string $base  Base URL.
	 * @return void
	 */
	private static function render_log( $paged, $base ) {
		global $wpdb;
		$t      = self::log_table();
		$per    = 50;
		$offset = ( $paged - 1 ) * $per;
		// phpcs:disable WordPress.DB
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.*, u.user_login FROM {$t} l LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id ORDER BY l.id DESC LIMIT %d OFFSET %d", $per, $offset ) );
		// phpcs:enable
		$labels = array(
			'login_success' => 'Anmeldung erfolgreich',
			'login_fail'    => 'Anmeldung fehlgeschlagen',
			'registered'    => 'Passkey hinzugefügt',
			'deleted'       => 'Passkey gelöscht',
			'pw_blocked'    => 'Passwort-Login blockiert',
			'reg_fail'      => 'Hinzufügen fehlgeschlagen',
		);
		$fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<div class="passkey-gate-bar">
			<button type="button" class="passkey-gate-small is-danger" data-act="bulk-log">Markierte löschen</button>
			<button type="button" class="passkey-gate-small is-danger" data-act="all-log">Protokoll komplett leeren</button>
			<span><?php echo esc_html( number_format_i18n( $total ) ); ?> Einträge · automatische Löschung nach <?php echo (int) Passkey_Gate::opt( 'log_days' ); ?> Tagen</span>
		</div>
		<table class="passkey-gate-table">
			<thead><tr><th><input type="checkbox" class="passkey-gate-all" aria-label="Alle markieren"></th><th>Zeit</th><th>Ereignis</th><th>Benutzer</th><th>Details</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="5">Noch keine Einträge.</td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<?php $bad = in_array( $r->event, array( 'login_fail', 'pw_blocked', 'reg_fail' ), true ); ?>
				<tr data-id="<?php echo (int) $r->id; ?>" class="<?php echo $bad ? 'passkey-gate-flag' : ''; ?>">
					<td data-label="Auswahl"><input type="checkbox" class="passkey-gate-sel" value="<?php echo (int) $r->id; ?>"></td>
					<td data-label="Zeit"><?php echo esc_html( get_date_from_gmt( $r->created_at, $fmt ) ); ?></td>
					<td data-label="Ereignis"><?php echo esc_html( $labels[ $r->event ] ?? $r->event ); ?></td>
					<td data-label="Benutzer"><?php echo esc_html( $r->user_login ? $r->user_login : '–' ); ?></td>
					<td data-label="Details"><?php echo esc_html( $r->note ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::pagination( $total, $per, $paged, add_query_arg( 'tab', 'log', $base ) );
	}

	/**
	 * Simple pagination.
	 *
	 * @param int    $total Total.
	 * @param int    $per   Per page.
	 * @param int    $paged Current.
	 * @param string $base  Base URL.
	 * @return void
	 */
	private static function pagination( $total, $per, $paged, $base ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="passkey-gate-bar">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$cls = $i === $paged ? 'passkey-gate-small is-primary' : 'passkey-gate-small';
			echo '<a class="' . esc_attr( $cls ) . '" style="text-decoration:none;" href="' . esc_url( add_query_arg( 'paged', $i, $base ) ) . '">' . (int) $i . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Admin nonce check.
	 *
	 * @param string $cap Capability.
	 * @return void
	 */
	private static function admin_guard( $cap ) {
		if ( ! current_user_can( $cap ) || ! check_ajax_referer( 'passkey_gate_admin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Nicht erlaubt.' ), 403 );
			wp_die();
		}
	}

	/**
	 * Posted ID list.
	 *
	 * @return array
	 */
	private static function posted_ids() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in admin_guard().
		$raw = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ids'] ) ) : array();
		return array_slice( $raw, 0, 500 );
	}

	/**
	 * AJAX: admin delete passkeys.
	 *
	 * @return void
	 */
	public static function ajax_admin_delete() {
		self::admin_guard( 'list_users' );
		$deleted = array();
		foreach ( array_map( 'absint', self::posted_ids() ) as $id ) {
			$c = Passkey_Gate_Store::find( $id );
			if ( $c && current_user_can( 'edit_user', (int) $c->user_id ) ) {
				Passkey_Gate_Store::delete( $id );
				Passkey_Gate::event( 'deleted', (int) $c->user_id, 'Admin: ' . $c->name );
				$deleted[] = (string) $id;
			}
		}
		wp_send_json_success( array( 'deleted' => $deleted ) );
		wp_die();
	}

	/**
	 * AJAX: admin rename.
	 *
	 * @return void
	 */
	public static function ajax_admin_rename() {
		self::admin_guard( 'list_users' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in admin_guard().
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$name = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 100 ) : '';
		// phpcs:enable
		$c = Passkey_Gate_Store::find( $id );
		if ( ! $c || ! current_user_can( 'edit_user', (int) $c->user_id ) ) {
			wp_send_json_error( array( 'message' => 'Nicht erlaubt.' ), 403 );
			wp_die();
		}
		if ( '' === trim( $name ) ) {
			wp_send_json_error( array( 'message' => 'Bitte einen Namen eingeben.' ), 400 );
			wp_die();
		}
		Passkey_Gate_Store::rename( $id, $name );
		wp_send_json_success( array( 'name' => $name ) );
		wp_die();
	}

	/**
	 * AJAX: delete log entries.
	 *
	 * @return void
	 */
	public static function ajax_log_delete() {
		global $wpdb;
		self::admin_guard( 'manage_options' );
		$ids = self::posted_ids();
		$t   = self::log_table();
		if ( array( 'all' ) === $ids ) {
			$wpdb->query( "TRUNCATE TABLE {$t}" ); // phpcs:ignore WordPress.DB
		} else {
			foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
				$wpdb->delete( $t, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		wp_send_json_success();
		wp_die();
	}
}
