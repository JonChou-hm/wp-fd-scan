<?php
/**
 * Field definitions.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for the product safety fields.
 */
final class PSIGPSR_Fields {

	/**
	 * Meta key prefix.
	 */
	const META_PREFIX = '_psigpsr_';

	/**
	 * Option key prefix for store-wide defaults.
	 */
	const OPTION_PREFIX = 'psigpsr_default_';

	/**
	 * Return the field definitions.
	 *
	 * Types: text, textarea, email_or_url, url. The optional display_label is the
	 * shorter label shown to shoppers inside its group; label is used when it is missing.
	 *
	 * @return array<string, array{label: string, display_label?: string, type: string, group: string, description: string}>
	 */
	public static function get_fields() {
		$fields = array(
			'manufacturer_name'    => array(
				'label'         => __( 'Manufacturer name', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Name', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'text',
				'group'         => 'manufacturer',
				'description'   => __( 'Registered trade name or trade mark of the manufacturer.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'manufacturer_address' => array(
				'label'         => __( 'Manufacturer postal address', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Postal address', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'textarea',
				'group'         => 'manufacturer',
				'description'   => __( 'Postal address of the manufacturer.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'manufacturer_contact' => array(
				'label'         => __( 'Manufacturer electronic contact', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Electronic contact', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'email_or_url',
				'group'         => 'manufacturer',
				'description'   => __( 'Email address or website where the manufacturer can be contacted.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'rp_name'              => array(
				'label'         => __( 'EU responsible person name', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Name', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'text',
				'group'         => 'responsible_person',
				'description'   => __( 'Economic operator established in the EU who is responsible for the product, when the manufacturer is outside the EU.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'rp_address'           => array(
				'label'         => __( 'EU responsible person postal address', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Postal address', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'textarea',
				'group'         => 'responsible_person',
				'description'   => __( 'Postal address of the EU responsible person.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'rp_contact'           => array(
				'label'         => __( 'EU responsible person electronic contact', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Electronic contact', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'email_or_url',
				'group'         => 'responsible_person',
				'description'   => __( 'Email address or website of the EU responsible person.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'product_identifier'   => array(
				'label'         => __( 'Product identifier', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Product identifier', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'text',
				'group'         => 'product',
				'description'   => __( 'Type, batch, model or serial number that identifies the product.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'warnings'             => array(
				'label'         => __( 'Warnings and safety information', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Warnings and safety information', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'textarea',
				'group'         => 'product',
				'description'   => __( 'Warnings or safety information to show to customers, in a language they can easily understand.', 'sim0-product-safety-info-for-woocommerce' ),
			),
			'safety_document_url'  => array(
				'label'         => __( 'Safety instructions or document URL', 'sim0-product-safety-info-for-woocommerce' ),
				'display_label' => __( 'Safety instructions', 'sim0-product-safety-info-for-woocommerce' ),
				'type'          => 'url',
				'group'         => 'product',
				'description'   => __( 'Link to a manual, safety sheet or instructions (for example a PDF in your media library).', 'sim0-product-safety-info-for-woocommerce' ),
			),
		);

		/**
		 * Filter the product safety field definitions.
		 *
		 * @since 1.0.0
		 *
		 * @param array $fields Field definitions keyed by field id.
		 */
		return apply_filters( 'psigpsr_fields', $fields );
	}

	/**
	 * Group labels, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function get_groups() {
		return array(
			'manufacturer'       => __( 'Manufacturer', 'sim0-product-safety-info-for-woocommerce' ),
			'responsible_person' => __( 'EU responsible person', 'sim0-product-safety-info-for-woocommerce' ),
			'product'            => __( 'Product identification and safety', 'sim0-product-safety-info-for-woocommerce' ),
		);
	}

	/**
	 * Fields that may carry a store-wide default.
	 *
	 * @return string[]
	 */
	public static function get_defaultable_keys() {
		return array( 'manufacturer_name', 'manufacturer_address', 'manufacturer_contact', 'rp_name', 'rp_address', 'rp_contact', 'warnings' );
	}

	/**
	 * Sanitize a raw value for a field.
	 *
	 * @param string $key   Field id.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public static function sanitize( $key, $value ) {
		$fields = self::get_fields();
		if ( ! isset( $fields[ $key ] ) || ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );

		switch ( $fields[ $key ]['type'] ) {
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'url':
				return esc_url_raw( $value, array( 'http', 'https' ) );
			case 'email_or_url':
				if ( is_email( $value ) ) {
					return sanitize_email( $value );
				}
				if ( preg_match( '#^https?://#i', $value ) ) {
					return esc_url_raw( $value, array( 'http', 'https' ) );
				}
				return sanitize_text_field( $value );
			default:
				return sanitize_text_field( $value );
		}
	}
}
