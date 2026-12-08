<?php
/**
 * Panel de ajustes. Una sola pantalla, sin avisos en el escritorio.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administración.
 */
class Exero_Cache_Admin {

	const PAGE = 'exero-cache';

	/**
	 * Ícono del menú: la X oficial de Exero. WordPress lo pinta del
	 * color del esquema de administración.
	 */
	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9Ii0yMCAtMjAgMTA2NSAxMDY1Ij48ZyBmaWxsPSJibGFjayI+PHBhdGggZD0iTSA3NjguNSA1ODEuMyBDIDc3OSA1OTEuOSA3ODkuNSA2MDIuNiA4MDAuMSA2MTMuMiBDIDg1MS43IDY2NC44IDkwMy40IDcxNi40IDk1NS4xIDc2OCBDIDk1Ny41IDc3MC40IDk1OC41IDc3Mi43IDk1OC41IDc3Ni4xIEMgOTU4LjQgODE3LjIgOTU4LjUgODU4LjMgOTU4LjUgODk5LjMgTCA5NTguNSA5MDMuNiBDIDk1NyA5MDQuMiA5NTYuNyA5MDIuNCA5NTUuNiA5MDIuNSBDIDk1NC41IDkwMS41IDk1My4zIDkwMC40IDk1Mi4yIDg5OS4zIEMgODI0LjQgNzcxLjYgNjk2LjYgNjQzLjkgNTY4LjcgNTE2LjMgQyA1NjUuNSA1MTMuMSA1NjUuNCA1MTEuNiA1NjguNyA1MDguNCBDIDYzMi44IDQ0NC41IDY5Ni44IDM4MC41IDc2MC44IDMxNi42IEMgNzYyLjEgMzE1LjMgNzYzIDMxMy41IDc2NS4xIDMxMy4yIEMgNzY2LjIgMzE0LjMgNzY1LjcgMzE1LjYgNzY1LjcgMzE2LjggQyA3NjUuNyAzNTguNSA3NjUuNyA0MDAuMSA3NjUuOCA0NDEuOCBDIDc2NS44IDQ0NC42IDc2NSA0NDYuNSA3NjMgNDQ4LjQgQyA3NDIuNyA0NjguNiA3MjIuNSA0ODguOSA3MDIuMSA1MDkgQyA2OTkuNSA1MTEuNyA2OTkuNiA1MTMgNzAyLjIgNTE1LjYgQyA3MjMuMyA1MzYuNSA3NDQuMyA1NTcuNiA3NjUuNCA1NzguNiBDIDc2Ni40IDU3OS41IDc2Ny41IDU4MC40IDc2OC41IDU4MS4zIi8+PHBhdGggZD0iTSA3OTAuMyA0OC41IEMgNzk0LjUgNDUuNSA3OTcuOCA0MS41IDgwMS40IDM3LjkgQyA4MTIuOCAyNi42IDgyNC4xIDE1LjMgODM1LjQgMy45IEMgODM2LjUgMi44IDgzNy4xIDEuMyA4MzcuOSAwIEwgODM5LjQgMSBDIDgzOS40IDIuNyA4MzkuNCA0LjMgODM5LjQgNiBDIDgzOS40IDQxLjYgODM5LjUgNzcuMyA4MzkuNiAxMTIuOSBDIDgzOS41IDExOC42IDgzOS4zIDEyNC4yIDgzOS41IDEyOS45IEMgODM5LjUgMTMyLjMgODM4LjcgMTMzLjkgODM3IDEzNS42IEMgNzI5LjggMjQyLjcgNjIyLjUgMzQ5LjkgNTE1LjMgNDU3LjEgQyA1MTMuNCA0NTkgNTEyLjQgNDYwIDUwOS44IDQ1Ny40IEMgNDQ0LjkgMzkyLjQgMzc5LjggMzI3LjQgMzE0LjggMjYyLjQgQyAzMTQuMyAyNjEuOSAzMTMuOCAyNjEuNCAzMTIuOCAyNjAuMiBMIDMxNy43IDI2MC4yIEMgMzU5LjIgMjYwLjIgNDAwLjggMjYwLjIgNDQyLjQgMjYwLjEgQyA0NDUuNSAyNjAuMSA0NDcuNiAyNjEgNDQ5LjggMjYzLjIgQyA0NjkuNCAyODMgNDg5LjIgMzAyLjYgNTA4LjggMzIyLjQgQyA1MTEuNiAzMjUuMyA1MTIuOSAzMjUuNSA1MTYgMzIyLjUgQyA2MDYuMSAyMzIuMyA2OTYuMyAxNDIuMiA3ODYuNSA1MiBDIDc4Ny43IDUwLjggNzg5IDQ5LjcgNzkwLjMgNDguNSIvPjxwYXRoIGQ9Ik0gMTg2LjUgMTAyMy41IEwgMTg2LjUgMTAxOS45IEMgMTg2LjUgOTc4LjIgMTg2LjUgOTM2LjUgMTg2LjQgODk0LjggQyAxODYuNCA4OTEuNyAxODcuNCA4ODkuNiAxODkuNSA4ODcuNCBDIDI5NS44IDc4MS4zIDQwMiA2NzUuMiA1MDguMiA1NjkgQyA1MTAuMSA1NjcuMSA1MTEuMyA1NjUuMyA1MTQuMyA1NjguMyBDIDU3OS4yIDYzMy40IDY0NC4zIDY5OC40IDcwOS4zIDc2My40IEMgNzA5LjcgNzYzLjggNzEwLjEgNzY0LjMgNzEwLjYgNzY0LjggQyA3MDkuNSA3NjYgNzA4LjIgNzY1LjQgNzA3IDc2NS40IEMgNjY1LjMgNzY1LjQgNjIzLjYgNzY1LjQgNTgxLjkgNzY1LjUgQyA1NzguNiA3NjUuNSA1NzYuNCA3NjQuNiA1NzQuMSA3NjIuMyBDIDU1NC42IDc0Mi42IDUzNC45IDcyMy4xIDUxNS40IDcwMy40IEMgNTEyLjUgNzAwLjQgNTExIDcwMC4yIDUwNy44IDcwMy4zIEMgNDAyLjMgODA5IDI5Ni42IDkxNC41IDE5MC45IDEwMjAuMSBDIDE4OS43IDEwMjEuMyAxODguNiAxMDIyLjcgMTg3LjUgMTAyNCBDIDE4Ny4yIDEwMjMuOCAxODYuOCAxMDIzLjcgMTg2LjUgMTAyMy41Ii8+PHBhdGggZD0iTSAyNTguMyA3MTAuOCBMIDI1OC4zIDY4Mi4zIEMgMjU4LjMgNjQ4LjYgMjU4LjMgNjE0LjkgMjU4LjIgNTgxLjIgQyAyNTguMiA1NzguNiAyNTguNiA1NzYuNCAyNjAuOCA1NzQuNiBDIDI3Mi45IDU2NC42IDI4My4zIDU1Mi43IDI5NC41IDU0MS44IEMgMzAzLjggNTMyLjggMzEyLjggNTIzLjUgMzIyIDUxNC41IEMgMzI0IDUxMi41IDMyNC43IDUxMS40IDMyMi4zIDUwOSBDIDMwMy4xIDQ5MC4xIDI4NC4zIDQ3MC44IDI2NS4xIDQ1MiBDIDE5OC44IDM4NyAxMzMuNyAzMjAuNyA2Ny43IDI1NS40IEMgNjYuMyAyNTQgNjUuNSAyNTIuNyA2NS41IDI1MC41IEMgNjUuNSAyMDcuMSA2NS41IDE2My43IDY1LjUgMTIwLjIgQyA2Ny40IDEyMCA2Ny45IDEyMS41IDY4LjggMTIyLjQgQyAxOTcuNiAyNTEuMSAzMjYuMyAzNzkuNyA0NTUuMSA1MDguMyBDIDQ1Ny4xIDUxMC4zIDQ1OC4yIDUxMS40IDQ1NS41IDUxNC4xIEMgMzkwLjMgNTc5LjEgMzI1LjIgNjQ0LjMgMjYwIDcwOS40IEMgMjU5LjcgNzA5LjcgMjU5LjMgNzA5LjkgMjU4LjMgNzEwLjgiLz48L2c+PC9zdmc+';

