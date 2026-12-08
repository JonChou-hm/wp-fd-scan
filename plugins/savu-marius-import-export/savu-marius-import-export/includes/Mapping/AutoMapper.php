<?php
/**
 * Auto-maparea: propune maparea după antetele cunoscute (PRD §5 — Auto-mapare).
 *
 * Antetele se compară fără majuscule, diacritice și semne de punctuație. Sunt recunoscute: exportul WP Imp Exp,
 * CSV-ul nativ WooCommerce și sinonimele românești uzuale. Coloanele goale nu se mapează.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Propune o mapare pentru coloanele unui fișier.
 */
class AutoMapper {

	/**
	 * Antetele recunoscute pentru fiecare câmp, în ordinea preferinței (forma normalizată, vezi key()).
	 */
	const SYNONYMS = array(
		'sku'                   => array( 'sku', 'cod', 'cod produs', 'cod articol', 'code', 'product code', 'referinta', 'reference', 'ref' ),
		'type'                  => array( 'product type', 'type', 'tip produs', 'tip' ),
		'parent'                => array( 'parent', 'parent sku', 'parinte', 'sku parinte', 'produs parinte' ),
		'id'                    => array( 'id' ),
		'title'                 => array( 'title', 'name', 'post title', 'titlu', 'nume produs', 'denumire', 'denumire produs', 'nume', 'product name', 'produs' ),
		'content'               => array( 'content', 'description', 'post content', 'descriere', 'descriere produs', 'descriere lunga', 'continut' ),
		'excerpt'               => array( 'excerpt', 'short description', 'post excerpt', 'descriere scurta', 'rezumat' ),
		'slug'                  => array( 'slug', 'post name' ),
		'status'                => array( 'status', 'post status', 'published', 'publicat', 'stare' ),
		'regular_price'         => array( 'regular price', 'pret regular', 'pret', 'pret normal', 'pret vanzare', 'pret de vanzare', 'price' ),
		'sale_price'            => array( 'sale price', 'pret redus', 'pret promotional', 'pret oferta', 'pret promo' ),
		'sale_from'             => array( 'sale price dates from', 'date sale price starts', 'inceput reducere', 'data inceput reducere' ),
		'sale_to'               => array( 'sale price dates to', 'date sale price ends', 'sfarsit reducere', 'data sfarsit reducere' ),
		'manage_stock'          => array( 'manage stock', 'gestionare stoc', 'gestioneaza stoc' ),
		'stock'                 => array( 'stock', 'stoc', 'cantitate', 'stock quantity', 'quantity', 'qty' ),
		'stock_status'          => array( 'stock status', 'in stock', 'status stoc', 'disponibilitate', 'stoc', 'stock' ),
		'backorders'            => array( 'backorders', 'backorders allowed', 'comenzi in asteptare', 'precomanda' ),
		'categories'            => array( 'product categories', 'categories', 'categorii de produse', 'categorii', 'categorie', 'categorie produs', 'category' ),
		'tags'                  => array( 'product tags', 'tags', 'etichete', 'eticheta', 'taguri' ),
		'image'                 => array( 'imagine principala', 'imagine', 'image', 'poza', 'poza principala', 'foto', 'images title', 'images', 'imagini', 'image url', 'images filename' ),
		'gallery'               => array( 'imagine secundara', 'imagini secundare', 'galerie', 'gallery', 'imagini galerie', 'alte imagini' ),
		'weight'                => array( 'weight', 'weight kg', 'greutate', 'greutate kg' ),
		'length'                => array( 'length', 'length cm', 'lungime cm' ),
		'width'                 => array( 'width', 'width cm', 'latime', 'latime cm' ),
		'height'                => array( 'height', 'height cm', 'inaltime', 'inaltime cm' ),
		'shipping_class'        => array( 'product shipping classes', 'shipping class', 'clasa livrare', 'clasa de livrare' ),
		'tax_status'            => array( 'tax status', 'status taxa' ),
		'tax_class'             => array( 'tax class', 'clasa taxa' ),
		'visibility'            => array( 'product visibility', 'visibility in catalog', 'vizibilitate' ),
		'featured'              => array( 'featured', 'is featured', 'recomandat' ),
		'purchase_note'         => array( 'purchase note', 'nota achizitie' ),
		'product_url'           => array( 'product url', 'external url', 'url extern' ),
		'button_text'           => array( 'button text', 'text buton' ),
		'menu_order'            => array( 'order', 'position', 'menu order', 'pozitie' ),
		'reviews'               => array( 'comment status', 'allow customer reviews' ),
		'sold_individually'     => array( 'sold individually' ),
		'virtual'               => array( 'virtual' ),
		'downloadable'          => array( 'downloadable' ),
		'variation_description' => array( 'variation description', 'descriere variatie', 'descrierea variatiei', 'descriere varianta' ),
	);

	/**
	 * Antetele care sugerează variații generate dintr-o coloană (modul B): încep cu unul dintre aceste cuvinte.
	 */
	const VARIATION_WORDS = array( 'marime', 'marimea', 'marimi', 'masura', 'masuri', 'size', 'sizes' );

