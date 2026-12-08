<?php
defined( 'ABSPATH' ) || exit;

/**
 * Full-screen host stand at /hoststand/ — made for an iPad at the front door.
 * Add it to the iPad home screen for an app-like, full-screen experience.
 */
class Primores_Hoststand {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', function ( $v ) {
			$v[] = 'primores_stand';
			return $v;
		} );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'manifest_route' ) );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'host_login_length' ), 10, 3 );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_remember_me' ) );
	}

	/** Home-screen icon: the site's own Site Icon when set, otherwise Primo's. */
	/**
	 * Home Screen icon: the iPad app icon from Primo Reservations → Settings, else the WordPress Site Icon, else the bundled icon.
	 */
	public static function icon_url( $size ) {
		$own = self::app_icon_url( (int) Primores_Settings::get( 'app_icon' ), $size );
		if ( $own ) {
			return $own;
		}
		if ( has_site_icon() ) {
			return get_site_icon_url( $size );
		}
		$file = $size >= 512 ? 512 : ( $size >= 192 ? 192 : 180 );
		return PRIMORES_URL . 'assets/icon-' . $file . '.png';
	}

	/**
	 * Square PNG of the chosen app icon at one size, made once and kept in uploads/primores-icons/.
	 * The file name includes the image's modified time, so a new upload gets a new URL (the iPad cache can't hold on to the old one).
	 */
	public static function app_icon_url( $id, $size ) {
		$src = $id ? get_attached_file( $id ) : '';
		if ( ! $src || ! file_exists( $src ) ) {
			return '';
		}
		$up   = wp_upload_dir();
		$dir  = trailingslashit( $up['basedir'] ) . 'primores-icons';
		$name = $id . '-' . filemtime( $src ) . '-' . (int) $size . '.png';
		if ( ! file_exists( $dir . '/' . $name ) ) {
			wp_mkdir_p( $dir );
			$ed = wp_get_image_editor( $src );
			if ( is_wp_error( $ed ) ) {
				return wp_get_attachment_image_url( $id, 'full' ) ?: '';
			}
			$d = $ed->get_size();
			$s = min( $d['width'], $d['height'] );
			// Centre square crop, then scale to the icon size.
			$ed->crop( (int) ( ( $d['width'] - $s ) / 2 ), (int) ( ( $d['height'] - $s ) / 2 ), $s, $s, (int) $size, (int) $size );
			$saved = $ed->save( $dir . '/' . $name, 'image/png' );
			if ( is_wp_error( $saved ) ) {
				return wp_get_attachment_image_url( $id, 'full' ) ?: '';
			}
		}
		return trailingslashit( $up['baseurl'] ) . 'primores-icons/' . $name;
	}

	/** Web app manifest, so "Add to Home Screen" opens the host stand full screen like an app. */
	public static function manifest_route() {
		register_rest_route( Primores_REST::NS, '/manifest', array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true', // Public, read-only: the app name, icons and colours that browsers fetch for "Add to Home Screen". Contains nothing private.
			'callback'            => function () {
				$name = Primores_Settings::get( 'restaurant_name' );
				$res  = new WP_REST_Response( array(
					'name'             => trim( $name . ' Host Stand' ),
					'short_name'       => __( 'Host Stand', 'primo-reservations' ),
					'start_url'        => self::url(),
					'scope'            => home_url( '/' ),
					'display'          => 'standalone',
					'orientation'      => 'any',
					'background_color' => '#f5f3ef',
					'theme_color'      => '#f5f3ef',
					'icons'            => array(
						array( 'src' => self::icon_url( 192 ), 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => self::icon_url( 512 ), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
					),
				) );
				$res->header( 'Content-Type', 'application/manifest+json; charset=utf-8' );
				return $res;
			},
		) );
	}

	/**
	 * Host-only staff who tick "Remember me" stay signed in on the iPad for 30 days
	 * instead of WordPress's 14, so the host stand isn't asking for a password mid-service.
	 */
	public static function host_login_length( $length, $user_id, $remember ) {
		if ( $remember && user_can( $user_id, Primores_Install::CAP_HOST ) && ! user_can( $user_id, 'manage_options' ) ) {
			return 30 * DAY_IN_SECONDS;
		}
		return $length;
	}

	/** On the login screen for the host stand, tick "Remember me" by default. */
	public static function login_remember_me() {
		$to = isset( $_GET['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_GET['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to pre-tick a checkbox.
		if ( false === strpos( $to, 'hoststand' ) && false === strpos( $to, 'primores_stand' ) ) {
			return;
		}
		wp_register_script( 'primores-login', false, array(), PRIMORES_VERSION, true );
		wp_enqueue_script( 'primores-login' );
		wp_add_inline_script( 'primores-login', "document.addEventListener('DOMContentLoaded',function(){var r=document.getElementById('rememberme');if(r){r.checked=true;}});" );
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^hoststand/?$', 'index.php?primores_stand=1', 'top' );
	}

	public static function url() {
		return get_option( 'permalink_structure' ) ? home_url( '/hoststand/' ) : add_query_arg( 'primores_stand', 1, home_url( '/' ) );
	}

	public static function maybe_render() {
		if ( ! get_query_var( 'primores_stand' ) ) {
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! current_user_can( Primores_Install::CAP_HOST ) ) {
			wp_die( esc_html__( 'Your account does not have access to the host stand. Ask a manager to give you the "Host (Reservations)" role.', 'primo-reservations' ), 403 );
		}
		self::render();
		exit;
	}

	private static function render() {
		$s      = Primores_Settings::all();
		$config = array(
			'rest'       => esc_url_raw( rest_url( Primores_REST::NS ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'name'       => $s['restaurant_name'],
			'tags'       => Primores_Tags::names(),
			'tagColors'  => (object) Primores_Tags::color_map(),
			'currency'   => (string) apply_filters( 'primores_currency', '$' ),
			'interval'   => (int) $s['interval'],
			'canManage'  => current_user_can( Primores_Install::CAP_MANAGE ),
			'adminUrl'   => admin_url( 'admin.php?page=primores' ),
			'guestsUrl'  => admin_url( 'admin.php?page=primores-guests' ),
			'logoutUrl'  => wp_logout_url( self::url() ),
			'user'       => wp_get_current_user()->display_name,
			'timeFormat' => false !== stripos( get_option( 'time_format', 'g:i a' ), 'H' ) ? '24' : '12',
			/**
			 * Plugin versions shown at the bottom of the host stand's reservation list.
			 * Add-ons can add their own, e.g. $versions['Pro'] = '1.0.0'.
			 *
			 * @param array $versions Label => version.
			 */
			'versions'   => (object) apply_filters( 'primores_hoststand_versions', array( 'Primo Reservations' => PRIMORES_VERSION ) ),
		);
		wp_register_style( 'primores-hoststand', PRIMORES_URL . 'assets/hoststand.css', array(), PRIMORES_VERSION );
		// Tiny head script: apply the saved light/dark choice before anything is drawn (no white flash).
		wp_register_script( 'primores-hoststand-theme', false, array(), PRIMORES_VERSION, false );
		wp_add_inline_script( 'primores-hoststand-theme', "try{var t=localStorage.getItem('hl_theme')||(window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');document.documentElement.setAttribute('data-theme',t);if(t==='dark'){document.querySelector('meta[name=\"theme-color\"]').setAttribute('content','#1c201e');}}catch(e){}" );
		wp_register_script( 'primores-hoststand', PRIMORES_URL . 'assets/hoststand.js', array(), PRIMORES_VERSION, true );
		wp_add_inline_script( 'primores-hoststand', 'window.PRIMORES = ' . wp_json_encode( $config ) . ';', 'before' );
		/**
		 * Fires before the host stand prints its styles and scripts. Add-ons register theirs here
		 * and list the handles with the primores_hoststand_styles / primores_hoststand_scripts filters.
		 * Their scripts load after the host stand and can use window.PrimoresHost.
		 */
		do_action( 'primores_hoststand_assets' );
		$extra_styles  = (array) apply_filters( 'primores_hoststand_styles', array() );
		$extra_scripts = (array) apply_filters( 'primores_hoststand_scripts', array() );
		?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Host Stand">
<meta name="theme-color" content="#f5f3ef">
<link rel="manifest" href="<?php echo esc_url( rest_url( Primores_REST::NS . '/manifest' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( self::icon_url( 180 ) ); ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url( self::icon_url( 192 ) ); ?>">
<title><?php echo esc_html( $s['restaurant_name'] ); ?> · Host Stand</title>
<?php
wp_print_scripts( array( 'primores-hoststand-theme' ) );
wp_print_styles( array_merge( array( 'primores-hoststand' ), $extra_styles ) );
?>
</head>
<body>
<div id="hl-app" aria-live="polite"><div class="hl-boot">Loading…</div></div>
<?php wp_print_scripts( array_merge( array( 'primores-hoststand' ), $extra_scripts ) ); ?>
</body>
</html>
		<?php
	}
}