	/**
	 * Dirección del panel.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Engancha todo.
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_action( 'admin_post_exero_cache_purge', array( __CLASS__, 'handle_purge' ) );
		add_action( 'add_option_' . Exero_Cache_Settings::OPTION, array( __CLASS__, 'after_save' ) );
		add_action( 'update_option_' . Exero_Cache_Settings::OPTION, array( __CLASS__, 'after_save' ) );

		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_old_url' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'purge_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EXERO_CACHE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menú propio en la barra izquierda, junto a WooCommerce y compañía.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Exero Cache Pro', 'exero-cache-pro' ),
			__( 'Exero Cache Pro', 'exero-cache-pro' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			self::ICON,
			'55.3'
		);
	}

	/**
	 * La versión 1.0.0 tenía el panel dentro de Ajustes: se redirige.
	 */
	public static function redirect_old_url() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: used to redirect, changes nothing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'options-general.php' === $pagenow && self::PAGE === $page ) {
			wp_safe_redirect( self::page_url() );
			exit;
		}
	}

	/**
	 * Registra el ajuste.
	 */
	public static function register() {
		register_setting(
			'exero_cache',
			Exero_Cache_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Exero_Cache_Settings', 'sanitize' ),
				'default'           => Exero_Cache_Settings::defaults(),
			)
		);

		// Si alguien borró la carpeta de caché, se regenera la configuración.
		if ( ! file_exists( Exero_Cache_Settings::config_file() ) ) {
			Exero_Cache_Settings::write_config();
		}
	}

	/**
	 * Después de guardar: aplicar y vaciar.
	 */
	public static function after_save() {
		Exero_Cache_Settings::write_config();
		delete_option( Exero_Cache_Setup::HTACCESS_FAILED_OPTION );
		Exero_Cache_Setup::sync();
		Exero_Cache_Page::purge_all();
	}

	/**
	 * Enlace "Ajustes" en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'exero-cache-pro' ) . '</a>' );
		return $links;
	}

	/**
	 * CSS y JS solo en nuestra pantalla.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'exero-cache-admin', EXERO_CACHE_URL . 'assets/admin.css', array(), EXERO_CACHE_VERSION );
		wp_enqueue_script( 'exero-cache-admin', EXERO_CACHE_URL . 'assets/admin.js', array(), EXERO_CACHE_VERSION, true );
		$img = Exero_Cache_Images::stats();
		wp_localize_script(
			'exero-cache-admin',
			'ExeroCache',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'exero_cache_bulk' ),
				'total' => $img['pending'] + $img['done'],
				'done'  => $img['done'],
				'i18n'  => array(
					'start'    => __( 'Optimize existing images', 'exero-cache-pro' ),
					'pause'    => __( 'Pause', 'exero-cache-pro' ),
					/* translators: 1: images processed so far, 2: total number of images, 3: disk space saved (for example "1.2 MB") */
					'progress' => __( 'Processed %1$s of %2$s · saved in this run: %3$s', 'exero-cache-pro' ),
					'finished' => __( 'Done! All images are optimized.', 'exero-cache-pro' ),
					'error'    => __( 'Stopped because of an error:', 'exero-cache-pro' ),
				),
			)
		);
	}

	/**
	 * Botón en la barra superior.
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'exero-cache',
				'title' => esc_html__( 'Exero Cache Pro', 'exero-cache-pro' ),
				'href'  => self::page_url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'exero-cache',
				'id'     => 'exero-cache-purge',
				'title'  => esc_html__( 'Clear cache', 'exero-cache-pro' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=exero_cache_purge' ), 'exero_cache_purge' ),
			)
		);
	}

	/**
	 * Vaciar caché desde la barra o el panel.
	 */
	public static function handle_purge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'exero-cache-pro' ) );
		}
		check_admin_referer( 'exero_cache_purge' );
		Exero_Cache_Page::purge_all();
		set_transient( 'exero_cache_purged_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::page_url() );
		exit;
	}

	/**
	 * Confirmación única después de vaciar (solo para quien lo pidió).
	 */
	public static function purge_notice() {
		$key = 'exero_cache_purged_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Exero Cache Pro: cache cleared.', 'exero-cache-pro' ) . '</p></div>';
		}
	}

	/**
	 * Plugins que hacen lo mismo y pueden chocar.
	 *
	 * @return array
	 */
	private static function conflicts() {
		$list  = array(
			'wp-rocket/wp-rocket.php'                      => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'            => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                  => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'          => 'WP Fastest Cache',
			'litespeed-cache/litespeed-cache.php'          => 'LiteSpeed Cache',
			'autoptimize/autoptimize.php'                  => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'              => 'Speed Optimizer',
			'hummingbird-performance/wp-hummingbird.php'   => 'Hummingbird',
			'wp-optimize/wp-optimize.php'                  => 'WP-Optimize',
			'breeze/breeze.php'                            => 'Breeze',
			'cache-enabler/cache-enabler.php'              => 'Cache Enabler',
			'comet-cache/comet-cache.php'                  => 'Comet Cache',
			'swift-performance-lite/performance.php'       => 'Swift Performance',
			'nitropack/main.php'                           => 'NitroPack',
			'jetpack-boost/jetpack-boost.php'              => 'Jetpack Boost',
			'perfmatters/perfmatters.php'                  => 'Perfmatters',
			'imagify/imagify.php'                          => 'Imagify',
			'ewww-image-optimizer/ewww-image-optimizer.php' => 'EWWW Image Optimizer',
			'shortpixel-image-optimiser/wp-shortpixel.php' => 'ShortPixel',
			'wp-smushit/wp-smush.php'                      => 'Smush',
			'optimole-wp/optimole-wp.php'                  => 'Optimole',
		);
		$found = array();
		foreach ( $list as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * Interruptor.
	 *
	 * @param string $key   Clave.
	 * @param string $label Texto.
	 * @param string $help  Ayuda.
	 * @param array  $s     Ajustes.
	 */
	private static function toggle( $key, $label, $help, $s ) {
		printf(
			'<label class="exero-toggle"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> <span><strong>%4$s</strong>%5$s</span></label>',
			esc_attr( Exero_Cache_Settings::OPTION ),
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label ),
			$help ? '<small>' . esc_html( $help ) . '</small>' : ''
		);
	}

	/**
	 * Pantalla de ajustes.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = Exero_Cache_Settings::all();
		$opt       = Exero_Cache_Settings::OPTION;
		$stats     = Exero_Cache_Page::stats();
		$img       = Exero_Cache_Images::stats();
		$dropin    = Exero_Cache_Setup::dropin_status();
		$fast      = ( 'ours' === $dropin && defined( 'WP_CACHE' ) && WP_CACHE );
		$conflicts = self::conflicts();
		$base      = exero_cache_base_dir();
		$writable  = file_exists( $base ) ? wp_is_writable( $base ) : wp_is_writable( dirname( Exero_Cache_Setup::dropin_path() ) );
		?>
		<div class="wrap exero-wrap">
			<h1 class="exero-title"><img src="<?php echo esc_url( EXERO_CACHE_URL . 'assets/exero-icon.svg' ); ?>" width="30" height="30" alt=""> <?php esc_html_e( 'Exero Cache Pro', 'exero-cache-pro' ); ?> <span><?php esc_html_e( 'IMG, CSS & JS', 'exero-cache-pro' ); ?></span></h1>
			<?php settings_errors(); ?>

			<?php if ( ! $writable ) : ?>
				<div class="exero-alert">
					<?php esc_html_e( 'The wp-content/cache folder is not writable. Check the permissions of that folder: without them, the cache cannot store anything.', 'exero-cache-pro' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $conflicts ) : ?>
				<div class="exero-alert">
					<?php
					/* translators: %s: comma-separated list of plugin names */
					echo esc_html( sprintf( __( 'Heads up: %s is also active. Two cache or optimization plugins running together can conflict; it is better to keep only one.', 'exero-cache-pro' ), implode( ', ', $conflicts ) ) );
					?>
				</div>
			<?php endif; ?>

			<div class="exero-card exero-status">
				<h2><?php esc_html_e( 'Status', 'exero-cache-pro' ); ?></h2>
				<ul>
					<li>
						<strong><?php esc_html_e( 'Page cache:', 'exero-cache-pro' ); ?></strong>
						<?php
						if ( ! $s['page_cache'] ) {
							esc_html_e( 'off', 'exero-cache-pro' );
						} elseif ( $fast ) {
							esc_html_e( 'on · fast mode', 'exero-cache-pro' );
						} else {
							esc_html_e( 'on · compatible mode', 'exero-cache-pro' );
						}
						?>
					</li>
					<?php if ( $s['page_cache'] && ! $fast ) : ?>
						<li class="exero-muted">
							<?php
							if ( 'other' === $dropin ) {
								esc_html_e( 'There is an advanced-cache.php file from another plugin. If you deactivate that plugin and delete the file, Exero Cache Pro switches to fast mode.', 'exero-cache-pro' );
							} else {
								esc_html_e( 'Fast mode needs the line define( \'WP_CACHE\', true ); in wp-config.php and the wp-content/advanced-cache.php file. Everything still works without them, just a little slower.', 'exero-cache-pro' );
							}
							?>
						</li>
					<?php endif; ?>
					<li>
						<strong><?php esc_html_e( 'Cached pages:', 'exero-cache-pro' ); ?></strong>
						<?php echo esc_html( number_format_i18n( $stats['pages'] ) . ' (' . size_format( $stats['pages_size'] ) . ')' ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Minified CSS/JS files:', 'exero-cache-pro' ); ?></strong>
						<?php echo esc_html( number_format_i18n( $stats['min'] ) ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Optimized images:', 'exero-cache-pro' ); ?></strong>
						<?php
						/* translators: 1: number of optimized images, 2: disk space saved (for example "1 MB"), 3: number of pending images */
						echo esc_html( sprintf( __( '%1$s (saved: %2$s) · pending: %3$s', 'exero-cache-pro' ), number_format_i18n( $img['done'] ), size_format( $img['saved'] ? $img['saved'] : 0 ), number_format_i18n( $img['pending'] ) ) );
						?>
					</li>
				</ul>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="exero_cache_purge">
					<?php wp_nonce_field( 'exero_cache_purge' ); ?>
					<?php submit_button( __( 'Clear cache', 'exero-cache-pro' ), 'secondary', 'exero-cache-purge', false ); ?>
				</form>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'exero_cache' ); ?>

				<div class="exero-card">
					<h2><?php esc_html_e( '1 · Page cache', 'exero-cache-pro' ); ?></h2>
					<p class="exero-muted"><?php esc_html_e( 'Stores every page already built so the server does not have to generate it again on each visit. It is never used for logged-in users, the cart, the checkout or "My account".', 'exero-cache-pro' ); ?></p>
					<?php if ( is_multisite() ) : ?>
						<p class="exero-alert"><?php esc_html_e( 'The page cache does not work on multisite networks yet, so it stays off here. Minification and image optimization work normally.', 'exero-cache-pro' ); ?></p>
					<?php endif; ?>
					<?php self::toggle( 'page_cache', __( 'Enable page cache', 'exero-cache-pro' ), '', $s ); ?>
					<p>
						<label for="exero-lifetime"><strong><?php esc_html_e( 'Refresh every', 'exero-cache-pro' ); ?></strong></label>
						<select id="exero-lifetime" name="<?php echo esc_attr( $opt ); ?>[lifetime]">
							<?php
							$hours = array(
								2   => __( '2 hours', 'exero-cache-pro' ),
								6   => __( '6 hours', 'exero-cache-pro' ),
								10  => __( '10 hours (recommended)', 'exero-cache-pro' ),
								12  => __( '12 hours', 'exero-cache-pro' ),
								24  => __( '24 hours', 'exero-cache-pro' ),
								48  => __( '2 days', 'exero-cache-pro' ),
								168 => __( '7 days', 'exero-cache-pro' ),
							);
							foreach ( $hours as $value => $label ) {
								printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $value, selected( (int) $s['lifetime'], $value, false ), esc_html( $label ) );
							}
							?>
						</select>
						<small class="exero-muted"><?php esc_html_e( 'It is also cleared automatically when you edit content, menus, widgets or stock.', 'exero-cache-pro' ); ?></small><br>
						<small class="exero-muted"><?php esc_html_e( 'With pages stored for more than 10 hours, some forms and buttons from other plugins may stop responding.', 'exero-cache-pro' ); ?></small>
					</p>
					<?php self::toggle( 'mobile_separate', __( 'Separate cache for mobile devices', 'exero-cache-pro' ), __( 'Only if your theme shows different content on phones (most sites do not need it).', 'exero-cache-pro' ), $s ); ?>
					<p>
						<label for="exero-exclude-urls"><strong><?php esc_html_e( 'Do not cache these pages', 'exero-cache-pro' ); ?></strong></label><br>
						<textarea id="exero-exclude-urls" name="<?php echo esc_attr( $opt ); ?>[exclude_urls]" rows="3" class="large-text code" placeholder="/contacto/"><?php echo esc_textarea( $s['exclude_urls'] ); ?></textarea>
						<small class="exero-muted"><?php esc_html_e( 'One per line. Part of the address is enough.', 'exero-cache-pro' ); ?></small>
					</p>
				</div>

				<div class="exero-card">
					<h2><?php esc_html_e( '2 · Minify CSS, JS and HTML', 'exero-cache-pro' ); ?></h2>
					<p class="exero-muted"><?php esc_html_e( 'Makes files smaller without combining them or changing their loading order, which is what usually breaks themes. Try it in test mode first: only you see the changes.', 'exero-cache-pro' ); ?></p>
					<fieldset class="exero-modes">
						<?php
						$modes = array(
							'off'  => array( __( 'Off', 'exero-cache-pro' ), '' ),
							'test' => array( __( 'Test mode', 'exero-cache-pro' ), __( 'Only logged-in administrators see it. Take your time to check the site.', 'exero-cache-pro' ) ),
							'on'   => array( __( 'On for everyone', 'exero-cache-pro' ), __( 'Once you have checked that everything looks right.', 'exero-cache-pro' ) ),
						);
						foreach ( $modes as $value => $data ) {
							printf(
								'<label><input type="radio" name="%1$s[optimize_mode]" value="%2$s" %3$s> <strong>%4$s</strong> <small>%5$s</small></label>',
								esc_attr( $opt ),
								esc_attr( $value ),
								checked( $s['optimize_mode'], $value, false ),
								esc_html( $data[0] ),
								esc_html( $data[1] )
							);
						}
						?>
					</fieldset>
					<?php self::toggle( 'minify_css', __( 'Minify CSS', 'exero-cache-pro' ), '', $s ); ?>
					<?php self::toggle( 'minify_js', __( 'Minify JS (safe mode)', 'exero-cache-pro' ), __( 'Removes comments, indentation and empty lines without rewriting the code.', 'exero-cache-pro' ), $s ); ?>
					<?php self::toggle( 'minify_html', __( 'Minify HTML', 'exero-cache-pro' ), '', $s ); ?>
					<p>
						<label for="exero-exclude-assets"><strong><?php esc_html_e( 'Do not minify these files', 'exero-cache-pro' ); ?></strong></label><br>
						<textarea id="exero-exclude-assets" name="<?php echo esc_attr( $opt ); ?>[exclude_assets]" rows="3" class="large-text code" placeholder="slider.js"><?php echo esc_textarea( $s['exclude_assets'] ); ?></textarea>
						<small class="exero-muted"><?php esc_html_e( 'One per line: part of the file name or its handle. If something looks wrong, add it here.', 'exero-cache-pro' ); ?></small>
					</p>
				</div>

				<div class="exero-card">
					<h2><?php esc_html_e( '3 · Images', 'exero-cache-pro' ); ?></h2>
					<p class="exero-muted"><?php esc_html_e( 'Uses the tools of your own server. No external services, no limits.', 'exero-cache-pro' ); ?></p>
					<?php self::toggle( 'img_compress', __( 'Compress images on upload', 'exero-cache-pro' ), __( 'JPEG and PNG. Also fixes the orientation of phone photos.', 'exero-cache-pro' ), $s ); ?>
					<p>
						<label for="exero-quality"><strong><?php esc_html_e( 'Quality', 'exero-cache-pro' ); ?></strong></label>
						<input id="exero-quality" type="number" min="50" max="95" step="1" name="<?php echo esc_attr( $opt ); ?>[img_quality]" value="<?php echo esc_attr( $s['img_quality'] ); ?>" class="small-text">
						<small class="exero-muted"><?php esc_html_e( '82 is a good balance. A lower number means lighter files.', 'exero-cache-pro' ); ?></small>
					</p>
					<p>
						<label for="exero-maxw"><strong><?php esc_html_e( 'Maximum width', 'exero-cache-pro' ); ?></strong></label>
						<select id="exero-maxw" name="<?php echo esc_attr( $opt ); ?>[img_max_width]">
							<?php
							foreach ( array( 1280, 1600, 1920, 2560, 0 ) as $w ) {
								$label = $w ? $w . ' px' : __( 'No limit', 'exero-cache-pro' );
								printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $w, selected( (int) $s['img_max_width'], $w, false ), esc_html( $label ) );
							}
							?>
						</select>
						<small class="exero-muted"><?php esc_html_e( 'Larger photos are scaled down on upload. For most sites, 1920 px is enough.', 'exero-cache-pro' ); ?></small>
					</p>
					<?php
					if ( Exero_Cache_Images::webp_supported() ) {
						self::toggle( 'img_webp', __( 'Generate new images in WebP', 'exero-cache-pro' ), __( 'They are considerably lighter. It only applies to what you upload from now on (WordPress also keeps the original photo).', 'exero-cache-pro' ), $s );
					} else {
						echo '<p class="exero-muted">' . esc_html__( 'This server cannot generate WebP (GD or Imagick support is missing).', 'exero-cache-pro' ) . '</p>';
					}
					?>
					<div class="exero-bulk">
						<p><strong><?php esc_html_e( 'Images that were already uploaded', 'exero-cache-pro' ); ?></strong><br>
						<small class="exero-muted"><?php esc_html_e( 'They are recompressed one at a time so the server is not overloaded. Image addresses do not change. You can pause and continue another day.', 'exero-cache-pro' ); ?></small></p>
						<?php if ( $img['pending'] > 0 ) : ?>
							<button type="button" class="button" id="exero-bulk-start"><?php esc_html_e( 'Optimize existing images', 'exero-cache-pro' ); ?></button>
							<div class="exero-progress"><span id="exero-bulk-bar"></span></div>
							<p id="exero-bulk-text" class="exero-muted"></p>
						<?php else : ?>
							<p class="exero-muted"><?php esc_html_e( 'There are no pending images.', 'exero-cache-pro' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<div class="exero-card">
					<h2><?php esc_html_e( '4 · Browser', 'exero-cache-pro' ); ?></h2>
					<?php if ( Exero_Cache_Setup::uses_htaccess() ) : ?>
						<?php self::toggle( 'browser_cache', __( 'Browser caching and GZIP compression', 'exero-cache-pro' ), __( 'Adds rules to the .htaccess file (they are removed when the plugin is deactivated).', 'exero-cache-pro' ), $s ); ?>
						<?php if ( get_option( Exero_Cache_Setup::HTACCESS_FAILED_OPTION ) ) : ?>
							<p class="exero-alert"><?php esc_html_e( 'This server did not accept the rules: the site returned an error when they were tested, so they were removed automatically and everything was left as it was. Saving the settings will try again.', 'exero-cache-pro' ); ?></p>
						<?php endif; ?>
					<?php else : ?>
						<input type="hidden" name="<?php echo esc_attr( $opt ); ?>[browser_cache]" value="<?php echo esc_attr( $s['browser_cache'] ); ?>">
						<p class="exero-muted"><?php esc_html_e( 'This server does not use .htaccess (Nginx, for example). Browser caching is configured on the server itself.', 'exero-cache-pro' ); ?></p>
					<?php endif; ?>
				</div>

				<?php submit_button( __( 'Save changes', 'exero-cache-pro' ) ); ?>
			</form>

			<p class="exero-footer">
				<?php
				printf(
					/* translators: %s: link to Exero Estudios */
					esc_html__( 'Exero Cache Pro is professional and 100%% free: no paid versions and no ads. Made by %s.', 'exero-cache-pro' ),
					'<a href="https://exero.ar" target="_blank" rel="noopener">Exero Estudios</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
