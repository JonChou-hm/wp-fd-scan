<?php
/**
 * CepCerto Base Shipping Method Class.
 *
 * Abstract base class for CepCerto shipping methods.
 *
 * @package CepCerto
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( class_exists( 'WC_Shipping_Method' ) ) {
	/**
	 * Base Shipping Method Class.
	 *
	 * @since 1.0.0
	 */
	abstract class CEPCERTO_Shipping extends WC_Shipping_Method {
		/**
		 * Quotes already requested during the current WooCommerce calculation.
		 *
		 * WooCommerce invokes each shipping method separately. Because the
		 * CepCerto endpoint returns every service in one response, sharing the
		 * response prevents five identical remote requests on cart/checkout.
		 *
		 * @since 1.0.9
		 * @var array<string, array|WP_Error>
		 */
		protected static $quote_cache = array();

		/**
		 * Shipping service identifier.
		 *
		 * @since 1.0.0
		 * @var string
		 */
		public $service = '';

		/**
		 * Shipping method title.
		 *
		 * @since 1.0.0
		 * @var string
		 */
		public $title = '';

		/**
		 * Additional delivery days.
		 *
		 * @since 1.0.0
		 * @var int
		 */
		public $additional_time = 0;

		/**
		 * Additional tax amount.
		 *
		 * @since 1.0.0
		 * @var float
		 */
		public $additional_tax = 0;

		/**
		 * Percentage tax.
		 *
		 * @since 1.0.0
		 * @var float
		 */
		public $percent_tax = 0;

		/**
		 * Constructor.
		 *
		 * @since 1.0.0
		 * @param int $instance_id Shipping instance ID.
		 */
		public function __construct( $instance_id = 0 ) {
			$this->instance_id = absint( $instance_id );

			$this->init_form_fields();
			$this->init_settings();

			$this->enabled         = $this->get_option( 'enabled' );
			$this->title           = $this->get_option( 'title', $this->method_title );
			$this->additional_tax  = $this->get_option( 'additional_tax', '0' );
			$this->percent_tax     = $this->get_option( 'percent_tax', '0' );
			$this->additional_time = $this->get_option( 'additional_time', '0' );

			$this->supports = array(
				'shipping-zones',
				'instance-settings',
				'instance-settings-modal',
			);

			add_action(
				'woocommerce_update_options_shipping_' . $this->id,
				array( $this, 'process_admin_options' )
			);
		}

		/**
		 * Initialize form fields.
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public function init_form_fields() {
			$this->instance_form_fields = array(
				'enabled'         => array(
					'title'   => __( 'Ativar', 'cepcerto' ),
					'type'    => 'checkbox',
					'label'   => __( 'Ativar este método de envio', 'cepcerto' ),
					'default' => 'yes',
				),
				'title'           => array(
					'title'   => __( 'Título', 'cepcerto' ),
					'type'    => 'text',
					'default' => $this->method_title,
				),
				'additional_tax'  => array(
					'title'       => __( 'Taxa adicional', 'cepcerto' ),
					'type'        => 'text',
					'description' => __( 'Valor adicional sobre o valor do frete cobrado ao cliente final', 'cepcerto' ),
					'desc_tip'    => true,
					'default'     => '0',
					'placeholder' => '0',
				),
				'percent_tax'     => array(
					'title'       => __( 'Percentual de Taxa adicional', 'cepcerto' ),
					'type'        => 'text',
					'description' => __( 'Adiciona um percentual sobre o valor do frete cobrado ao cliente final', 'cepcerto' ),
					'desc_tip'    => true,
					'default'     => '0',
					'placeholder' => '0',
				),
				'additional_time' => array(
					'title'       => __( 'Dias extras', 'cepcerto' ),
					'type'        => 'text',
					'description' => __( 'Adicional de dias no prazo final do frete', 'cepcerto' ),
					'desc_tip'    => true,
					'default'     => '0',
					'placeholder' => '0',
				),
			);
		}

		/**
		 * Calculate shipping cost.
		 *
		 * @since 1.0.0
		 * @param array $package Package information.
		 * @return void
		 */
		public function calculate_shipping( $package = array() ) {
			if ( ! cepcerto_sender_setup_complete() ) {
				return;
			}

			$enabled_carriers = cepcerto_get_option( 'cepcerto_enabled_carriers', array( 'correios', 'jadlog', 'loggi' ) );
			$enabled_carriers = is_array( $enabled_carriers ) ? $enabled_carriers : array( 'correios', 'jadlog', 'loggi' );
			$carrier = false !== strpos( $this->id, 'jadlog' ) ? 'jadlog' : ( false !== strpos( $this->id, 'loggi' ) ? 'loggi' : 'correios' );
			if ( ! in_array( $carrier, $enabled_carriers, true ) ) {
				return;
			}

			$destination_cep = isset( $package['destination']['postcode'] )
				? preg_replace( '/\D+/', '', (string) $package['destination']['postcode'] )
				: '';

			if ( 8 !== strlen( $destination_cep ) ) {
				return;
			}

			$origin_cep = preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_origin_cep', '' ) );
			if ( 8 !== strlen( $origin_cep ) ) {
				return;
			}

			$dimensions = $this->get_package_dimensions();
			if ( empty( $dimensions ) ) {
				return;
			}

			$token = cepcerto_get_option( 'cepcerto_token_cliente_postagem', '' );
			if ( empty( $token ) ) {
				$this->log_error( 'Token de cliente postagem não configurado.' );
				return;
			}

			$cart_total      = WC()->cart ? (float) WC()->cart->get_cart_contents_total() : 0;
			$valor_encomenda = max( 50, min( 35000, $cart_total ) );

			$result = $this->get_shared_quote(
				$token,
				$origin_cep,
				$destination_cep,
				$dimensions['weight'],
				$dimensions['height'],
				$dimensions['width'],
				$dimensions['length'],
				$valor_encomenda
			);

			if ( is_wp_error( $result ) ) {
				$this->log_error( $result->get_error_message(), array( 'code' => $result->get_error_code() ) );
				return;
			}

			$rate = $this->build_rate_from_response( $result );
			if ( ! $rate ) {
				$this->log_error(
					'Resposta da cotação não contém dados para o serviço.',
					array(
						'service'  => $this->service,
						'response' => $result,
					)
				);
				return;
			}

			$this->add_rate( $rate );
		}

		/**
		 * Return the shared quote for a package during the current request.
		 *
		 * @since 1.0.9
		 * @param string $token           Installation token.
		 * @param string $origin_cep      Origin postcode.
		 * @param string $destination_cep Destination postcode.
		 * @param float  $weight          Weight in kilograms.
		 * @param float  $height          Height in centimetres.
		 * @param float  $width           Width in centimetres.
		 * @param float  $length          Length in centimetres.
		 * @param float  $declared_value  Declared value.
		 * @return array|WP_Error
		 */
		protected function get_shared_quote( $token, $origin_cep, $destination_cep, $weight, $height, $width, $length, $declared_value ) {
			$arguments = array(
				'token'           => (string) $token,
				'origin'          => (string) $origin_cep,
				'destination'     => (string) $destination_cep,
				'weight'          => (float) $weight,
				'height'          => (float) $height,
				'width'           => (float) $width,
				'length'          => (float) $length,
				'declared_value'  => (float) $declared_value,
			);
			$cache_key = hash( 'sha256', wp_json_encode( $arguments ) );

			if ( ! array_key_exists( $cache_key, self::$quote_cache ) ) {
				$api = new CEPCERTO_Api();
				self::$quote_cache[ $cache_key ] = $api->quote_frete(
					$token,
					$origin_cep,
					$destination_cep,
					$weight,
					$height,
					$width,
					$length,
					$declared_value
				);
			}

			return self::$quote_cache[ $cache_key ];
		}

		/**
		 * Build shipping rate from API response.
		 *
		 * @since 1.0.0
		 * @param array $data API response data.
		 * @return array|false Shipping rate or false on failure.
		 */
		protected function build_rate_from_response( $data ) {
			$service = strtoupper( (string) $this->service );
			$parser  = new \CepCerto\Domain\Shipping\ShippingRateParser();
			$parsed  = $parser->parse( $data, $service );

			if ( ! $parsed ) {
				return false;
			}

			$price = $parsed->price();
			$days  = $parsed->delivery_days();

			$additional_tax = $this->to_float( $this->additional_tax );
			$percent_tax    = $this->to_float( $this->percent_tax );
			$extra_days     = (int) $this->additional_time;

			$cost = $price + $additional_tax;
			if ( 0 !== $percent_tax ) {
				$cost += ( $price * ( $percent_tax / 100 ) );
			}

			$label = preg_replace( '/^\s*CepCerto\s*[-–—]\s*/iu', '', (string) $this->title );
			if ( ! empty( $days ) ) {
				$total_days = $days + $extra_days;
				/* translators: %d: number of days */
				$label .= sprintf( _n( ' (%d dia)', ' (%d dias)', $total_days, 'cepcerto' ), $total_days );
			}

			return array(
				'id'        => $this->instance_id,
				'label'     => $label,
				'cost'      => max( 0, $cost ),
				'calc_tax'  => 'per_item',
				'meta_data' => array(
					'service' => $service,
					'days'    => isset( $days ) ? (int) $days : null,
					'price'   => $price,
				),
			);
		}

		/**
		 * Get configured package dimensions and weight.
		 *
		 * @since 1.0.0
		 * @return array|false Package dimensions or false on failure.
		 */
		protected function get_package_dimensions() {

			$default = $this->get_default_dimensions();

			$weight = $this->convert_weight_to_kg( $default['weight'] );
			$width  = $this->convert_dimension_to_cm( $default['width'] );
			$height = $this->convert_dimension_to_cm( $default['height'] );
			$length = $this->convert_dimension_to_cm( $default['length'] );
			if ( $weight <= 0 || $width <= 0 || $height <= 0 || $length <= 0 ) {
				return false;
			}

			return array(
				'weight' => $this->format_number( $weight ),
				'width'  => $this->format_number( $width ),
				'height' => $this->format_number( $height ),
				'length' => $this->format_number( $length ),
			);
		}

		/**
		 * Get default dimensions from settings.
		 *
		 * @since 1.0.0
		 * @return array Default dimensions.
		 */
		protected function get_default_dimensions() {
			return array(
				'width'  => $this->to_float( cepcerto_get_option( 'cepcerto_default_width', 15.2 ) ),
				'height' => $this->to_float( cepcerto_get_option( 'cepcerto_default_height', 10.5 ) ),
				'length' => $this->to_float( cepcerto_get_option( 'cepcerto_default_length', 20.0 ) ),
				'weight' => $this->to_float( cepcerto_get_option( 'cepcerto_default_weight', 1 ) ),
			);
		}
		/**
		 * Convert dimension to centimeters.
		 *
		 * @since 1.0.0
		 * @param float $value Dimension value.
		 * @return float Converted value in cm.
		 */
		protected function convert_dimension_to_cm( $value ) {
			$converter = new \CepCerto\Domain\Package\MeasurementConverter();
			return $converter->dimension_to_centimeters( $value, get_option( 'woocommerce_dimension_unit', 'cm' ) );
		}

		/**
		 * Convert weight to kilograms.
		 *
		 * @since 1.0.0
		 * @param float $value Weight value.
		 * @return float Converted value in kg.
		 */
		protected function convert_weight_to_kg( $value ) {
			$converter = new \CepCerto\Domain\Package\MeasurementConverter();
			return $converter->weight_to_kilograms( $value, get_option( 'woocommerce_weight_unit', 'kg' ) );
		}

		/**
		 * Format number for API request.
		 *
		 * @since 1.0.0
		 * @param float $value Value to format.
		 * @return string Formatted number.
		 */
		protected function format_number( $value ) {
			$converter = new \CepCerto\Domain\Package\MeasurementConverter();
			return $converter->format( $value );
		}

		/**
		 * Convert value to float.
		 *
		 * @since 1.0.0
		 * @param mixed $value Value to convert.
		 * @return float Converted value.
		 */
		protected function to_float( $value ) {
			$converter = new \CepCerto\Domain\Package\MeasurementConverter();
			return $converter->decimal( $value );
		}

		/**
		 * Log an error message.
		 *
		 * @since 1.0.0
		 * @param string $message Error message.
		 * @param array  $context Additional context. Default empty array.
		 * @return void
		 */
		protected function log_error( $message, $context = array() ) {
			if ( ! class_exists( 'WC_Logger' ) ) {
				return;
			}

			$logger = wc_get_logger();
			$logger->error( $message, array_merge( array( 'source' => 'cepcerto' ), (array) $context ) );
		}
	}
}