	/**
	 * Câmpurile cu valori numerice (o coloană „Stoc” cu text e statusul stocului, cu numere e cantitatea).
	 */
	const NUMERIC_FIELDS = array( 'stock' );

	/**
	 * Propune maparea.
	 *
	 * @param array[] $columns    Coloanele fișierului (Files\Table::columns()).
	 * @param array[] $attributes Atributele globale existente: [slug, label] (implicit cele din WooCommerce).
	 * @return array{mapping: array, matches: array[]}
	 */
	public static function suggest( array $columns, ?array $attributes = null ) {
		$attributes = null === $attributes ? self::site_attributes() : $attributes;
		$mapping    = array(
			'fields'     => array(),
			'variations' => array( 'mode' => 'rows' ),
			'attributes' => array(),
			'meta'       => array(),
		);
		$matches    = array();
		$used       = array();

		// Coloanele cu date, normalizate.
		$cols = array();
		foreach ( $columns as $c ) {
			if ( '' === $c['label'] || ! $c['samples'] ) {
				continue;
			}
			$cols[ $c['key'] ] = array(
				'norm'    => self::key( $c['label'] ),
				'samples' => $c['samples'],
				'label'   => $c['label'],
			);
		}

		// 1. Grupurile de atribute: WP Imp Exp „Attribute Name (X)” și CSV-ul WooCommerce „Attribute 1 name”.
		self::attribute_groups( $columns, $cols, $mapping, $matches, $used );

		// 2. Câmpurile, în ordinea preferinței fiecărui sinonim.
		foreach ( self::SYNONYMS as $field => $synonyms ) {
			foreach ( $synonyms as $syn ) {
				$found = null;
				foreach ( $cols as $key => $c ) {
					if ( isset( $used[ $key ] ) || $c['norm'] !== $syn ) {
						continue;
					}
					if ( in_array( $field, self::NUMERIC_FIELDS, true ) && ! self::numeric( $c['samples'] ) ) {
						continue;
					}
					$found = $key;
					break;
				}
				if ( null !== $found ) {
					$mapping['fields'][ $field ] = array( 'sources' => array( $found ) );
					if ( in_array( Fields::kind( $field ), array( 'list', 'category' ), true ) ) {
						$mapping['fields'][ $field ]['list'] = self::list_separator( $cols[ $found ]['samples'] );
					}
					$used[ $found ] = true;
					$matches[]      = array(
						'column' => $found,
						'field'  => $field,
					);
					break;
				}
			}
		}
		if ( isset( $mapping['fields']['title'] ) ) {
			// Spațiile duble din titluri sunt aproape întotdeauna greșeli de tastare.
			$mapping['fields']['title']['transforms'] = array( array( 'type' => 'collapse_spaces' ) );
		}

		// 3. Variații dintr-o coloană (modul B), doar dacă fișierul nu are deja coloana „Tip” (modul A).
		if ( ! isset( $mapping['fields']['type'] ) ) {
			foreach ( $cols as $key => $c ) {
				if ( isset( $used[ $key ] ) || ! self::is_variation_header( $c['norm'] ) ) {
					continue;
				}
				$attr                  = self::match_attribute( $c['label'], $attributes );
				$mapping['variations'] = array(
					'mode'      => 'column',
					'source'    => array( 'sources' => array( $key ) ),
					'attribute' => $attr['name'],
					'label'     => $attr['label'],
					'global'    => true,
				);
				$used[ $key ]          = true;
				$matches[]             = array(
					'column' => $key,
					'field'  => 'variations',
				);
				break;
			}
		}

		return array(
			'mapping' => Mapper::normalize( $mapping ),
			'matches' => $matches,
		);
	}

