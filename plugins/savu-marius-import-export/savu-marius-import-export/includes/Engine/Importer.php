<?php
/**
 * Motorul de import (port din v1.1: SMIE_Importer).
 *
 * Aceeași funcție (process_group) rulează în modul preview ($dry = true, fără nicio scriere în baza de date) și în modul
 * import ($dry = false), ca preview-ul să arate exact ce se va întâmpla. Vezi docs/LECTII-V1.md.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

use Exception;
use WC_Product;
use WC_Product_External;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * Procesează un grup: un produs + variațiile lui.
 */
class Importer {

	/**
	 * Meta-ul care marchează produsele / variațiile create de un import. Singurul criteriu pentru „Anulează importul”.
	 */
	const META_JOB = '_smie_job';

	/**
	 * Statusul produselor noi (pasul 3): publicat (implicit), ciornă sau din fișier.
	 */
	const NEW_STATUSES = array( 'publish', 'draft', 'file' );

	/**
	 * Valorile acceptate în coloana Status a fișierului.
	 */
	const FILE_STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Câmpurile care pot fi alese la actualizare.
	 */
	const UPDATE_FIELD_KEYS = array( 'title', 'description', 'short', 'price', 'stock', 'cats', 'images', 'variations', 'new_variations', 'status', 'other' );

	/**
	 * Cheile de potrivire a produselor existente.
	 */
	const MATCH_KEYS = array( 'sku', 'title', 'id' );

	/**
	 * Opțiuni: mode (skip|update|update_only), match (sku|title|id), fields[], status (publish|draft|file),
	 * images (auto|title|filename|url|id), download, create_terms, import_meta.
	 *
	 * @var array
	 */
	private $opt;

	/**
	 * Datele.
	 *
	 * @var Dataset
	 */
	private $dataset;

	/**
	 * Identificatorul importului (salvat în meta META_JOB).
	 *
	 * @var string
	 */
	private $job_id;

	/**
	 * SKU-uri duplicate în fișier (lowercase => true).
	 *
	 * @var array
	 */
	private $dup_skus;

	/**
	 * Imagini.
	 *
	 * @var ImageResolver
	 */
	private $images;

	/**
	 * Categorii / etichete.
	 *
	 * @var TermResolver
	 */
	private $terms;

	/**
	 * Atribute.
	 *
	 * @var AttributeBuilder
	 */
	private $attributes;

	/**
	 * Constructor.
	 *
	 * @param array   $opt      Opțiunile.
	 * @param Dataset $dataset  Datele.
	 * @param string  $job_id   Identificatorul importului.
	 * @param array   $dup_skus SKU-uri duplicate în fișier (lowercase => true).
	 */
	public function __construct( array $opt, Dataset $dataset, $job_id, array $dup_skus ) {
		$this->opt        = self::options( $opt );
		$this->dataset    = $dataset;
		$this->job_id     = (string) $job_id;
		$this->dup_skus   = $dup_skus;
		$this->images     = new ImageResolver( $this->opt['images'], $this->opt['download'] );
		$this->terms      = new TermResolver( $this->opt['create_terms'] );
		$this->attributes = new AttributeBuilder( $dataset, $this->opt['create_terms'] );
	}

	/**
	 * Opțiunile validate, cu valorile implicite.
	 *
	 * @param array $opt Opțiunile primite.
	 * @return array
	 */
	public static function options( array $opt ) {
		$opt = wp_parse_args(
			$opt,
			array(
				'mode'         => 'skip',
				'match'        => 'sku',
				'status'       => 'publish',
				'images'       => 'auto',
				'download'     => true,
				'create_terms' => true,
				'import_meta'  => false,
			)
		);
		if ( ! isset( $opt['fields'] ) ) {
			$opt['fields'] = self::default_fields( $opt['mode'] );
		}

		$opt['mode']         = in_array( $opt['mode'], array( 'skip', 'update', 'update_only' ), true ) ? $opt['mode'] : 'skip';
		$opt['match']        = in_array( $opt['match'], self::MATCH_KEYS, true ) ? $opt['match'] : 'sku';
		$opt['status']       = in_array( $opt['status'], self::NEW_STATUSES, true ) ? $opt['status'] : 'publish';
		$opt['images']       = in_array( $opt['images'], array( 'auto', 'title', 'filename', 'url', 'id' ), true ) ? $opt['images'] : 'auto';
		$opt['download']     = (bool) $opt['download'];
		$opt['create_terms'] = (bool) $opt['create_terms'];
		$opt['import_meta']  = (bool) $opt['import_meta'];
		$opt['fields']       = array_values( array_intersect( (array) $opt['fields'], self::UPDATE_FIELD_KEYS ) );
		return $opt;
	}

	/**
	 * Câmpurile bifate implicit la actualizare: toate, dar „Adaugă variații noi” nu în modul „Doar actualizare”
	 * (acolo nu se creează nimic implicit).
	 *
	 * @param string $mode Modul.
	 * @return string[]
	 */
	public static function default_fields( $mode ) {
		return 'update_only' === $mode ? array_values( array_diff( self::UPDATE_FIELD_KEYS, array( 'new_variations' ) ) ) : self::UPDATE_FIELD_KEYS;
	}

	/**
	 * Etichetele câmpurilor care pot fi alese la actualizare.
	 *
	 * @return array cheie => etichetă.
	 */
	public static function update_fields() {
		return array(
			'title'          => __( 'Title', 'savu-marius-import-export' ),
			'description'    => __( 'Description', 'savu-marius-import-export' ),
			'short'          => __( 'Short description', 'savu-marius-import-export' ),
			'price'          => __( 'Prices (including variations)', 'savu-marius-import-export' ),
			'stock'          => __( 'Stock', 'savu-marius-import-export' ),
			'cats'           => __( 'Categories and tags', 'savu-marius-import-export' ),
			'images'         => __( 'Images', 'savu-marius-import-export' ),
			'variations'     => __( 'Attributes and variations (including the existing variations)', 'savu-marius-import-export' ),
			'new_variations' => __( 'Add new variations (with “Attributes and variations”)', 'savu-marius-import-export' ),
			'status'         => __( 'Status (from the Status column)', 'savu-marius-import-export' ),
			'other'          => __( 'Other fields (tax, weight, dimensions, visibility, shipping, note)', 'savu-marius-import-export' ),
		);
	}

	// Utilitare.

