<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdUpdate extends Fd_Base {

	public function __construct() {
		parent::__construct();

		add_action( 'wp_ajax_fd_do_update', array( $this, 'fd_do_update' ) );
	}

	/**
	 * @return string
	 */
	public function getLastUpdate() {
		$date = $this->getOptions( 'fd_update_offers_last_updated' );

		return $date ? $date : 'Nenhuma atualização realizada';
	}

	/**
	 * @return int
	 */
	public function getTotalOffers() {

		return (int) $this->getTotalOffersImported();
	}

	/** Busca total de ofertas do fastdee no bd
	 *
	 * @param bool $afterVersion2_4
	 *
	 * @return string|int
	 */
	private function getTotalOffersImported( $afterVersion2_4 = false ) {

		if ( $afterVersion2_4 ) {
			$key = FdOfertas::_FD_OFFER_FASTDEE_ID;
		} else {
			$key = FdOfertas::_FD_OFFER_LOMADEE_ID;
		}

		$query = new WP_Query(
			array(
				'post_type'  => 'product',
				'meta_query' => array(
					array(
						'key'     => $key,
						'compare' => 'EXISTS'
					),
				)
			)
		);

		if ( $query ) {
			return $query->found_posts;
		}

		return false;
	}


	/**
	 * @return int
	 */
	public function getTotalUpdated() {
		return (int) $this->getOptions( 'fd_update_offers_total_offers_updated' );
	}

	/**
	 *
	 */
	public function fd_do_update() {

		$updateAll = array_key_exists( '_all', $_POST ) ? filter_var( $_POST['_all'], FILTER_VALIDATE_BOOLEAN ) : false;
		// todo add comecar em

		date_default_timezone_set( 'America/Sao_Paulo' );
		$date = new DateTime();//ajustar a hora do servidor
		$date = $date->format( 'd/m/Y H:i' );
		$this->setOption( 'fd_update_offers_last_updated', $date );

		$page          = 0;
		$_QTD_PER_LOOP = 100;

		// get offset, if stoped, broken conection ...
		if ( ! $updateAll ) {
			$offersUpdated = (int) $this->getOptions( 'fd_update_offers_total_offers_updated' );
			if ( $offersUpdated ) {
				$page = floor( $offersUpdated / $_QTD_PER_LOOP );// 13/10 -1.3 => 1   (page 2)
			}

			$totalOffers = $this->getTotalOffersImported( true );

			if ( $offersUpdated >= $totalOffers ) {
				$this->setOption( 'fd_update_offers_total_offers_updated', 0 );
				echo json_encode( array( 'continue' => false, 'qtdAtualizado' => $offersUpdated ) );
				wp_die();
			}
		}

		$offset        = $page * $_QTD_PER_LOOP;
		$offersUpdated = $offset; //reset qtd atualizado

		global $wpdb;

		// busca só os que tem tem fd_id (antigos <v2.4 ficarao sem) //TODO trocar por fd base get_posts_with_fastdee_id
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
				LIMIT $_QTD_PER_LOOP
				OFFSET $offset";

		$products = $wpdb->get_results( $queryString, OBJECT );

		if ( $products ) {

			foreach ( $products as $product ) {
				$fastdeeId = (string) $product->_fd_offer_fastdee_id;

				$fastdeeId = $this->parseFdId( $fastdeeId );
				$store_id  = $fastdeeId['store_id'];
				$offer_id  = $fastdeeId['offer_id'];

				if ( $this->update_offer( $product->post_id, $store_id, $offer_id ) ) {
					//atualizou
				} else {
					// todos:
					// tenta de novo, se nao der:
					// cria log com id da oferta que não exite mais
					// apagar?
				}

				$offersUpdated ++;
				$this->setOption( 'fd_update_offers_total_offers_updated', $offersUpdated );
			}

			$boolContinue = true;
		} else {
			$offersUpdated = 0;
			$boolContinue  = false;
			$this->setOption( 'fd_update_offers_total_offers_updated', 0 );
		}

		echo json_encode( array( 'continue' => $boolContinue, 'qtdAtualizado' => $offersUpdated ) );// retorna status pro js
		wp_die();
	}

	private function update_offer( $post_id, $store_id, $offer_id ) {

		$offer = $this->getLomadeAccess()->getOfertaByStoreIdAndSKU( $offer_id, $store_id );
		if ( $offer && isset( $offer[0] ) ) {
			$offer = $offer[0];

			$offerName = $offer->name;

			if ( $this->getOptions( 'fd_show_store_on_pname' ) === 'true' ) {
				$offerName .= ' (Entregue por ' . $offer->store->name . ') ';
			}

			// todo add periodo exibicao
			if ( $this->getOptions( 'fd_show_black_friday_pname' ) === 'true' ) {
				$offerName .= ' - Black Friday 2018';
			}

			wp_update_post( array(
				'ID'         => $post_id,
				'post_title' => $offerName // TODO Fdp
			) );

			wp_set_object_terms( $post_id, $offer->store->name, FD_WC_LOMADEE_STORE_TAXONOMY );

			return
				true === update_post_meta( $post_id, '_price', $offer->price ) &&
				true === update_post_meta( $post_id, '_regular_price', $offer->price ) &&
				true === update_post_meta( $post_id, '_product_url', $offer->link );

		} else if ( $this->getOptions( 'fd_update_remover_produto_inexistente' ) === 'true' ) {
			wp_update_post( array(
				'ID'          => $post_id,
				'post_status' => 'trash'
			) );

		}

		return false;
	}
}