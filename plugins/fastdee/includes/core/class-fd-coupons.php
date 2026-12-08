<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdCoupons extends Fd_Base {

	private $_arrSelectedCoupons = array();

	private $_arrCouponIds_cached = array();

	private $_cuponsExistentes = array();

	private $_errorOnInsertCoupons = array();

	public function __construct() {
		parent::__construct();
		add_action( 'wp_ajax_fd_get_coupons', array( $this, 'fd_get_coupons' ) );
		add_action( 'wp_ajax_fd_import_coupons', array( $this, 'fd_import_coupons' ) );
	}

	public function fd_get_coupons() {
		// Security Check
		if ( ! wp_verify_nonce( $_POST['fd_nonce'], '_nonce_fd_import_coupons_ldk184' ) || ! defined( 'ABSPATH' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'WP Security check Error' ) );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'Ops... está perdido?' ) );
			wp_die();
		}
		echo $this->fd_findCoupons();
		wp_die();
	}

	private function fd_findCoupons() {

		$arrValidParams = $this->fd_get_validated_params();
		if ( ! $arrValidParams['status'] ) {
			return json_encode( array( 'error' => true, 'msg' => $arrValidParams['msg'] ) );
		}

		$data         = array( 'size' => $this->get_pagination_offers_number() );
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

		return $this->getLomadeAccess()->findCupons( alv2::_ALL, $data );
	}

	private function fd_get_validated_params() {

		$page = filter_var( $_POST['page'], FILTER_VALIDATE_INT );
		if ( ! $page ) {
			$msg = 'Houve um erro na paginação das ofertas!';

			return array( 'status' => false, 'msg' => $msg );
		}

		$keyword  = trim( filter_var( $_POST['keyword'], FILTER_SANITIZE_STRING ) );
		$category = filter_var( $_POST['category'], FILTER_VALIDATE_INT );
		$store    = filter_var( $_POST['store'], FILTER_VALIDATE_INT );

		return array(
			'status' => true,
			'params' => array(
				'category' => $category,
				'store'    => $store,
				'keyword'  => $keyword,
				'page'     => $page

			)
		);
	}

	public function fd_import_coupons() {
		// Security Check
		if ( ! wp_verify_nonce( $_POST['fd_nonce'], '_nonce_fd_import_coupons_ldk184' ) || ! defined( 'ABSPATH' ) ) {
			echo json_encode( array( 'error' => true, 'msg' => 'WP Security check Error' ) );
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

		$this->_arrSelectedCoupons = filter_var_array( $_POST['couponsSelected'], FILTER_SANITIZE_STRING );
		$couponsData               = filter_var_array( $_POST['couponsData'], FILTER_SANITIZE_STRING );

		if ( ! count( $this->_arrSelectedCoupons ) ) {
			echo json_encode( array(
					'success' => 'true',
					'message' => 'Nenhum cupom selecionado',
					'timeout' => '1500',
					'type'    => 'information'
				)
			);
			wp_die();
		}

		$hasInsertedCoupon = 0;
		foreach ( $this->_arrSelectedCoupons as $couponId ) {
			$couponKey = 'couponData_' . $couponId;

			if ( ! key_exists( $couponKey, $couponsData ) ) {
				continue;
			}

			$coupon = (object) $couponsData[ $couponKey ];

			if ( $this->boolCouponExists( $couponId ) ) {
				$this->setCouponExistente( $coupon );
			} else {

				$couponName = $coupon->code;
				$couponDesc = '';
				if ( $this->getOptions( 'fd_show_store_on_coupon_description' ) === 'true' ) {
					$couponDesc = '(' . $coupon->store . ") \n";
				}
				$couponDesc .= $coupon->description;

				$couponDesc .= "\n\nLink:\n" . $coupon->link;

				$arrPost = array(
					'post_title'   => $couponName,
					'post_status'  => 'publish',
					'post_type'    => 'shop_coupon',
					'post_excerpt' => $couponDesc
				);

				// Type: fixed_cart, percent, fixed_product, percent_product
				$discountType = 'percent';
				if ( $coupon->code == 'Aplicado automaticamente no carrinho' ) {
					$discountType = 'fixed_cart';
				} else if ( (int) $coupon->discount == 0 ) {
					$discountType = 'fixed_product';
				}


				$expDate = '';
				if ( $coupon->vigency ) {
					$expDate = substr( $coupon->vigency, 0, 10 );
					$expDate = explode( '/', $expDate );
					$expDate = $expDate[2] . '/' . $expDate[1] . '/' . $expDate[0];
				}

				$arrPostMetas = array(
					'_fd_coupon_lomadee_id' => $coupon->id,
					'discount_type'         => $discountType,
					'coupon_amount'         => (int) $coupon->discount,
					'expiry_date'           => $expDate
				);

				if ( ! $this->insertPostCoupon( $arrPost, $arrPostMetas ) ) {
					$this->setErrorOnInsertCoupon( $coupon );
				}

				$hasInsertedCoupon ++;
			}
		}

		$message = $this->getFeedbackMessageText( $hasInsertedCoupon );
		echo json_encode( array(
				'success' => 'true',
				'message' => $message,
				'timeout' => $this->getFeedbackTimeout( $message ),
				'type'    => $this->getFeedbackMessageType()
			)
		);
		wp_die();
	}

	private function insertPostCoupon( $arrPost, $arrPostMetas ) {

		//Insert Post
		$post_id = wp_insert_post( $arrPost );
		if ( $post_id ) {

			//Add Metas
			foreach ( $arrPostMetas as $meta_key => $meta_value ) {
				update_post_meta( $post_id, $meta_key, $meta_value );
			}

			return true;
		}

		return false;
	}

	private function boolCouponExists( $couponID ) {
		if ( ! $this->_arrCouponIds_cached ) {
			$args = array(
				'post_type'      => 'shop_coupon',
				'posts_per_page' => - 1,
				'meta_query'     => array(
					array(
						'key'     => '_fd_coupon_lomadee_id',
						'value'   => $this->_arrSelectedCoupons,
						'compare' => 'IN'
					)
				)
			);

			$couponExistsQuery = new WP_Query( $args );

			if ( $couponExistsQuery->have_posts() ) {

				if ( count( $couponExistsQuery->posts ) == count( $this->_arrSelectedCoupons ) ) {
					return true;
				}

				while ( $couponExistsQuery->have_posts() ) {
					$couponExistsQuery->the_post();

					$this->_arrCouponIds_cached[ get_post_meta( $couponExistsQuery->post->ID, '_fd_coupon_lomadee_id', true ) ] = true;
				}
			}
		}

		return array_key_exists( $couponID, $this->_arrCouponIds_cached );
	}

	private function setCouponExistente( $coupon ) {
		$this->_cuponsExistentes[] = $coupon;
	}

	private function getCouponsExistentes() {
		return $this->_cuponsExistentes;
	}

	private function getCountCouponsExistentes() {
		return count( $this->getCouponsExistentes() );
	}

	private function setErrorOnInsertCoupon( $coupon ) {
		$this->_errorOnInsertCoupons[] = $coupon;
	}


	private function hasErrorOnInsert() {
		return (bool) $this->_errorOnInsertCoupons;
	}

	private function hasCouponsRepetidos() {
		return (bool) $this->getCouponsExistentes();
	}

	private function getFeedbackMessageText( $hasInsertedCoupon ) {
		$message = '';
		if ( $hasInsertedCoupon ) {
			$urlCoupons = admin_url() . 'edit.php?post_type=shop_coupon';
			$message    = $hasInsertedCoupon . " cupons importados com sucesso!<br>Verifique nos seus <a href='" . $urlCoupons . "' target='_blank'>Cupons</a>.<br><br>";
		}

		if ( $this->hasErrorOnInsert() ) {
			$message .= '<div class="fd-text-left">';
			$message .= "<strong>Erro ao inserir:</strong> <br>";
			$message .= $this->getCouponsComErroAoInserirTextList();
			$message .= '<br><br></div>';
		}

		if ( $this->hasCouponsRepetidos() ) {
			$message .= '<div class="fd-text-left">';
			$message .= '<strong>' . $this->getCountCouponsExistentes() . ' cupons repetidos e não inseridos: </strong><br><br>';
			$message .= $this->getCouponsRepetidosTextList();
			$message .= '</div>';
		}

		return $message;
	}

	private function getCouponsComErroAoInserirTextList() {
		$log = '';
		foreach ( $this->_errorOnInsertCoupons as $coupon ) {
			$log .= $coupon->counter . '. ' . $coupon->code . "<br>";
		}

		return $log;
	}

	private function getCouponsRepetidosTextList() {
		$log = '';
		foreach ( $this->getCouponsExistentes() as $cupon ) {
			$log .= $cupon->counter . '. ' . $cupon->code . "<br>";
		}

		return $log;
	}

	private function getFeedbackMessageType() {
		if ( $this->hasErrorOnInsert() ) {
			return 'warning';
		} elseif ( $this->hasCouponsRepetidos() ) {
			return 'information';
		}

		return 'success';
	}

	private function getFeedbackTimeout( $message ) {
		if ( ! $this->hasErrorOnInsert() && ! $this->hasCouponsRepetidos() ) {
			return 4000;
		}

		return strlen( $message ) * 70;
	}
}