<?php
/** WordPress settings registration, validation and reset. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Settings\SettingValueSanitizer;

final class AdminSettingsController {
	/** @var SettingValueSanitizer */
	private $values;
	/** @var bool */
	private $dimension_error_added = false;

	public function __construct( SettingValueSanitizer $values ) {
		$this->values = $values;
	}

	public function register_hooks() {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_cepcerto_reset_settings', array( $this, 'reset' ) );
	}

	public function register() {
		register_setting( 'cepcerto_settings', 'cepcerto_debug', array( 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean', 'default' => true ) );
		foreach ( array( 'width' => 15.2, 'height' => 10.5, 'length' => 20.0 ) as $name => $default ) {
			register_setting( 'cepcerto_settings', 'cepcerto_default_' . $name, array( 'type' => 'number', 'sanitize_callback' => array( $this, 'sanitize_default_' . $name ), 'default' => $default ) );
		}
		register_setting( 'cepcerto_settings', 'cepcerto_default_weight', array( 'type' => 'number', 'sanitize_callback' => array( $this, 'sanitize_default_weight' ), 'default' => 1 ) );

		$text = array( 'cepcerto_origin_cep', 'cepcerto_cidade_remetente', 'cepcerto_uf_remetente', 'cepcerto_nome_remetente', 'cepcerto_logradouro_remetente', 'cepcerto_complemento_remetente' );
		foreach ( $text as $option ) {
			register_setting( 'cepcerto_settings_sender', $option, array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		}
		$callbacks = array(
			'cepcerto_cpf_cnpj_remetente' => 'sanitize_document',
			'cepcerto_whatsapp_remetente' => 'sanitize_whatsapp',
			'cepcerto_email_remetente' => 'sanitize_email',
			'cepcerto_bairro_remetente' => 'sanitize_neighborhood',
			'cepcerto_numero_endereco_remetente' => 'sanitize_number',
		);
		foreach ( $callbacks as $option => $callback ) {
			register_setting( 'cepcerto_settings_sender', $option, array( 'type' => 'string', 'sanitize_callback' => array( $this, $callback ) ) );
		}
	}

	public function sanitize_default_width( $value ) { return $this->dimension( 'cepcerto_default_width', $value, 15.2 ); }
	public function sanitize_default_height( $value ) { return $this->dimension( 'cepcerto_default_height', $value, 10.5 ); }
	public function sanitize_default_length( $value ) { return $this->dimension( 'cepcerto_default_length', $value, 20 ); }
	public function sanitize_default_weight( $value ) { return $this->values->clamp( $value, 0.01, 30 ); }

	public function sanitize_document( $value ) {
		$digits = $this->values->digits( $value );
		if ( ! in_array( strlen( $digits ), array( 11, 14 ), true ) ) {
			return $this->invalid( 'cepcerto_cpf_cnpj_remetente', 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.' );
		}
		return $digits;
	}

	public function sanitize_whatsapp( $value ) {
		$digits = $this->values->digits( $value );
		if ( strlen( $digits ) < 10 || strlen( $digits ) > 11 ) {
			return $this->invalid( 'cepcerto_whatsapp_remetente', 'Informe um WhatsApp com DDD (10 ou 11 dígitos).' );
		}
		return $digits;
	}

	public function sanitize_email( $value ) {
		$email = sanitize_email( (string) $value );
		return '' !== $email && is_email( $email ) ? $email : $this->invalid( 'cepcerto_email_remetente', 'Informe um e-mail válido.' );
	}

	public function sanitize_neighborhood( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		return '' !== $value ? $value : $this->invalid( 'cepcerto_bairro_remetente', 'Informe o bairro.' );
	}

	public function sanitize_number( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		return '' !== $value ? $value : $this->invalid( 'cepcerto_numero_endereco_remetente', 'Informe o número do endereço.' );
	}

	public function reset() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'cepcerto' ) );
		}
		check_admin_referer( 'cepcerto_reset_settings' );
		foreach ( $this->resettable_options() as $option ) {
			delete_option( $option );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'cepcerto', 'cc_success' => 'reset' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function dimension( $option, $value, $minimum ) {
		$width  = isset( $_POST['cepcerto_default_width'] ) ? sanitize_text_field( wp_unslash( $_POST['cepcerto_default_width'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Settings API verifies the request.
		$height = isset( $_POST['cepcerto_default_height'] ) ? sanitize_text_field( wp_unslash( $_POST['cepcerto_default_height'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Settings API verifies the request.
		$length = isset( $_POST['cepcerto_default_length'] ) ? sanitize_text_field( wp_unslash( $_POST['cepcerto_default_length'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Settings API verifies the request.
		if ( ! $this->values->dimensions_valid( $width, $height, $length ) ) {
			if ( ! $this->dimension_error_added ) {
				add_settings_error( 'cepcerto_settings', 'cepcerto_package_dimensions_total', 'A soma de largura, altura e comprimento não pode ser maior que 200 cm.' );
				$this->dimension_error_added = true;
			}
			return (float) get_option( $option, $minimum );
		}
		return $this->values->clamp( $value, $minimum, 100 );
	}

	private function invalid( $option, $message ) {
		add_settings_error( 'cepcerto_settings_sender', $option, $message );
		return (string) get_option( $option, '' );
	}

	private function resettable_options() {
		return array(
			'cepcerto_token_cliente_postagem', 'cepcerto_origin_cep', 'cepcerto_nome_remetente', 'cepcerto_cpf_cnpj_remetente',
			'cepcerto_whatsapp_remetente', 'cepcerto_email_remetente', 'cepcerto_logradouro_remetente', 'cepcerto_bairro_remetente',
			'cepcerto_cidade_remetente', 'cepcerto_uf_remetente', 'cepcerto_numero_endereco_remetente', 'cepcerto_complemento_remetente',
			'cepcerto_debug', 'cepcerto_default_width', 'cepcerto_default_height', 'cepcerto_default_length', 'cepcerto_default_weight',
			'cepcerto_display_locations', 'cepcerto_enabled_carriers',
		);
	}
}
