<?php
/**
 * Atributele produsului și valorile fiecărei variații
 * (port din v1.1: SMIE_Importer::ensure_attribute_taxonomy / find_attr_term / prepare_attributes).
 *
 * Vezi lecțiile 9–17 din docs/LECTII-V1.md.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

use WC_Product_Attribute;

defined( 'ABSPATH' ) || exit;

/**
 * Construiește obiectele WC_Product_Attribute și atributele variațiilor.
 */
class AttributeBuilder {

	/**
	 * Datele (pentru coloanele de atribute).
	 *
	 * @var Dataset
	 */
	private $dataset;

	/**
	 * Creează atributele și termenii lipsă.
	 *
	 * @var bool
	 */
	private $create;

	/**
	 * Constructor.
	 *
	 * @param Dataset $dataset Datele.
	 * @param bool    $create  Creează atributele și termenii lipsă.
	 */
	public function __construct( Dataset $dataset, $create = true ) {
		$this->dataset = $dataset;
		$this->create  = (bool) $create;
	}

	/**
	 * Taxonomia `pa_{slug}` a unui atribut global; o creează dacă lipsește (doar la import).
	 *
	 * @param array $def Definiția atributului.
	 * @param bool  $dry true = nu creează nimic.
	 * @param array $r   Raportul grupului (errors).
	 * @param array $new_items Lista termenilor noi (se completează).
	 * @return string|false
	 */
	private function ensure_taxonomy( array $def, $dry, array &$r, array &$new_items ) {
		$slug = wc_sanitize_taxonomy_name( $def['name'] );
		$tax  = 'pa_' . $slug;
		if ( taxonomy_exists( $tax ) ) {
			return $tax;
		}
		if ( strlen( $slug ) > 28 ) {
			/* translators: %s: attribute slug */
			$r['errors'][] = sprintf( __( 'The attribute name “%s” is longer than 28 characters.', 'savu-marius-import-export' ), $slug );
			return false;
		}
		if ( ! $this->create ) {
			/* translators: 1: attribute label, 2: attribute slug */
			$r['errors'][] = sprintf( __( 'The global attribute “%1$s” (%2$s) does not exist.', 'savu-marius-import-export' ), $def['label'], $slug );
			return false;
		}
		if ( $dry ) {
			/* translators: 1: attribute label, 2: attribute slug */
			$new_items[] = sprintf( __( 'New global attribute: %1$s (%2$s)', 'savu-marius-import-export' ), $def['label'], $slug );
			return $tax;
		}
		$id = wc_attribute_taxonomy_id_by_name( $slug );
		if ( ! $id ) {
			$id = wc_create_attribute(
				array(
					'name'         => $def['label'],
					'slug'         => $slug,
					'type'         => 'select',
					'order_by'     => 'menu_order',
					'has_archives' => false,
				)
			);
			if ( is_wp_error( $id ) ) {
				/* translators: 1: attribute label, 2: error message */
				$r['errors'][] = sprintf( __( 'Attribute “%1$s”: %2$s', 'savu-marius-import-export' ), $def['label'], $id->get_error_message() );
				return false;
			}
		}
		// Lecția 10: taxonomia nu e înregistrată în request-ul curent după wc_create_attribute().
		register_taxonomy(
			$tax,
			apply_filters( 'woocommerce_taxonomy_objects_' . $tax, array( 'product' ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook WooCommerce.
			apply_filters(
				'woocommerce_taxonomy_args_' . $tax, // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook WooCommerce.
				array(
					'labels'       => array( 'name' => $def['label'] ),
					'hierarchical' => false,
					'show_ui'      => false,
					'query_var'    => true,
					'rewrite'      => false,
				)
			)
		);
		return $tax;
	}

	/**
	 * Caută un termen de atribut după slug, nume sau valoarea normalizată.
	 *
	 * @param string $value Valoarea.
	 * @param string $tax   Taxonomia.
	 * @return \WP_Term|null
	 */
	private function find_term( $value, $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			return null;
		}
		$tries = array( array( 'slug', $value ), array( 'name', $value ), array( 'slug', Row::norm( $value ) ) );
		if ( false !== strpos( $value, ',' ) ) {
			array_shift( $tries ); // Ca slug, „2,5” devine „25”: alt termen.
		}
		foreach ( $tries as $try ) {
			$t = get_term_by( $try[0], $try[1], $tax );
			if ( $t ) {
				return $t;
			}
		}
		return null;
	}

	/**
	 * Construiește atributele produsului și valorile fiecărei variații.
	 *
	 * @param array $group Grupul.
	 * @param bool  $dry   true = nu creează nimic (preview, sau update fără „Atribute și variații”).
	 * @param array $r     Raportul grupului (errors / warnings).
	 * @return array{objects: WC_Product_Attribute[], var_attrs: array, summary: string, new: string[]}
	 */
	public function prepare( array $group, $dry, array &$r ) {
		$new  = array();
		$defs = array();
		foreach ( $this->dataset->row_attributes( $group['row'] ) as $a ) {
			$defs[ strtolower( $a['label'] ) ] = $a;
		}
		$is_variable = 'variable' === $group['type'];

		// Valorile din variații.
		$var_values = array();
		if ( $is_variable ) {
			foreach ( $group['variations'] as $vi => $vrow ) {
				foreach ( $this->dataset->row_attributes( $vrow ) as $va ) {
					$lk = strtolower( $va['label'] );
					if ( ! isset( $defs[ $lk ] ) ) {
						$defs[ $lk ]           = $va;
						$defs[ $lk ]['values'] = array();
						/* translators: %s: attribute label */
						$r['warnings'][] = sprintf( __( 'Attribute “%s” appears only on variations — it was added to the product.', 'savu-marius-import-export' ), $va['label'] );
					}
					if ( ! $defs[ $lk ]['variation'] ) {
						$defs[ $lk ]['variation'] = true;
						/* translators: %s: attribute label */
						$r['warnings'][] = sprintf( __( 'Attribute “%s” has values on variations but was not marked “In Variations” — it has been marked.', 'savu-marius-import-export' ), $va['label'] );
					}
					$value                    = $va['values'][0];
					$var_values[ $vi ][ $lk ] = $value;
					$known                    = array_map( array( Row::class, 'norm' ), $defs[ $lk ]['values'] );
					if ( ! in_array( Row::norm( $value ), $known, true ) ) {
						$defs[ $lk ]['values'][] = $value;
						/* translators: 1: attribute value, 2: attribute label, 3: row number */
						$r['warnings'][] = sprintf( __( 'Value “%1$s” (%2$s) of the variation on row %3$d was missing from the product list — it has been added.', 'savu-marius-import-export' ), $value, $va['label'], $vrow['__row'] );
					}
				}
			}
			$has_var_attr = false;
			foreach ( $defs as $d ) {
				$has_var_attr = $has_var_attr || $d['variation'];
			}
			if ( $group['variations'] && ! $has_var_attr ) {
				$r['errors'][] = __( 'The variable product has no attribute used for variations.', 'savu-marius-import-export' );
			}
			// Tipul luat de pe site (Grouper::type_unknown): fișierul nu descrie variațiile, deci lipsa lor e normală.
			if ( ! $group['variations'] && empty( $group['auto'] ) ) {
				$r['warnings'][] = __( 'Variable product without variations in the file.', 'savu-marius-import-export' );
			}
		}

		uasort(
			$defs,
			static function ( $a, $b ) {
				return $a['position'] <=> $b['position'];
			}
		);

		$objects  = array();
		$slug_map = array(); // lk => [norm(valoare) => valoarea stocată în variație].
		$keys     = array(); // lk => cheia atributului în variație.
		$summary  = array();
		foreach ( $defs as $lk => $d ) {
			if ( ! $is_variable ) {
				$d['variation'] = false;
			}
			$summary[] = $d['label'] . ': ' . implode( ', ', $d['values'] );
			if ( $d['taxonomy'] ) {
				$tax = $this->ensure_taxonomy( $d, $dry, $r, $new );
				if ( ! $tax ) {
					continue;
				}
				$term_ids = array();
				foreach ( $d['values'] as $value ) {
					$term = $this->find_term( $value, $tax );
					if ( ! $term ) {
						if ( ! $this->create ) {
							/* translators: 1: term, 2: attribute label */
							$r['errors'][] = sprintf( __( 'Term “%1$s” does not exist in attribute %2$s.', 'savu-marius-import-export' ), $value, $d['label'] );
							continue;
						}
						if ( $dry ) {
							/* translators: 1: attribute label, 2: term */
							$new[]                                  = sprintf( __( 'New term: %1$s = %2$s', 'savu-marius-import-export' ), $d['label'], $value );
							$slug_map[ $lk ][ Row::norm( $value ) ] = Row::norm( $value );
							continue;
						}
						// Slug-ul „2-5” pentru „2,5” (ca pentru „2.5”), nu „25”; fără virgulă e slug-ul implicit WordPress.
						$ins = wp_insert_term( $value, $tax, array( 'slug' => Row::norm( $value ) ) );
						if ( is_wp_error( $ins ) ) {
							if ( 'term_exists' === $ins->get_error_code() && $ins->get_error_data() ) {
								$term = get_term( (int) $ins->get_error_data(), $tax );
							} else {
								/* translators: 1: term name, 2: error message */
								$r['errors'][] = sprintf( __( 'Term “%1$s”: %2$s', 'savu-marius-import-export' ), $value, $ins->get_error_message() );
								continue;
							}
						} else {
							$term = get_term( (int) $ins['term_id'], $tax );
						}
					}
					$term_ids[]                                  = (int) $term->term_id;
					$slug_map[ $lk ][ Row::norm( $value ) ]      = $term->slug;
					$slug_map[ $lk ][ Row::norm( $term->slug ) ] = $term->slug;
					$slug_map[ $lk ][ Row::norm( $term->name ) ] = $term->slug;
				}
				$keys[ $lk ] = $tax;
				if ( ! $dry ) {
					$obj = new WC_Product_Attribute();
					$obj->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
					$obj->set_name( $tax );
					$obj->set_options( array_values( array_unique( $term_ids ) ) );
					$obj->set_position( $d['position'] );
					$obj->set_visible( $d['visible'] );
					$obj->set_variation( $d['variation'] );
					$objects[] = $obj;
				}
			} else {
				foreach ( $d['values'] as $value ) {
					$slug_map[ $lk ][ Row::norm( $value ) ] = $value;
				}
				$keys[ $lk ] = sanitize_title( $d['name'] ); // Lecția 13.
				if ( ! $dry ) {
					$obj = new WC_Product_Attribute();
					$obj->set_id( 0 );
					$obj->set_name( $d['name'] );
					$obj->set_options( $d['values'] );
					$obj->set_position( $d['position'] );
					$obj->set_visible( $d['visible'] );
					$obj->set_variation( $d['variation'] );
					$objects[] = $obj;
				}
			}
		}

		// Atributele fiecărei variații.
		$var_attrs = array();
		$combos    = array();
		if ( $is_variable ) {
			foreach ( $group['variations'] as $vi => $vrow ) {
				$attrs = array();
				foreach ( $defs as $lk => $d ) {
					if ( ! $d['variation'] || ! isset( $keys[ $lk ] ) ) {
						continue;
					}
					if ( isset( $var_values[ $vi ][ $lk ] ) ) {
						$n                     = Row::norm( $var_values[ $vi ][ $lk ] );
						$attrs[ $keys[ $lk ] ] = isset( $slug_map[ $lk ][ $n ] ) ? $slug_map[ $lk ][ $n ] : $n;
					} else {
						$attrs[ $keys[ $lk ] ] = '';
						/* translators: 1: row number, 2: attribute label */
						$r['warnings'][] = sprintf( __( 'The variation on row %1$d has no value for “%2$s” (it will be “any”).', 'savu-marius-import-export' ), $vrow['__row'], $d['label'] );
					}
				}
				ksort( $attrs );
				$combo = wp_json_encode( $attrs );
				if ( isset( $combos[ $combo ] ) ) {
					/* translators: 1: row number, 2: row number */
					$r['errors'][] = sprintf( __( 'The variations on rows %1$d and %2$d have the same attribute combination.', 'savu-marius-import-export' ), $combos[ $combo ], $vrow['__row'] );
				}
				$combos[ $combo ] = $vrow['__row'];
				$var_attrs[ $vi ] = $attrs;
			}
		}

		return array(
			'objects'   => $objects,
			'var_attrs' => $var_attrs,
			'summary'   => implode( ' | ', $summary ),
			'new'       => $new,
		);
	}
}
