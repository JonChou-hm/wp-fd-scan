<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdOfertas extends Fd_Base {

	private $_produtosExistentes = array();

	private $_errorOnInsertOffers = array();

	private $_arrSelectedOffers = array();

	private $_arrProductIds_cached = array();

	const _FD_STORE_ID = '_fd_store_id';
	const _FD_OFFER_LOMADEE_ID = '_fd_offer_lomadee_id';
	const _FD_OFFER_FASTDEE_ID = '_fd_offer_fastdee_id';

	public function __construct() {
		parent::__construct();

		add_action( 'wp_ajax_fd_get_offers', array( $this, 'fd_get_offers' ) );
		add_action( 'wp_ajax_fd_import_offers', array( $this, 'importOffers' ) );
	}

	private function setProdutoExistente( $offer ) {
		$this->_produtosExistentes[] = $offer;
	}

	private function getProdutosExistentes() {
		return $this->_produtosExistentes;
	}

	private function getCountProdutosExistentes() {
		return count( $this->getProdutosExistentes() );
	}

	private function setErrorOnInsertOffers( $offer ) {
		$this->_errorOnInsertOffers[] = $offer;
	}

	private function hasErrorOnInsert() {
		return (bool) $this->_errorOnInsertOffers;
	}

	private function hasProdutosRepetidos() {
		return (bool) $this->getProdutosExistentes();
	}

	public function fd_get_offers() {
		// Security Check
		if ( ! wp_verify_nonce( $_POST['fd_nonce'], '_nonce_fd_import_offers_ldk184' ) || ! defined( 'ABSPATH' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Erro de seguraça.</br>Verifique se está logado!' ) );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Ops... está perdido?' ) );
			wp_die();
		}
		echo $this->fd_findOffers_APIV2();
		wp_die();
	}

	private function fd_findOffers_APIV2() {

		$arrValidParams = $this->fd_get_validated_params();
		if ( ! $arrValidParams['status'] ) {
			return json_encode( array( 'error' => true, 'msg' => $arrValidParams['msg'] ) );
		}

		$data         = array();
		$data['size'] = $this->get_pagination_offers_number();
		$data['page'] = $arrValidParams['params']['page'];

		if ( $arrValidParams['params']['keyword'] ) {
			$data['keyword'] = $arrValidParams['params']['keyword'];
		}

		if ( $arrValidParams['params']['category'] ) {
			$data['categoryId'] = $arrValidParams['params']['category'];
		}

		if ( $arrValidParams['params']['store'] ) {
			$data['storeId'] = $arrValidParams['params']['store'];
		}

		if ( $arrValidParams['params']['sort'] ) {
			$data['sort'] = $arrValidParams['params']['sort'];
		}

		$_service = $arrValidParams['params']['tipo_busca'];

		return $this->getLomadeAccess()->findOffer( $_service, $data );
	}

	private function fd_get_validated_params() {

		$page = filter_var( $_POST['page'], FILTER_VALIDATE_INT );
		if ( ! $page ) {
			$msg = 'Houve um erro na paginação das ofertas!';

			return array( 'status' => false, 'msg' => $msg );
		}


		$sortOpt = filter_var( $_POST['sort'], FILTER_VALIDATE_INT );
		if ( ! $sortOpt ) {
			$msg = 'Erro no processamento do seu pedido!';

			return array( 'status' => false, 'msg' => $msg );
		}
		$sortOpt = $sortOpt === 1 ? 'rating' : 'price';

		$tipo_busca = filter_var( $_POST['tipo_busca'], FILTER_VALIDATE_INT );
		$tipo_busca = FdUtil::fd_get_tipo_busca_by_key( $tipo_busca );

		if ( ! $tipo_busca ) {
			$msg = 'Tipo de busca inválido!<br> Selecione uma das 4 opções disponíveis!';

			return array( 'status' => false, 'msg' => $msg );
		}

		$keyword = trim( filter_var( $_POST['keyword'], FILTER_SANITIZE_STRING ) );
		if ( $tipo_busca === alv2::_SEARCH && ! $keyword ) {
			$msg = 'Para buscar por palavra-chave é obrigatório inserir uma palavra-chave!';

			return array( 'status' => false, 'msg' => $msg );
		}

		$category = filter_var( $_POST['category'], FILTER_VALIDATE_INT );
		if ( $tipo_busca === alv2::_CATEGORY && ! $category ) {
			$msg = 'Para buscar por categoria é obrigatório escolher uma categoria!';

			return array( 'status' => false, 'msg' => $msg );
		}

		$store = filter_var( $_POST['store'], FILTER_VALIDATE_INT );
		if ( $tipo_busca === alv2::_STORE && ! $store ) {
			$msg = 'Para buscar por loja é obrigatório escolher uma loja!';

			return array( 'status' => false, 'msg' => $msg );
		}

		return array(
			'status' => true,
			'params' => array(
				'category'   => $category,
				'store'      => $store,
				'keyword'    => $keyword,
				'tipo_busca' => $tipo_busca,
				'page'       => $page,
				'sort'       => $sortOpt
			)
		);
	}

	public function importOffers() {
		// Security Check
		if ( ! wp_verify_nonce( $_POST['fd_nonce'], '_nonce_fd_import_offers_ldk184' ) || ! defined( 'ABSPATH' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Erro de seguraça.</br>Verifique se está logado!' ) );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Ops... Está perdido?' ) );
			wp_die();
		}

		if ( ! FdUtil::fd_WooCommerce_exists() ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Woocomerce não instalado!' ) );
			wp_die();
		}

		$this->_arrSelectedOffers = array_key_exists( 'offersSelected', $_POST ) ? filter_var_array( $_POST['offersSelected'], FILTER_SANITIZE_STRING ) : array();

		// Temp --------
		//$this->temp_offersSelected         = array();
		//$this->temp_offersSelected_offerId = array();

