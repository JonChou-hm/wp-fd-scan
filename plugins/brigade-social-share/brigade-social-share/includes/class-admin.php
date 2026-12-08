<?php
/**
 * Admin menu and the React dashboard bootstrap.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Admin {

	const SLUG = 'brigade-share';

	/** @var Settings */
	private $settings;

	/** @var Networks */
	private $networks;

	/** @var Presets */
	private $presets;

	/** @var string */
	private $hook = '';

	public function __construct( Settings $settings, Networks $networks, Presets $presets ) {
		$this->settings = $settings;
		$this->networks = $networks;
		$this->presets  = $presets;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'current_screen', array( $this, 'quiet_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BRIGADE_SHARE_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		$this->hook = add_menu_page(
			__( 'Brigade Share', 'brigade-social-share' ),
			__( 'Brigade Share', 'brigade-social-share' ),
			'manage_options',
			self::SLUG,
			array( $this, 'page' ),
			'dashicons-share',
			81
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'brigade-social-share' ) . '</a>' );
		return $links;
	}

	/**
	 * Other plugins' notices don't belong inside the dashboard, so the Brigade Share
	 * screen shows none. Our own feedback uses the save badge and toasts.
	 *
	 * @param \WP_Screen $screen Current screen.
	 */
	public function quiet_notices( $screen ) {
		if ( ! $screen || $screen->id !== $this->hook ) {
			return;
		}
		foreach ( array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	public function page() {
		// wp-header-end tells core's JS where to put any notice printed later, so none lands inside our header.
		echo '<div class="wrap bsa-wrap"><hr class="wp-header-end"><div id="brigade-share-admin" class="bsa-root"><p class="bsa-boot">' . esc_html__( 'Loading Brigade Share…', 'brigade-social-share' ) . '</p></div></div>';
	}

	public function enqueue( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		$asset = Assets::asset_file( 'admin' );
		wp_enqueue_script( 'brigade-share-admin', BRIGADE_SHARE_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'brigade-share-admin', 'brigade-social-share', BRIGADE_SHARE_DIR . 'languages' );

		// The live preview uses the exact front-end stylesheet.
		Assets::register_public();
		wp_enqueue_style( 'brigade-share-admin', BRIGADE_SHARE_URL . 'build/admin.css', array( 'brigade-share', 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'brigade-share-admin', 'rtl', 'replace' );

		// Urbanist is bundled locally (no Google Fonts request). Falls back to system-ui if missing.
		if ( is_readable( BRIGADE_SHARE_DIR . 'admin/fonts/urbanist-variable.woff2' ) ) {
			wp_add_inline_style(
				'brigade-share-admin',
				'@font-face{font-family:Urbanist;src:url(' . esc_url( BRIGADE_SHARE_URL . 'admin/fonts/urbanist-variable.woff2' ) . ') format("woff2");font-weight:100 900;font-display:swap}'
			);
		}

		$roles = array();
		foreach ( wp_roles()->get_names() as $key => $name ) {
			$roles[] = array( 'value' => $key, 'label' => translate_user_role( $name ) );
		}
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array( 'value' => $type->name, 'label' => $type->labels->name );
			}
		}

		$networks = array();
		foreach ( Networks::builtin() as $id => $net ) {
			$networks[] = array(
				'id'    => $id,
				'name'  => $net['name'],
				'glyph' => $net['glyph'],
				'color' => $net['color'],
				'label' => $net['label'],
				'kind'  => $net['kind'],
				'note'  => $net['note'],
			);
		}

		$presets = array();
		foreach ( $this->presets->all() as $id => $p ) {
			$presets[] = array_merge( $p, array( 'id' => $id, 'available' => $this->presets->available( $id ) ) );
		}

		$boot = array(
			'version'     => BRIGADE_SHARE_VERSION,
			'settings'    => $this->settings->get(),
			'defaults'    => Settings::defaults(),
			'networks'    => $networks,
			'presets'     => $presets,
			'postTypes'   => $types,
			'roles'       => $roles,
			'isPro'       => Presets::is_pro_active(),
			'customLimit' => Settings::custom_limit(),
			'retention'   => Analytics::retention_days(),
			'siteUrl'     => home_url( '/' ),
			'docsUrl'     => 'https://brigadethemes.com/docs/brigade-social-share/',
			'upgradeUrl'  => 'https://brigadethemes.com/plugins/brigade-social-share/pro/',
			'debug'       => $this->debug_info(),
		);
		/**
		 * Filter the data the dashboard boots with. Add-ons add their own keys.
		 *
		 * @param array $boot Boot data.
		 */
		$boot = apply_filters( 'brigade_share_admin_boot', $boot );
		wp_add_inline_script( 'brigade-share-admin', 'window.brigadeShareBoot=' . wp_json_encode( $boot ) . ';', 'before' );

		/**
		 * Fires after the dashboard script is enqueued, so add-ons can enqueue
		 * scripts that depend on 'brigade-share-admin'.
		 */
		do_action( 'brigade_share_admin_enqueue' );
	}

	private function debug_info() {
		global $wp_version;
		$theme = wp_get_theme();
		return implode(
			"\n",
			array(
				'Brigade Share: ' . BRIGADE_SHARE_VERSION,
				'WordPress: ' . $wp_version . ( is_multisite() ? ' (multisite)' : '' ),
				'PHP: ' . PHP_VERSION,
				'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( wp_is_block_theme() ? ' (block theme)' : '' ),
				'Locale: ' . get_locale() . ( is_rtl() ? ' (RTL)' : '' ),
				'Active placements: ' . implode( ', ', array_keys( array_filter( wp_list_pluck( $this->settings->value( 'placements', array() ), 'enabled' ) ) ) ),
			)
		);
	}
}
