<?php
/** WooCommerce shipping method, used by classic and block checkout. */

namespace Brasa\CotacaoMelhorEnvio;

defined( 'ABSPATH' ) || exit;

final class Metodo extends \WC_Shipping_Method {
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'brasa_cotacao_me';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Brasa Cotação Melhor Envio', 'brasa-cotacao-de-frete-para-melhor-envio' );
		$this->method_description = __( 'Mostra os preços e prazos da sua conta Melhor Envio.', 'brasa-cotacao-de-frete-para-melhor-envio' );
		$this->supports           = [ 'shipping-zones', 'instance-settings', 'instance-settings-modal' ];
		$this->init();
	}

	public static function registrar( array $methods ): array {
		$methods['brasa_cotacao_me'] = self::class;
		return $methods;
	}

	public function init(): void {
		$this->instance_form_fields = [
			'enabled'         => [ 'title' => __( 'Ativar', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'checkbox', 'label' => __( 'Habilitar cotação do Melhor Envio', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'default' => 'yes' ],
			'title'           => [ 'title' => __( 'Prefixo do nome (opcional)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'text', 'default' => '', 'description' => __( 'Se preenchido, aparece antes da transportadora e do serviço.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'origin'          => [ 'title' => __( 'CEP de origem', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'text', 'description' => __( 'CEP de onde saem os pedidos, com 8 dígitos.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'token'           => [ 'title' => __( 'Token pessoal do Melhor Envio', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'brasa_segredo', 'description' => __( 'Crie um token com a permissão shipping-calculate. Ele fica salvo nas configurações de frete desta loja.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'services'        => [ 'title' => __( 'Serviços (opcional)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'multiselect', 'class' => 'wc-enhanced-select', 'options' => [], 'description' => __( 'Escolha as transportadoras e os serviços que aparecem no checkout. Em branco, entram todos os que a sua conta oferece para o CEP.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'extra_days'      => [ 'title' => __( 'Dias de preparo', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '0', 'custom_attributes' => [ 'min' => '0', 'step' => '1' ], 'description' => __( 'Dias úteis que a loja leva para separar e postar. Somam ao prazo da transportadora no carrinho e na página do produto.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'receipt'         => [ 'title' => __( 'Aviso de recebimento', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'checkbox', 'label' => __( 'Somar o aviso de recebimento ao frete', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'default' => 'no', 'description' => __( 'Marque se você compra as etiquetas com aviso de recebimento. O Melhor Envio cobra a mais nos Correios e na Jadlog.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'own_hand'        => [ 'title' => __( 'Mão própria', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'checkbox', 'label' => __( 'Somar a mão própria ao frete', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'default' => 'no', 'description' => __( 'Marque se você compra as etiquetas com mão própria (entrega só ao destinatário). O Melhor Envio cobra a mais nos Correios.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'extra_percent'   => [ 'title' => __( 'Acréscimo no frete (%)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '0', 'custom_attributes' => [ 'min' => '-100', 'step' => '0.01' ], 'description' => __( 'Percentual somado ao valor de cada opção do Melhor Envio. Use um número negativo para dar desconto.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'extra_fee'       => [ 'title' => __( 'Acréscimo no frete (R$)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'price', 'default' => '0', 'description' => __( 'Valor fixo somado a cada opção depois do percentual, por exemplo a embalagem. Um valor negativo dá desconto; o frete nunca fica abaixo de zero.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'default_weight'  => [ 'title' => __( 'Peso padrão (kg)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '1', 'custom_attributes' => [ 'min' => '0.01', 'step' => '0.01' ], 'description' => __( 'Usado quando o produto não tem peso cadastrado.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'default_length'  => [ 'title' => __( 'Comprimento padrão (cm)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '16', 'custom_attributes' => [ 'min' => '1', 'step' => '0.1' ], 'description' => __( 'Usado quando o produto não tem comprimento cadastrado.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'default_width'   => [ 'title' => __( 'Largura padrão (cm)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '16', 'custom_attributes' => [ 'min' => '1', 'step' => '0.1' ], 'description' => __( 'Usado quando o produto não tem largura cadastrada.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'default_height'  => [ 'title' => __( 'Altura padrão (cm)', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'type' => 'number', 'default' => '16', 'custom_attributes' => [ 'min' => '1', 'step' => '0.1' ], 'description' => __( 'Usado quando o produto não tem altura cadastrada.', 'brasa-cotacao-de-frete-para-melhor-envio' ), 'desc_tip' => true ],
			'regras_de_frete' => [
				'title'       => __( 'Precisa de regras por serviço ou estado?', 'brasa-cotacao-de-frete-para-melhor-envio' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: URL of the separate paid shipping rules plugin. */
					__( 'O ajuste geral de preço acima já é gratuito. Para ajustar ou ocultar opções por serviço ou estado no carrinho e no checkout, use o complemento separado. A calculadora na página do produto continua sem os ajustes do Pro. <a href="%s" target="_blank" rel="noopener noreferrer">Conhecer o Regras de Frete (pago)</a>.', 'brasa-cotacao-de-frete-para-melhor-envio' ),
					esc_url( 'https://www.designmaster.com.br/plugins/regras-de-frete/?utm_source=brasa-cotacao-melhor-envio&utm_medium=plugin&utm_campaign=gratis-para-pro&utm_content=ajustes' )
				),
			],
		];
		$this->init_instance_settings();
		// 0.1.0 saved the services as "1,2" typed by hand.
		if ( is_string( $this->instance_settings['services'] ?? null ) ) {
			$this->instance_settings['services'] = array_values( array_filter( array_map( 'trim', explode( ',', $this->instance_settings['services'] ) ) ) );
		}
		if ( is_admin() ) { // The checkout never needs the list, so only settings screens fetch it.
			$options = Cotacao::servicos();
			foreach ( (array) ( $this->instance_settings['services'] ?? [] ) as $id ) {
				/* translators: %s: Melhor Envio service ID. */
				$options[ (string) $id ] = $options[ (string) $id ] ?? sprintf( __( 'Serviço %s', 'brasa-cotacao-de-frete-para-melhor-envio' ), $id );
			}
			$this->instance_form_fields['services']['options'] = $options;
		}
		$this->title   = '' !== trim( (string) $this->get_option( 'title' ) ) ? $this->get_option( 'title' ) : $this->method_title; // The zone list shows a blank row otherwise.
		$this->enabled = $this->get_option( 'enabled', 'yes' );
		add_action(
			'woocommerce_update_options_shipping_' . $this->id . '_' . $this->instance_id,
			function (): void {
				$this->process_admin_options();
			}
		);
	}

	/**
	 * Token field: write-only, the stored token never goes back to the browser.
	 *
	 * @param string              $key  Field key.
	 * @param array<string,mixed> $data Field definition.
	 */
	public function generate_brasa_segredo_html( $key, $data ): string {
		$guardado = '' !== (string) $this->get_option( $key );
		return sprintf(
			'<tr valign="top"><th scope="row" class="titledesc"><label for="%1$s">%2$s</label></th><td class="forminp"><input id="%1$s" name="%1$s" type="password" value="" class="input-text regular-input" placeholder="%3$s" autocomplete="new-password"><p class="description">%4$s</p></td></tr>',
			esc_attr( $this->get_field_key( $key ) ),
			esc_html( (string) $data['title'] ),
			esc_attr( $guardado ? __( 'Guardado. Digite de novo só para trocar.', 'brasa-cotacao-de-frete-para-melhor-envio' ) : '' ),
			esc_html( (string) ( $data['description'] ?? '' ) )
		);
	}

	/**
	 * A blank token field keeps the stored token.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 */
	public function validate_brasa_segredo_field( $key, $value ): string {
		$texto = trim( wp_unslash( (string) $value ) );
		return '' === $texto ? (string) $this->get_option( $key ) : sanitize_text_field( $texto );
	}

	public function process_admin_options() {
		delete_option( Cotacao::RECUSADO );
		$saved = parent::process_admin_options();
		if ( 'yes' === $this->get_option( 'enabled', 'yes' ) ) {
			$erro = Cotacao::testar( (array) $this->instance_settings );
			if ( '' !== $erro ) {
				$this->add_error( $erro ); // WooCommerce shows it above the zone's methods after the modal saves.
			}
		}
		return $saved;
	}

	/** @param array<string,mixed> $package */
	public function calculate_shipping( $package = [] ): void {
		if ( 'yes' !== $this->enabled ) {
			return;
		}
		$result = Cotacao::request( (array) $this->instance_settings, $package );
		if ( is_wp_error( $result ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( $result->get_error_message(), [ 'source' => 'brasa-cotacao-melhor-envio' ] );
			}
			return;
		}
		foreach ( Cotacao::rates( $result, absint( $this->get_option( 'extra_days', 0 ) ), (float) wc_format_decimal( $this->get_option( 'extra_fee', 0 ) ), (float) wc_format_decimal( $this->get_option( 'extra_percent', 0 ) ) ) as $rate ) {
			$prefix = trim( sanitize_text_field( (string) $this->get_option( 'title' ) ) );
			$this->add_rate( [
				'id'        => 'brasa_me_' . $rate['service_id'],
				'label'     => '' === $prefix ? $rate['label'] : $prefix . ' - ' . $rate['label'],
				'cost'      => $rate['cost'],
				'meta_data' => [ 'me_service_id' => $rate['service_id'], 'me_delivery_time' => $rate['days'] ],
			] );
		}
	}
}