	/**
	 * Produsele (nu variațiile) cu exact acest titlu, fără cele din coș și ciornele automate.
	 *
	 * @param string $title Titlul.
	 * @return int[]
	 */
	private static function products_with_title( $title ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('trash', 'auto-draft') AND post_title = %s ORDER BY ID",
				$title
			),
			ARRAY_A
		);
		$ids  = array();
		foreach ( (array) $rows as $row ) {
			// MySQL compară fără majuscule / diacritice; „exact” înseamnă identic.
			if ( trim( $row['post_title'] ) === trim( $title ) ) {
				$ids[] = (int) $row['ID'];
			}
		}
		return $ids;
	}

	/**
	 * Mesajele despre imaginile unui rând, în raportul produsului.
	 *
	 * @param array $img       Rezultatul ImageResolver::for_row().
	 * @param array $r         Raportul (modificat).
	 * @param bool  $variation Imaginile unei variații.
	 */
	private function image_messages( array $img, array &$r, $variation ) {
		foreach ( $img['missing'] as $m ) {
			$r['warnings'][] = $variation
				/* translators: %s: image name */
				? sprintf( __( 'Variation image not found: %s', 'savu-marius-import-export' ), $m )
				/* translators: %s: image name */
				: sprintf( __( 'Image not found in the Media Library: %s', 'savu-marius-import-export' ), $m );
		}
		foreach ( $img['links'] as $m ) {
			/* translators: %s: image link */
			$r['warnings'][] = sprintf( __( 'Image not found in the Media Library: %s — to download it from the link, turn on “Download images that are not found, from their link” in step 3.', 'savu-marius-import-export' ), $m );
		}
		$r['warnings'] = array_merge( $r['warnings'], $img['notes'] );
		$r['info']     = array_merge( $r['info'], $img['info'] );
	}

	/**
	 * Valoarea unui câmp.
	 *
	 * @param array  $row   Rândul.
	 * @param string $field Câmpul.
	 * @return string
	 */
	private static function g( array $row, $field ) {
		return Row::get( $row, $field );
	}

	/**
	 * HTML filtrat dacă utilizatorul nu are `unfiltered_html`.
	 *
	 * @param string $v Valoarea.
	 * @return string
	 */
	private function html( $v ) {
		return current_user_can( 'unfiltered_html' ) ? $v : wp_kses_post( $v );
	}

	/**
	 * Vizibilitatea în catalog din valoarea din fișier.
	 *
	 * @param string $value Valoarea.
	 * @return string visible | catalog | search | hidden
	 */
	private static function catalog_visibility( $value ) {
		$v = strtolower( $value );
		if ( in_array( $v, array( 'visible', 'catalog', 'search', 'hidden' ), true ) ) {
			return $v;
		}
		$cat    = false !== strpos( $v, 'exclude-from-catalog' );
		$search = false !== strpos( $v, 'exclude-from-search' );
		if ( $cat && $search ) {
			return 'hidden';
		}
		if ( $cat ) {
			return 'search';
		}
		if ( $search ) {
			return 'catalog';
		}
		return 'visible';
	}

	/**
	 * La produs nou se setează tot; la actualizare doar câmpurile bifate.
	 *
	 * @param string $field  Câmpul.
	 * @param bool   $is_new Produs nou.
	 * @return bool
	 */
	private function can( $field, $is_new ) {
		return $is_new || in_array( $field, $this->opt['fields'], true );
	}

	/**
	 * Setează doar câmpurile care au valoare în fișier și, la actualizare, doar pe cele bifate (lecția 22).
	 *
	 * @param WC_Product $p      Produsul / variația.
	 * @param array      $row    Rândul.
	 * @param bool       $is_var Este variație.
	 * @param bool       $is_new Este nou.
	 * @param array      $extra  cats, tags, shipping, images (ID-uri rezolvate), parent_content (la variații).
	 */
	private function apply_fields( WC_Product $p, array $row, $is_var, $is_new, array $extra ) {
		$g   = static function ( $f ) use ( $row ) {
			return self::g( $row, $f );
		};
		$can = function ( $f ) use ( $is_new ) {
			return $this->can( $f, $is_new );
		};

		if ( $is_var ) {
			// Fișierele WooCommerce pun descrierea variației în „Description”. Se ia de acolo doar dacă diferă de
			// descrierea produsului principal (unele fișiere o repetă pe fiecare rând).
			$vdesc = $g( 'variation description' );
			if ( '' === $vdesc && $g( 'content' ) !== ( isset( $extra['parent_content'] ) ? $extra['parent_content'] : '' ) ) {
				$vdesc = $g( 'content' );
			}
			if ( $can( 'description' ) && '' !== $vdesc ) {
				$p->set_description( $this->html( $vdesc ) );
			}
			$s = strtolower( $g( 'status' ) );
			if ( $is_new || ( $can( 'status' ) && '' !== $s ) ) {
				$p->set_status( 'private' === $s ? 'private' : 'publish' );
			}
		} else {
			if ( $can( 'title' ) && '' !== $g( 'title' ) ) {
				$p->set_name( $g( 'title' ) );
			}
			if ( $can( 'description' ) && '' !== $g( 'content' ) ) {
				$p->set_description( $this->html( $g( 'content' ) ) );
			}
			if ( $can( 'short' ) && '' !== $g( 'excerpt' ) ) {
				$p->set_short_description( $this->html( $g( 'excerpt' ) ) );
			}
			// Slug-ul se setează doar la produsele noi (regula 5).
			if ( $is_new && '' !== $g( 'slug' ) ) {
				$p->set_slug( sanitize_title( $g( 'slug' ) ) );
			}
			$s = strtolower( $g( 'status' ) );
			if ( $is_new ) {
				// Regula 2: statusul ales în pasul 3 (implicit publicat). „Din fișier”: valoarea din coloana mapată,
				// iar o celulă goală sau necunoscută dă ciornă (cu avertizare în raport).
				if ( 'file' === $this->opt['status'] ) {
					$p->set_status( in_array( $s, self::FILE_STATUSES, true ) ? $s : 'draft' );
				} else {
					$p->set_status( $this->opt['status'] );
				}
			} elseif ( $can( 'status' ) && in_array( $s, self::FILE_STATUSES, true ) ) {
				$p->set_status( $s );
			}
			if ( $can( 'other' ) ) {
				if ( '' !== $g( 'product visibility' ) ) {
					$p->set_catalog_visibility( self::catalog_visibility( $g( 'product visibility' ) ) );
					if ( false !== strpos( strtolower( $g( 'product visibility' ) ), 'featured' ) ) {
						$p->set_featured( true );
					}
				}
				if ( '' !== $g( 'featured' ) ) {
					$p->set_featured( Row::yes( $g( 'featured' ) ) );
				}
				if ( '' !== $g( 'sold individually' ) ) {
					$p->set_sold_individually( Row::yes( $g( 'sold individually' ) ) );
				}
				if ( '' !== $g( 'comment status' ) ) {
					$p->set_reviews_allowed( 'open' === strtolower( $g( 'comment status' ) ) );
				}
				if ( '' !== $g( 'purchase note' ) ) {
					$p->set_purchase_note( $this->html( $g( 'purchase note' ) ) );
				}
				if ( $p instanceof WC_Product_External ) {
					if ( '' !== $g( 'product url' ) ) {
						$p->set_product_url( esc_url_raw( $g( 'product url' ) ) );
					}
					if ( '' !== $g( 'button text' ) ) {
						$p->set_button_text( $g( 'button text' ) );
					}
				}
			}
			if ( $can( 'cats' ) ) {
				if ( ! empty( $extra['cats'] ) ) {
					$p->set_category_ids( $extra['cats'] );
				}
				if ( ! empty( $extra['tags'] ) ) {
					$p->set_tag_ids( $extra['tags'] );
				}
			}
		}

		// SKU-ul se setează doar la produsele noi (regula 5).
		if ( $is_new && '' !== $g( 'sku' ) ) {
			$p->set_sku( $g( 'sku' ) );
		}
		if ( $can( 'price' ) && ! ( $p instanceof WC_Product_Variable ) ) {
			if ( '' !== Row::num( $g( 'regular price' ) ) ) {
				$p->set_regular_price( wc_format_decimal( Row::num( $g( 'regular price' ) ) ) );
			}
			if ( '' !== Row::num( $g( 'sale price' ) ) ) {
				$p->set_sale_price( wc_format_decimal( Row::num( $g( 'sale price' ) ) ) );
			}
			if ( '' !== $g( 'sale from' ) ) {
				$p->set_date_on_sale_from( $g( 'sale from' ) );
			}
			if ( '' !== $g( 'sale to' ) ) {
				$p->set_date_on_sale_to( $g( 'sale to' ) );
			}
		}
		if ( $can( 'stock' ) ) {
			if ( '' !== $g( 'manage stock' ) ) {
				$p->set_manage_stock( Row::yes( $g( 'manage stock' ) ) );
			}
			if ( '' !== Row::num( $g( 'stock' ) ) && $p->get_manage_stock() ) {
				$p->set_stock_quantity( (int) Row::num( $g( 'stock' ) ) );
			}
			$ss = strtolower( $g( 'stock status' ) );
			if ( in_array( $ss, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				$p->set_stock_status( $ss );
			}
			$bo = strtolower( $g( 'backorders' ) );
			if ( in_array( $bo, array( 'no', 'notify', 'yes' ), true ) ) {
				$p->set_backorders( $bo );
			}
		}
		if ( $can( 'other' ) ) {
			$ts = strtolower( $g( 'tax status' ) );
			if ( in_array( $ts, array( 'taxable', 'shipping', 'none' ), true ) ) {
				$p->set_tax_status( $ts );
			}
			$tc = strtolower( $g( 'tax class' ) );
			if ( '' !== $tc ) {
				if ( 'parent' === $tc ) {
					if ( $is_var ) {
						$p->set_tax_class( 'parent' );
					}
				} else {
					$p->set_tax_class( 'standard' === $tc ? '' : sanitize_title( $tc ) );
				}
			}
			foreach ( array( 'weight', 'length', 'width', 'height' ) as $dim ) {
				if ( '' !== Row::num( $g( $dim ) ) ) {
					$p->{'set_' . $dim}( wc_format_decimal( Row::num( $g( $dim ) ) ) );
				}
			}
			if ( '' !== $g( 'virtual' ) ) {
				$p->set_virtual( Row::yes( $g( 'virtual' ) ) );
			}
			if ( '' !== $g( 'downloadable' ) ) {
				$p->set_downloadable( Row::yes( $g( 'downloadable' ) ) );
			}
			if ( '' !== $g( 'order' ) && is_numeric( $g( 'order' ) ) ) {
				$p->set_menu_order( (int) $g( 'order' ) );
			}
			if ( ! empty( $extra['shipping'] ) ) {
				$p->set_shipping_class_id( $extra['shipping'] );
			}
		} elseif ( $is_var && $is_new && '' !== $g( 'order' ) && is_numeric( $g( 'order' ) ) ) {
			$p->set_menu_order( (int) $g( 'order' ) );
		}
		if ( $can( 'images' ) && ! empty( $extra['images'] ) ) {
			$p->set_image_id( $extra['images'][0] );
			// La actualizare, doar imaginea principală în fișier nu golește galeria existentă (lecția 22).
			if ( ! $is_var && ( $is_new || count( $extra['images'] ) > 1 ) ) {
				$p->set_gallery_image_ids( array_slice( $extra['images'], 1 ) );
			}
		}
	}

	/**
	 * Cheile meta ale unui rând care conțin date serializate PHP (acestea nu se importă).
	 *
	 * @param array $row Rândul.
	 * @return string[]
	 */
	private function serialized_meta( array $row ) {
		$keys = array();
		foreach ( $this->dataset->meta_columns as $lk => $meta_key ) {
			if ( isset( $row[ $lk ] ) && is_serialized( $row[ $lk ] ) ) {
				$keys[] = $meta_key;
			}
		}
		return $keys;
	}

	/**
	 * Importă coloanele meta (încep cu „_”), dacă opțiunea e bifată. Valorile serializate PHP se sar (avertisment în
	 * preview / jurnal): deserializarea datelor necunoscute e un risc de securitate.
	 *
	 * @param int   $post_id ID-ul.
	 * @param array $row     Rândul.
	 */
	private function import_meta( $post_id, array $row ) {
		if ( ! $this->opt['import_meta'] ) {
			return;
		}
		foreach ( $this->dataset->meta_columns as $lk => $meta_key ) {
			if ( ! isset( $row[ $lk ] ) || is_serialized( $row[ $lk ] ) ) {
				continue;
			}
			update_post_meta( $post_id, $meta_key, wp_slash( $row[ $lk ] ) );
		}
	}

	/**
	 * Marchează un produs / o variație ca fiind creată de acest import.
	 *
	 * @param int $id ID-ul.
	 */
	private function mark_created( $id ) {
		update_post_meta( $id, self::META_JOB, $this->job_id );
	}

	// Potrivirea cu produsele și variațiile existente.

	/**
	 * Produsul existent după coloana ID (cheia „ID”, pentru fișierele exportate de pe acest site). Dacă fișierul are
	 * și SKU, el trebuie să fie al aceluiași produs: altfel fișierul vine probabil de pe alt site și rândul e oprit.
	 *
	 * @param array $row Rândul.
	 * @param array $r   Raportul (errors / warnings).
	 * @return int ID-ul produsului sau 0.
	 */
	private function product_by_id( array $row, array &$r ) {
		$fid = self::g( $row, 'id' );
		if ( '' === $fid || ! ctype_digit( $fid ) ) {
			return 0;
		}
		$post = get_post( (int) $fid );
		if ( ! $post || 'product' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			/* translators: %d: product ID */
			$r['warnings'][] = sprintf( __( 'There is no product with ID #%d on this site, so the ID was not used to find the product.', 'savu-marius-import-export' ), (int) $fid );
			return 0;
		}
		$product  = wc_get_product( $post->ID );
		$site_sku = $product ? (string) $product->get_sku() : '';
		if ( '' !== $r['sku'] && strtolower( $site_sku ) !== strtolower( $r['sku'] ) ) {
			/* translators: 1: product ID, 2: product title, 3: SKU on the site, 4: SKU in the file */
			$r['errors'][] = sprintf( __( 'ID #%1$d belongs to the product “%2$s” with SKU “%3$s”, but the file has SKU “%4$s”. Is the file from another site? The row is left out.', 'savu-marius-import-export' ), $post->ID, $post->post_title, $site_sku, $r['sku'] );
			return 0;
		}
		return (int) $post->ID;
	}

	/**
	 * Variațiile existente care corespund rândurilor din fișier. Ordinea: ID-ul din fișier (doar dacă e o variație a
	 * acestui produs) → SKU → combinația de atribute (lecția 17) → doar valorile, când numele atributelor diferă
	 * (ex. „Karate” redenumit „Carate”), și numai dacă potrivirea e sigură: 1 la 1.
	 *
	 * @param array $group     Grupul.
	 * @param int   $eid       Produsul existent (0 = nou).
	 * @param array $existing  Variațiile existente: ID => ['attrs', 'sku'].
	 * @param array $var_attrs Atributele fiecărei variații din fișier (AttributeBuilder::prepare).
	 * @param array $r         Raportul (errors / info).
	 * @return int[] Poziția variației în grup => ID-ul variației existente (0 = nouă).
	 */
	private function match_variations( array $group, $eid, array $existing, array $var_attrs, array &$r ) {
		$vids = array();
		$used = array(); // ID variație => rândul din fișier.
		foreach ( $group['variations'] as $vi => $vrow ) {
			$vid  = 0;
			$vsku = self::g( $vrow, 'sku' );
			$fid  = self::g( $vrow, 'id' );
			if ( ctype_digit( $fid ) && isset( $existing[ (int) $fid ] ) ) {
				$vid      = (int) $fid;
				$site_sku = $existing[ $vid ]['sku'];
				if ( '' !== $vsku && '' !== $site_sku && strtolower( $vsku ) !== strtolower( $site_sku ) ) {
					/* translators: 1: row number, 2: variation ID, 3: SKU on the site, 4: SKU in the file */
					$r['errors'][] = sprintf( __( 'The variation on row %1$d has ID #%2$d, whose SKU on the site is “%3$s”, but the file has SKU “%4$s”.', 'savu-marius-import-export' ), $vrow['__row'], $vid, $site_sku, $vsku );
				}
			}
			if ( ! $vid && '' !== $vsku ) {
				$found = (int) wc_get_product_id_by_sku( $vsku );
				if ( $found ) {
					if ( $eid && (int) wp_get_post_parent_id( $found ) === $eid ) {
						$vid = $found;
					} else {
						/* translators: 1: SKU, 2: post ID */
						$r['errors'][] = sprintf( __( 'The variation SKU “%1$s” already exists on the site (#%2$d).', 'savu-marius-import-export' ), $vsku, $found );
					}
				}
			}
			// Lecția 17: apoi după combinația de atribute (ordinea cheilor nu contează).
			if ( ! $vid && isset( $var_attrs[ $vi ] ) ) {
				foreach ( $existing as $cid => $e ) {
					if ( ! isset( $used[ $cid ] ) && $e['attrs'] == $var_attrs[ $vi ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
						$vid = $cid;
						break;
					}
				}
			}
			if ( $vid && isset( $used[ $vid ] ) ) {
				/* translators: 1: row number, 2: row number, 3: variation ID */
				$r['errors'][] = sprintf( __( 'The variations on rows %1$d and %2$d are the same variation on the site (#%3$d).', 'savu-marius-import-export' ), $used[ $vid ], $vrow['__row'], $vid );
			}
			if ( $vid ) {
				$used[ $vid ] = $vrow['__row'];
			}
			$vids[ $vi ] = $vid;
		}

		// Doar valorile: fiecare rând rămas cu exact o variație existentă rămasă, și invers.
		$candidates = array();
		$claimed    = array(); // ID variație => câte rânduri o pot lua.
		foreach ( $vids as $vi => $vid ) {
			if ( $vid || ! isset( $var_attrs[ $vi ] ) ) {
				continue;
			}
			foreach ( $existing as $cid => $e ) {
				if ( ! isset( $used[ $cid ] ) && self::same_values( $e['attrs'], $var_attrs[ $vi ] ) ) {
					$candidates[ $vi ][] = $cid;
					$claimed[ $cid ]     = isset( $claimed[ $cid ] ) ? $claimed[ $cid ] + 1 : 1;
				}
			}
		}
		foreach ( $candidates as $vi => $cids ) {
			if ( 1 !== count( $cids ) || 1 !== $claimed[ $cids[0] ] ) {
				continue;
			}
			$vids[ $vi ]      = $cids[0];
			$used[ $cids[0] ] = $group['variations'][ $vi ]['__row'];
			/* translators: 1: row number, 2: variation ID */
			$r['info'][] = sprintf( __( 'The variation on row %1$d was matched with variation #%2$d by its attribute values (the attribute names differ).', 'savu-marius-import-export' ), $group['variations'][ $vi ]['__row'], $cids[0] );
		}
		return $vids;
	}

	/**
	 * Aceeași variație, cu atribute redenumite: același număr de atribute, aceleași valori la atributele cu același nume,
	 * iar valorile atributelor cu nume diferite sunt aceleași (în orice ordine). Cel puțin un nume diferă și cel puțin o
	 * valoare e completată.
	 *
	 * @param array $site Atributele variației existente.
	 * @param array $file Atributele din fișier.
	 * @return bool
	 */
	private static function same_values( array $site, array $file ) {
		if ( count( $site ) !== count( $file ) || ! array_diff_key( $file, $site ) ) {
			return false;
		}
		$rest_site = array();
		$rest_file = array();
		foreach ( $file as $key => $value ) {
			if ( array_key_exists( $key, $site ) ) {
				if ( Row::norm( $site[ $key ] ) !== Row::norm( $value ) ) {
					return false;
				}
			} else {
				$rest_file[] = Row::norm( $value );
			}
		}
		foreach ( $site as $key => $value ) {
			if ( ! array_key_exists( $key, $file ) ) {
				$rest_site[] = Row::norm( $value );
			}
		}
		sort( $rest_site );
		sort( $rest_file );
		return $rest_site === $rest_file && (bool) array_filter( $rest_file, 'strlen' );
	}

	/**
	 * Atributele noi ale unei variații existente: cele din fișier, dar o valoare goală („oricare”) nu șterge valoarea
	 * existentă a aceluiași atribut (lecția 22).
	 *
	 * @param array $site Atributele variației existente.
	 * @param array $file Atributele din fișier.
	 * @return array
	 */
	private static function merge_variation_attributes( array $site, array $file ) {
		foreach ( $file as $key => $value ) {
			if ( '' === $value && isset( $site[ $key ] ) && '' !== $site[ $key ] ) {
				$file[ $key ] = $site[ $key ];
			}
		}
		return $file;
	}

	/**
	 * Avertismente despre variațiile de pe site care nu corespund niciunui rând din fișier: risc de duplicate (variații
	 * noi create lângă ele) și variații care rămân fără valori (atributul lor nu mai e pe produs).
	 *
	 * @param array $existing  Variațiile existente: ID => ['attrs', 'sku'].
	 * @param int[] $vids      Potrivirile (match_variations).
	 * @param array $var_info  Variațiile din fișier: skip.
	 * @param array $var_attrs Atributele variațiilor din fișier, doar dacă atributele se actualizează (altfel gol).
	 * @param array $r         Raportul (warnings).
	 */
	private function unmatched_variation_warnings( array $existing, array $vids, array $var_info, array $var_attrs, array &$r ) {
		$unmatched = array_diff( array_keys( $existing ), $vids );
		if ( ! $unmatched ) {
			return;
		}
		$new = 0;
		foreach ( $vids as $vi => $vid ) {
			if ( ! $vid && ! $var_info[ $vi ]['skip'] ) {
				++$new;
			}
		}
		if ( $new ) {
			$r['warnings'][] = sprintf(
				/* translators: 1: number of new variations, 2: number of variations on the site, 3: list of variation IDs */
				_n(
					'%1$d new variation will be created, while %2$d variations on the site match no row in the file (%3$s). If they are the same variations (for example after renaming an attribute), add the variation ID column to the file, otherwise they will be duplicated.',
					'%1$d new variations will be created, while %2$d variations on the site match no row in the file (%3$s). If they are the same variations (for example after renaming an attribute), add the variation ID column to the file, otherwise they will be duplicated.',
					$new,
					'savu-marius-import-export'
				),
				$new,
				count( $unmatched ),
				'#' . implode( ', #', $unmatched )
			);
		}
		if ( ! $var_attrs ) {
			return;
		}
		$keys = array();
		foreach ( $var_attrs as $attrs ) {
			$keys += $attrs;
		}
		$lost = array();
		foreach ( $unmatched as $cid ) {
			if ( array_diff_key( array_filter( $existing[ $cid ]['attrs'], 'strlen' ), $keys ) ) {
				$lost[] = $cid;
			}
		}
		if ( $lost ) {
			/* translators: %s: list of variation IDs */
			$r['warnings'][] = sprintf( __( 'Variations %s are not in the file and use attributes the product will no longer have: after the import they will have no values. Add them to the file (with their ID) or delete them by hand.', 'savu-marius-import-export' ), '#' . implode( ', #', $lost ) );
		}
	}

	// Procesarea unui grup.

	/**
	 * Câmpurile bifate pentru actualizare, ca text pentru raport.
	 *
	 * @return string
	 */
	private function field_labels() {
		$labels = array();
		$all    = self::update_fields();
		foreach ( $this->opt['fields'] as $f ) {
			$labels[] = $all[ $f ];
		}
		return implode( ', ', $labels );
	}

	/**
	 * Un rând fără tip în fișier, al cărui SKU e al unei variații de pe site (ex. un fișier doar cu SKU + imagine):
	 * se actualizează variația, doar câmpurile bifate. Părintele și atributele ei nu se schimbă.
	 *
	 * @param array $row Rândul.
	 * @param int   $vid Variația găsită după SKU.
	 * @param bool  $dry true = doar verificare, nicio scriere.
	 * @param array $r   Raportul început în process_group().
	 * @return array Raportul.
	 */
	private function update_variation_row( array $row, $vid, $dry, array $r ) {
		$var        = wc_get_product( $vid );
		$parent     = $var ? (int) $var->get_parent_id() : 0;
		$r['type']  = 'variation';
		$r['title'] = ( '' === $r['title'] && $var ) ? $var->get_name() : $r['title'];
		if ( ! $var || ! $parent || 'product' !== get_post_type( $parent ) ) {
			/* translators: 1: SKU, 2: variation ID */
			$r['errors'][] = sprintf( __( 'SKU “%1$s” belongs to variation #%2$d, which has no parent product.', 'savu-marius-import-export' ), $r['sku'], $vid );
			$r['status']   = 'error';
			return $r;
		}
		$r['product_id'] = $vid;
		if ( 'skip' === $this->opt['mode'] ) {
			$r['status'] = 'skip';
			/* translators: %d: variation ID */
			$r['warnings'][] = sprintf( __( 'Variation #%d with this SKU already exists — skipped.', 'savu-marius-import-export' ), $vid );
			return $r;
		}
		if ( ! $this->opt['fields'] ) {
			$r['status']     = 'skip';
			$r['warnings'][] = __( 'Existing product, but no field is checked for update — skipped.', 'savu-marius-import-export' );
			return $r;
		}
		$r['status'] = 'update';
		$r['fields'] = $this->field_labels();

		$img = array( 'ids' => array() );
		if ( $this->can( 'images', false ) ) {
			$img = $this->images->for_row( $row, $dry );
			$this->image_messages( $img, $r, true );
			$r['images']    = ( count( $img['ids'] ) + $img['pending'] ) . '/' . $img['tokens'];
			$r['image_ids'] = $img['ids'];
		}
		if ( $this->can( 'variations', false ) && $this->dataset->row_attributes( $row ) ) {
			/* translators: %d: row number */
			$r['warnings'][] = sprintf( __( 'Row %d is a variation on the site: its attributes stay unchanged. To change them, add the Product Type and Parent columns to the file.', 'savu-marius-import-export' ), $row['__row'] );
		}
		if ( $this->opt['import_meta'] ) {
			foreach ( $this->serialized_meta( $row ) as $meta_key ) {
				/* translators: 1: meta key, 2: row number */
				$r['warnings'][] = sprintf( __( 'Meta “%1$s” on row %2$d contains PHP serialized data — skipped for safety.', 'savu-marius-import-export' ), $meta_key, $row['__row'] );
			}
		}
		$r['warnings'] = array_values( array_unique( $r['warnings'] ) );
		$r['info']     = array_values( array_unique( $r['info'] ) );

		if ( $r['errors'] ) {
			$r['status'] = 'error';
			return $r;
		}
		if ( $dry ) {
			return $r;
		}

		/* ---------- Scriere ---------- */
		try {
			$this->apply_fields(
				$var,
				$row,
				true,
				false,
				array(
					'images'         => $img['ids'],
					'parent_content' => (string) get_post_field( 'post_content', $parent ),
				)
			);
			$var->save();
			if ( $this->can( 'other', false ) ) {
				$this->import_meta( $vid, $row );
			}
			WC_Product_Variable::sync( $parent ); // Lecția 14.
			wc_delete_product_transients( $parent );
		} catch ( Exception $e ) {
			$r['errors'][] = $e->getMessage();
			$r['status']   = 'error';
		}
		return $r;
	}

	/**
	 * Procesează un grup.
	 *
	 * @param array $group ['type', 'row', 'variations'].
	 * @param bool  $dry   true = doar verificare, nicio scriere.
	 * @return array Raportul: row, type, sku, title, cats, status (new|update|skip|error|partial), errors, warnings, new,
	 *               new_roots (categoriile principale care ar fi create), images, variations, attrs, fields, created, product_id.
	 * @throws Exception Doar intern; erorile de salvare sunt prinse și raportate per grup.
	 */
	public function process_group( array $group, $dry ) {
		$row = $group['row'];
		$r   = array(
			'row'        => $row['__row'],
			'type'       => $group['type'],
			'sku'        => self::g( $row, 'sku' ),
			'title'      => self::g( $row, 'title' ),
			'cats'       => self::g( $row, 'categories' ),
			'status'     => 'new',
			'errors'     => array(),
			'warnings'   => array(),
			'new'        => array(),
			'info'       => array(),
			'new_roots'  => array(),
			'images'     => '',
			'image_ids'  => array(),
			'variations' => array(),
			'attrs'      => '',
			'fields'     => '',
			'created'    => array(),
			'product_id' => 0,
		);

		if ( 'orphan' === $group['type'] ) {
			/* translators: 1: Parent value, 2: Parent Slug value */
			$r['errors'][] = sprintf( __( 'Variation without a parent product in the file (Parent = “%1$s”, Parent Slug = “%2$s”).', 'savu-marius-import-export' ), self::g( $row, 'parent' ), self::g( $row, 'parent slug' ) );
			$r['status']   = 'error';
			return $r;
		}
		if ( 0 === strpos( $group['type'], 'unsupported:' ) ) {
			/* translators: %s: product type */
			$r['errors'][] = sprintf( __( 'Unsupported product type: “%s”.', 'savu-marius-import-export' ), substr( $group['type'], 12 ) );
			$r['status']   = 'error';
			return $r;
		}
		// SKU duplicat în fișier.
		$skus = array( $r['sku'] );
		foreach ( $group['variations'] as $v ) {
			$skus[] = self::g( $v, 'sku' );
		}
		foreach ( array_filter( $skus, 'strlen' ) as $s ) {
			if ( isset( $this->dup_skus[ strtolower( $s ) ] ) ) {
				/* translators: %s: SKU */
				$r['errors'][] = sprintf( __( 'SKU “%s” appears more than once in the file.', 'savu-marius-import-export' ), $s );
			}
		}

		// Produs existent? Întâi după ID (doar dacă e cheia aleasă), apoi după SKU (lecția 19: SKU-ul poate aparține
		// unei variații), apoi după titlu.
		$eid = 'id' === $this->opt['match'] ? $this->product_by_id( $row, $r ) : 0;
		if ( ! $eid && '' !== $r['sku'] ) {
			$eid = (int) wc_get_product_id_by_sku( $r['sku'] );
		}
		if ( ! $eid && 'title' === $this->opt['match'] && '' !== $r['title'] ) {
			// Cheia „Titlu exact” (PRD §5, pasul 3): doar dacă SKU-ul nu a găsit nimic.
			$same = self::products_with_title( $r['title'] );
			if ( count( $same ) > 1 && 'skip' === $this->opt['mode'] ) {
				$r['status'] = 'skip';
				/* translators: 1: product title, 2: list of product IDs */
				$r['warnings'][] = sprintf( __( 'Products titled “%1$s” already exist (%2$s) — skipped.', 'savu-marius-import-export' ), $r['title'], '#' . implode( ', #', $same ) );
				return $r;
			}
			if ( count( $same ) > 1 ) {
				/* translators: 1: product title, 2: list of product IDs */
				$r['errors'][] = sprintf( __( 'Several products on the site have the title “%1$s” (%2$s), so it is not clear which one to update. Add the SKU to the file and match by SKU.', 'savu-marius-import-export' ), $r['title'], '#' . implode( ', #', $same ) );
				$r['status']   = 'error';
				return $r;
			}
			if ( $same ) {
				$eid = $same[0];
				/* translators: %d: product ID */
				$r['warnings'][] = sprintf( __( 'Matched by title with product #%d (no product has this SKU).', 'savu-marius-import-export' ), $eid );
			}
		}
		if ( ! $eid && 'sku' === $this->opt['match'] && 'skip' !== $this->opt['mode'] && '' === $r['sku'] && '' !== $r['title'] ) {
			// Ex. părinții variabili fără SKU: cu cheia SKU nu pot fi găsiți, deși există.
			$same = self::products_with_title( $r['title'] );
			if ( $same ) {
				/* translators: %s: list of product IDs */
				$r['warnings'][] = sprintf( __( 'The row has no SKU, so it cannot be matched by SKU, but a product with the same title exists (%s). To update it, choose “Exact title” or “ID” as the matching key in step 3.', 'savu-marius-import-export' ), '#' . implode( ', #', $same ) );
			}
		}
		$ep   = null;
		$auto = $eid && ! empty( $group['auto'] );
		if ( $auto ) {
			// Tipul nu e în fișier: se folosește cel de pe site și nu se schimbă (nici cu „Atribute și variații” bifat).
			if ( 'product_variation' === get_post_type( $eid ) ) {
				return $this->update_variation_row( $row, $eid, $dry, $r );
			}
			$ep = wc_get_product( $eid );
			if ( $ep ) {
				$group['type'] = $ep->get_type();
				$r['type']     = $group['type'];
			}
		}
		if ( $eid ) {
			if ( 'product' !== get_post_type( $eid ) ) {
				/* translators: 1: SKU, 2: post ID, 3: post type */
				$r['errors'][] = sprintf( __( 'SKU “%1$s” already belongs to another item (#%2$d, %3$s).', 'savu-marius-import-export' ), $r['sku'], $eid, get_post_type( $eid ) );
			} elseif ( 'skip' === $this->opt['mode'] ) {
				$r['status']     = 'skip';
				$r['product_id'] = $eid;
				/* translators: %d: product ID */
				$r['warnings'][] = sprintf( __( 'Product #%d with this SKU already exists — skipped.', 'savu-marius-import-export' ), $eid );
				return $r;
			} else {
				$r['status']     = 'update';
				$r['product_id'] = $eid;
				if ( ! $this->opt['fields'] ) {
					$r['status']     = 'skip';
					$r['warnings'][] = __( 'Existing product, but no field is checked for update — skipped.', 'savu-marius-import-export' );
					return $r;
				}
				$r['fields'] = $this->field_labels();
			}
		} elseif ( 'update_only' === $this->opt['mode'] ) {
			$r['status']     = 'skip';
			$r['warnings'][] = __( 'The product does not exist on the site — skipped (“update only” mode).', 'savu-marius-import-export' );
			return $r;
		}
		$is_new = ! $eid;
		if ( $is_new && '' === $r['title'] ) {
			// Doar produsele noi au nevoie de titlu; la actualizare o celulă goală nu schimbă nimic (lecția 22).
			$r['errors'][] = __( 'The title is missing.', 'savu-marius-import-export' );
		}
		$vary = $this->can( 'variations', $is_new );
		// Variații noi pe un produs existent: doar cu ambele bife („Atribute și variații” + „Adaugă variații noi”).
		$add_vars = $is_new || ( $vary && in_array( 'new_variations', $this->opt['fields'], true ) );

		if ( $is_new && 'file' === $this->opt['status'] ) {
			$file_status = strtolower( Row::get( $row, 'status' ) );
			if ( ! in_array( $file_status, self::FILE_STATUSES, true ) ) {
				$r['warnings'][] = '' === $file_status
					? __( 'The Status cell is empty — the product will be created as a draft.', 'savu-marius-import-export' )
					/* translators: %s: value from the file */
					: sprintf( __( 'Unknown status “%s” (use publish, draft, pending or private) — the product will be created as a draft.', 'savu-marius-import-export' ), Row::get( $row, 'status' ) );
			}
		} // La update: se pot adăuga atribute / variații noi?

		// Imagini.
		$img = array(
			'ids'     => array(),
			'pending' => 0,
			'tokens'  => 0,
		);
		if ( $this->can( 'images', $is_new ) ) {
			$img = $this->images->for_row( $row, $dry );
			$this->image_messages( $img, $r, false );
			$r['images']    = ( count( $img['ids'] ) + $img['pending'] ) . '/' . $img['tokens'];
			$r['image_ids'] = $img['ids'];
		}

		// Categorii, etichete, clasă de livrare.
		$cats = array();
		$tags = array();
		if ( $this->can( 'cats', $is_new ) ) {
			$cats = $this->terms->term_ids( self::g( $row, 'categories' ), 'product_cat', true, $dry, $r );
			$tags = $this->terms->term_ids( self::g( $row, 'tags' ), 'product_tag', false, $dry, $r );
		}
		$ship = ( $this->can( 'other', $is_new ) && '' !== self::g( $row, 'shipping class' ) ) ? $this->terms->shipping_class_id( self::g( $row, 'shipping class' ), $r ) : 0;

		// Atribute (la update fără „variații” bifat: doar citire, nu se creează nimic).
		if ( $eid && ! $vary ) {
			// Structura existentă rămâne neatinsă: fără verificări de atribute / combinații (fișierul poate să nu aibă
			// coloanele de atribute). Valorile din fișier, dacă există, ajută doar la potrivirea variațiilor.
			$ignored            = array(
				'errors'   => array(),
				'warnings' => array(),
			);
			$attrs              = $this->attributes->prepare( $group, true, $ignored );
			$attrs['var_attrs'] = array_filter( $attrs['var_attrs'] );
		} else {
			$attrs = $this->attributes->prepare( $group, $dry || ! $vary, $r );
		}
		$r['attrs'] = $attrs['summary'];
		if ( $vary ) {
			$r['new'] = array_merge( $r['new'], $attrs['new'] );
		}

		// Variațiile existente ale produsului (la update).
		$existing_vars = array();
		if ( $eid && 'variable' === $group['type'] ) {
			$ep = wc_get_product( $eid );
			if ( $ep && $ep->is_type( 'variable' ) ) {
				foreach ( $ep->get_children() as $cid ) {
					$c = wc_get_product( $cid );
					if ( $c ) {
						$existing_vars[ $cid ] = array(
							'attrs' => $c->get_attributes(),
							'sku'   => (string) $c->get_sku(),
						);
					}
				}
			}
		}
		if ( $eid && $vary && ! $add_vars && 'variable' === $group['type'] && $group['variations'] ) {
			$ep = $ep ? $ep : wc_get_product( $eid );
			if ( $ep && ! $ep->is_type( 'variable' ) ) {
				/* translators: %s: product type on the site */
				$r['errors'][] = sprintf( __( 'On the site the product is “%s”. To turn it into a variable product, also check “Add new variations” in step 3.', 'savu-marius-import-export' ), $ep->get_type() );
			}
		}

		// Verificări variații.
		$vids     = $this->match_variations( $group, $eid, $existing_vars, $attrs['var_attrs'], $r );
		$var_info = array();
		foreach ( $group['variations'] as $vi => $vrow ) {
			$vsku     = self::g( $vrow, 'sku' );
			$vid      = $vids[ $vi ];
			$skip_var = ( ! $vid && ! $add_vars );
			if ( $skip_var ) {
				/* translators: %d: row number */
				$r['warnings'][] = sprintf( __( 'The variation on row %d does not exist on the site and “Add new variations” is not checked — ignored.', 'savu-marius-import-export' ), $vrow['__row'] );
			}
			if ( ! $skip_var && ( ! $vid || $this->can( 'price', false ) ) && '' === Row::num( self::g( $vrow, 'regular price' ) ) ) {
				/* translators: %d: row number */
				$r['warnings'][] = sprintf( __( 'The variation on row %d has no price (it cannot be purchased).', 'savu-marius-import-export' ), $vrow['__row'] );
			}
			$vimg = array( 'ids' => array() );
			if ( ! $skip_var && $this->can( 'images', ! $vid ) ) {
				$vimg = $this->images->for_row( $vrow, $dry );
				$this->image_messages( $vimg, $r, true );
			}
			$var_info[ $vi ]   = array(
				'id'     => $vid,
				'skip'   => $skip_var,
				'images' => $vimg['ids'],
			);
			$r['variations'][] = array(
				'row'    => $vrow['__row'],
				'sku'    => $vsku,
				'values' => isset( $attrs['var_attrs'][ $vi ] ) ? implode( ' / ', $attrs['var_attrs'][ $vi ] ) : '',
				'price'  => self::g( $vrow, 'regular price' ),
				'state'  => $skip_var ? 'ignored' : ( $vid ? 'update' : 'new' ),
			);
		}
		if ( $existing_vars ) {
			$this->unmatched_variation_warnings( $existing_vars, $vids, $var_info, $vary ? $attrs['var_attrs'] : array(), $r );
		}

		if ( $is_new && 'simple' === $group['type'] && '' === Row::num( self::g( $row, 'regular price' ) ) ) {
			$r['warnings'][] = __( 'The product has no price.', 'savu-marius-import-export' );
		}
		if ( $eid && ! $vary ) {
			$ep = $ep ? $ep : wc_get_product( $eid );
			if ( $ep && $ep->get_type() !== $group['type'] ) {
				/* translators: 1: type on the site, 2: type in the file */
				$r['warnings'][] = sprintf( __( 'On the site the product is “%1$s”, in the file “%2$s”. The type stays unchanged (“Attributes and variations” is not checked).', 'savu-marius-import-export' ), $ep->get_type(), $group['type'] );
			}
		}

		// Meta serializate PHP: nu se deserializează date necunoscute (decizia lui Marius, 2026-10-07).
		if ( $this->opt['import_meta'] ) {
			foreach ( array_merge( array( $row ), $group['variations'] ) as $mrow ) {
				foreach ( $this->serialized_meta( $mrow ) as $meta_key ) {
					/* translators: 1: meta key, 2: row number */
					$r['warnings'][] = sprintf( __( 'Meta “%1$s” on row %2$d contains PHP serialized data — skipped for safety.', 'savu-marius-import-export' ), $meta_key, $mrow['__row'] );
				}
			}
		}

		$r['new']       = array_values( array_unique( $r['new'] ) );
		$r['info']      = array_values( array_unique( $r['info'] ) );
		$r['new_roots'] = array_values( array_unique( $r['new_roots'] ) );
		$r['warnings']  = array_values( array_unique( $r['warnings'] ) );

		if ( $r['errors'] ) {
			$r['status'] = 'error';
			return $r;
		}
		if ( $dry ) {
			return $r;
		}

		/* ---------- Scriere ---------- */
		try {
			if ( $eid && ( ! $vary || $auto ) ) {
				$product = wc_get_product( $eid ); // Tipul existent rămâne neschimbat.
			} else {
				switch ( $group['type'] ) {
					case 'variable':
						$product = new WC_Product_Variable( $eid );
						break;
					case 'external':
						$product = new WC_Product_External( $eid );
						break;
					default:
						$product = new WC_Product_Simple( $eid );
				}
			}
			$this->apply_fields(
				$product,
				$row,
				false,
				$is_new,
				array(
					'cats'     => $cats,
					'tags'     => $tags,
					'shipping' => $ship,
					'images'   => $img['ids'],
				)
			);
			if ( $vary && $attrs['objects'] ) {
				$product->set_attributes( $attrs['objects'] );
			}
			$pid = $product->save();
			if ( ! $pid ) {
				throw new Exception( __( 'The product could not be saved.', 'savu-marius-import-export' ) );
			}
			// Lecția 20: la schimbarea tipului, verifică termenul product_type.
			if ( $eid && $vary && ! has_term( $product->get_type(), 'product_type', $pid ) ) {
				wp_set_object_terms( $pid, $product->get_type(), 'product_type' );
			}
			$r['product_id'] = $pid;
			if ( $is_new ) {
				$this->mark_created( $pid );
				$r['created'][] = $pid;
			}
			if ( $is_new || $this->can( 'other', false ) ) {
				$this->import_meta( $pid, $row );
			}

			if ( $product->is_type( 'variable' ) ) {
				foreach ( $group['variations'] as $vi => $vrow ) {
					if ( $var_info[ $vi ]['skip'] ) {
						continue;
					}
					try {
						$vid = $var_info[ $vi ]['id'];
						$var = new WC_Product_Variation( $vid );
						$var->set_parent_id( $pid );
						if ( ! $vid ) {
							$var->set_attributes( $attrs['var_attrs'][ $vi ] );
						} elseif ( $vary && isset( $attrs['var_attrs'][ $vi ] ) ) {
							// Și variațiile existente primesc atributele din fișier (ex. după redenumirea unui atribut).
							// WooCommerce șterge la salvare meta-urile `attribute_*` vechi, care nu mai sunt în listă.
							$var->set_attributes( self::merge_variation_attributes( $var->get_attributes(), $attrs['var_attrs'][ $vi ] ) );
						}
						$this->apply_fields(
							$var,
							$vrow,
							true,
							! $vid,
							array(
								'images'         => $var_info[ $vi ]['images'],
								'parent_content' => self::g( $group['row'], 'content' ),
							)
						);
						$new_vid = $var->save();
						if ( ! $vid ) {
							$this->mark_created( $new_vid );
							$r['created'][] = $new_vid;
						}
						if ( ! $vid || $this->can( 'other', false ) ) {
							$this->import_meta( $new_vid, $vrow );
						}
					} catch ( Exception $e ) {
						// Lecția 18: o variație greșită nu oprește restul.
						/* translators: 1: row number, 2: error message */
						$r['errors'][] = sprintf( __( 'The variation on row %1$d: %2$s', 'savu-marius-import-export' ), $vrow['__row'], $e->getMessage() );
					}
				}
				WC_Product_Variable::sync( $pid ); // Lecția 14.
			}
			wc_delete_product_transients( $pid );
		} catch ( Exception $e ) {
			$r['errors'][] = $e->getMessage();
		}
		if ( $r['errors'] ) {
			$r['status'] = $r['product_id'] ? 'partial' : 'error';
		}
		return $r;
	}
}