//		$temp_offersSelected = array_key_exists( 'temp_offersSelected', $_POST ) ? filter_var_array( $_POST['temp_offersSelected'], FILTER_SANITIZE_STRING ) : array();
//		foreach ( $temp_offersSelected as $arr ) {
//			$this->temp_offersSelected[ $arr['id'] ] = $arr;
//			$this->temp_offersSelected_offerId[]     = $arr['id'];
//
//		}

		// --------
		if ( ! count( $this->_arrSelectedOffers ) ) {
			echo json_encode( array(
					'success' => 'true',
					'message' => 'Nenhum produto selecionado',
					'timeout' => '2000',
					'type'    => 'information'
				)
			);
			wp_die();
		}

		$offersDataReturn = json_decode( $this->fd_findOffers_APIV2() );
		if ( ! $this->offersDataReturnIsValid( $offersDataReturn ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Erro [5]: Erro ao buscar na Lomadee!</br>Recarregue e tente novamente.' ) );
			wp_die();
		}

		$offersData = $offersDataReturn->offers;
		unset( $offersDataReturn );

		$hasInsertedProduct = 0;

		foreach ( $offersData as $offer ) {

			// monta ID único do Fastdee
			$fd_offerId = $offer->id . '_' . $offer->store->id;
			if ( ! in_array( $fd_offerId, $this->_arrSelectedOffers ) ) {
				continue;
			}

			$post_id = $this->productExists( $fd_offerId );
			if ( $post_id ) {
				$this->setProdutoExistente( $offer );
				$this->updateProduct( $post_id, $offer );
			} else {

				$offerName = $offer->name;

				if ( $this->getOptions( 'fd_show_store_on_pname' ) === 'true' ) {
					$offerName .= ' (Entregue por ' . $offer->store->name . ') ';
				}

				// Black Friday // todo add periodo exibicao ao inves de add no titulo direto
				if ( $this->getOptions( 'fd_show_black_friday_pname' ) === 'true' ) {
					$offerName .= ' - Black Friday 2018';
				}

				$arrPost = array(
					'post_title'   => $offerName,
					'post_status'  => 'publish',
					'post_type'    => 'product',
					'post_content' => $this->getProductContent( $offer )
				);

				$arrPostMetas = array(
					'_regular_price'       => $offer->price,
					'_price'               => $offer->price,
					'_product_url'         => $offer->link,
					'_fd_offer_lomadee_id' => $offer->id, // Id da oferta
					'_fd_store_id'         => $offer->store->id, // id da loja
					'_fd_offer_fastdee_id' => $fd_offerId // ID único do fastdee
				);

				$arrImg['src'] = $this->getProductImage( $offer );
				if ( property_exists( $offer, 'product' ) && property_exists( $offer->product, 'shortName' ) ) {
					$arrImg['alt'] = $offer->product->shortName;
				} else {
					$arrImg['alt'] = $offer->name;
				}

				$catName = apply_filters( 'fd_categories_redirect_get_new_cat', $offer->category->name, $offer );
				if ( $this->insertPostProduct( $arrPost, $arrPostMetas, $arrImg, $catName, $offer->store->name ) ) {
					$hasInsertedProduct ++;
				} else {
					$this->setErrorOnInsertOffers( $offer );
				}
			}
		}

		$message = $this->getFeedbackMessageText( $hasInsertedProduct );
		echo json_encode( array(
				'success' => 'true',
				'message' => $message,
				'timeout' => $this->getFeedbackTimeout( $message ),
				'type'    => $this->getFeedbackMessageType()
			)
		);
		wp_die();
	}

	/**
	 * Valida se o retorno da API está válido
	 *
	 * @param $offersData
	 *
	 * @return bool
	 */
	private function offersDataReturnIsValid( $offersData ) {
		if ( $offersData && property_exists( $offersData, 'requestInfo' ) &&
		     $offersData->requestInfo->message === 'SUCCESS' && property_exists( $offersData, 'offers' ) &&
		     $offersData->offers ) {
			return true;
		}

		return false;
	}

	/**
	 * Busca descricao do produto na API
	 *
	 * @param $productId
	 *
	 * @return string
	 */
	private function getProductContent( $offer ) {
		if ( ! property_exists( $offer, 'product' ) || ! property_exists( $offer->product, 'id' ) ) {
			return '';
		}
		//TODO cachear produto e verificar se ja tem antes
		$produto = json_decode( $this->getLomadeAccess()->findProducts( alv2::_ID, array( 'productId' => $offer->product->id ) ) );

		$conteudoHtml = '';
		if ( property_exists( $produto, 'products' ) && array_key_exists( 0, $produto->products ) ) {
			$technicalSpecification = (array) $produto->products[0]->technicalSpecification;
			if ( count( $technicalSpecification ) ) {
				$conteudoHtml = '<table><tbody>';
				foreach ( $technicalSpecification as $especificacao => $desc ) {
					$conteudoHtml .= "<tr><td>$especificacao</td><td>$desc</td></tr>";
				}
				$conteudoHtml .= '</tbody></table>';
			}
		}

		return $conteudoHtml;
	}

	/**
	 * Insere a oferta, meta dados, img e categoria
	 *
	 * @param $arrPost
	 * @param $arrPostMetas
	 * @param $arrImg
	 * @param $catName
	 *
	 * @return bool
	 */
	private function insertPostProduct( $arrPost, $arrPostMetas, $arrImg, $catName, $storeName ) {

		//Insert Post
		$post_id = wp_insert_post( $arrPost );
		if ( $post_id ) {

			//Add category
			wp_set_object_terms( $post_id, $catName, 'product_cat' );

			//Add store as cat
			wp_set_object_terms( $post_id, $storeName, FD_WC_LOMADEE_STORE_TAXONOMY );

			//Add Metas
			foreach ( $arrPostMetas as $meta_key => $meta_value ) {
				update_post_meta( $post_id, $meta_key, $meta_value );
			}

			//Object Type - WC
			wp_set_object_terms( $post_id, 'external', 'product_type' );

			//upload e set img destacada
			$this->fd_imgHandler()->fd_wp_download_and_set_featured_image( $post_id, $arrImg['src'], $arrImg['alt'] );

			return true;
		}

		return false;
	}

	/**
	 * Atualiza o preço do produto/oferta
	 *
	 * @param $post_id
	 * @param $offerPrice
	 */
	private function updateProduct( $post_id, $offer ) {
		// Add Upd do nome
		update_post_meta( $post_id, '_price', $offer->price );
		update_post_meta( $post_id, '_regular_price', $offer->price );
		update_post_meta( $post_id, '_product_url', $offer->link );

		//Add store as cat
		wp_set_object_terms( $post_id, $offer->store->name, FD_WC_LOMADEE_STORE_TAXONOMY );

	}

	/**
	 * Busca todos os produtos com _fd_offer_fastdee_id em ofertas Selecionadas para importação
	 * Depois busca o _fd_offer_fastdee_id desse post
	 *
	 * @param $fd_offerId
	 *
	 * @return bool|int Falso ou id do post existente
	 */
	private function productExists( $fd_offerId ) {
		if ( ! $this->_arrProductIds_cached ) {
			$this->buscaProdutosExistentes();
		}

		// ve se existe no array de existentes
		if ( array_key_exists( $fd_offerId, $this->_arrProductIds_cached ) ) {
			return $this->_arrProductIds_cached[ $fd_offerId ]; //id do post wp
		}

		return false;
	}

	private function buscaProdutosExistentes() {
		//$this->temp_aplicaCorrecaoOfertasAntigas();

		global $wpdb;
		$values = implode( "', '", $this->_arrSelectedOffers );

		$queryString = "
		SELECT
			$wpdb->posts.ID as post_id,
			mt_offer_id.meta_value as _fd_offer_fastdee_id
		FROM $wpdb->posts  
		LEFT JOIN $wpdb->postmeta AS mt_offer_id ON ( $wpdb->posts.ID = mt_offer_id.post_id )  
		WHERE $wpdb->posts.post_type = 'product' 
		AND (
		$wpdb->posts.post_status = 'publish' 
		OR $wpdb->posts.post_status = 'future' 
        OR $wpdb->posts.post_status = 'draft' 
        OR $wpdb->posts.post_status = 'pending' 
        OR $wpdb->posts.post_status = 'private'
        )
		AND mt_offer_id.post_id IS NOT NULL
		AND mt_offer_id.meta_key = '_fd_offer_fastdee_id' 
		AND mt_offer_id.meta_value IN ('$values') ";

		$products = $wpdb->get_results( $queryString, OBJECT );

		foreach ( $products as $product ) {
			$this->_arrProductIds_cached[ $product->_fd_offer_fastdee_id ] = $product->post_id;
		}
	}

	private function getFeedbackMessageText( $hasInsertedProduct ) {
		$message = '';
		if ( $hasInsertedProduct ) {
			$urlProducts = admin_url() . 'edit.php?post_type=product';
			$message     = $hasInsertedProduct . " produtos importados com sucesso!<br>Verifique nos seus <a href='" . $urlProducts . "' target='_blank'>produtos</a>.<br><br>";
		}

		if ( $this->hasErrorOnInsert() ) {
			$message .= '<div class="fd-text-left">';
			$message .= "<strong>Erro ao inserir:</strong> <br>";
			$message .= $this->getProdutosComErroAoInserirTextList();
			$message .= '<br><br></div>';
		}

		if ( $this->hasProdutosRepetidos() ) {
			$message .= '<div class="fd-text-left">';
			$message .= '<strong>' . $this->getCountProdutosExistentes() . ' produtos atualizados. </strong>';
			//$message .= $this->getProdutosRepetidosTextList();
			$message .= '</div>';
		}

		return $message;
	}

	private function getProdutosRepetidosTextList() {
		$log = '';
		foreach ( $this->getProdutosExistentes() as $offer ) {
			$shortname = $this->getProductName( $offer );
			$log       .= $shortname . "<br>";
		}

		return $log;
	}

	private function getProdutosComErroAoInserirTextList() {
		$log = '';
		foreach ( $this->_errorOnInsertOffers as $offer ) {
			if ( property_exists( $offer, 'product' ) && property_exists( $offer->product, 'shortName' ) ) {
				$log .= $offer->product->shortName . "<br>";
			} else {
				$log .= wp_trim_words( $offer->name, 5, '...' ) . "<br>";
			}
		}

		return $log;
	}

	private function getFeedbackMessageType() {
		if ( $this->hasErrorOnInsert() ) {
			return 'warning';
		} elseif ( $this->hasProdutosRepetidos() ) {
			return 'information';
		}

		return 'success';
	}

	private function getFeedbackTimeout( $message ) {
		if ( ! $this->hasErrorOnInsert() && ! $this->hasProdutosRepetidos() ) {
			return 4000;
		}

		$fdTimout = strlen( $message ) * 70;
		$fdTimout = ( $fdTimout > 8000 ) ? 8000 : $fdTimout;

		return $fdTimout;
	}

	// Temp ------------------------------------------------
	private function temp_aplicaCorrecaoOfertasAntigas() {

		// busca ofertas post ids das ofertas que já foram importadas (para atualizar)
		global $wpdb;
		$values = implode( ',', $this->temp_offersSelected_offerId );

		$queryString = "
		SELECT   
			$wpdb->posts.ID as post_id,
			$wpdb->posts.post_title,
			mt_offer_id.meta_value as _fd_offer_lomadee_id
		FROM $wpdb->posts  
		LEFT JOIN $wpdb->postmeta AS mt_store_id ON ( wp_posts.ID = mt_store_id.post_id AND mt_store_id.meta_key = '_fd_store_id' ) 
		LEFT JOIN $wpdb->postmeta AS mt_offer_id ON ( wp_posts.ID = mt_offer_id.post_id )  
		WHERE $wpdb->posts.post_type = 'product' 
		AND (
		wp_posts.post_status = 'publish' 
		OR wp_posts.post_status = 'future' 
        OR wp_posts.post_status = 'draft' 
        OR wp_posts.post_status = 'pending' 
        OR wp_posts.post_status = 'private'
        )
		AND mt_store_id.post_id IS NULL 
		AND mt_offer_id.meta_key = '_fd_offer_lomadee_id' 
	  	AND mt_offer_id.meta_value IN ($values) ";

		$products = $wpdb->get_results( $queryString, OBJECT );

		// arrays products with posts without store id
		if ( ! is_array( $products ) ) {
			return;
		}

		// foreach product found
		foreach ( $products as $product ) {
			$product_first_word = str_word_count( $this->temp_offersSelected[ $product->_fd_offer_lomadee_id ]['name'], 1 );
			$offer_fist_word    = str_word_count( $product->post_title, 1 );

			// checks if name starts with same word
			if ( $product_first_word[0] == $offer_fist_word[0] ) {
				$_fd_store_id = $this->temp_offersSelected[ $product->_fd_offer_lomadee_id ]['store'];
				$link         = $this->temp_offersSelected[ $product->_fd_offer_lomadee_id ]['link'];
				update_post_meta( $product->post_id, '_fd_store_id', $_fd_store_id );
				update_post_meta( $product->post_id, '_fd_offer_fastdee_id', $product->_fd_offer_lomadee_id . '_' . $_fd_store_id );
				update_post_meta( $product->post_id, '_product_url', $link );
			}
		}
	}

	/**
	 * @param $offer_id
	 * @param $store_id
	 *
	 * @return array|bool offer or false on failure
	 */
	private function findOfferByOfferAndStore( $offer_id, $store_id ) {
		$objReturn = json_decode( $this->getLomadeAccess()->findOffer( alv2::_ID, array( 'productId' => $offer_id, 'storeId' => $store_id ) ) );

		if ( $this->offersDataReturnIsValid( $objReturn ) && array_key_exists( 0, $objReturn->offers ) ) {
			return (array) $objReturn->offers[0];
		}

		return false;
	}
	// ------------------------------------------------
}