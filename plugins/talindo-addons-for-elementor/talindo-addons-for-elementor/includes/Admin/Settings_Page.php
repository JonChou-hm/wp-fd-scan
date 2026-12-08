<?php
namespace Xtra\Addons\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings page — menu, per-widget toggles, Settings API registration.
 */
final class Settings_Page {

	private static ?Settings_Page $instance = null;

	/** Option name in wp_options. */
	const OPTION_KEY = 'xtra_settings';

	/** Settings API option group. */
	const OPTION_GROUP = 'xtra_settings_group';

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Attach WordPress hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Settings page CSS/JS (static files, only on that screen).
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_xtra-addons-for-elementor' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'xtra-settings', XTRA_URL . 'assets/admin/xtra-settings.css', array(), XTRA_VERSION );
		wp_enqueue_script( 'xtra-settings', XTRA_URL . 'assets/admin/xtra-settings.js', array(), XTRA_VERSION, true );
	}

	// -------------------------------------------------------------------------
	// Menu
	// -------------------------------------------------------------------------

	/**
	 * Register top-level menu and sub-pages.
	 */
	public function register_menu(): void {
		add_menu_page(
			esc_html__( 'Xtra Addons', 'talindo-addons-for-elementor' ),
			esc_html__( 'Xtra Addons', 'talindo-addons-for-elementor' ),
			'manage_options',
			'xtra-addons-for-elementor',
			array( $this, 'render_settings_page' ),
			self::get_menu_icon(),
			58
		);

		add_submenu_page(
			'xtra-addons-for-elementor',
			esc_html__( 'Settings', 'talindo-addons-for-elementor' ),
			esc_html__( 'Settings', 'talindo-addons-for-elementor' ),
			'manage_options',
			'xtra-addons-for-elementor',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'xtra-addons-for-elementor',
			esc_html__( 'System Info', 'talindo-addons-for-elementor' ),
			esc_html__( 'System Info', 'talindo-addons-for-elementor' ),
			'manage_options',
			'xtra-addons-system',
			array( $this, 'render_system_page' )
		);
	}

	// -------------------------------------------------------------------------
	// Settings API
	// -------------------------------------------------------------------------

	/**
	 * Register settings, sections, and fields via the WordPress Settings API.
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'xtra_widgets_section',
			esc_html__( 'Enable / Disable Widgets', 'talindo-addons-for-elementor' ),
			array( $this, 'render_widgets_section_description' ),
			'xtra-addons-for-elementor'
		);
	}

	/**
	 * Sanitize and validate saved settings.
	 *
	 * @param mixed $input Raw POST input.
	 * @return array Sanitized settings array.
	 */
	public function sanitize_settings( $input ): array {
		$all_slugs = array_keys( \Xtra\Addons\Loader::instance()->get_widget_map() );

		$raw_enabled = isset( $input['enabled_widgets'] ) ? (array) $input['enabled_widgets'] : array();

		return array(
			'enabled_widgets' => array_values(
				array_intersect(
					array_map( 'sanitize_key', $raw_enabled ),
					$all_slugs
				)
			),
			// Unchecked checkboxes are absent from the POST, so store an explicit yes/no.
			// Snapshot of every widget that existed at save time, so widgets added by a later release start enabled.
			'known_widgets'   => $all_slugs,
			'extensions'      => $this->sanitize_extensions( $input ),
		);
	}

	/**
	 * Explicit yes/no per extension (unchecked boxes are absent from the POST).
	 *
	 * @param mixed $input Raw POST input.
	 * @return array<string,string>
	 */
	private function sanitize_extensions( $input ): array {
		$out = array();
		foreach ( \Xtra\Addons\Extensions\Extension_Base::discover() as $id => $class ) {
			$out[ $id ] = ( isset( $input['extensions'][ $id ] ) && 'yes' === $input['extensions'][ $id ] ) ? 'yes' : 'no';
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Render — Settings Page
	// -------------------------------------------------------------------------

	/**
	 * Render the main settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'talindo-addons-for-elementor' ) );
		}

		$settings      = get_option( self::OPTION_KEY, array() );
		$all_widgets   = \Xtra\Addons\Loader::instance()->get_widget_map();
		$enabled_slugs = \Xtra\Addons\Loader::instance()->get_enabled_slugs();

		$widget_labels = $this->get_widget_labels();
		?>
		<div class="wrap xtra-settings-wrap">
			<h1 style="display:flex;align-items:center;">
				<?php echo self::get_inline_svg( 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe static SVG markup ?>
				<?php esc_html_e( 'Talindo Addons for Elementor', 'talindo-addons-for-elementor' ); ?>
			</h1>

			<p class="xtra-settings-intro">
				<?php esc_html_e( 'Enable or disable individual widgets. Disabled widgets load zero CSS or JS on your site.', 'talindo-addons-for-elementor' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_GROUP ); ?>

				<div class="xtra-widgets-grid">

					<div class="xtra-bulk-actions">
						<button type="button" class="button" id="xtra-enable-all">
							<?php esc_html_e( 'Enable All', 'talindo-addons-for-elementor' ); ?>
						</button>
						<button type="button" class="button" id="xtra-disable-all">
							<?php esc_html_e( 'Disable All', 'talindo-addons-for-elementor' ); ?>
						</button>
					</div>

					<table class="widefat xtra-widgets-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Widget', 'talindo-addons-for-elementor' ); ?></th>
								<th><?php esc_html_e( 'Slug', 'talindo-addons-for-elementor' ); ?></th>
								<th style="width:80px;text-align:center;"><?php esc_html_e( 'Enabled', 'talindo-addons-for-elementor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $all_widgets as $slug => $file ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $widget_labels[ $slug ] ?? \Xtra\Addons\Loader::instance()->get_widget_title( $slug ) ); ?></strong>
									</td>
									<td>
										<code><?php echo esc_html( $slug ); ?></code>
									</td>
									<td style="text-align:center;">
										<label class="xtra-toggle" title="<?php echo esc_attr( $slug ); ?>">
											<input
												type="checkbox"
												name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enabled_widgets][]"
												value="<?php echo esc_attr( $slug ); ?>"
												class="xtra-widget-toggle"
												<?php checked( in_array( $slug, $enabled_slugs, true ) ); ?>
											>
											<span class="xtra-toggle-slider"></span>
										</label>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

				</div><!-- .xtra-widgets-grid -->

				<h2><?php esc_html_e( 'Extensions', 'talindo-addons-for-elementor' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Extensions add controls to every widget and container. Each one loads CSS/JS only on pages that use it.', 'talindo-addons-for-elementor' ); ?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( \Xtra\Addons\Extensions\Extension_Base::discover() as $ext_id => $ext_class ) : ?>
						<?php $ext_info = $ext_class::get_info(); ?>
						<tr>
							<th scope="row"><?php echo esc_html( $ext_info['label'] ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[extensions][<?php echo esc_attr( $ext_id ); ?>]" value="yes" <?php checked( $ext_class::is_enabled() ); ?>>
									<?php echo esc_html( $ext_info['description'] ); ?>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>

				<?php submit_button( esc_html__( 'Save Settings', 'talindo-addons-for-elementor' ) ); ?>
			</form>
		</div><!-- .wrap -->

		<?php
	}

	/**
	 * Render the section description.
	 */
	public function render_widgets_section_description(): void {
		echo '<p>' . esc_html__( 'Toggle each widget on or off. Only enabled widgets are registered with Elementor.', 'talindo-addons-for-elementor' ) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Render — System Info Page
	// -------------------------------------------------------------------------

	/**
	 * Render the system info page.
	 */
	public function render_system_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'talindo-addons-for-elementor' ) );
		}

		global $wpdb;

		$info = array(
			esc_html__( 'Plugin Version', 'talindo-addons-for-elementor' )  => esc_html( XTRA_VERSION ),
			esc_html__( 'WordPress Version', 'talindo-addons-for-elementor' ) => esc_html( get_bloginfo( 'version' ) ),
			esc_html__( 'PHP Version', 'talindo-addons-for-elementor' )     => esc_html( PHP_VERSION ),
			esc_html__( 'MySQL Version', 'talindo-addons-for-elementor' )   => esc_html( $wpdb->db_version() ),
			esc_html__( 'Elementor Version', 'talindo-addons-for-elementor' ) => defined( 'ELEMENTOR_VERSION' ) ? esc_html( ELEMENTOR_VERSION ) : esc_html__( 'N/A', 'talindo-addons-for-elementor' ),
			esc_html__( 'Active Theme', 'talindo-addons-for-elementor' )    => esc_html( wp_get_theme()->get( 'Name' ) ),
			esc_html__( 'WP Debug', 'talindo-addons-for-elementor' )        => defined( 'WP_DEBUG' ) && WP_DEBUG ? esc_html__( 'Enabled', 'talindo-addons-for-elementor' ) : esc_html__( 'Disabled', 'talindo-addons-for-elementor' ),
			esc_html__( 'WP Memory Limit', 'talindo-addons-for-elementor' ) => esc_html( WP_MEMORY_LIMIT ),
			esc_html__( 'Multisite', 'talindo-addons-for-elementor' )       => is_multisite() ? esc_html__( 'Yes', 'talindo-addons-for-elementor' ) : esc_html__( 'No', 'talindo-addons-for-elementor' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Xtra Addons — System Info', 'talindo-addons-for-elementor' ); ?></h1>
			<table class="widefat striped" style="max-width:600px;">
				<tbody>
					<?php foreach ( $info as $label => $value ) : ?>
						<tr>
							<th style="width:220px;"><?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above ?></th>
							<td><?php echo $value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the Xea SVG icon as a base64 data URL for use in add_menu_page().
	 * White fill works on the default dark WP admin sidebar.
	 *
	 * @return string
	 */
	private static function get_menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
			. '<polygon fill="white" points="9,3 12,6.5 15,3 21,9 17.5,12 21,15 15,21 12,17.5 9,21 3,15 6.5,12 3,9"/>'
			. '<path fill="white" d="M21 1.5 21.8 3.2 23.5 4 21.8 4.8 21 6.5 20.2 4.8 18.5 4 20.2 3.2Z"/>'
			. '</svg>';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * The same icon for add-on admin pages.
	 *
	 * @param int $size Icon size in pixels.
	 * @return string Safe SVG string.
	 */
	public static function get_inline_svg_public( int $size = 24 ): string {
		return self::get_inline_svg( $size );
	}

	/**
	 * Return the Xea SVG markup for inline use inside HTML (purple brand color).
	 *
	 * @param int $size Icon size in pixels.
	 * @return string Safe SVG string.
	 */
	private static function get_inline_svg( int $size = 24 ): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"'
			. ' width="' . esc_attr( (string) $size ) . '" height="' . esc_attr( (string) $size ) . '"'
			. ' aria-hidden="true" focusable="false" style="vertical-align:middle;margin-right:8px;flex-shrink:0;">'
			. '<polygon fill="#7b42f6" points="9,3 12,6.5 15,3 21,9 17.5,12 21,15 15,21 12,17.5 9,21 3,15 6.5,12 3,9"/>'
			. '<path fill="#7b42f6" d="M21 1.5 21.8 3.2 23.5 4 21.8 4.8 21 6.5 20.2 4.8 18.5 4 20.2 3.2Z"/>'
			. '</svg>';
	}

	/**
	 * Human-readable display names for each widget slug.
	 *
	 * @return array<string, string>
	 */
	private function get_widget_labels(): array {
		return array(
			'xtra-multi-heading'     => esc_html__( 'Multi Heading', 'talindo-addons-for-elementor' ),
			'xtra-flex-card'         => esc_html__( 'Flex Card', 'talindo-addons-for-elementor' ),
			'xtra-feature-box'       => esc_html__( 'Feature Box', 'talindo-addons-for-elementor' ),
			'xtra-info-list'         => esc_html__( 'Info List', 'talindo-addons-for-elementor' ),
			'xtra-smart-tabs'        => esc_html__( 'Smart Tabs', 'talindo-addons-for-elementor' ),
			'xtra-stack-accordion'   => esc_html__( 'Stack Accordion', 'talindo-addons-for-elementor' ),
			'xtra-counter-up'        => esc_html__( 'Counter Up', 'talindo-addons-for-elementor' ),
			'xtra-progress-bars'     => esc_html__( 'Progress Bars', 'talindo-addons-for-elementor' ),
			'xtra-testimonial-block' => esc_html__( 'Testimonial Block', 'talindo-addons-for-elementor' ),
			'xtra-pricing-table'     => esc_html__( 'Pricing Table', 'talindo-addons-for-elementor' ),
			'xtra-smart-image'       => esc_html__( 'Smart Image', 'talindo-addons-for-elementor' ),
			'xtra-video-popup'       => esc_html__( 'Video Popup', 'talindo-addons-for-elementor' ),
			'xtra-post-grid'         => esc_html__( 'Post Grid', 'talindo-addons-for-elementor' ),
			'xtra-countdown'         => esc_html__( 'Countdown', 'talindo-addons-for-elementor' ),
			'xtra-cta-banner'        => esc_html__( 'CTA Banner', 'talindo-addons-for-elementor' ),
		);
	}
}
