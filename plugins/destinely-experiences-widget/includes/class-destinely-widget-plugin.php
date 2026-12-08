<?php
/**
 * Core plugin class for Destinely Experiences Widget.
 *
 * @package DestinelyExperiencesWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin bootstrap.
 */
final class Destinely_Widget_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Destinely_Widget_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Destinely_Widget_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		add_filter( 'script_loader_tag', array( $this, 'add_embed_script_attributes' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( DESTINELY_WIDGET_FILE ), array( $this, 'plugin_action_links' ) );

		register_activation_hook( DESTINELY_WIDGET_FILE, array( $this, 'activate' ) );
	}

	/**
	 * Plugin activation defaults.
	 */
	public function activate() {
		add_option( 'destinely_widget_enabled', 1 );
	}

	/**
	 * Default API base URL.
	 *
	 * @return string
	 */
	public function get_api_base() {
		return apply_filters( 'destinely_api_base', 'https://www.destinely.com' );
	}

	/**
	 * Whether the widget should load on the current request.
	 *
	 * @return bool
	 */
	private function is_widget_configured() {
		if ( ! get_option( 'destinely_widget_enabled' ) ) {
			return false;
		}

		$hotel_id   = get_option( 'destinely_hotel_id', '' );
		$hotel_name = get_option( 'destinely_hotel_name', '' );

		if ( empty( $hotel_id ) || empty( $hotel_name ) ) {
			return false;
		}

		$invalid_ids = array(
			'00000000-0000-0000-0000-000000000000',
			'00000000-0000-0000-0000-000000000001',
		);

		return ! in_array( $hotel_id, $invalid_ids, true );
	}

	/**
	 * Settings link next to Deactivate on Plugins.
	 *
	 * @param array $links Existing plugin row links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings_url  = admin_url( 'options-general.php?page=destinely-experiences-widget' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'destinely-experiences-widget' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Admin menu under Settings.
	 */
	public function add_admin_menu() {
		$hook = add_options_page(
			__( 'Destinely Experiences Widget Settings', 'destinely-experiences-widget' ),
			__( 'Destinely Experiences Widget', 'destinely-experiences-widget' ),
			'manage_options',
			'destinely-experiences-widget',
			array( $this, 'render_settings_page' )
		);

		add_action( 'load-' . $hook, array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register plugin options.
	 */
	public function register_settings() {
		register_setting(
			'destinely_widget_settings',
			'destinely_widget_enabled',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'destinely_widget_settings',
			'destinely_hotel_id',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'destinely_widget_settings',
			'destinely_hotel_name',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
	}

	/**
	 * Sanitize checkbox values.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public function sanitize_checkbox( $value ) {
		return $value ? 1 : 0;
	}

	/**
	 * Enqueue admin CSS/JS on the settings screen only.
	 */
	public function enqueue_admin_assets() {
		wp_enqueue_style(
			'destinely-admin',
			DESTINELY_WIDGET_URL . 'assets/css/admin.css',
			array(),
			DESTINELY_WIDGET_VERSION
		);

		wp_enqueue_script(
			'destinely-admin',
			DESTINELY_WIDGET_URL . 'assets/js/admin.js',
			array(),
			DESTINELY_WIDGET_VERSION,
			true
		);

		wp_localize_script(
			'destinely-admin',
			'destinelyAdmin',
			array(
				'siteUrl' => home_url( '/' ),
			)
		);
	}

	/**
	 * Admin notices when Hotel ID is missing.
	 */
	public function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( get_option( 'destinely_hotel_id' ) ) {
			return;
		}

		$settings_url = admin_url( 'options-general.php?page=destinely-experiences-widget' );
		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo '<strong>' . esc_html__( 'Destinely Experiences Widget:', 'destinely-experiences-widget' ) . '</strong> ';
		printf(
			/* translators: %s: settings page link */
			esc_html__( 'Add your Hotel ID and Hotel Name on the %s to activate the widget.', 'destinely-experiences-widget' ),
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'settings page', 'destinely-experiences-widget' ) . '</a>'
		);
		echo '</p></div>';
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'destinely-experiences-widget' ) );
		}

		$enabled    = (bool) get_option( 'destinely_widget_enabled', 1 );
		$hotel_id   = get_option( 'destinely_hotel_id', '' );
		$hotel_name = get_option( 'destinely_hotel_name', '' );
		$configured = $this->is_widget_configured();
		?>
		<div class="wrap destinely-admin-wrap">
			<div class="destinely-admin-header">
				<h1><?php echo esc_html__( 'Destinely Experiences Widget', 'destinely-experiences-widget' ); ?></h1>
				<p><?php echo esc_html__( 'Connect your hotel website to the Destinely experiences widget.', 'destinely-experiences-widget' ); ?></p>
			</div>

			<div class="destinely-status-card">
				<h2><?php echo esc_html__( 'Widget Status', 'destinely-experiences-widget' ); ?></h2>
				<p>
					<span class="destinely-status-badge <?php echo $configured && $enabled ? 'is-active' : 'is-inactive'; ?>">
						<?php
						if ( $configured && $enabled ) {
							esc_html_e( 'Active', 'destinely-experiences-widget' );
						} elseif ( ! $enabled ) {
							esc_html_e( 'Disabled', 'destinely-experiences-widget' );
						} else {
							esc_html_e( 'Setup required', 'destinely-experiences-widget' );
						}
						?>
					</span>
				</p>
				<p class="destinely-description">
					<?php echo esc_html__( 'Widget appearance and behavior are managed by Destinely platform administrators. This page only stores your Hotel ID and name for your website.', 'destinely-experiences-widget' ); ?>
				</p>
			</div>

			<form method="post" action="options.php" id="destinely-widget-settings-form" novalidate>
				<?php
				settings_fields( 'destinely_widget_settings' );
				do_settings_sections( 'destinely_widget_settings' );
				?>
				<table class="form-table destinely-form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="destinely_widget_enabled"><?php esc_html_e( 'Enable Widget', 'destinely-experiences-widget' ); ?></label>
						</th>
						<td>
							<input type="hidden" name="destinely_widget_enabled" value="0" />
							<input type="checkbox" id="destinely_widget_enabled" name="destinely_widget_enabled" value="1" <?php checked( $enabled ); ?> />
							<p class="description"><?php esc_html_e( 'Load the Destinely widget on your website.', 'destinely-experiences-widget' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="destinely_hotel_id"><?php esc_html_e( 'Hotel ID', 'destinely-experiences-widget' ); ?> <span class="required">*</span></label>
						</th>
						<td>
							<?php if ( empty( $hotel_id ) ) : ?>
								<p class="description">
									<a href="<?php echo esc_url( 'https://www.destinely.com/hotel/register' ); ?>" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'Create a hotel account', 'destinely-experiences-widget' ); ?>
									</a>
									<?php esc_html_e( 'to receive your unique Hotel ID.', 'destinely-experiences-widget' ); ?>
								</p>
							<?php endif; ?>
							<input type="text" id="destinely_hotel_id" name="destinely_hotel_id" value="<?php echo esc_attr( $hotel_id ); ?>" class="regular-text" autocomplete="off" required />
							<p class="description"><?php esc_html_e( 'Your Hotel ID from the Destinely hotel dashboard (Settings → Hotel ID).', 'destinely-experiences-widget' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="destinely_hotel_name"><?php esc_html_e( 'Hotel Name', 'destinely-experiences-widget' ); ?> <span class="required">*</span></label>
						</th>
						<td>
							<input type="text" id="destinely_hotel_name" name="destinely_hotel_name" value="<?php echo esc_attr( $hotel_name ); ?>" class="regular-text" autocomplete="organization" required />
							<p class="description"><?php esc_html_e( 'Your hotel name as shown to guests.', 'destinely-experiences-widget' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<div class="destinely-help-card">
				<h2><?php esc_html_e( 'Need help?', 'destinely-experiences-widget' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Save your Hotel ID and Hotel Name above.', 'destinely-experiences-widget' ); ?></li>
					<li><?php esc_html_e( 'Complete a test booking on your website.', 'destinely-experiences-widget' ); ?></li>
					<li><?php esc_html_e( 'On the booking confirmation page, the Destinely launcher should appear.', 'destinely-experiences-widget' ); ?></li>
				</ol>
				<p>
					<a href="<?php echo esc_url( 'https://www.destinely.com/docs' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View integration docs', 'destinely-experiences-widget' ); ?></a>
					&nbsp;·&nbsp;
					<a href="<?php echo esc_url( 'https://www.destinely.com/dashboard/hotel' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open hotel dashboard', 'destinely-experiences-widget' ); ?></a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Enqueue remote embed script and local booking detection.
	 */
	public function enqueue_frontend_scripts() {
		if ( ! $this->is_widget_configured() ) {
			return;
		}

		wp_enqueue_script(
			'destinely-widget',
			$this->get_api_base() . '/widget/embed.js',
			array(),
			DESTINELY_WIDGET_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		$config = array(
			'hotelId'      => get_option( 'destinely_hotel_id', '' ),
			'hotelName'    => get_option( 'destinely_hotel_name', '' ),
			'apiBase'      => $this->get_api_base(),
			'assetBaseUrl' => $this->get_api_base(),
		);

		wp_add_inline_script(
			'destinely-widget',
			'window.destinelyConfig = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);

		wp_enqueue_script(
			'destinely-booking-detection-patterns',
			DESTINELY_WIDGET_URL . 'assets/js/booking-detection-patterns.js',
			array(),
			DESTINELY_WIDGET_VERSION,
			true
		);

		wp_enqueue_script(
			'destinely-booking-detection',
			DESTINELY_WIDGET_URL . 'assets/js/booking-detection.js',
			array( 'destinely-widget', 'destinely-booking-detection-patterns' ),
			DESTINELY_WIDGET_VERSION,
			true
		);
	}

	/**
	 * Add data attributes to the embed script tag.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @param string $src    Script source.
	 * @return string
	 */
	public function add_embed_script_attributes( $tag, $handle, $src ) {
		if ( 'destinely-widget' !== $handle ) {
			return $tag;
		}

		$hotel_id   = get_option( 'destinely_hotel_id', '' );
		$hotel_name = get_option( 'destinely_hotel_name', '' );

		$attrs = sprintf(
			' id="destinely-widget-loader" data-hotel-id="%s" data-hotel-name="%s" data-auto-open="false"',
			esc_attr( $hotel_id ),
			esc_attr( $hotel_name )
		);

		$tag = preg_replace( '/\sid=(["\'])destinely-widget-js\1/', '', $tag );

		return str_replace( ' src=', $attrs . ' src=', $tag );
	}

}
