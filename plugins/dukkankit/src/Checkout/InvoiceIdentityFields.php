<?php
/**
 * Checkout and order integration for invoice identity.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Checkout;

use WC_Admin_Settings;
use WC_Order;
use DukkanKit\Admin\SettingsPage;
use DukkanKit\Domain\InvoiceIdentity;

final class InvoiceIdentityFields {
	private const OPTION_REQUIRED = 'wctt_require_invoice_identity';
	private const META_TYPE       = '_wctt_invoice_type';
	private const META_TCKN       = '_wctt_tckn';
	private const META_VKN        = '_wctt_vkn';
	private const META_TAX_OFFICE = '_wctt_tax_office';

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'classic_fields' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_classic' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_classic' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_classic_assets' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin' ) );
		add_action( 'woocommerce_init', array( $this, 'register_block_fields' ) );
		add_filter( 'woocommerce_get_default_value_for_woocommerce-turkiye-toolkit/invoice-type', array( $this, 'default_block_invoice_type' ) );
		add_action( 'woocommerce_settings_tabs_dukkankit', array( $this, 'render_settings' ) );
		add_action( 'dukkankit_save_section_', array( $this, 'save_settings' ) );
		add_action( 'woocommerce_update_options_dukkankit', array( $this, 'save_settings' ) );
	}

	public function render_settings(): void {
		if ( SettingsPage::is_standalone() && ! SettingsPage::is_current( '' ) ) {
			return;
		}
		SettingsPage::open_panel( SettingsPage::INVOICE_IDENTITY );
		WC_Admin_Settings::output_fields( $this->settings() );
		SettingsPage::close_panel();
	}

	public function save_settings(): void {
		WC_Admin_Settings::save_fields( $this->settings() );
	}

	/** @return array<int, array<string, mixed>> */
	private function settings(): array {
		return array(
			array(
				'title' => __( 'Invoice identity', 'dukkankit' ),
				'type'  => 'title',
				'id'    => 'dukkankit_invoice_identity_options',
			),
			array(
				'title'   => __( 'Required identity details', 'dukkankit' ),
				'desc'    => __( 'Require TCKN for Individual invoices and VKN plus Tax Office for Corporate invoices.', 'dukkankit' ),
				'id'      => self::OPTION_REQUIRED,
				'default' => 'no',
				'type'    => 'checkbox',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'dukkankit_invoice_identity_options',
			),
		);
	}

	public function default_block_invoice_type(): string {
		return InvoiceIdentity::INDIVIDUAL;
	}

	public function enqueue_classic_assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || has_block( 'woocommerce/checkout' ) ) {
			return; }
		wp_enqueue_script( 'dukkankit-invoice-identity', plugins_url( 'assets/js/invoice-identity.js', DUKKANKIT_PLUGIN_FILE ), array( 'jquery', 'wc-checkout' ), DUKKANKIT_VERSION, true );
	}

	/**
	 * @param array<string, mixed> $fields Checkout fields.
	 * @return array<string, mixed>
	 */
	public function classic_fields( array $fields ): array {
		$fields['billing']['dukkankit_invoice_type'] = array(
			'type'     => 'select',
			'label'    => __( 'Invoice type', 'dukkankit' ),
			'options'  => array(
				InvoiceIdentity::INDIVIDUAL => __( 'Individual', 'dukkankit' ),
				InvoiceIdentity::CORPORATE  => __( 'Corporate', 'dukkankit' ),
			),
			'default'  => InvoiceIdentity::INDIVIDUAL,
			'required' => $this->identity_is_required(),
			'priority' => 41,
			'class'    => array( 'form-row-wide', 'dukkankit-invoice-field' ),
		);
		$fields['billing']['dukkankit_tckn']         = $this->text_field( __( 'Turkish identification number (TCKN)', 'dukkankit' ), 42, 'dukkankit-individual-field' );
		$fields['billing']['dukkankit_vkn']          = $this->text_field( __( 'Tax identification number (VKN)', 'dukkankit' ), 42, 'dukkankit-corporate-field' );
		$fields['billing']['dukkankit_tax_office']   = $this->text_field( __( 'Tax office', 'dukkankit' ), 43, 'dukkankit-corporate-field' );
		return $fields;
	}

	/** @return array<string, mixed> */
	private function text_field( string $label, int $priority, string $conditional_class ): array {
		// Conditional requiredness is enforced below because WooCommerce's classic
		// field validator does not account for fields hidden by invoice type.
		return array(
			'type'     => 'text',
			'label'    => $label,
			'required' => false,
			'priority' => $priority,
			'class'    => array( 'form-row-wide', 'dukkankit-invoice-field', $conditional_class ),
		);
	}

	private function identity_is_required(): bool {
		return 'yes' === get_option( self::OPTION_REQUIRED, 'no' );
	}

	public function validate_classic(): void {
		$country = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'TR' !== $country ) {
			return; }
		$type = isset( $_POST['dukkankit_invoice_type'] ) ? sanitize_text_field( wp_unslash( $_POST['dukkankit_invoice_type'] ) ) : InvoiceIdentity::INDIVIDUAL; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( InvoiceIdentity::INDIVIDUAL === $type ) {
			$value = isset( $_POST['dukkankit_tckn'] ) ? preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['dukkankit_tckn'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' === $value && ! $this->identity_is_required() ) {
				return; }
			if ( ! InvoiceIdentity::is_valid_tckn( $value ) ) {
				$this->log_validation_failure( 'tckn' );
				wc_add_notice( __( 'Enter a valid 11-digit TCKN.', 'dukkankit' ), 'error' ); }
			return;
		}
		if ( InvoiceIdentity::CORPORATE !== $type ) {
			$this->log_validation_failure( 'invoice_type' );
			wc_add_notice( __( 'Select a valid invoice type.', 'dukkankit' ), 'error' );
			return; }
		$vkn      = isset( $_POST['dukkankit_vkn'] ) ? preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['dukkankit_vkn'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$office   = isset( $_POST['dukkankit_tax_office'] ) ? sanitize_text_field( wp_unslash( $_POST['dukkankit_tax_office'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$required = $this->identity_is_required();
		if ( ( $required || '' !== $vkn ) && ! InvoiceIdentity::is_valid_vkn( $vkn ) ) {
			$this->log_validation_failure( 'vkn' );
			wc_add_notice( __( 'Enter a valid 10-digit VKN.', 'dukkankit' ), 'error' ); }
		if ( ( $required || '' !== $office ) && ! InvoiceIdentity::is_valid_tax_office( $office ) ) {
			$this->log_validation_failure( 'tax_office' );
			wc_add_notice( __( 'Tax office must be between 2 and 100 characters.', 'dukkankit' ), 'error' ); }
	}

	/** @param array<string, mixed> $data */
	public function save_classic( WC_Order $order, array $data ): void {
		if ( 'TR' !== ( $data['billing_country'] ?? '' ) ) {
			return; }
		$type = isset( $_POST['dukkankit_invoice_type'] ) ? sanitize_text_field( wp_unslash( $_POST['dukkankit_invoice_type'] ) ) : InvoiceIdentity::INDIVIDUAL; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order->update_meta_data( self::META_TYPE, $type );
		if ( InvoiceIdentity::INDIVIDUAL === $type ) {
			$order->update_meta_data( self::META_TCKN, preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['dukkankit_tckn'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} else {
			$order->update_meta_data( self::META_VKN, preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['dukkankit_vkn'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( self::META_TAX_OFFICE, InvoiceIdentity::normalize_tax_office( sanitize_text_field( wp_unslash( $_POST['dukkankit_tax_office'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	public function render_admin( WC_Order $order ): void {
		$type = $order->get_meta( self::META_TYPE );
		if ( ! $type ) {
			return; }
		echo '<div class="dukkankit-invoice-identity"><h3>' . esc_html__( 'Invoice identity', 'dukkankit' ) . '</h3>';
		echo '<p><strong>' . esc_html__( 'Invoice type:', 'dukkankit' ) . '</strong> ' . esc_html( InvoiceIdentity::CORPORATE === $type ? __( 'Corporate', 'dukkankit' ) : __( 'Individual', 'dukkankit' ) ) . '</p>';
		if ( InvoiceIdentity::INDIVIDUAL === $type ) {
			echo '<p><strong>' . esc_html__( 'TCKN:', 'dukkankit' ) . '</strong> ' . esc_html( $order->get_meta( self::META_TCKN ) ) . '</p>'; } else {
			echo '<p><strong>' . esc_html__( 'VKN:', 'dukkankit' ) . '</strong> ' . esc_html( $order->get_meta( self::META_VKN ) ) . '</p><p><strong>' . esc_html__( 'Tax office:', 'dukkankit' ) . '</strong> ' . esc_html( $order->get_meta( self::META_TAX_OFFICE ) ) . '</p>'; }
			echo '</div>';
	}

	public function register_block_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return; }
		// Checkout Blocks stores these order-scoped values through its HPOS-compatible field API.
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'woocommerce-turkiye-toolkit/invoice-type',
				'label'    => __( 'Invoice type', 'dukkankit' ),
				'location' => 'order',
				'type'     => 'select',
				'options'  => array(
					array(
						'value' => InvoiceIdentity::INDIVIDUAL,
						'label' => __( 'Individual', 'dukkankit' ),
					),
					array(
						'value' => InvoiceIdentity::CORPORATE,
						'label' => __( 'Corporate', 'dukkankit' ),
					),
				),
				'required' => $this->identity_is_required() ? $this->block_country_condition( true ) : false,
				'hidden'   => $this->block_country_condition( false ),
			)
		);
		$this->register_block_text( 'tckn', __( 'Turkish identification number (TCKN)', 'dukkankit' ), InvoiceIdentity::INDIVIDUAL );
		$this->register_block_text( 'vkn', __( 'Tax identification number (VKN)', 'dukkankit' ), InvoiceIdentity::CORPORATE );
		$this->register_block_text( 'tax-office', __( 'Tax office', 'dukkankit' ), InvoiceIdentity::CORPORATE );
	}

	private function register_block_text( string $id, string $label, string $type ): void {
		woocommerce_register_additional_checkout_field(
			array(
				'id'                => 'woocommerce-turkiye-toolkit/' . $id,
				'label'             => $label,
				'location'          => 'order',
				'type'              => 'text',
				'required'          => $this->identity_is_required() ? $this->block_visible_condition( $type ) : false,
				'hidden'            => $this->block_hidden_condition( $type ),
				'sanitize_callback' => fn( $value ) => 'tax-office' === $id ? InvoiceIdentity::normalize_tax_office( sanitize_text_field( $value ) ) : preg_replace( '/\s+/', '', $value ),
				'validate_callback' => fn( $value ) => $this->validate_block_value( $value, $id ),
			)
		);
	}

	public function validate_block_value( string $value, string $id ): ?\WP_Error {
		if ( '' === $value ) {
			return null; }
		$valid = match ( $id ) {
			'tckn' => InvoiceIdentity::is_valid_tckn( $value ), 'vkn' => InvoiceIdentity::is_valid_vkn( $value ), default => InvoiceIdentity::is_valid_tax_office( $value ) };
		if ( $valid ) {
			return null; }
		$this->log_validation_failure( str_replace( '-', '_', $id ) );
		return new \WP_Error( 'dukkankit_invalid_' . $id, __( 'Enter valid invoice identity information.', 'dukkankit' ) );
	}

	/** @return array<string, mixed> */
	private function block_visible_condition( string $type ): array {
		return array(
			'type'  => 'object',
			'allOf' => array(
				$this->block_country_condition( true ),
				$this->block_type_condition( $type, true ),
			),
		);
	}

	/** @return array<string, mixed> */
	private function block_hidden_condition( string $type ): array {
		return array(
			'type'  => 'object',
			'anyOf' => array(
				$this->block_country_condition( false ),
				$this->block_type_condition( $type, false ),
			),
		);
	}

	/** @return array<string, mixed> */
	private function block_country_condition( bool $is_turkey ): array {
		$condition = array(
			'type'       => 'object',
			'properties' => array(
				'customer' => array(
					'type'       => 'object',
					'properties' => array(
						'billing_address' => array(
							'type'       => 'object',
							'properties' => array( 'country' => array( 'const' => 'TR' ) ),
							'required'   => array( 'country' ),
						),
					),
					'required'   => array( 'billing_address' ),
				),
			),
			'required'   => array( 'customer' ),
		);
		return $is_turkey ? $condition : array( 'not' => $condition );
	}

	/** @return array<string, mixed> */
	private function block_type_condition( string $type, bool $matches ): array {
		$condition = array(
			'type'       => 'object',
			'properties' => array(
				'checkout' => array(
					'type'       => 'object',
					'properties' => array(
						'additional_fields' => array(
							'type'       => 'object',
							'properties' => array( 'woocommerce-turkiye-toolkit/invoice-type' => array( 'const' => $type ) ),
							'required'   => array( 'woocommerce-turkiye-toolkit/invoice-type' ),
						),
					),
					'required'   => array( 'additional_fields' ),
				),
			),
			'required'   => array( 'checkout' ),
		);
		return $matches ? $condition : array( 'not' => $condition );
	}

	private function log_validation_failure( string $field ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->notice(
				'invoice_identity.validation_failed',
				array(
					'source'    => 'dukkankit',
					'component' => 'invoice_identity',
					'field'     => $field,
				)
			);
		}
	}
}
