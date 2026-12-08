<?php
/**
 * RM24 Hub – shared "RM24" admin menu, module dashboard and admin design.
 *
 * Loaded once by loader.php (newest copy wins). The dashboard lists every
 * installed plugin whose name starts with "RM24", so new RM24 plugins appear
 * automatically without updating older ones.
 *
 * @package RM24_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * RM24 Hub.
 */
class RM24_Hub {

	const VERSION     = '1.0.0';
	const SLUG        = 'rm24-hub';
	const CATALOG_URL = 'https://rm24.ch/plugin_updates/modules.json';
	const CATALOG_KEY = 'rm24_hub_catalog';
	const OPTIN_KEY   = 'rm24_hub_catalog_optin';

	/**
	 * Folder of the loaded copy.
	 *
	 * @var string
	 */
	private static $dir = '';

	/**
	 * Boot.
	 *
	 * @param string $dir Folder of the loaded copy.
	 */
	public static function init( $dir ) {
		self::$dir = $dir;
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 8 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Capability for RM24 pages: shop managers on WooCommerce sites, admins elsewhere.
	 *
	 * @return string
	 */
	public static function capability() {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Top-level "RM24" menu with the overview as first entry.
	 */
	public static function menu() {
		global $admin_page_hooks;
		if ( ! empty( $admin_page_hooks[ self::SLUG ] ) ) {
			return;
		}
		add_menu_page(
			__( 'RM24 Overview', 'rm24-paket-label-for-swiss-post' ),
			'RM24',
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-screenoptions',
			58
		);
		add_submenu_page(
			self::SLUG,
			__( 'RM24 Overview', 'rm24-paket-label-for-swiss-post' ),
			__( 'Overview', 'rm24-paket-label-for-swiss-post' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Shared admin CSS on all RM24 pages (toplevel_page_rm24-hub, rm24_page_*).
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( $hook_suffix ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook_suffix && 0 !== strpos( (string) $hook_suffix, 'rm24_page_' ) ) {
			return;
		}
		wp_enqueue_style( 'rm24-hub', plugins_url( 'assets/hub.css', self::$dir . '/class-rm24-hub.php' ), array(), self::VERSION );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers for module pages                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * "PRO" badge.
	 *
	 * @return string HTML.
	 */
	public static function pro_badge() {
		return '<span class="rm24-badge rm24-badge-pro">PRO</span>';
	}

	/**
	 * Page header card used by all RM24 modules.
	 *
	 * @param string $title    Module name.
	 * @param string $version  Module version.
	 * @param string $subtitle One sentence.
	 */
	public static function page_header( $title, $version, $subtitle = '' ) {
		?>
		<div class="rm24-head">
			<div>
				<span class="rm24-badge">RM24 &middot; v<?php echo esc_html( $version ); ?></span>
				<h1 class="rm24-title"><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $subtitle ) : ?>
					<p class="rm24-subtitle"><?php echo esc_html( $subtitle ); ?></p>
				<?php endif; ?>
			</div>
			<a class="rm24-head-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'All RM24 plugins', 'rm24-paket-label-for-swiss-post' ); ?> &rarr;</a>
		</div>
		<?php
	}

	/**
	 * Upsell box shown above locked PRO settings in a free plugin.
	 *
	 * @param string $url  Product page.
	 * @param string $text One sentence about what PRO adds.
	 */
	public static function pro_notice( $url, $text ) {
		?>
		<div class="rm24-pro-notice">
			<div>
				<?php echo self::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?>
				<span><?php echo esc_html( $text ); ?></span>
			</div>
			<a class="button rm24-btn-pro" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get PRO', 'rm24-paket-label-for-swiss-post' ); ?> &rarr;</a>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Installed RM24 plugins (name starts with "RM24").
	 *
	 * @return array<string, array>
	 */
	public static function installed_modules() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$modules = array();
		foreach ( get_plugins() as $file => $data ) {
			$name = trim( (string) $data['Name'] );
			if ( 0 !== stripos( $name, 'RM24' ) ) {
				continue;
			}
			$slug             = dirname( $file );
			$modules[ $slug ] = array(
				'file'        => $file,
				'slug'        => $slug,
				'name'        => $name,
				'description' => wp_strip_all_tags( (string) $data['Description'] ),
				'version'     => (string) $data['Version'],
				'uri'         => (string) $data['PluginURI'],
				'active'      => is_plugin_active( $file ),
				'is_pro'      => (bool) preg_match( '/\bPRO\b/', $name ),
				/**
				 * Settings page of an RM24 module, shown as "Settings" on its card.
				 *
				 * @param string $url  Settings URL ('' = none).
				 * @param string $file Plugin file.
				 */
				'settings'    => (string) apply_filters( 'rm24_hub_settings_url', '', $file ),
			);
		}
		ksort( $modules );
		return $modules;
	}

	/**
	 * Remote catalog (only after the user asked for it once).
	 *
	 * @param bool $force Bypass cache.
	 * @return array
	 */
	private static function catalog( $force = false ) {
		$cached = get_transient( self::CATALOG_KEY );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$response = wp_remote_get( self::CATALOG_URL, array( 'timeout' => 8 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return is_array( $cached ) ? $cached : array();
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? array_values( array_filter( $data, 'is_array' ) ) : array();
		set_transient( self::CATALOG_KEY, $data, 12 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Dashboard page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$discover = false;
		if ( isset( $_GET['rm24_discover'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'rm24_hub_discover' ) ) {
			update_option( self::OPTIN_KEY, 1, false );
			$discover = true;
		}
		$optin   = (bool) get_option( self::OPTIN_KEY );
		$catalog = $optin ? self::catalog( $discover ) : array();

		$installed = self::installed_modules();
		$active    = array_filter( $installed, static function ( $m ) {
			return $m['active'];
		} );
		$inactive  = array_filter( $installed, static function ( $m ) {
			return ! $m['active'];
		} );

		$available = array();
		foreach ( $catalog as $entry ) {
			$slug = ! empty( $entry['file'] ) ? dirname( (string) $entry['file'] ) : '';
			if ( '' !== $slug && ! isset( $installed[ $slug ] ) ) {
				$available[] = $entry;
			}
		}
		?>
		<div class="wrap rm24-wrap">
			<div class="rm24-head">
				<div>
					<span class="rm24-badge">RM24</span>
					<h1 class="rm24-title"><?php esc_html_e( 'RM24 Overview', 'rm24-paket-label-for-swiss-post' ); ?></h1>
					<p class="rm24-subtitle"><?php esc_html_e( 'All installed RM24 plugins at a glance.', 'rm24-paket-label-for-swiss-post' ); ?></p>
				</div>
			</div>

			<h2 class="rm24-section"><?php esc_html_e( 'Active', 'rm24-paket-label-for-swiss-post' ); ?></h2>
			<div class="rm24-grid">
				<?php
				foreach ( $active as $module ) {
					self::card( $module, $installed );
				}
				if ( empty( $active ) ) {
					echo '<p class="rm24-muted">' . esc_html__( 'No active RM24 plugins.', 'rm24-paket-label-for-swiss-post' ) . '</p>';
				}
				?>
			</div>

			<?php if ( ! empty( $inactive ) ) : ?>
				<h2 class="rm24-section"><?php esc_html_e( 'Installed, not active', 'rm24-paket-label-for-swiss-post' ); ?></h2>
				<div class="rm24-grid">
					<?php
					foreach ( $inactive as $module ) {
						self::card( $module, $installed );
					}
					?>
				</div>
			<?php endif; ?>

			<h2 class="rm24-section"><?php esc_html_e( 'More RM24 plugins', 'rm24-paket-label-for-swiss-post' ); ?></h2>
			<?php if ( ! $optin ) : ?>
				<div class="rm24-card rm24-discover">
					<p><?php esc_html_e( 'Load the list of further RM24 plugins from rm24.ch. Only the list is requested; no data about your site is sent.', 'rm24-paket-label-for-swiss-post' ); ?></p>
					<a class="button button-primary rm24-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . self::SLUG . '&rm24_discover=1' ), 'rm24_hub_discover' ) ); ?>"><?php esc_html_e( 'Show more RM24 plugins', 'rm24-paket-label-for-swiss-post' ); ?></a>
				</div>
			<?php elseif ( empty( $available ) ) : ?>
				<p class="rm24-muted"><?php esc_html_e( 'All available RM24 plugins are already installed.', 'rm24-paket-label-for-swiss-post' ); ?></p>
			<?php else : ?>
				<div class="rm24-grid">
					<?php foreach ( $available as $entry ) : ?>
						<?php
						$name = isset( $entry['name'] ) ? (string) $entry['name'] : '';
						$desc = isset( $entry['description'] ) ? (string) $entry['description'] : ( isset( $entry['desc'] ) ? (string) $entry['desc'] : '' );
						$shop = ! empty( $entry['shop_url'] ) ? (string) $entry['shop_url'] : 'https://rm24.ch';
						$img  = ! empty( $entry['image'] ) ? (string) $entry['image'] : '';
						?>
						<div class="rm24-card is-promo">
							<?php if ( '' !== $img ) : ?>
								<img class="rm24-card-img" src="<?php echo esc_url( $img ); ?>" alt="" loading="lazy">
							<?php endif; ?>
							<div class="rm24-card-top">
								<h3><?php echo esc_html( $name ); ?></h3>
								<?php if ( ! empty( $entry['is_pro'] ) ) : ?>
									<?php echo self::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?>
								<?php endif; ?>
							</div>
							<p><?php echo esc_html( wp_strip_all_tags( $desc ) ); ?></p>
							<div class="rm24-card-foot">
								<a class="button rm24-btn" href="<?php echo esc_url( $shop ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Details', 'rm24-paket-label-for-swiss-post' ); ?> &rarr;</a>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One installed module.
	 *
	 * @param array $m         Module.
	 * @param array $installed All installed modules (to find the PRO add-on).
	 */
	private static function card( array $m, array $installed ) {
		$pro_slug      = $m['slug'] . '-pro';
		$has_pro_addon = ! $m['is_pro'] && isset( $installed[ $pro_slug ] );
		/**
		 * Shop page of a module's PRO add-on ('' = the module has no PRO add-on).
		 *
		 * @param string $url  URL.
		 * @param string $file Plugin file of the free module.
		 */
		$pro_link = ( ! $m['is_pro'] && ! $has_pro_addon ) ? (string) apply_filters( 'rm24_hub_pro_url', '', $m['file'] ) : '';
		?>
		<div class="rm24-card<?php echo $m['active'] ? ' is-active' : ''; ?>">
			<div class="rm24-card-top">
				<h3><?php echo esc_html( $m['name'] ); ?></h3>
				<?php if ( $m['is_pro'] || ( $has_pro_addon && $installed[ $pro_slug ]['active'] ) ) : ?>
					<?php echo self::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?>
				<?php endif; ?>
			</div>
			<p><?php echo esc_html( wp_trim_words( $m['description'], 28 ) ); ?></p>
			<div class="rm24-card-foot">
				<span class="rm24-muted">v<?php echo esc_html( $m['version'] ); ?></span>
				<span class="rm24-card-actions">
					<?php if ( $m['active'] && '' !== $m['settings'] ) : ?>
						<a class="button rm24-btn" href="<?php echo esc_url( $m['settings'] ); ?>"><?php esc_html_e( 'Settings', 'rm24-paket-label-for-swiss-post' ); ?></a>
					<?php elseif ( ! $m['active'] && current_user_can( 'activate_plugin', $m['file'] ) ) : ?>
						<a class="button button-primary rm24-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $m['file'] ) ), 'activate-plugin_' . $m['file'] ) ); ?>"><?php esc_html_e( 'Activate', 'rm24-paket-label-for-swiss-post' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $pro_link ) : ?>
						<a class="button rm24-btn-pro" href="<?php echo esc_url( $pro_link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get PRO', 'rm24-paket-label-for-swiss-post' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</div>
		<?php
	}
}