	/**
	 * Grupurile de coloane de atribute.
	 *
	 * @param array[] $columns Toate coloanele.
	 * @param array   $cols    Coloanele cu date (cheie => norm, samples).
	 * @param array   $mapping Maparea (modificată).
	 * @param array[] $matches Potrivirile (modificate).
	 * @param array   $used    Coloanele folosite (modificate).
	 */
	private static function attribute_groups( array $columns, array $cols, array &$mapping, array &$matches, array &$used ) {
		$wpie = array();
		$wc   = array();
		foreach ( $columns as $c ) {
			if ( preg_match( '/^attribute (name|value|in variations|is visible|is taxonomy|position) \((.+)\)$/iu', trim( $c['label'] ), $m ) ) {
				$wpie[ $m[2] ][ strtolower( $m[1] ) ] = $c['key'];
			} elseif ( preg_match( '/^attribute (\d+) (name|value\(s\)|values?|visible|global|default)$/iu', trim( $c['label'] ), $m ) ) {
				$part                       = strtolower( $m[2] );
				$part                       = 0 === strpos( $part, 'value' ) ? 'value' : $part;
				$wc[ (int) $m[1] ][ $part ] = $c['key'];
			}
		}

		foreach ( $wpie as $label => $g ) {
			if ( empty( $g['value'] ) || ! isset( $cols[ $g['value'] ] ) ) {
				foreach ( $g as $key ) {
					$used[ $key ] = true; // Grup fără valori: nu se mapează nici pe alte câmpuri.
				}
				continue;
			}
			$slot                    = array(
				'label'     => $label,
				'name'      => isset( $g['name'] ) ? array( 'sources' => array( $g['name'] ) ) : '',
				'values'    => array( 'sources' => array( $g['value'] ) ),
				'separator' => 'auto',
				'variation' => isset( $g['in variations'] ) ? array( 'sources' => array( $g['in variations'] ) ) : '',
				'visible'   => isset( $g['is visible'] ) ? array( 'sources' => array( $g['is visible'] ) ) : 'yes',
				'global'    => isset( $g['is taxonomy'] ) ? array( 'sources' => array( $g['is taxonomy'] ) ) : '',
				'position'  => isset( $g['position'] ) ? array( 'sources' => array( $g['position'] ) ) : '',
			);
			$mapping['attributes'][] = $slot;
			foreach ( $g as $key ) {
				$used[ $key ] = true;
			}
			$matches[] = array(
				'column' => $g['value'],
				'field'  => 'attribute:' . $label,
			);
		}

		ksort( $wc );
		foreach ( $wc as $n => $g ) {
			foreach ( $g as $key ) {
				$used[ $key ] = true;
			}
			if ( empty( $g['value'] ) || ! isset( $cols[ $g['value'] ] ) || empty( $g['name'] ) ) {
				continue;
			}
			$mapping['attributes'][] = array(
				'label'     => '',
				'name'      => array( 'sources' => array( $g['name'] ) ),
				'values'    => array( 'sources' => array( $g['value'] ) ),
				'separator' => ',',
				'variation' => '',
				'visible'   => isset( $g['visible'] ) ? array( 'sources' => array( $g['visible'] ) ) : 'yes',
				'global'    => isset( $g['global'] ) ? array( 'sources' => array( $g['global'] ) ) : '',
				'position'  => (string) ( $n - 1 ),
			);
			$matches[]               = array(
				'column' => $g['value'],
				'field'  => 'attribute:' . $n,
			);
		}
	}

	/**
	 * Antetul sugerează valori pentru variații.
	 *
	 * @param string $norm Antetul normalizat.
	 * @return bool
	 */
	private static function is_variation_header( $norm ) {
		$first = strtok( $norm, ' ' );
		return in_array( $first, self::VARIATION_WORDS, true );
	}

	/**
	 * Atributul global potrivit pentru un antet (ex. „Marime EU” → atributul existent „marime”), altfel unul nou.
	 *
	 * @param string  $label      Antetul.
	 * @param array[] $attributes Atributele existente: [slug, label].
	 * @return array{name: string, label: string}
	 */
	private static function match_attribute( $label, array $attributes ) {
		$norm  = self::key( $label );
		$cands = array( $norm, strtok( $norm, ' ' ) );
		foreach ( $cands as $cand ) {
			foreach ( $attributes as $a ) {
				if ( self::key( $a['slug'] ) === $cand || self::key( str_replace( '-', ' ', $a['slug'] ) ) === $cand || self::key( $a['label'] ) === $cand ) {
					return array(
						'name'  => $a['slug'],
						'label' => $a['label'],
					);
				}
			}
		}
		return array(
			'name'  => $label,
			'label' => $label,
		);
	}

	/**
	 * Atributele globale din WooCommerce.
	 *
	 * @return array[] [slug, label]
	 */
	public static function site_attributes() {
		$out = array();
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $t ) {
				$out[] = array(
					'slug'  => $t->attribute_name,
					'label' => $t->attribute_label,
				);
			}
		}
		return $out;
	}

	/**
	 * Separatorul listelor dintr-o celulă, după valorile-exemplu: „|” (și „||”, „~|~”), altfel virgula
	 * (CSV-ul WooCommerce: „Haine > Hanorace, Haine”), altfel punct și virgulă.
	 *
	 * @param string[] $samples Valorile-exemplu.
	 * @return string
	 */
	private static function list_separator( array $samples ) {
		$text = implode( "\n", $samples );
		if ( false !== strpos( $text, '|' ) ) {
			return '|';
		}
		if ( preg_match( '/,(?!\d)/', $text ) ) {
			return ',';
		}
		return false !== strpos( $text, ';' ) ? ';' : '|';
	}

	/**
	 * Valorile sunt numere.
	 *
	 * @param string[] $samples Valorile-exemplu.
	 * @return bool
	 */
	private static function numeric( array $samples ) {
		foreach ( $samples as $s ) {
			if ( ! is_numeric( Transforms::number( $s ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Forma normalizată a unui antet: minuscule, fără diacritice, doar litere, cifre și un spațiu între cuvinte.
	 *
	 * @param string $s Antetul.
	 * @return string
	 */
	public static function key( $s ) {
		$s = Mapper::plain( $s );
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}
}
