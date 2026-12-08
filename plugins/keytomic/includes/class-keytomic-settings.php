<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Keytomic_Publisher_Settings {
	const OPTION_NAME = 'keytomic_publisher_settings';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public static function activate(): void {
		if ( ! get_option( self::OPTION_NAME ) ) {
			add_option(
				self::OPTION_NAME,
				array(
					'api_key_hash'  => '',
					'api_key_last4' => '',
					'site_label'    => '',
					'last_saved_at' => '',
				)
			);
		}
	}

	public static function deactivate(): void {
		// Preserve settings so the site can reconnect later.
	}

	public function register_settings_page(): void {
		add_options_page(
			__( 'Keytomic', 'keytomic' ),
			__( 'Keytomic', 'keytomic' ),
			'manage_options',
			'keytomic',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			'keytomic_publisher',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'keytomic_publisher_connection',
			__( 'Connection', 'keytomic' ),
			function () {
				echo '<p>' . esc_html__( 'Paste the API key generated in Keytomic. The value is stored securely and never shown again.', 'keytomic' ) . '</p>';
			},
			'keytomic'
		);

		add_settings_field(
			'keytomic_publisher_api_key',
			__( 'Keytomic API key', 'keytomic' ),
			array( $this, 'render_api_key_field' ),
			'keytomic',
			'keytomic_publisher_connection'
		);

		add_settings_field(
			'keytomic_publisher_site_label',
			__( 'Site label (optional)', 'keytomic' ),
			array( $this, 'render_site_label_field' ),
			'keytomic',
			'keytomic_publisher_connection'
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Keytomic', 'keytomic' ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'keytomic_publisher' );
				do_settings_sections( 'keytomic' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	public function render_api_key_field(): void {
		$settings  = $this->get_settings();
		$last_four = isset( $settings['api_key_last4'] ) ? $settings['api_key_last4'] : '';
		?>
		<input
			type="password"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[api_key]"
			autocomplete="off"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Paste new API key', 'keytomic' ); ?>"
		/>
		<?php if ( $last_four ) : ?>
			<p class="description">
				<?php /* translators: %s: Last four characters of the stored API key. */ ?>
				<?php printf( esc_html__( 'Stored key ending in %s', 'keytomic' ), esc_html( $last_four ) ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	public function render_site_label_field(): void {
		$settings = $this->get_settings();
		$value    = isset( $settings['site_label'] ) ? $settings['site_label'] : '';
		?>
		<input
			type="text"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[site_label]"
			class="regular-text"
			value="<?php echo esc_attr( $value ); ?>"
			placeholder="<?php esc_attr_e( 'Internal label (e.g. Marketing Blog)', 'keytomic' ); ?>"
		/>
		<?php
	}

	public function sanitize_settings( $input ): array {
		$current = $this->get_settings();

		if ( isset( $input['api_key'] ) && ! empty( $input['api_key'] ) ) {
			$api_key = sanitize_text_field( $input['api_key'] );
			$current['api_key_hash']  = password_hash( $api_key, PASSWORD_DEFAULT );
			$current['api_key_last4'] = substr( $api_key, -4 );
			$current['last_saved_at'] = gmdate( 'c' );
		}

		if ( isset( $input['site_label'] ) ) {
			$current['site_label'] = sanitize_text_field( $input['site_label'] );
		}

		return $current;
	}

	public function get_settings(): array {
		$defaults = array(
			'api_key_hash'  => '',
			'api_key_last4' => '',
			'site_label'    => '',
			'last_saved_at' => '',
		);

		$settings = get_option( self::OPTION_NAME, array() );

		return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
	}

	public function verify_api_key( string $api_key ): bool {
		$settings = $this->get_settings();
		if ( empty( $settings['api_key_hash'] ) ) {
			return false;
		}

		return password_verify( $api_key, $settings['api_key_hash'] );
	}
}
