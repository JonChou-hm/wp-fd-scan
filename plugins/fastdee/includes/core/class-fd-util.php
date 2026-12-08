<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdUtil extends Fd_Base {

	public function __construct() {
		parent::__construct();

		add_action( 'admin_enqueue_scripts', array( $this, 'fd_addScripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'fd_public_site_add_scripts' ) );

		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'fd_wc_add_to_cart_custom_text' ), 9, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'fd_wc_add_to_cart_custom_text' ), 9, 2 );

		//product - botao de compra _blank substituir btn
		//add_action('woocommerce_before_add_to_cart_button', array($this, 'fd_add_buy_button'), 9);
		// related products
		//add_action('woocommerce_after_shop_loop_item', array($this, 'fd_add_buy_button'), 9);

		//logo da loja
		add_action( 'woocommerce_single_product_summary', array( $this, 'fd_wc_add_logo_loja' ), 100, 2 );

		//getbox
		add_action( 'wp_ajax_fd_get_email', array( &$this, 'fd_get_email' ) );
		$this->add_custom_filter_stores_wc_products();

	}

	public function fd_wc_add_logo_loja() {
		$showStoreLogo = $this->getOptions( 'fd_show_store_logo' );
		if ( $showStoreLogo === 'true' ) {
			$offerID = get_the_ID();
			$storeID = get_post_meta( $offerID, '_fd_store_id', true );

			if ( $storeID ) {
				$img_name = $this->getLojaById( $storeID );

				if ( $img_name ) {
					$img_path = FASTDEE_DIR_PATH . '/assets/img/lojas/' . $img_name . '.png';
					$img_src  = FASTDEE_URL . '/assets/img/lojas/' . $img_name . '.png';
					if ( file_exists( $img_path ) ) {

						$link      = get_post_meta( $offerID, '_product_url', true );
						$textStore = $this->getOptions( 'fd_show_store_logo_text' );
						$html      = '<div class="fd-wc-product-entregue-por"><span class="fd-texto">' . esc_attr( $textStore ) . '</span>';
						$html      .= '<a target="_blank" href="' . esc_url( $link ) . '"><img class="fd-imagem" src="' . esc_url( $img_src ) . '"></div></a>';
						echo $html;
					}
				}
			}
		}
	}

	public function fd_public_site_add_scripts() {
		// if checked open new tab, so loads js to do that
		if ( $this->getOptions( 'fd_btn_woocomerce_new_tab' ) == 'true' ) {
			wp_enqueue_script( 'fd-new-tab-buy-button', FASTDEE_URL . '/assets/js/open-new-tab-buy-button.js', array( 'jquery' ) );
		}
	}

	public function fd_addScripts() {

       // add no min
        wp_enqueue_script( 'fd-util-js', FASTDEE_URL . '/assets/js/dev/src/util.js?v='. FASTDEE_VERSION, array('jquery') );
        wp_enqueue_script( 'fd-coupons-js', FASTDEE_URL . '/assets/js/dev/src/coupons-page.js?v='. FASTDEE_VERSION, array('jquery', 'fd-util-js') );
        wp_enqueue_script( 'fd-import-js', FASTDEE_URL . '/assets/js/dev/src/import-page.js?v='. FASTDEE_VERSION, array('jquery', 'fd-util-js') );
        wp_enqueue_script( 'fd-options-js', FASTDEE_URL . '/assets/js/dev/src/options-page.js?v='. FASTDEE_VERSION, array('jquery', 'fd-util-js') );
        wp_enqueue_script( 'fd-update-js', FASTDEE_URL . '/assets/js/dev/src/update-page.js?v='. FASTDEE_VERSION, array('jquery', 'fd-util-js') );

	    //wp_enqueue_script( 'fd-scripts-js', FASTDEE_URL . '/assets/js/scripts.min.js', array('jquery') );

		// TODO restringir apenas nas páginas do FD
		//Mustache
		wp_enqueue_script( 'fd_mustache', FASTDEE_URL . '/includes/libraries/mustache-2.3.0.min.js', array( 'jquery' ) );

		// Select2
		wp_enqueue_script( 'fd-select2-js', FASTDEE_URL . '/includes/libraries/select2/js/select2.min.js', array( 'jquery' ) );
		wp_enqueue_style( 'fd-select2-css', FASTDEE_URL . '/includes/libraries/select2/css/select2.min.css' );

		//Noty
		wp_enqueue_script( 'fd-noty-1-js', FASTDEE_URL . '/includes/libraries/noty/jquery.noty.js' );
		wp_enqueue_script( 'fd-noty-2-js', FASTDEE_URL . '/includes/libraries/noty/themes/default.js' );
		wp_enqueue_script( 'fd-noty-3-js', FASTDEE_URL . '/includes/libraries/noty/layouts/center.js' );
		wp_enqueue_script( 'fd-noty-4-js', FASTDEE_URL . '/includes/libraries/noty/util_noty.js' );
		wp_enqueue_style( 'fd-ionicons-css', '///code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css' );

		// Helper Lib
		wp_enqueue_script( 'fd-jquery-serialize', FASTDEE_URL . '/includes/libraries/jquery.serializeObject.js', array( 'jquery' ) );

		//Geral utils scripts
		wp_enqueue_style( 'fd-util-css', FASTDEE_URL . '/assets/css/util.css?v='. FASTDEE_VERSION );
//		wp_enqueue_script( 'fd-util-js', FASTDEE_URL . '/assets/js/util.js', array( 'jquery' ) );
	}

	function fd_wc_add_to_cart_custom_text( $text, $product ) {

		if ( 'external' === $product->get_type() ) {

			$options = get_option( 'fd_settings' );
			if ( isset( $options['fd_btn_woocomerce_text'] ) && $options['fd_btn_woocomerce_text'] ) {
				$text = $options['fd_btn_woocomerce_text'];
			}

			// se tem texto no botao
			if ( $product->button_text ) {
				$text = $product->button_text;
			}
		}

		return $text;
	}

	public static function fd_get_tipo_busca_by_key( $key ) {
		$arr = array(
			'1' => alv2::_BESTSELLERS,
			'2' => alv2::_SEARCH,
			'3' => alv2::_CATEGORY,
			'4' => alv2::_STORE
		);

		return ( array_key_exists( $key, $arr ) && ! empty( $arr[ $key ] ) ) ? $arr[ $key ] : false;
	}

	/**
	 * Adiciona notificacoes para serem exibidas ao usuário
	 *
	 * @param $message string
	 * @param $type string error, warning, success ou info
	 * @param $is_dismissible bool add close icon
	 */
	public static function addNotificacao( $message, $type, $is_dismissible = false ) {
		global $fd_arrNotificacoes;

		if ( empty( $fd_arrNotificacoes ) || ! is_array( $fd_arrNotificacoes ) ) {
			$fd_arrNotificacoes = array();
		}

		$fd_arrNotificacoes[] = array( 'message' => $message, 'type' => $type, 'dismissible' => $is_dismissible );
	}

	public function getNotificacoes() {
		global $fd_arrNotificacoes;

		// se nao tem notificacoes retorna sem acoes
		if ( empty( $fd_arrNotificacoes ) || ! is_array( $fd_arrNotificacoes ) ) {
			return;
		}

		// imprime mensagens
		foreach ( $fd_arrNotificacoes as $notificacao ) {
			$message = wp_kses( $notificacao['message'], wp_kses_allowed_html() );
			$type    = esc_attr( 'notice notice-' . $notificacao['type'] );

			if ( $notificacao['dismissible'] ) {
				$type .= ' is-dismissible';
			}

			echo "<div class='$type'><p>$message</p></div>";
		}
	}

	public static function fd_WooCommerce_exists() {
		return (bool) class_exists( 'WooCommerce' );
	}

	/**
	 * Checagem de segurança para verificar o WooComerce presente
	 */
	public function fd_admin_notice_dependencies_error() {
		if ( ! FdUtil::fd_WooCommerce_exists() ) {
			$linkWCInstall = admin_url() . '/plugin-install.php?s=woocommerce&tab=search&type=term';
			$msg_html      = 'Woocomerce não encontrado! <a href="' . $linkWCInstall . '">Clique aqui e instale-o para utilizar o Fastdee!.</a>';
			printf( '<div class="%1$s"><p>Alerta de Fastdee!: %2$s</p></div>',
				esc_attr( 'notice notice-error' ),
				wp_kses( $msg_html, wp_kses_allowed_html() )
			);
		}
	}

	public static function fd_get_product_by_wp_post_id( $post_id ) { //
		$product = FD_Base::get_posts_with_fastdee_id( $post_id );

		if ( ! isset( $product[0] ) || ! $product[0]->_fd_offer_fastdee_id ) {
			return false;
		}

		$fastdee_id = Fd_Base::parseFdId( $product[0]->_fd_offer_fastdee_id );

		$options = get_option( 'fd_settings' );
		$alv     = new alv2( '1510930263100ac55cf1f', $options['fd_sourceID'] );
		$offer   = $alv->getOfertaByStoreIdAndSKU( $fastdee_id['offer_id'], $fastdee_id['store_id'] );

		if ( isset( $offer[0] ) && property_exists( $offer[0], 'product' ) ) {
			return $offer[0]->product;
		}

		return false;
	}

	public function fd_get_email() {
		if ( ! wp_verify_nonce( $_POST['fd_nonce'], '_nonce_fd_get_email_ldk154' ) || ! defined( 'ABSPATH' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Erro de seguraça.</br>Verifique se está logado!' ) );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Ops... está perdido?' ) );
			wp_die();
		}
		$email = sanitize_email( $_POST['email'] );
		if ( fdcom::se( $email ) ) {
			$this->setOption( 'fd_usuario_email', $email );
			wp_send_json_success();
		}
		wp_send_json_error();


	}

	private function add_custom_filter_stores_wc_products() {
		add_action( 'restrict_manage_posts', 'fd_add_custom_filter_select_store_wc_product' );
		function fd_add_custom_filter_select_store_wc_product() {
			$type = null;
			if ( isset( $_GET['post_type'] ) ) {
				$type = sanitize_text_field( $_GET['post_type'] );
			}

			if ( 'product' == $type ) {
				$arrStores = FdUtil::getStoreIds();
				asort( $arrStores, SORT_STRING );
				$arrStores = array_flip( $arrStores );
				?>
                <select name="fd_wp_product_filter_store">
                    <option value="">Filtrar por loja</option>
					<?php
					$_store = isset( $_GET['fd_wp_product_filter_store'] ) ? sanitize_text_field( $_GET['fd_wp_product_filter_store'] ) : '';
					foreach ( $arrStores as $id => $name ) {
						echo "<option value='$name' " . selected( $_store, $name ) . " >$id</option>";
					}
					?>
                </select>
				<?php
			}
		}

		add_filter( 'parse_query', 'fd_add_custom_filter_wc_product_do_filter' );
		function fd_add_custom_filter_wc_product_do_filter( $query ) {
			$type = null;
			if ( isset( $_GET['post_type'] ) ) {
				$type = $_GET['post_type'];
			}

			global $pagenow;
			if (
				'product' == $type && is_admin() && $pagenow == 'edit.php' &&
				isset( $_GET['fd_wp_product_filter_store'] ) && sanitize_text_field( $_GET['fd_wp_product_filter_store'] ) != ''
			) {
				$query->query_vars['meta_key']   = FdOfertas::_FD_STORE_ID;
				$query->query_vars['meta_value'] = sanitize_text_field( $_GET['fd_wp_product_filter_store'] );
			}
		}
	}
}