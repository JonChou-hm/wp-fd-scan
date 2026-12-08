<?php
/**
 * Admin settings screen for Bonddesign Staging Media Bridge.
 *
 * @package RemoteMediaBridge
 */

namespace RemoteMediaBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the plugin settings screen.
 *
 * @package RemoteMediaBridge
 */
final class AdminPage {

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( REMOTE_MEDIA_BRIDGE_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Add the settings page to the admin menu.
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'Remote Uploads', 'bonddesign-staging-media-bridge' ),
			__( 'Remote Uploads', 'bonddesign-staging-media-bridge' ),
			'manage_options',
			'bonddesign-staging-media-bridge',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the plugin settings and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'remote_media_bridge',
			Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => array(
					'enabled'      => false,
					'remote_url'   => '',
					'prefer_local' => true,
				),
			)
		);

		add_settings_section(
			'remote_media_bridge_main',
			__( 'Remote media delivery', 'bonddesign-staging-media-bridge' ),
			array( $this, 'render_section' ),
			'bonddesign-staging-media-bridge'
		);

		add_settings_field(
			'enabled',
			__( 'Status', 'bonddesign-staging-media-bridge' ),
			array( $this, 'render_enabled_field' ),
			'bonddesign-staging-media-bridge',
			'remote_media_bridge_main'
		);

		add_settings_field(
			'remote_url',
			__( 'Remote uploads URL', 'bonddesign-staging-media-bridge' ),
			array( $this, 'render_url_field' ),
			'bonddesign-staging-media-bridge',
			'remote_media_bridge_main'
		);

		add_settings_field(
			'prefer_local',
			__( 'Delivery mode', 'bonddesign-staging-media-bridge' ),
			array( $this, 'render_mode_field' ),
			'bonddesign-staging-media-bridge',
			'remote_media_bridge_main'
		);
	}

	/**
	 * Render the settings section description.
	 *
	 * @return void
	 */
	public function render_section() {
		echo '<p>';
		echo esc_html__( 'Use an uploads directory from another WordPress installation without copying its files. New uploads still stay on this site.', 'bonddesign-staging-media-bridge' );
		echo '</p>';
	}

	/**
	 * Render the remote uploads status field.
	 *
	 * @return void
	 */
	public function render_enabled_field() {
		$settings = Settings::get();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>>
			<?php esc_html_e( 'Enable remote uploads', 'bonddesign-staging-media-bridge' ); ?>
		</label>
		<?php
	}

	/**
	 * Render the remote uploads URL field.
	 *
	 * @return void
	 */
	public function render_url_field() {
		$settings = Settings::get();
		?>
		<input
			type="url"
			class="regular-text code"
			name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[remote_url]"
			value="<?php echo esc_attr( $settings['remote_url'] ); ?>"
			placeholder="https://example.com/wp-content/uploads"
		>
		<p class="description">
			<?php esc_html_e( 'Enter the full URL of the remote uploads directory, without a trailing slash.', 'bonddesign-staging-media-bridge' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the delivery mode field.
	 *
	 * @return void
	 */
	public function render_mode_field() {
		$settings = Settings::get();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[prefer_local]" value="1" <?php checked( $settings['prefer_local'] ); ?>>
			<?php esc_html_e( 'Use a local file when it exists; use the remote URL only when it is missing', 'bonddesign-staging-media-bridge' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Disable this option to send every uploads URL to the remote source.', 'bonddesign-staging-media-bridge' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Remote Uploads', 'bonddesign-staging-media-bridge' ); ?></h1>
			<?php settings_errors( Settings::OPTION_NAME ); ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'remote_media_bridge' );
				do_settings_sections( 'bonddesign-staging-media-bridge' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Add a direct link to the plugin settings page.
	 *
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$url = admin_url( 'options-general.php?page=bonddesign-staging-media-bridge' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bonddesign-staging-media-bridge' ) . '</a>'
		);

		return $links;
	}
}
