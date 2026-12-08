<?php
/**
 * CepCerto Frontend Class.
 *
 * Handles frontend shipping calculator functionality.
 *
 * @package CepCerto
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Frontend Class.
 *
 * @since 1.0.0
 */
class CEPCERTO_Frontend {

	/**
	 * AJAX action for shipping calculator.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const AJAX_ACTION = 'cepcerto_calculate_product_shipping';
	const CART_LOOKUP_ACTION = 'cepcerto_cart_lookup_shipping';
	const CART_UPDATE_ACTION = 'cepcerto_cart_update_shipping';
	const STORE_API_NAMESPACE = 'cepcerto';

	/**
	 * Initialize frontend features.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_calculator' ) );
		add_action( 'woocommerce_cart_totals_after_subtotal', array( $this, 'render_cart_shipping' ) );

		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_calculate' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'ajax_calculate' ) );
		add_action( 'wp_ajax_' . self::CART_LOOKUP_ACTION, array( $this, 'ajax_cart_lookup' ) );
		add_action( 'wp_ajax_nopriv_' . self::CART_LOOKUP_ACTION, array( $this, 'ajax_cart_lookup' ) );
		add_action( 'wp_ajax_' . self::CART_UPDATE_ACTION, array( $this, 'ajax_cart_update' ) );
		add_action( 'wp_ajax_nopriv_' . self::CART_UPDATE_ACTION, array( $this, 'ajax_cart_update' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_update_callback' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'persist_order_address_meta' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'persist_store_api_order_address_meta' ), 20, 2 );

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_store_api_update_callback();
		}
	}

	/** Register the cart refresh callback used by Checkout Blocks. */
	public function register_store_api_update_callback() {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::STORE_API_NAMESPACE,
				'callback'  => array( $this, 'store_api_refresh_cart' ),
			)
		);
	}

	/** Persist the resolved address and recalculate shipping in Checkout Blocks. */
	public function store_api_refresh_cart( $data ) {
		$data    = is_array( $data ) ? $data : array();
		$address = isset( $data['address'] ) && is_array( $data['address'] ) ? $data['address'] : array();
		$address = wp_parse_args(
			$address,
			array(
				'street'       => '',
				'neighborhood' => '',
				'number'       => '',
				'complement'   => '',
				'city'         => '',
				'state'        => '',
			)
		);
		$postcode = preg_replace( '/\D+/', '', (string) ( $data['postcode'] ?? '' ) );

		foreach ( $address as $key => $value ) {
			$address[ $key ] = sanitize_text_field( (string) $value );
		}
		$address['state'] = strtoupper( $address['state'] );

		if ( 8 === strlen( $postcode ) && '' !== $address['city'] && 2 === strlen( $address['state'] ) && WC()->customer ) {
			$this->save_cart_address( $postcode, $address );
		}

		$this->recalculate_cart();
	}

	/** Copy the extra Brazilian address fields from the cart into the order. */
	public function persist_order_address_meta( $order, $data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WooCommerce hook.
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$customer     = WC()->customer;
		$neighborhood = WC()->session ? (string) WC()->session->get( 'cepcerto_cart_neighborhood', '' ) : '';
		$number       = WC()->session ? (string) WC()->session->get( 'cepcerto_cart_number', '' ) : '';
		if ( '' === $neighborhood && $customer ) {
			$neighborhood = (string) $customer->get_meta( 'shipping_neighborhood' );
		}
		if ( '' === $number && $customer ) {
			$number = (string) $customer->get_meta( 'shipping_number' );
		}
		foreach ( array( 'shipping', 'billing' ) as $type ) {
			if ( '' !== $neighborhood ) {
				$order->update_meta_data( '_' . $type . '_neighborhood', sanitize_text_field( $neighborhood ) );
			}
			if ( '' !== $number ) {
				$order->update_meta_data( '_' . $type . '_number', sanitize_text_field( $number ) );
			}
		}
	}

	/** Store API equivalent of persist_order_address_meta(). */
	public function persist_store_api_order_address_meta( $order, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WooCommerce hook.
		$this->persist_order_address_meta( $order );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_assets() {
		$is_checkout_page = $this->is_checkout_page();

		if ( ( ! is_product() && ! is_cart() && ! $is_checkout_page ) || ! cepcerto_sender_setup_complete() ) {
			return;
		}

		$suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
		$style_path = CEPCERTO_PLUGIN_DIR . 'assets/product-calculator' . $suffix . '.css';
		$script_path = CEPCERTO_PLUGIN_DIR . 'assets/product-calculator' . $suffix . '.js';

		wp_register_style(
			'cepcerto-product',
			CEPCERTO_PLUGIN_URL . 'assets/product-calculator' . $suffix . '.css',
			array(),
			is_readable( $style_path ) ? (string) filemtime( $style_path ) : CEPCERTO_VERSION
		);

		if ( is_product() ) {
		wp_enqueue_style( 'cepcerto-product' );
		wp_register_script(
			'cepcerto-product',
			CEPCERTO_PLUGIN_URL . 'assets/product-calculator' . $suffix . '.js',
			array(),
			is_readable( $script_path ) ? (string) filemtime( $script_path ) : CEPCERTO_VERSION,
			true
		);
		wp_enqueue_script( 'cepcerto-product' );

		wp_localize_script(
			'cepcerto-product',
			'CepCertoCalculator',
			array(
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'action'           => self::AJAX_ACTION,
				'nonce'            => wp_create_nonce( 'cepcerto_nonce' ),
				'carrierAssetsUrl' => CEPCERTO_PLUGIN_URL . 'assets/carriers/',
			)
		);

		wp_localize_script(
			'cepcerto-product',
			'cepcerto_ajax',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'action'   => self::AJAX_ACTION,
				'nonce'    => wp_create_nonce( 'cepcerto_nonce' ),
			)
		);
		}

		if ( is_cart() ) {
			wp_enqueue_style( 'cepcerto-product' );
			wp_enqueue_style(
				'cepcerto-cart',
				CEPCERTO_PLUGIN_URL . 'assets/cart-calculator' . $suffix . '.css',
				array( 'cepcerto-product' ),
				CEPCERTO_VERSION
			);
			wp_enqueue_script(
				'cepcerto-cart',
				CEPCERTO_PLUGIN_URL . 'assets/cart-calculator' . $suffix . '.js',
				array( 'jquery' ),
				CEPCERTO_VERSION,
				true
			);
			wp_localize_script(
				'cepcerto-cart',
				'CepCertoCart',
				array(
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'lookupAction'     => self::CART_LOOKUP_ACTION,
					'updateAction'     => self::CART_UPDATE_ACTION,
					'nonce'            => wp_create_nonce( 'cepcerto_cart_shipping' ),
					'carrierAssetsUrl' => CEPCERTO_PLUGIN_URL . 'assets/carriers/',
				)
			);
		}

		if ( $is_checkout_page && ! is_wc_endpoint_url( 'order-received' ) ) {
			$checkout_style_path  = CEPCERTO_PLUGIN_DIR . 'assets/checkout' . $suffix . '.css';
			$checkout_script_path = CEPCERTO_PLUGIN_DIR . 'assets/checkout' . $suffix . '.js';
			wp_enqueue_style(
				'cepcerto-checkout',
				CEPCERTO_PLUGIN_URL . 'assets/checkout' . $suffix . '.css',
				array(),
				is_readable( $checkout_style_path ) ? (string) filemtime( $checkout_style_path ) : CEPCERTO_VERSION
			);
			wp_enqueue_script(
				'cepcerto-checkout',
				CEPCERTO_PLUGIN_URL . 'assets/checkout' . $suffix . '.js',
				array( 'wp-data', 'wp-api-fetch' ),
				is_readable( $checkout_script_path ) ? (string) filemtime( $checkout_script_path ) : CEPCERTO_VERSION,
				true
			);
			wp_localize_script(
				'cepcerto-checkout',
				'CepCertoCheckout',
				array(
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'lookupAction'     => self::CART_LOOKUP_ACTION,
					'nonce'            => wp_create_nonce( 'cepcerto_cart_shipping' ),
					'storeApiNonce'    => wp_create_nonce( 'wc_store_api' ),
					'carrierAssetsUrl' => CEPCERTO_PLUGIN_URL . 'assets/carriers/',
					'logoUrl'          => CEPCERTO_PLUGIN_URL . 'assets/logo-cepcerto.svg',
					'calculateLabel'   => __( 'Calcular frete', 'cepcerto' ),
					'calculatingLabel' => __( 'Calculando…', 'cepcerto' ),
					'invalidPostcode'  => __( 'Informe um CEP válido.', 'cepcerto' ),
					'lookupError'      => __( 'Não foi possível consultar o CEP. Tente novamente.', 'cepcerto' ),
					'lookupSuccess'    => __( 'Endereço preenchido. Escolha a entrega abaixo.', 'cepcerto' ),
					'cartUpdateNamespace' => self::STORE_API_NAMESPACE,
				)
			);
		}
	}

	/**
	 * Detect Checkout Blocks even when WooCommerce has not assigned the page
	 * as its canonical checkout page.
	 *
	 * @return bool
	 */
	private function is_checkout_page() {
		if ( is_checkout() ) {
			return true;
		}

		$post = get_post();

		return $post instanceof WP_Post && has_block( 'woocommerce/checkout', $post );
	}

	/** Render the compact CepCerto shipping flow inside classic cart totals. */
	public function render_cart_shipping() {
		if ( ! is_cart() || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return;
		}

		$customer = WC()->customer;
		$postcode = $customer ? preg_replace( '/\D+/', '', (string) $customer->get_shipping_postcode() ) : '';
		$address  = $this->cart_address();
		$ready    = 8 === strlen( $postcode ) && '' !== $address['city'] && '' !== $address['state'];
		?>
		<tr class="cepcerto-cart-shipping-row">
			<td colspan="2">
				<div id="cepcerto-cart-shipping" class="cepcerto-cart-shipping">
					<div class="cepcerto-cart-shipping__header">
						<span class="cepcerto-calculator__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></span>
						<strong><?php esc_html_e( 'Calcular frete e prazo', 'cepcerto' ); ?></strong>
					</div>
					<div class="cepcerto-cart-shipping__cep">
						<input id="cepcerto-cart-postcode" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="9" placeholder="00000-000" value="<?php echo esc_attr( $this->mask_postcode( $postcode ) ); ?>">
						<button id="cepcerto-cart-calculate" type="button"><?php esc_html_e( 'Calcular', 'cepcerto' ); ?></button>
					</div>
					<div id="cepcerto-cart-feedback" class="cepcerto-cart-shipping__feedback" aria-live="polite"></div>
					<div id="cepcerto-cart-address" class="cepcerto-cart-address<?php echo $ready ? '' : ' is-hidden'; ?>">
						<div class="cepcerto-cart-address__wide"><label for="cepcerto-cart-street">Logradouro</label><input id="cepcerto-cart-street" value="<?php echo esc_attr( $address['street'] ); ?>"></div>
						<div><label for="cepcerto-cart-neighborhood">Bairro</label><input id="cepcerto-cart-neighborhood" value="<?php echo esc_attr( $address['neighborhood'] ); ?>"></div>
						<div><label for="cepcerto-cart-number">Número</label><input id="cepcerto-cart-number" value="<?php echo esc_attr( $address['number'] ); ?>"></div>
						<div><label for="cepcerto-cart-complement">Complemento</label><input id="cepcerto-cart-complement" value="<?php echo esc_attr( $address['complement'] ); ?>"></div>
						<div class="cepcerto-cart-address__city"><label for="cepcerto-cart-city">Cidade</label><input id="cepcerto-cart-city" value="<?php echo esc_attr( $address['city'] ); ?>" readonly aria-readonly="true"></div>
						<div class="cepcerto-cart-address__state"><label for="cepcerto-cart-state">UF</label><input id="cepcerto-cart-state" value="<?php echo esc_attr( $address['state'] ); ?>" readonly aria-readonly="true"></div>
						<button id="cepcerto-cart-update-address" type="button"><?php esc_html_e( 'Atualizar frete', 'cepcerto' ); ?></button>
					</div>
					<div id="cepcerto-cart-rates" class="cepcerto-result"><?php if ( $ready ) { echo $this->cart_rates_html(); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?></div>
				</div>
			</td>
		</tr>
		<?php
	}

	/** Resolve CEP, store its authoritative city/state and calculate cart rates. */
	public function ajax_cart_lookup() {
		$this->verify_cart_request();
		$postcode = isset( $_POST['postcode'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified immediately above.
		if ( 8 !== strlen( $postcode ) ) {
			wp_send_json_error( array( 'message' => __( 'Informe um CEP válido.', 'cepcerto' ) ), 422 );
		}

		$result = ( new CEPCERTO_Api() )->consultar_cep( $postcode );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $result->get_error_message() ) ), 422 );
		}
		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : $result;
		$address = array(
			'street'       => sanitize_text_field( (string) ( $data['logradouro'] ?? '' ) ),
			'neighborhood' => sanitize_text_field( (string) ( $data['bairro'] ?? '' ) ),
			'number'       => '',
			'complement'   => sanitize_text_field( (string) ( $data['complemento'] ?? '' ) ),
			'city'         => sanitize_text_field( (string) ( $data['localidade'] ?? $data['cidade'] ?? '' ) ),
			'state'        => strtoupper( sanitize_text_field( (string) ( $data['uf'] ?? '' ) ) ),
		);
		$this->save_cart_address( $postcode, $address );
		$this->recalculate_cart();
		wp_send_json_success( $this->cart_payload() );
	}

	/** Save editable address details or the selected WooCommerce rate without a page reload. */
	public function ajax_cart_update() {
		$this->verify_cart_request();
		$address = $this->cart_address();
		foreach ( array( 'street', 'neighborhood', 'number', 'complement' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified before the loop.
				$address[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified before the loop.
			}
		}
		$postcode = WC()->customer ? preg_replace( '/\D+/', '', (string) WC()->customer->get_shipping_postcode() ) : '';
		$this->save_cart_address( $postcode, $address );

		if ( isset( $_POST['rate_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified at method entry.
			$rate_id = sanitize_text_field( wp_unslash( $_POST['rate_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified at method entry.
			WC()->session->set( 'chosen_shipping_methods', array( $rate_id ) );
		}
		$this->recalculate_cart();
		wp_send_json_success( $this->cart_payload() );
	}

	private function verify_cart_request() {
		if ( false === check_ajax_referer( 'cepcerto_cart_shipping', 'nonce', false ) || ! WC()->cart || ! WC()->customer ) {
			wp_send_json_error( array( 'message' => __( 'Não foi possível atualizar o carrinho. Recarregue a página.', 'cepcerto' ) ), 400 );
		}
	}

	private function save_cart_address( $postcode, $address ) {
		$customer = WC()->customer;
		$customer->set_shipping_country( 'BR' );
		$customer->set_shipping_postcode( $postcode );
		$customer->set_shipping_address_1( $address['street'] );
		$customer->set_shipping_address_2( $address['complement'] );
		$customer->set_shipping_city( $address['city'] );
		$customer->set_shipping_state( $address['state'] );
		$customer->update_meta_data( 'shipping_neighborhood', $address['neighborhood'] );
		$customer->update_meta_data( 'shipping_number', $address['number'] );
		$customer->save();
		WC()->session->set( 'cepcerto_cart_neighborhood', $address['neighborhood'] );
		WC()->session->set( 'cepcerto_cart_number', $address['number'] );
	}

	private function cart_address() {
		$customer = WC()->customer;
		return array(
			'street'       => $customer ? (string) $customer->get_shipping_address_1() : '',
			'neighborhood' => WC()->session ? (string) WC()->session->get( 'cepcerto_cart_neighborhood', $customer ? $customer->get_meta( 'shipping_neighborhood' ) : '' ) : '',
			'number'       => WC()->session ? (string) WC()->session->get( 'cepcerto_cart_number', $customer ? $customer->get_meta( 'shipping_number' ) : '' ) : '',
			'complement'   => $customer ? (string) $customer->get_shipping_address_2() : '',
			'city'         => $customer ? (string) $customer->get_shipping_city() : '',
			'state'        => $customer ? (string) $customer->get_shipping_state() : '',
		);
	}

	private function recalculate_cart() {
		if ( WC()->shipping() ) {
			WC()->shipping()->reset_shipping();
		}
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();
	}

	private function cart_payload() {
		return array(
			'address'    => $this->cart_address(),
			'rates_html' => $this->cart_rates_html(),
			'total_html' => WC()->cart ? WC()->cart->get_total() : '',
		);
	}

	private function cart_rates_html() {
		$packages = WC()->shipping()->get_packages();
		$rates    = isset( $packages[0]['rates'] ) ? $packages[0]['rates'] : array();
		$chosen   = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$items    = array();
		foreach ( $rates as $rate ) {
			$metadata = $rate->get_meta_data();
			$days     = absint( $metadata['days'] ?? 0 );
			if ( ! $days && preg_match( '/\((\d+)\s+dia/', $rate->get_label(), $match ) ) {
				$days = absint( $match[1] );
			}
			$items[] = array( 'rate' => $rate, 'days' => $days, 'cost' => (float) $rate->get_cost() );
		}
		if ( ! $items ) {
			return '<div class="cepcerto-result__empty">' . esc_html__( 'Nenhuma opção de frete disponível para este CEP.', 'cepcerto' ) . '</div>';
		}
		$fastest = min( array_filter( array_column( $items, 'days' ) ) ?: array( 0 ) );
		$cheapest = min( array_column( $items, 'cost' ) );
		usort( $items, static function ( $a, $b ) use ( $fastest, $cheapest ) {
			$ap = $fastest && $a['days'] === $fastest ? 0 : ( $a['cost'] === $cheapest ? 1 : 2 );
			$bp = $fastest && $b['days'] === $fastest ? 0 : ( $b['cost'] === $cheapest ? 1 : 2 );
			return $ap === $bp ? $a['cost'] <=> $b['cost'] : $ap <=> $bp;
		} );
		$html = '<div class="cepcerto-result__list">';
		foreach ( $items as $index => $item ) {
			$rate     = $item['rate'];
			$metadata = $rate->get_meta_data();
			$service  = strtoupper( (string) ( $metadata['service'] ?? '' ) );
			$carrier = false !== strpos( $service, 'JADLOG' ) ? 'jadlog' : ( 'LOGGI' === $service ? 'loggi' : strtolower( $service ) );
			$label   = 'JADLOG_DOTCOM' === $service ? '.COM' : ( 'JADLOG_PACKAGE' === $service ? 'PACKAGE' : '' );
			$checked = in_array( $rate->get_id(), $chosen, true ) || ( ! $chosen && 0 === $index );
			$html .= '<label class="cepcerto-result__item"><input class="cepcerto-result__radio cepcerto-cart-rate" type="radio" name="cepcerto_cart_shipping_method" value="' . esc_attr( $rate->get_id() ) . '" ' . checked( $checked, true, false ) . '><div class="cepcerto-result__carrier"><img class="cepcerto-result__carrier-logo" src="' . esc_url( CEPCERTO_PLUGIN_URL . 'assets/carriers/' . $carrier . '.png' ) . '" alt=""><div class="cepcerto-result__carrier-copy">';
			if ( $label ) { $html .= '<span class="cepcerto-result__carrier-name">' . esc_html( $label ) . '</span>'; }
			$deadline = 1 === $item['days'] ? 'até 1 dia útil' : ( $item['days'] > 1 ? sprintf( 'até %d dias úteis', $item['days'] ) : '' );
			$html .= '<span class="cepcerto-result__carrier-time">' . esc_html( $deadline ) . '</span></div></div><span class="cepcerto-result__badges">';
			if ( $item['days'] === $fastest ) { $html .= '<span class="cepcerto-result__badge cepcerto-result__badge--fast">' . esc_html__( 'Mais rápido', 'cepcerto' ) . '</span>'; }
			if ( $item['cost'] === $cheapest ) { $html .= '<span class="cepcerto-result__badge cepcerto-result__badge--cheap">' . esc_html__( 'Mais barato', 'cepcerto' ) . '</span>'; }
			$html .= '</span><span class="cepcerto-result__price">' . wp_kses_post( wc_price( $item['cost'] ) ) . '</span></label>';
		}
		return $html . '</div>';
	}

	private function mask_postcode( $postcode ) {
		$postcode = preg_replace( '/\D+/', '', (string) $postcode );
		return 8 === strlen( $postcode ) ? substr( $postcode, 0, 5 ) . '-' . substr( $postcode, 5 ) : $postcode;
	}

	/**
	 * Render shipping calculator on product page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_calculator() {
		if ( ! is_product() || ! cepcerto_sender_setup_complete() ) {
			return;
		}

		global $product;
		if ( empty( $product ) || ! $product instanceof WC_Product ) {
			return;
		}

		?>
		<div class="cepcerto-calculator" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>">
			<div class="cepcerto-calculator__header">
				<span class="cepcerto-calculator__icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="1"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
				</span>
				<span class="cepcerto-calculator__title"><?php esc_html_e( 'Calcular frete e prazo', 'cepcerto' ); ?></span>
			</div>
			<div class="cepcerto-calculator__form">
				<input
					type="text"
					id="cepcerto-postcode"
					class="cepcerto-calculator__input"
					inputmode="numeric"
					autocomplete="postal-code"
					placeholder="<?php esc_attr_e( '00000-000', 'cepcerto' ); ?>"
					maxlength="9"
				/>
			</div>
			<div id="cepcerto-result" class="cepcerto-result"></div>
			<a
				class="cepcerto-calculator__powered-by"
				href="https://cepcerto.com/"
				target="_blank"
				rel="noopener noreferrer"
				aria-label="<?php esc_attr_e( 'Cotação fornecida pela CepCerto', 'cepcerto' ); ?>"
			>
				<img src="<?php echo esc_url( CEPCERTO_PLUGIN_URL . 'assets/logo-cepcerto.svg' ); ?>" alt="CepCerto">
			</a>
		</div>
		<?php
	}

	/**
	 * Handle AJAX shipping calculation request.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_calculate() {
		if ( ! cepcerto_sender_setup_complete() ) {
			wp_send_json_error(
				array(
					'message' => __( 'O cálculo de frete está indisponível enquanto os dados do remetente não estiverem completos.', 'cepcerto' ),
				),
				422
			);
		}

		if ( false === check_ajax_referer( 'cepcerto_nonce', 'nonce', false ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log( 'warning', 'AJAX nonce inválido', array( 'action' => self::AJAX_ACTION ) );
			}
			wp_send_json_error(
				array(
					'message' => __( 'Nonce inválido. Recarregue a página e tente novamente.', 'cepcerto' ),
				),
				400
			);
		}

		if ( class_exists( 'CEPCERTO_Logger' ) ) {
			CEPCERTO_Logger::log(
				'info',
				'AJAX request recebido',
				array(
					'action'     => isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '',
					'product_id' => isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : '',
					'postcode'   => isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '',
				)
			);
		}

		$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		$quantity     = isset( $_POST['quantity'] ) ? max( 1, wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) ) : 1;
		$cep_destino  = isset( $_POST['postcode'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) ) : '';

		if ( empty( $product_id ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log( 'warning', 'AJAX produto inválido', array( 'product_id' => $product_id ) );
			}
			wp_send_json_error( array( 'message' => __( 'Produto inválido.', 'cepcerto' ) ), 400 );
		}

		if ( 8 !== strlen( $cep_destino ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log(
					'warning',
					'AJAX CEP inválido',
					array(
						'postcode'   => $cep_destino,
						'product_id' => $product_id,
					)
				);
			}
			wp_send_json_error( array( 'message' => __( 'CEP inválido.', 'cepcerto' ) ), 400 );
		}

		$address_result = ( new CEPCERTO_Api() )->consultar_cep( $cep_destino );
		if ( is_wp_error( $address_result ) ) {
			wp_send_json_error( array( 'message' => sanitize_text_field( $address_result->get_error_message() ) ), 422 );
		}
		$address_data = isset( $address_result['data'] ) && is_array( $address_result['data'] ) ? $address_result['data'] : $address_result;
		$address      = array(
			'logradouro' => sanitize_text_field( (string) ( $address_data['logradouro'] ?? '' ) ),
			'bairro'     => sanitize_text_field( (string) ( $address_data['bairro'] ?? '' ) ),
			'cidade'     => sanitize_text_field( (string) ( $address_data['localidade'] ?? $address_data['cidade'] ?? '' ) ),
			'uf'         => strtoupper( sanitize_text_field( (string) ( $address_data['uf'] ?? '' ) ) ),
		);

		$origin_cep = preg_replace( '/\D+/', '', (string) cepcerto_get_option( 'cepcerto_origin_cep', '' ) );
		if ( 8 !== strlen( $origin_cep ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log(
					'warning',
					'AJAX CEP origem não configurado',
					array(
						'origin'     => $origin_cep,
						'product_id' => $product_id,
					)
				);
			}
			wp_send_json_error( array( 'message' => __( 'CEP de origem não configurado.', 'cepcerto' ) ), 400 );
		}

		$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		if ( ! $product ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log( 'warning', 'AJAX produto não encontrado', array( 'product_id' => $product_id ) );
			}
			wp_send_json_error( array( 'message' => __( 'Produto não encontrado.', 'cepcerto' ) ), 404 );
		}

		$dimensions = $this->get_product_dimensions();
		if ( empty( $dimensions ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log( 'warning', 'AJAX sem dimensões/peso configurados', array( 'product_id' => $product_id ) );
			}
			wp_send_json_error( array( 'message' => __( 'Não foi possível obter peso/dimensões configurados.', 'cepcerto' ) ), 400 );
		}
		$product_price   = (float) wc_get_price_to_display( $product );
		$purchase_value = $product_price * (float) $quantity;
		$valor_encomenda = max( 50, min( 35000, $purchase_value ) );

		if ( class_exists( 'CEPCERTO_Logger' ) ) {
			CEPCERTO_Logger::log(
				'info',
				'AJAX calcular frete produto',
				array(
					'product_id'  => $product_id,
					'origin'      => $origin_cep,
					'destination' => $cep_destino,
					'dimensions'  => $dimensions,
				)
			);
		}

		$api    = new CEPCERTO_Api();
		$result = $api->quote_get(
			$origin_cep,
			$cep_destino,
			$dimensions['weight'],
			$dimensions['height'],
			$dimensions['width'],
			$dimensions['length'],
			$valor_encomenda
		);

		if ( is_wp_error( $result ) ) {
			if ( class_exists( 'CEPCERTO_Logger' ) ) {
				CEPCERTO_Logger::log(
					'error',
					'AJAX erro na cotação',
					array(
						'message' => sanitize_text_field( $result->get_error_message() ),
						'code'    => $result->get_error_code(),
					)
				);
			}
			wp_send_json_error( array( 'message' => sanitize_text_field( $result->get_error_message() ) ), 400 );
		}

		$result = $this->filter_enabled_carriers( $result );

		wp_send_json_success(
			array(
				'origin'      => $origin_cep,
				'destination' => $cep_destino,
				'address'     => $address,
				'quote'       => $result,
			),
			200
		);
	}

	private function filter_enabled_carriers( $result ) {
		$enabled = cepcerto_get_option( 'cepcerto_enabled_carriers', array( 'correios', 'jadlog', 'loggi' ) );
		$enabled = is_array( $enabled ) ? $enabled : array( 'correios', 'jadlog', 'loggi' );

		if ( ! is_array( $result ) ) {
			return $result;
		}

		foreach ( $result as $key => $value ) {
			if ( is_array( $value ) ) {
				$result[ $key ] = $this->filter_enabled_carriers( $value );
				continue;
			}

			$key_name = strtolower( (string) $key );
			if ( ! in_array( 'correios', $enabled, true ) && preg_match( '/_(pac|sedex)$/', $key_name ) ) {
				unset( $result[ $key ] );
			}
			if ( ! in_array( 'jadlog', $enabled, true ) && false !== strpos( $key_name, 'jadlog' ) ) {
				unset( $result[ $key ] );
			}
			if ( ! in_array( 'loggi', $enabled, true ) && false !== strpos( $key_name, 'loggi' ) ) {
				unset( $result[ $key ] );
			}
		}

		return $result;
	}

	/**
	 * Get configured package dimensions and weight.
	 *
	 * @since 1.0.0
	 * @return array|false Configured package dimensions or false on failure.
	 */
	private function get_product_dimensions() {

		$default_width  = $this->to_float( cepcerto_get_option( 'cepcerto_default_width', 15.2 ) );
		$default_height = $this->to_float( cepcerto_get_option( 'cepcerto_default_height', 10.5 ) );
		$default_length = $this->to_float( cepcerto_get_option( 'cepcerto_default_length', 20.0 ) );
		$default_weight = $this->to_float( cepcerto_get_option( 'cepcerto_default_weight', 1 ) );

		$weight = $this->convert_weight_to_kg( $default_weight );
		$width  = $this->convert_dimension_to_cm( $default_width );
		$height = $this->convert_dimension_to_cm( $default_height );
		$length = $this->convert_dimension_to_cm( $default_length );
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
	 * Convert value to float.
	 *
	 * @since 1.0.0
	 * @param mixed $value Value to convert.
	 * @return float Converted value.
	 */
	private function to_float( $value ) {
		$value = (string) $value;
		$value = str_replace( ',', '.', $value );
		$value = preg_replace( '/[^0-9.\-]/', '', $value );
		if ( '' === $value || '-' === $value ) {
			return 0.0;
		}
		return (float) $value;
	}

	/**
	 * Convert dimension to centimeters.
	 *
	 * @since 1.0.0
	 * @param float $value Dimension value.
	 * @return float Converted value in cm.
	 */
	private function convert_dimension_to_cm( $value ) {
		$unit  = strtolower( (string) get_option( 'woocommerce_dimension_unit', 'cm' ) );
		$value = (float) str_replace( ',', '.', (string) $value );

		if ( 'm' === $unit ) {
			return $value * 100;
		}
		if ( 'mm' === $unit ) {
			return $value / 10;
		}

		return $value;
	}

	/**
	 * Convert weight to kilograms.
	 *
	 * @since 1.0.0
	 * @param float $value Weight value.
	 * @return float Converted value in kg.
	 */
	private function convert_weight_to_kg( $value ) {
		$unit  = strtolower( (string) get_option( 'woocommerce_weight_unit', 'kg' ) );
		$value = (float) str_replace( ',', '.', (string) $value );

		if ( 'g' === $unit ) {
			return $value / 1000;
		}

		return $value;
	}

	/**
	 * Format number for API request.
	 *
	 * @since 1.0.0
	 * @param float $value Value to format.
	 * @return string Formatted number.
	 */
	private function format_number( $value ) {
		$value = (float) $value;
		return rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' );
	}
}
