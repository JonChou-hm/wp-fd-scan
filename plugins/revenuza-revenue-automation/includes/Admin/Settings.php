<?php
/**
 * Plugin settings framework.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
final class Settings {

	/**
	 * Settings page slug.
	 */
	public const PAGE_SLUG = 'revenuza-settings';

	/**
	 * Settings option group.
	 */
	public const OPTION_GROUP = 'revenuza_settings';

	/**
	 * Initialize settings hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register all plugin settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		$this->register_general_settings();
		$this->register_privacy_settings();
		$this->register_feature_placeholders();
	}

	/**
	 * Register general settings.
	 *
	 * @return void
	 */
	private function register_general_settings(): void {
		add_settings_section(
			'revenuza_general_section',
			__( 'General', 'revenuza-revenue-automation' ),
			array( $this, 'render_general_section_description' ),
			self::PAGE_SLUG
		);

		$this->register_field(
			'revenuza_store_name',
			__( 'Store Name', 'revenuza-revenue-automation' ),
			'revenuza_general_section',
			array( $this, 'render_text_field' ),
			'sanitize_text_field'
		);

		$this->register_field(
			'revenuza_default_country',
			__( 'Default Country', 'revenuza-revenue-automation' ),
			'revenuza_general_section',
			array( $this, 'render_text_field' ),
			array( Helpers::class, 'sanitize_country_code' ),
			array(
				'description' => __( 'Two-letter ISO country code used as the default for phone formatting.', 'revenuza-revenue-automation' ),
				'class'       => 'small-text',
				'maxlength'   => 2,
			)
		);

		$this->register_field(
			'revenuza_default_language',
			__( 'Default Language', 'revenuza-revenue-automation' ),
			'revenuza_general_section',
			array( $this, 'render_text_field' ),
			array( Helpers::class, 'sanitize_language_code' ),
			array(
				'description' => __( 'Default template language code (for example: en).', 'revenuza-revenue-automation' ),
				'class'       => 'small-text',
			)
		);

		$this->register_field(
			'revenuza_logging_level',
			__( 'Logging', 'revenuza-revenue-automation' ),
			'revenuza_general_section',
			array( $this, 'render_select_field' ),
			array( Helpers::class, 'sanitize_logging_level' ),
			array(
				'options' => array(
					'off'      => __( 'Off', 'revenuza-revenue-automation' ),
					'errors'   => __( 'Errors only', 'revenuza-revenue-automation' ),
					'standard' => __( 'Standard', 'revenuza-revenue-automation' ),
					'debug'    => __( 'Debug', 'revenuza-revenue-automation' ),
				),
			)
		);
	}

	/**
	 * Register privacy settings.
	 *
	 * @return void
	 */
	private function register_privacy_settings(): void {
		add_settings_section(
			'revenuza_privacy_section',
			__( 'Privacy', 'revenuza-revenue-automation' ),
			array( $this, 'render_privacy_section_description' ),
			self::PAGE_SLUG
		);

		$this->register_field(
			'revenuza_consent_required',
			__( 'Require Customer Consent', 'revenuza-revenue-automation' ),
			'revenuza_privacy_section',
			array( $this, 'render_mandatory_consent_field' ),
			function () {
				return 'yes';
			},
			array(
				'label' => __( 'Mandatory customer consent', 'revenuza-revenue-automation' ),
			)
		);

		$this->register_field(
			'revenuza_data_retention_days',
			__( 'Data Retention (Days)', 'revenuza-revenue-automation' ),
			'revenuza_privacy_section',
			array( $this, 'render_number_field' ),
			function ( $value ) {
				return Helpers::sanitize_positive_int( $value, 1, 365 );
			},
			array(
				'min'         => 1,
				'class'       => 'small-text',
				'description' => __( 'Message logs and operational records will be retained for this many days.', 'revenuza-revenue-automation' ),
			)
		);

		$this->register_field(
			'revenuza_delete_data_on_uninstall',
			__( 'Delete Data on Uninstall', 'revenuza-revenue-automation' ),
			'revenuza_privacy_section',
			array( $this, 'render_checkbox_field' ),
			array( Helpers::class, 'sanitize_yes_no' ),
			array(
				'label'       => __( 'Remove plugin tables and settings when the plugin is uninstalled.', 'revenuza-revenue-automation' ),
				'description' => __( 'Disabled by default. WooCommerce order data is never deleted.', 'revenuza-revenue-automation' ),
			)
		);
	}

	/**
	 * Register placeholder settings for future phases.
	 *
	 * These options are registered now so later modules can read/write them safely.
	 *
	 * @return void
	 */
	private function register_feature_placeholders(): void {
		$placeholders = array(
			'revenuza_order_notifications_enabled'   => array( Helpers::class, 'sanitize_yes_no' ),
			'revenuza_abandoned_cart_enabled'        => array( Helpers::class, 'sanitize_yes_no' ),
			'revenuza_abandonment_timeout'           => function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 1440, 30 );
			},
			'revenuza_cart_expiration_hours'         => function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 720, 72 );
			},
			'revenuza_payment_recovery_enabled'      => array( Helpers::class, 'sanitize_yes_no' ),
			'revenuza_payment_recovery_max_attempts' => function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 3, 3 );
			},
			'revenuza_cod_verification_enabled'      => array( Helpers::class, 'sanitize_yes_no' ),
			'revenuza_cod_expiration_hours'          => function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 720, 24 );
			},
			'revenuza_cod_reminder_enabled'          => array( Helpers::class, 'sanitize_yes_no' ),
			'revenuza_cod_reminder_delay'            => function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 168, 12 );
			},
			'revenuza_cod_on_confirm_action'         => 'sanitize_key',
			'revenuza_cod_on_decline_action'         => 'sanitize_key',
			'revenuza_cod_verification_template_id'  => 'absint',
		);

		for ( $step = 1; $step <= 3; $step++ ) {
			$placeholders[ 'revenuza_cart_recovery_step_' . $step . '_enabled' ]     = array( Helpers::class, 'sanitize_yes_no' );
			$placeholders[ 'revenuza_cart_recovery_step_' . $step . '_delay' ]       = function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 10080, 30 );
			};
			$placeholders[ 'revenuza_cart_recovery_step_' . $step . '_template_id' ] = 'absint';

			$placeholders[ 'revenuza_payment_recovery_step_' . $step . '_enabled' ]     = array( Helpers::class, 'sanitize_yes_no' );
			$placeholders[ 'revenuza_payment_recovery_step_' . $step . '_delay' ]       = function ( $value ) {
				return Helpers::sanitize_int_range( $value, 1, 10080, 30 );
			};
			$placeholders[ 'revenuza_payment_recovery_step_' . $step . '_template_id' ] = 'absint';
		}

		foreach ( $placeholders as $option_name => $sanitize_callback ) {
			register_setting(
				self::OPTION_GROUP,
				$option_name,
				array(
					'type'              => is_callable( $sanitize_callback ) && ! is_array( $sanitize_callback )
						? 'string'
						: ( str_contains( $option_name, 'timeout' ) || str_contains( $option_name, 'hours' ) || str_contains( $option_name, 'delay' ) ? 'integer' : 'string' ),
					'sanitize_callback' => $sanitize_callback,
					'default'           => Helpers::default_options()[ $option_name ] ?? '',
				)
			);
		}
	}

	/**
	 * Register a single settings field.
	 *
	 * @param string               $option_name       Option name.
	 * @param string               $label             Field label.
	 * @param string               $section           Settings section ID.
	 * @param callable             $render_callback   Field render callback.
	 * @param callable             $sanitize_callback Sanitize callback.
	 * @param array<string, mixed> $args              Additional field arguments.
	 * @return void
	 */
	private function register_field(
		string $option_name,
		string $label,
		string $section,
		callable $render_callback,
		callable $sanitize_callback,
		array $args = array()
	): void {
		register_setting(
			self::OPTION_GROUP,
			$option_name,
			array(
				'type'              => str_contains( $option_name, 'retention' ) || str_contains( $option_name, 'timeout' )
					? 'integer'
					: 'string',
				'sanitize_callback' => $sanitize_callback,
				'default'           => Helpers::default_options()[ $option_name ] ?? '',
			)
		);

		add_settings_field(
			$option_name,
			$label,
			$render_callback,
			self::PAGE_SLUG,
			$section,
			array_merge(
				array(
					'option_name' => $option_name,
					'label_for'   => $option_name,
				),
				$args
			)
		);
	}

	/**
	 * Render general section description.
	 *
	 * @return void
	 */
	public function render_general_section_description(): void {
		echo '<p>' . esc_html__( 'Configure general plugin defaults used across WhatsApp automations.', 'revenuza-revenue-automation' ) . '</p>';
	}

	/**
	 * Render privacy section description.
	 *
	 * @return void
	 */
	public function render_privacy_section_description(): void {
		echo '<p>' . esc_html__( 'Manage privacy, data retention, and uninstall cleanup settings. In accordance with WordPress.org guidelines and Meta policies, explicit customer consent is strictly mandatory and permanently enforced before sending any outbound WhatsApp messages.', 'revenuza-revenue-automation' ) . '</p>';
	}

	/**
	 * Render the mandatory customer consent status field.
	 *
	 * Explicit customer consent is mandatory per WordPress.org guidelines and Meta
	 * WhatsApp policies and cannot be disabled by administrators.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_mandatory_consent_field( array $args ): void {
		printf(
			'<input type="hidden" name="%1$s" value="yes" />',
			esc_attr( $args['option_name'] )
		);

		printf(
			'<label><input type="checkbox" checked="checked" disabled="disabled" /> %s</label>',
			esc_html__( 'Mandatory — explicit customer consent is required before transmitting messages.', 'revenuza-revenue-automation' )
		);

		echo '<p class="description">' . esc_html__( 'Per WordPress.org guidelines and Meta WhatsApp Business Policy, customer consent cannot be disabled. WhatsApp messages will only be sent to customers who explicitly opt in at checkout or through explicit opt-in channels.', 'revenuza-revenue-automation' ) . '</p>';
	}

	/**
	 * Render a text input field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_text_field( array $args ): void {
		$option_name = $args['option_name'];
		$value       = get_option( $option_name, Helpers::default_options()[ $option_name ] ?? '' );
		$class       = isset( $args['class'] ) ? (string) $args['class'] : 'regular-text';
		$maxlength   = isset( $args['maxlength'] ) ? (int) $args['maxlength'] : 0;

		printf(
			'<input type="text" id="%1$s" name="%1$s" value="%2$s" class="%3$s"%4$s />',
			esc_attr( $option_name ),
			esc_attr( (string) $value ),
			esc_attr( $class ),
			$maxlength > 0 ? ' maxlength="' . esc_attr( (string) $maxlength ) . '"' : ''
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render a number input field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_number_field( array $args ): void {
		$option_name = $args['option_name'];
		$value       = get_option( $option_name, Helpers::default_options()[ $option_name ] ?? 0 );
		$class       = isset( $args['class'] ) ? (string) $args['class'] : 'small-text';
		$min         = isset( $args['min'] ) ? (int) $args['min'] : 0;

		printf(
			'<input type="number" id="%1$s" name="%1$s" value="%2$d" class="%3$s" min="%4$d" step="1" />',
			esc_attr( $option_name ),
			(int) $value,
			esc_attr( $class ),
			absint( $min )
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render a select field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_select_field( array $args ): void {
		$option_name = $args['option_name'];
		$value       = get_option( $option_name, Helpers::default_options()[ $option_name ] ?? '' );
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();

		printf( '<select id="%1$s" name="%1$s">', esc_attr( $option_name ) );

		foreach ( $options as $option_value => $option_label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $option_value ),
				selected( (string) $value, (string) $option_value, false ),
				esc_html( (string) $option_label )
			);
		}

		echo '</select>';

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render a checkbox field stored as yes/no.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_checkbox_field( array $args ): void {
		$option_name = $args['option_name'];
		$value       = get_option( $option_name, Helpers::default_options()[ $option_name ] ?? 'no' );

		printf(
			'<input type="hidden" name="%1$s" value="no" />',
			esc_attr( $option_name )
		);

		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%1$s" value="yes" %2$s /> %3$s</label>',
			esc_attr( $option_name ),
			checked( 'yes', (string) $value, false ),
			isset( $args['label'] ) ? esc_html( (string) $args['label'] ) : ''
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Get a plugin option with default fallback.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		// Explicit customer consent is strictly mandatory per WordPress.org guidelines.
		if ( 'revenuza_consent_required' === $key ) {
			return 'yes';
		}

		$defaults = Helpers::default_options();

		if ( null === $fallback && isset( $defaults[ $key ] ) ) {
			$fallback = $defaults[ $key ];
		}

		return get_option( $key, $fallback );
	}

	/**
	 * Determine whether a yes/no option is enabled.
	 *
	 * @param string $key Option key.
	 * @return bool
	 */
	public static function is_enabled( string $key ): bool {
		// Explicit customer consent is strictly mandatory per WordPress.org guidelines.
		if ( 'revenuza_consent_required' === $key ) {
			return true;
		}

		return 'yes' === self::get( $key, 'no' );
	}
}
