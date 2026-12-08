<?php
/**
 * Plugin Name:       Wolfcourt Brand Loader
 * Description:       Display a lightweight, customisable brand transition while the front page loads.
 * Version:           1.0.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Wolfcourt
 * Author URI:        https://wolfcourt.fr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wolfcourt-brand-loader
 * Domain Path:       /languages
 *
 * @package Wolfcourt_Brand_Loader
 */

defined( 'ABSPATH' ) || exit;

define( 'WOLFBRLO_VERSION', '1.0.3' );
define( 'WOLFBRLO_FILE', __FILE__ );

/** Main plugin class. */
final class WOLFBRLO_Plugin {
	const LOGO = 'wolfcourt_loader_logo';
	const BACKGROUND = 'wolfcourt_loader_bg';
	const WIDTH = 'wolfcourt_loader_logo_width';
	const DURATION = 'wolfcourt_loader_duration';
	const ONCE = 'wolfcourt_loader_once';
	const HOME_ONLY = 'wolfcourt_loader_home_only';

	/** Register hooks. */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_body_open', array( $this, 'render_loader' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WOLFBRLO_FILE ), array( $this, 'action_links' ) );
	}

	/** Copy settings from Temptation Loader without deleting the originals. */
	public static function activate( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::activate();
				restore_current_blog();
			}
			return;
		}
		$map = array(
			self::LOGO       => 'temptation_loader_logo',
			self::BACKGROUND => 'temptation_loader_bg',
			self::WIDTH      => 'temptation_loader_logo_width',
			self::DURATION   => 'temptation_loader_duration',
			self::ONCE       => 'temptation_loader_once',
		);
		foreach ( $map as $new_key => $legacy_key ) {
			if ( false === get_option( $new_key, false ) ) {
				$legacy_value = get_option( $legacy_key, false );
				if ( false !== $legacy_value ) {
					add_option( $new_key, $legacy_value );
				}
			}
		}
		add_option( self::HOME_ONLY, 1 );
	}

	/** Add settings shortcut. */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=wolfcourt-brand-loader' ) ) . '">' . esc_html__( 'Settings', 'wolfcourt-brand-loader' ) . '</a>' );
		return $links;
	}

	/** Decide whether output belongs on the current request. */
	private function should_display_loader() {
		if ( is_admin() || wp_doing_ajax() || is_feed() ) {
			return false;
		}
		$home_only = get_option( self::HOME_ONLY, 1 );
		$home_only = is_scalar( $home_only ) ? $this->sanitize_toggle( $home_only ) : 1;
		return ! $home_only || is_front_page();
	}

	/** Load public assets only on pages that use the loader. */
	public function enqueue_assets() {
		if ( ! $this->should_display_loader() ) {
			return;
		}
		wp_enqueue_style( 'wolfcourt-brand-loader', plugin_dir_url( WOLFBRLO_FILE ) . 'assets/wolfcourt-brand-loader.css', array(), WOLFBRLO_VERSION );
		// Start in the head so the overlay is visible only when its controller runs.
		wp_enqueue_script( 'wolfcourt-brand-loader', plugin_dir_url( WOLFBRLO_FILE ) . 'assets/wolfcourt-brand-loader.js', array(), WOLFBRLO_VERSION, false );
		wp_localize_script(
			'wolfcourt-brand-loader',
			'wolfcourtLoaderSettings',
			array(
				'duration'               => $this->sanitize_duration( get_option( self::DURATION, 1200 ) ),
				'disableAfterFirstVisit' => (bool) $this->sanitize_toggle( get_option( self::ONCE, false ) ),
			)
		);
	}

	/** Render accessible decorative loader markup. */
	public function render_loader() {
		if ( ! $this->should_display_loader() ) {
			return;
		}
		$logo = $this->sanitize_logo( get_option( self::LOGO ) );
		$background = $this->sanitize_background( get_option( self::BACKGROUND, '#f3eee7' ) );
		$width = $this->sanitize_width( get_option( self::WIDTH, 180 ) );
		$duration = $this->sanitize_duration( get_option( self::DURATION, 1200 ) );
		$site_name = get_bloginfo( 'name' );
		if ( ! $logo ) {
			$logo_id = get_theme_mod( 'custom_logo' );
			$logo = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		}
		?>
		<div id="wolfcourt-brand-loader" class="wolfcourt-brand-loader" aria-hidden="true" style="--wbl-bg:<?php echo esc_attr( $background ); ?>;--wbl-logo-width:<?php echo esc_attr( $width ); ?>px;--wbl-duration:<?php echo esc_attr( $duration ); ?>ms">
			<div class="wbl-content">
				<?php if ( $logo ) : ?>
					<img class="wbl-logo" src="<?php echo esc_url( $logo ); ?>" alt="" decoding="async">
				<?php else : ?>
					<div class="wbl-text-logo"><?php echo esc_html( $site_name ); ?></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** Register settings page. */
	public function add_settings_page() {
		add_options_page( __( 'Brand Loader', 'wolfcourt-brand-loader' ), __( 'Brand Loader', 'wolfcourt-brand-loader' ), 'manage_options', 'wolfcourt-brand-loader', array( $this, 'settings_page_html' ) );
	}

	/** Register and sanitize settings. */
	public function register_settings() {
		register_setting( 'wolfcourt_loader_settings', self::LOGO, array( 'sanitize_callback' => array( $this, 'sanitize_logo' ) ) );
		register_setting( 'wolfcourt_loader_settings', self::BACKGROUND, array( 'sanitize_callback' => array( $this, 'sanitize_background' ) ) );
		register_setting( 'wolfcourt_loader_settings', self::WIDTH, array( 'sanitize_callback' => array( $this, 'sanitize_width' ) ) );
		register_setting( 'wolfcourt_loader_settings', self::DURATION, array( 'sanitize_callback' => array( $this, 'sanitize_duration' ) ) );
		register_setting( 'wolfcourt_loader_settings', self::ONCE, array( 'sanitize_callback' => array( $this, 'sanitize_toggle' ) ) );
		register_setting( 'wolfcourt_loader_settings', self::HOME_ONLY, array( 'sanitize_callback' => array( $this, 'sanitize_toggle' ) ) );
	}

	/** Validate the optional logo URL, including imported settings. */
	public function sanitize_logo( $value ) {
		return is_string( $value ) ? esc_url_raw( $value ) : '';
	}

	/** Keep the appearance usable when older saved settings are malformed. */
	public function sanitize_background( $value ) {
		$color = is_string( $value ) ? sanitize_hex_color( $value ) : null;
		return $color ? $color : '#f3eee7';
	}

	/** Normalize checkbox settings without coercing nested arrays into enabled. */
	public function sanitize_toggle( $value ) {
		return in_array( $value, array( 1, '1', true ), true ) ? 1 : 0;
	}

	/** Clamp logo width. */
	public function sanitize_width( $value ) {
		return is_scalar( $value ) && is_numeric( $value )
			? min( 480, max( 60, absint( $value ) ) )
			: 180;
	}

	/** Clamp delay to protect usability. */
	public function sanitize_duration( $value ) {
		return is_scalar( $value ) && is_numeric( $value )
			? min( 3000, max( 300, absint( $value ) ) )
			: 1200;
	}

	/** Render settings. */
	public function settings_page_html() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Brand Loader', 'wolfcourt-brand-loader' ); ?></h1>
			<p><?php esc_html_e( 'Configure a short brand transition. Visitors who prefer reduced motion never see the animation.', 'wolfcourt-brand-loader' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'wolfcourt_loader_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="wbl-logo"><?php esc_html_e( 'Logo URL', 'wolfcourt-brand-loader' ); ?></label></th><td><input id="wbl-logo" type="url" name="<?php echo esc_attr( self::LOGO ); ?>" value="<?php echo esc_attr( $this->sanitize_logo( get_option( self::LOGO ) ) ); ?>" class="regular-text"><p class="description"><?php esc_html_e( 'Leave empty to use the theme custom logo or the site name.', 'wolfcourt-brand-loader' ); ?></p></td></tr>
					<tr><th scope="row"><label for="wbl-bg"><?php esc_html_e( 'Background colour', 'wolfcourt-brand-loader' ); ?></label></th><td><input id="wbl-bg" type="color" name="<?php echo esc_attr( self::BACKGROUND ); ?>" value="<?php echo esc_attr( $this->sanitize_background( get_option( self::BACKGROUND, '#f3eee7' ) ) ); ?>"></td></tr>
					<tr><th scope="row"><label for="wbl-width"><?php esc_html_e( 'Logo width', 'wolfcourt-brand-loader' ); ?></label></th><td><input id="wbl-width" type="number" min="60" max="480" step="5" name="<?php echo esc_attr( self::WIDTH ); ?>" value="<?php echo esc_attr( $this->sanitize_width( get_option( self::WIDTH, 180 ) ) ); ?>" class="small-text"> px</td></tr>
					<tr><th scope="row"><label for="wbl-duration"><?php esc_html_e( 'Duration', 'wolfcourt-brand-loader' ); ?></label></th><td><input id="wbl-duration" type="number" min="300" max="3000" step="100" name="<?php echo esc_attr( self::DURATION ); ?>" value="<?php echo esc_attr( $this->sanitize_duration( get_option( self::DURATION, 1200 ) ) ); ?>" class="small-text"> ms</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Display', 'wolfcourt-brand-loader' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::ONCE ); ?>" value="1" <?php checked( $this->sanitize_toggle( get_option( self::ONCE ) ), 1 ); ?>> <?php esc_html_e( 'Only once per browser session', 'wolfcourt-brand-loader' ); ?></label><br><label><input type="checkbox" name="<?php echo esc_attr( self::HOME_ONLY ); ?>" value="1" <?php checked( is_scalar( get_option( self::HOME_ONLY, 1 ) ) ? $this->sanitize_toggle( get_option( self::HOME_ONLY, 1 ) ) : 1, 1 ); ?>> <?php esc_html_e( 'Front page only', 'wolfcourt-brand-loader' ); ?></label></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

register_activation_hook( WOLFBRLO_FILE, array( 'WOLFBRLO_Plugin', 'activate' ) );

/** Initialize settings when a new site joins a network-active installation. */
function wolfcourt_brand_loader_initialize_site( $site ) {
	$network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
	if ( ! isset( $network_plugins[ plugin_basename( WOLFBRLO_FILE ) ] ) ) {
		return;
	}
	switch_to_blog( $site->blog_id );
	WOLFBRLO_Plugin::activate();
	restore_current_blog();
}
add_action( 'wp_initialize_site', 'wolfcourt_brand_loader_initialize_site' );
new WOLFBRLO_Plugin();
