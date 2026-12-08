<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Fd_Base {

	private $lomadeAccess = null;

	private $options = array();

	private $sourceID = null;

	public function __construct() {
		// Get FD Settings and init-all
		$this->setOptions();

		$this->sourceID = 0;
		if ( isset( $this->options['fd_sourceID'] ) ) {
			$this->sourceID = (int) $this->options['fd_sourceID'];
		}

		if ( 0 !== $this->sourceID ) {
			$this->lomadeAccess = new alv2( FASTDEE_APP_TOKEN, $this->sourceID );
			//$this->lomadeAccess->setSandbox();
		}

	}

	public function temSourceId() {
		return (bool) $this->sourceID;
	}

	public function getSourceID() {
		return $this->sourceID ? $this->sourceID : '';
	}

	// add em options
	public function getOptions( $option = false ) {
		if ( $option && is_array( $this->options ) ) {
			return array_key_exists( $option, $this->options ) ? $this->options[ $option ] : null;
		}

		return $this->options;
	}

	private function setOptions() {
		$this->options = get_option( 'fd_settings' );
	}

	public function setOption( $option, $value ) {
		$options            = $this->getOptions();
		$options[ $option ] = $value;

		if ( $value === null ) {
			unset( $options[ $option ] );
		}

		$r = update_option( 'fd_settings', $options );
		$this->setOptions();

		return $r;
	}

	public function deleteOption( $option ) {
		return $this->setOption( $option, null );
	}

	//

	public function getLomadeAccess() {
		return $this->lomadeAccess;
	}

	public function get_pagination_offers_number() {
		$nOffers = (int) $this->getOptions( 'fd_n_offers_page' );
		if ( $nOffers < 10 || $nOffers > 100 ) {
			$nOffers = 10;
		}

		return $nOffers;
	}

	public function fd_imgHandler() {
		return Fd_Img_Handler::instance();
	}

	/**
	 * Temporary
	 */
	public static function getStoreIds() {
		return array(
			5754 => 'ponto-frio',
			5755 => 'extra',
			5756 => 'casas-bahia',
			5576 => 'walmart',
			5632 => "americanas",
			5766 => "submarino",
			5644 => "shoptime",
			6078 => "electrolux",
			5860 => 'ricardo-eletro',
			5800 => 'mega-mamute',
			27   => 'saraiva',
			5630 => 'carrefour',
			5787 => 'fast-shop',
			5731 => 'fnac',
			5545 => 'sepha',
			5751 => 'mobly',
			5714 => 'centauro',
			5876 => 'livraria-cultura',
			5772 => 'livraria-da-folha',
			5840 => 'ri-happy',
			6017 => 'havan',
			6024 => 'multi-ar',
			6037 => 'pneu-store',
			6041 => 'pb-kids',
			5861 => 'anna-pegova',
			5783 => 'netshoes',
			5901 => 'nike',
			5798 => 'lenovo-brasil',
			6053 => 'buscape-viagens',
			5777 => 'sephora',
			11   => 'livraria-da-travessa',
			158  => 'polishop',
			2853 => 'loccitane',
			5866 => 'clube-do-ricardo',
			5896 => 'mxt-shop',
			5925 => 'liquidae',
			5947 => 'strawberry-net',
			5951 => 'classic-tennis',
			5952 => 'sieno-perfumes',
			5953 => 'zattini',
			5966 => 'futfanatics',
			5968 => 'mash',
			5979 => 'clube-do-malte',
			5986 => 'click-bus',
			5998 => 'loccitane-au-bresil',
			6003 => 'viajanet',
			6004 => 'calcados-online',
			6005 => 'super-muffato',
			6012 => 'olho-fashion',
			6016 => 'imaginarium',
			6022 => 'drogaria-sao-paulo',
			6023 => 'drogaria-pacheco',
			6026 => 'econtabilista',
			6027 => 'joias-lulean',
			6028 => 'okulos',
			6033 => 'multiLaser',
			6035 => 'bon-prix',
			6039 => 'chico-rei',
			6044 => 'monama',
			6052 => 'geração-pet',
			6055 => 'new-balance',
			6057 => 'tvz',
			6058 => 'kikos-fitness',
			6059 => 'jansports',
			6064 => 'rede-schumann',
			6071 => 'snowland',
			6087 => 'taqi',
			6088 => 'iplace',
			6090 => 'jocar',
			6091 => 'monte-carlo-joias',
			6075 => "ikesaki",
			6104 => "repassa",
			6107 => "popup",
			6108 => "shoulder",
			6113 => "quantum",
			1    => "buscape",
			5987 => "comprei-e-meu",
			5992 => "amazon",
			5996 => "kipling",
			6002 => "moda-it",
			6056 => "hope",
			6062 => "darwin6",
			6073 => "go-paleo",
			6082 => "cabeleza",
			6092 => "amissima",
			6093 => "icabelos",
			6101 => "schutz",
			6106 => "oculos-shop",
			6110 => "aramis",
			6111 => "asus",
			6121 => "lojas-pompeia",
			6122 => "valejet",
			6123 => "beline",
			6124 => "sambaplay",
			6126 => "vaio",
		);
	}

	public function getLojaById( $id ) {
		if ( ! $id ) {
			return null;
		}

		$arrStores = FdUtil::getStoreIds();
		if ( array_key_exists( $id, $arrStores ) ) {
			return $arrStores[ $id ];
		}

		return null;
	}

	/**
	 * Gets fdid and return store and offer ids
	 *
	 * @param $fastdeeId
	 *
	 * @return array
	 */
	public static function parseFdId( $fastdeeId ) {
		if ( ! $fastdeeId ) {
			return array( 'store_id' => null, 'offer_id' => null );
		}

		$strLimite = strrchr( $fastdeeId, '_' );
		$limite    = strpos( $fastdeeId, $strLimite );

		$store_id = (int) substr( $fastdeeId, $limite + 1 );
		$offer_id = substr( $fastdeeId, 0, $limite );

		return array( 'store_id' => $store_id, 'offer_id' => $offer_id );
	}


	/**
	 * searches for post and gets its fdid
	 *
	 * @param bool $post_id
	 * @param bool $limit
	 * @param bool $offset
	 *
	 * @return array|null|object
	 */
	public static function get_posts_with_fastdee_id( $post_id = false, $limit = false, $offset = false ) {
		global $wpdb;
		$by_post_id = '';
		if ( $post_id ) {
			$by_post_id = " $wpdb->posts.ID = $post_id AND ";
		}

		$_limit = '';
		if ( $limit !== false ) {
			$_limit = " LIMIT $limit ";
		}

		$_offset = '';
		if ( $offset !== false ) {
			$_offset = " OFFSET $offset ";
		}

		$queryString = "
				SELECT
					$wpdb->posts.ID as post_id,
					mt_offer_id.meta_value as _fd_offer_fastdee_id
				FROM $wpdb->posts  
				LEFT JOIN $wpdb->postmeta AS mt_offer_id ON ( $wpdb->posts.ID = mt_offer_id.post_id )  
				WHERE 
				" . $by_post_id . "
				$wpdb->posts.post_type = 'product' 
				AND (
					$wpdb->posts.post_status = 'publish' 
					OR $wpdb->posts.post_status = 'future' 
					OR $wpdb->posts.post_status = 'draft' 
					OR $wpdb->posts.post_status = 'pending' 
					OR $wpdb->posts.post_status = 'private'
				)
				AND mt_offer_id.post_id IS NOT NULL
				AND mt_offer_id.meta_key = '_fd_offer_fastdee_id'
				" . $_limit . "
				" . $_offset . ";";

		global $wpdb;

		return $wpdb->get_results( $queryString, OBJECT );
	}

	/**
	 * Busca thumbnail do produto ou thumbnail da oferta
	 *
	 * @param $offer
	 *
	 * @return mixed
	 */
	public function getProductImage( $offer ) {
		if ( property_exists( $offer, 'product' ) && property_exists( $offer->product, 'thumbnail' ) && $offer->product->thumbnail
		     && property_exists( $offer->product->thumbnail, 'url' ) && $offer->product->thumbnail->url ) {
			return $offer->product->thumbnail->url;
		}

		return $offer->thumbnail;
	}

	public function getProductName( $offer ) {
		if ( property_exists( $offer, 'product' ) && property_exists( $offer->product, 'shortName' ) ) {
			$shortname = $offer->product->shortName;
		} else {
			$shortname = wp_trim_words( $offer->name, 5, '...' );
		}

		return $shortname;
	}

	public function getOfferName( $offer, $force_get_short_name = false ) {
		if ( ! $force_get_short_name && property_exists( $offer, 'offer' ) && property_exists( $offer->offer, 'shortName' ) ) {
			$shortname = $offer->offer->shortName;
		} else {
			$shortname = wp_trim_words( $offer->name, 5, '...' );
		}

		return $shortname;
	}

}