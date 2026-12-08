<?php

class alv2 {

	protected $_appToken = '';

	protected $_sourceId = '';

	protected $_environment = 'api';

	protected $_sandboxLink = 'sandbox-api';

	//protected $_developing = false;

	// Const Services
	const _BESTSELLERS = '_bestsellers';
	const _SEARCH = '_search';
	const _ALL = '_all';
	const _ID = '_id';
	const _PRODUCT = '_product';
	const _CATEGORY = '_category';
	const _STORE = '_store';
	const _COUPON_CATEGORIES = '_categories';
	const _COUPON_STORE = '_stores';

	public function __construct( $applicationId, $sourceId ) {
		$this->setAppToken( $applicationId );
		$this->setSourceId( $sourceId );
		//$this->setSandbox();
	}

	protected function _getContent( $resourceName, $serviceName, array $args = array(), $objectId = '' ) {
		if ( ! function_exists( 'curl_init' ) ) {
			throw new RuntimeException( 'A extensão CURL do PHP está desabilitada. Habilite-a para o funcionamento da classe.' );
		}

		if ( ! empty( $this->_sourceId ) ) {
			$args['sourceId'] = $this->_sourceId;
		}

		$queryArgs = http_build_query( $args );
		$url       = "https://{$this->getEnvironment()}.lomadee.com/v3/1510930263100ac55cf1f/{$resourceName}/{$serviceName}/{$objectId}?{$queryArgs}";
		//echo $url;die;
		$curl = curl_init();
		curl_setopt( $curl, CURLOPT_URL, $url );
		curl_setopt( $curl, CURLOPT_RETURNTRANSFER, true );
		$retorno = curl_exec( $curl );
		curl_close( $curl );

		//WA: some clients have Curl not updated
		if ( empty( $retorno ) ) {
			$retorno = file_get_contents( $url );
		}

		return $retorno;
	}

	public function setAppToken( $applicationId ) {
		if ( empty( $applicationId ) ) {
			throw new InvalidArgumentException( 'ID da aplicação (App-token) não pode ser vazio.' );
		}

		$this->_appToken = $applicationId;
	}

	public function getAppToken() {
		return $this->_appToken;
	}

	public function setSourceId( $sourceId ) {
		if ( empty( $sourceId ) ) {
			throw new InvalidArgumentException( 'Source ID não pode ser vazio.' );
		}
		$this->_sourceId = $sourceId;
	}

	public function getSourceId() {
		return $this->_sourceId;
	}

	private function _setEnvironment( $environment ) {
		$this->_environment = $environment;
	}

	public function getEnvironment() {
		return $this->_environment;
	}

	public function setSandbox() {
		$this->_setEnvironment( $this->_sandboxLink );
	}

	private function _validateParams( array $args ) {
		if ( isset( $args['keyword'] ) ) {
			$args['keyword'] = trim( (string) $args['keyword'] );

			if ( empty( $args['keyword'] ) ) {
				throw new Exception( 'A palavra-chave não pode ser vazia' );
			}
		}

		if ( isset( $args['categoryId'] ) ) {
			$args['categoryId'] = (int) $args['categoryId'];

			if ( $args['categoryId'] < 0 ) {
				throw new Exception( 'O id da categoria deve ser maior ou igual a zero' );
			}
		}

		if ( isset( $args['productId'] ) ) {
			$args['productId'] = (int) $args['productId'];

			if ( $args['productId'] < 0 ) {
				throw new Exception( 'O id do produto deve ser maior ou igual a zero' );
			}
		}

		if ( isset( $args['storeId'] ) ) {
			$args['storeId'] = (int) $args['storeId'];

			if ( $args['storeId'] < 0 ) {
				throw new Exception( 'O id da loja/anunciante deve ser maior ou igual a zero' );
			}
		}

		//TODO parametro pbrigatorio para o serviceName array k=>v
		// pegar apenas os parametros do servico
		//TODO page, size, storeId, sort, filters

		return $args;

	}

	private function _getObjectId( &$args, $serviceName ) {
		$objectId = '';

		if ( isset( $args['categoryId'] ) && in_array( $serviceName, array(
				alv2::_CATEGORY,
				alv2::_ID
			) )
		) {
			$objectId = $args['categoryId'];
			unset( $args['categoryId'] );
		}

		if ( isset( $args['productId'] ) && in_array( $serviceName, array(
				alv2::_PRODUCT,
				alv2::_ID
			) )
		) {
			$objectId = $args['productId'];
			unset( $args['productId'] );
		}

		if ( isset( $args['offerId'] ) && in_array( $serviceName, array( alv2::_ID ) ) ) {
			$objectId = $args['offerId'];
			unset( $args['offerId'] );
		}

		if ( isset( $args['storeId'] ) && in_array( $serviceName, array( alv2::_STORE ) ) ) {
			$objectId = $args['storeId'];
			unset( $args['storeId'] );
		}

		return $objectId;
	}

	public function findOffer( $serviceName, $args = array() ) {

		$objectId = $this->_getObjectId( $args, $serviceName );

		return $this->_getContent( 'offer', $serviceName, $this->_validateParams( $args ), $objectId );
	}

	public function findProducts( $serviceName, $args = array() ) {
		$objectId = $this->_getObjectId( $args, $serviceName );

		return $this->_getContent( 'product', $serviceName, $this->_validateParams( $args ), $objectId );
	}

	public function findCategories( $serviceName, $args = array() ) {
		$objectId = $this->_getObjectId( $args, $serviceName );

		return $this->_getContent( 'category', $serviceName, $this->_validateParams( $args ), $objectId );
	}

	public function findLojas( $serviceName, $args = array() ) {
		$objectId = $this->_getObjectId( $args, $serviceName );

		return $this->_getContent( 'store', $serviceName, $this->_validateParams( $args ), $objectId );
	}

	public function findCupons( $serviceName, $args = array() ) {
		$objectId = $this->_getObjectId( $args, $serviceName );

		return $this->_getContent( 'coupon', $serviceName, $this->_validateParams( $args ), $objectId );
	}

	/**
	 * Search for an offer with offer id and store id;
	 * returns it on success or false on error
	 *
	 * @param $offer_id
	 * @param $store_id
	 *
	 * @return bool
	 */
	public function getOfertaByStoreIdAndSKU( $offer_id, $store_id ) {

		$response = $this->findOffer( alv2::_ID, array( 'storeId' => $store_id, 'offerId' => $offer_id ) );
		$response = json_decode( $response );

		if ( $this->isValidResponse( $response ) ) {
			return $response->offers;
		}

		return false;
	}

	public function isValidResponse( $response ) {
		return
			! empty( $response ) &&
			property_exists( $response, 'requestInfo' ) && property_exists( $response->requestInfo, 'message' ) && $response->requestInfo->message === 'SUCCESS' &&
			property_exists( $response, 'requestInfo' ) && property_exists( $response->requestInfo, 'status' ) && $response->requestInfo->status === 'OK';
	}

}