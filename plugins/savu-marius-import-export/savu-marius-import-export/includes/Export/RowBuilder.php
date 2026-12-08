<?php
/**
 * Rândurile exportului în formatul plugin-ului: un rând pentru produs, apoi câte un rând pentru fiecare variație.
 * Valorile sunt scrise exact în forma pe care o citește motorul de import (Engine\Importer, Engine\Dataset),
 * ca un export să se reimporte fără mapare și fără pierderi.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Export;

use WC_Product;
use WC_Product_Attribute;

defined( 'ABSPATH' ) || exit;

/**
 * Produs → rânduri (antet => valoare).
 */
class RowBuilder {

	/**
	 * Separatorul listelor (imagini, categorii, etichete, valori de atribute), recunoscut de import.
	 */
	const LIST_SEP = '|';

	/**
	 * Separatorul ierarhiei categoriilor.
	 */
	const HIER_SEP = '>';

	/**
	 * Meta-urile care nu se exportă: interne WordPress / WooCommerce sau deja exportate ca alte coloane.
	 */
	const META_SKIP = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_thumbnail_id', '_product_image_gallery', '_product_attributes', '_price', '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to', '_sku', '_stock', '_stock_status', '_manage_stock', '_backorders', '_weight', '_length', '_width', '_height', '_tax_status', '_tax_class', '_visibility', '_featured', '_virtual', '_downloadable', '_sold_individually', '_purchase_note', '_product_url', '_button_text', '_upsell_ids', '_crosssell_ids', '_variation_description', '_product_version', '_wc_average_rating', '_wc_rating_count', '_wc_review_count', '_smie_job', 'total_sales', '_download_expiry', '_download_limit', '_downloadable_files', '_low_stock_amount', '_global_unique_id', '_children', '_default_attributes', '_wp_attached_file', '_wp_attachment_metadata', '_wp_page_template', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_wc_cog_cost', '_cogs_total_value' );

	/**
	 * Coloanele alese.
	 *
	 * @var string[]
	 */
	private $columns;

	/**
	 * Meta-urile alese (chei exacte).
	 *
	 * @var string[]
	 */
	private $meta;

	/**
	 * Cache: ID termen => calea categoriei.
	 *
	 * @var array<int, string>
	 */
	private $paths = array();

	/**
	 * Constructor.
	 *
	 * @param string[] $columns Coloanele alese (Columns::normalize).
	 * @param string[] $meta    Meta-urile alese.
	 */
	public function __construct( array $columns, array $meta = array() ) {
		$this->columns = Columns::normalize( $columns );
		$this->meta    = array_values( array_diff( array_map( 'strval', $meta ), self::META_SKIP ) );
	}

	/**
	 * Rândurile unui produs: produsul, apoi variațiile lui (pentru produsele variabile).
	 *
	 * @param WC_Product $product Produsul (nu o variație).
	 * @return array[] Rânduri antet => valoare, în ordinea coloanelor.
	 */
	public function rows( WC_Product $product ) {
		$rows = array( $this->row( $product, null ) );
		foreach ( self::variation_ids( $product ) as $vid ) {
			$variation = wc_get_product( $vid );
			if ( $variation ) {
				$rows[] = $this->row( $variation, $product );
			}
		}
		return $rows;
	}

	/**
	 * Variațiile unui produs variabil. Când produsul e la gunoi, WooCommerce își mută și variațiile la gunoi,
	 * iar get_children() nu le mai întoarce: le citim direct, cu statusul „trash”.
	 *
	 * @param WC_Product $product Produsul.
	 * @return int[]
	 */
	public static function variation_ids( WC_Product $product ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		if ( 'trash' !== $product->get_status( 'edit' ) ) {
			return $product->get_children();
		}
		return wp_parse_id_list(
			get_posts(
				array(
					'post_parent' => $product->get_id(),
					'post_type'   => 'product_variation',
					'post_status' => 'trash',
					'orderby'     => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
					'fields'      => 'ids',
					'numberposts' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- toate variațiile produsului.
				)
			)
		);
	}

	/**
	 * Un rând.
	 *
	 * @param WC_Product      $p      Produsul sau variația.
	 * @param WC_Product|null $owner Părintele (pentru variații).
	 * @return array
	 */
	private function row( WC_Product $p, $owner ) {
		$is_var = null !== $owner;
		$row    = array();
		foreach ( $this->columns as $key ) {
			if ( 'attributes' === $key ) {
				$row += $this->attributes( $p, $owner );
				continue;
			}
			$row[ Columns::FIXED[ $key ][1] ] = (string) $this->value( $key, $p, $owner, $is_var );
		}
		foreach ( $this->meta as $meta_key ) {
			$row[ $meta_key ] = self::meta_value( get_post_meta( $p->get_id(), $meta_key, true ) );
		}
		return $row;
	}

	/**
	 * Valoarea unei coloane fixe.
	 *
	 * @param string          $key    Coloana.
	 * @param WC_Product      $p      Produsul sau variația.
	 * @param WC_Product|null $owner  Părintele.
	 * @param bool            $is_var E variație.
	 * @return string|int|float
	 */
	private function value( $key, WC_Product $p, $owner, $is_var ) {
		switch ( $key ) {
			case 'id':
				return $p->get_id();
			case 'type':
				return $p->get_type();
			case 'sku':
				return $p->get_sku( 'edit' );
			case 'parent':
				return $is_var ? ( '' !== $owner->get_sku( 'edit' ) ? $owner->get_sku( 'edit' ) : $owner->get_id() ) : '';
			case 'title':
				return $p->get_name( 'edit' );
			case 'content':
				return $is_var ? '' : $p->get_description( 'edit' );
			case 'excerpt':
				return $is_var ? '' : $p->get_short_description( 'edit' );
			case 'slug':
				return $is_var ? '' : self::slug( $p );
			case 'status':
				return $p->get_status( 'edit' );
			case 'date':
				return $p->get_date_created( 'edit' ) ? $p->get_date_created( 'edit' )->date_i18n( 'Y-m-d H:i:s' ) : '';
			case 'permalink':
				return get_permalink( $p->get_id() );
			case 'regular_price':
				return $p->is_type( 'variable' ) ? '' : $p->get_regular_price( 'edit' );
			case 'sale_price':
				return $p->is_type( 'variable' ) ? '' : $p->get_sale_price( 'edit' );
			case 'sale_from':
				return $p->get_date_on_sale_from( 'edit' ) ? $p->get_date_on_sale_from( 'edit' )->date_i18n( 'Y-m-d H:i:s' ) : '';
			case 'sale_to':
				return $p->get_date_on_sale_to( 'edit' ) ? $p->get_date_on_sale_to( 'edit' )->date_i18n( 'Y-m-d H:i:s' ) : '';
			case 'manage_stock':
				return self::yes( $p->get_manage_stock( 'edit' ) );
			case 'stock':
				return $p->get_manage_stock( 'edit' ) ? (string) $p->get_stock_quantity( 'edit' ) : '';
			case 'stock_status':
				return $p->get_stock_status( 'edit' );
			case 'backorders':
				return $p->get_backorders( 'edit' );
			case 'categories':
				return $is_var ? '' : $this->category_paths( $p->get_category_ids( 'edit' ) );
			case 'tags':
				return $is_var ? '' : self::term_names( $p->get_tag_ids( 'edit' ), 'product_tag' );
			case 'image_url':
				return $this->images( $p, $is_var, 'url' );
			case 'images_filename':
				return $this->images( $p, $is_var, 'filename' );
			case 'images_title':
				return $this->images( $p, $is_var, 'title' );
			case 'images_id':
				return $this->images( $p, $is_var, 'id' );
			case 'images_path':
				return $this->images( $p, $is_var, 'path' );
			case 'weight':
			case 'length':
			case 'width':
			case 'height':
				return $p->{'get_' . $key}( 'edit' );
			case 'shipping_class':
				return self::term_names( $p->get_shipping_class_id( 'edit' ) ? array( $p->get_shipping_class_id( 'edit' ) ) : array(), 'product_shipping_class' );
			case 'tax_status':
				return $p->get_tax_status( 'edit' );
			case 'tax_class':
				$tc = $p->get_tax_class( 'edit' );
				return '' === $tc ? 'standard' : $tc;
			case 'visibility':
				return $is_var ? '' : $p->get_catalog_visibility( 'edit' );
			case 'featured':
				return $is_var ? '' : self::yes( $p->get_featured( 'edit' ) );
			case 'purchase_note':
				return $is_var ? '' : $p->get_purchase_note( 'edit' );
			case 'product_url':
				return $p->is_type( 'external' ) ? $p->get_product_url( 'edit' ) : '';
			case 'button_text':
				return $p->is_type( 'external' ) ? $p->get_button_text( 'edit' ) : '';
			case 'menu_order':
				return $p->get_menu_order( 'edit' );
			case 'reviews':
				return $is_var ? '' : ( $p->get_reviews_allowed( 'edit' ) ? 'open' : 'closed' );
			case 'sold_individually':
				return $is_var ? '' : self::yes( $p->get_sold_individually( 'edit' ) );
			case 'virtual':
				return self::yes( $p->get_virtual( 'edit' ) );
			case 'downloadable':
				return self::yes( $p->get_downloadable( 'edit' ) );
			case 'variation_description':
				return $is_var ? $p->get_description( 'edit' ) : '';
			case 'upsells':
				return $is_var ? '' : self::skus( $p->get_upsell_ids( 'edit' ) );
			case 'cross_sells':
				return $is_var ? '' : self::skus( $p->get_cross_sell_ids( 'edit' ) );
			case 'author':
			case 'author_email':
				$user = get_userdata( (int) get_post_field( 'post_author', $is_var ? $owner->get_id() : $p->get_id() ) );
				if ( ! $user ) {
					return '';
				}
				return 'author' === $key ? $user->user_login : $user->user_email;
			case 'password':
				return $is_var ? '' : $p->get_post_password( 'edit' );
		}
		return '';
	}

	/**
	 * Coloanele de atribute ale unui rând, în formatul recunoscut de import:
	 * „Attribute Name (Etichetă)”, „Attribute Value (Etichetă)”, plus In Variations / Is Visible / Is Taxonomy / Position
	 * pe rândul produsului. Pe rândul unei variații: numele și valoarea ei.
	 *
	 * @param WC_Product      $p      Produsul sau variația.
	 * @param WC_Product|null $owner  Părintele.
	 * @return array
	 */
	private function attributes( WC_Product $p, $owner ) {
		$out = array();
		if ( $owner ) {
			$defs = $owner->get_attributes( 'edit' );
			foreach ( $p->get_attributes( 'edit' ) as $name => $value ) {
				$def   = isset( $defs[ $name ] ) ? $defs[ $name ] : null;
				$label = self::attribute_label( $name, $def );
				if ( taxonomy_exists( $name ) && '' !== (string) $value ) {
					$term  = get_term_by( 'slug', $value, $name );
					$value = $term ? $term->name : $value;
				}
				$out[ 'Attribute Name (' . $label . ')' ]  = self::attribute_name( $name, $def );
				$out[ 'Attribute Value (' . $label . ')' ] = (string) $value;
			}
			return $out;
		}
		foreach ( $p->get_attributes( 'edit' ) as $name => $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute ) {
				continue;
			}
			$label                                     = self::attribute_label( $name, $attr );
			$values                                    = $attr->is_taxonomy() ? wp_list_pluck( $attr->get_terms() ? $attr->get_terms() : array(), 'name' ) : $attr->get_options();
			$out[ 'Attribute Name (' . $label . ')' ]  = self::attribute_name( $name, $attr );
			$out[ 'Attribute Value (' . $label . ')' ] = implode( self::LIST_SEP, array_map( 'strval', $values ) );
			$out[ 'Attribute In Variations (' . $label . ')' ] = self::yes( $attr->get_variation() );
			$out[ 'Attribute Is Visible (' . $label . ')' ]    = self::yes( $attr->get_visible() );
			$out[ 'Attribute Is Taxonomy (' . $label . ')' ]   = self::yes( $attr->is_taxonomy() );
			$out[ 'Attribute Position (' . $label . ')' ]      = (string) $attr->get_position();
		}
		return $out;
	}

	/**
	 * Eticheta unui atribut (pentru antet): eticheta globală sau numele atributului custom.
	 *
	 * @param string                    $name Cheia (pa_marime sau numele custom).
	 * @param WC_Product_Attribute|null $attr Definiția.
	 * @return string
	 */
	private static function attribute_label( $name, $attr ) {
		if ( taxonomy_exists( $name ) ) {
			// Direct din lista atributelor WooCommerce: wc_attribute_label() depinde de lista încărcată la pornire.
			$labels = wc_get_attribute_taxonomy_labels();
			$slug   = 0 === strpos( $name, 'pa_' ) ? substr( $name, 3 ) : $name;
			return isset( $labels[ $slug ] ) ? $labels[ $slug ] : wc_attribute_label( $name );
		}
		return $attr instanceof WC_Product_Attribute ? $attr->get_name() : $name;
	}

	/**
	 * Valoarea „Attribute Name”: slug-ul fără „pa_” pentru atributele globale, numele pentru cele custom.
	 *
	 * @param string                    $name Cheia.
	 * @param WC_Product_Attribute|null $attr Definiția.
	 * @return string
	 */
	private static function attribute_name( $name, $attr ) {
		if ( taxonomy_exists( $name ) ) {
			return 0 === strpos( $name, 'pa_' ) ? substr( $name, 3 ) : $name;
		}
		return $attr instanceof WC_Product_Attribute ? $attr->get_name() : $name;
	}

	/**
	 * Imaginile (principala, apoi galeria) ca listă.
	 *
	 * @param WC_Product $p      Produsul.
	 * @param bool       $is_var E variație (doar imaginea principală).
	 * @param string     $kind   url | filename | title | id | path.
	 * @return string
	 */
	private function images( WC_Product $p, $is_var, $kind ) {
		$ids = array_filter( array_merge( array( (int) $p->get_image_id( 'edit' ) ), $is_var ? array() : array_map( 'intval', $p->get_gallery_image_ids( 'edit' ) ) ) );
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			switch ( $kind ) {
				case 'url':
					$v = wp_get_attachment_url( $id );
					break;
				case 'filename':
					$v = wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) );
					break;
				case 'title':
					$v = get_the_title( $id );
					break;
				case 'path':
					$v = get_attached_file( $id );
					break;
				default:
					$v = $id;
			}
			if ( '' !== (string) $v && false !== $v ) {
				$out[] = (string) $v;
			}
		}
		return implode( self::LIST_SEP, $out );
	}

	/**
	 * Căile categoriilor: „Părinte>Copil”, separate prin „|”.
	 *
	 * @param int[] $ids Termenii.
	 * @return string
	 */
	private function category_paths( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! isset( $this->paths[ $id ] ) ) {
				$names = array();
				$term  = get_term( $id, 'product_cat' );
				while ( $term && ! is_wp_error( $term ) ) {
					array_unshift( $names, $term->name );
					$term = $term->parent ? get_term( $term->parent, 'product_cat' ) : null;
				}
				$this->paths[ $id ] = implode( self::HIER_SEP, $names );
			}
			if ( '' !== $this->paths[ $id ] ) {
				$out[] = $this->paths[ $id ];
			}
		}
		sort( $out );
		return implode( self::LIST_SEP, $out );
	}

	/**
	 * Numele unor termeni, separate prin „|”.
	 *
	 * @param int[]  $ids      Termenii.
	 * @param string $taxonomy Taxonomia.
	 * @return string
	 */
	private static function term_names( array $ids, $taxonomy ) {
		$out = array();
		foreach ( $ids as $id ) {
			$term = get_term( (int) $id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = $term->name;
			}
		}
		sort( $out );
		return implode( self::LIST_SEP, $out );
	}

	/**
	 * SKU-urile unor produse (ID-ul, dacă produsul nu are SKU).
	 *
	 * @param int[] $ids Produsele.
	 * @return string
	 */
	private static function skus( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$sku   = (string) get_post_meta( (int) $id, '_sku', true );
			$out[] = '' !== $sku ? $sku : (string) (int) $id;
		}
		return implode( self::LIST_SEP, $out );
	}

	/**
	 * Slug-ul produsului; pentru produsele de la gunoi, slug-ul original (fără „__trashed”).
	 *
	 * @param WC_Product $p Produsul.
	 * @return string
	 */
	private static function slug( WC_Product $p ) {
		// La gunoi, WordPress adaugă „__trashed” la slug și îl ține pe cel original în _wp_desired_post_slug.
		if ( 'trash' === $p->get_status( 'edit' ) ) {
			$desired = (string) get_post_meta( $p->get_id(), '_wp_desired_post_slug', true );
			if ( '' !== $desired ) {
				return $desired;
			}
		}
		return $p->get_slug( 'edit' );
	}

	/**
	 * Valoarea unui meta ca text: tablourile și obiectele se scriu serializate (la import se sar, cu avertisment).
	 *
	 * @param mixed $value Valoarea.
	 * @return string
	 */
	private static function meta_value( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return maybe_serialize( $value );
		}
		return (string) $value;
	}

	/**
	 * Da / nu.
	 *
	 * @param mixed $v Valoarea.
	 * @return string yes | no
	 */
	private static function yes( $v ) {
		return $v ? 'yes' : 'no';
	}
}
