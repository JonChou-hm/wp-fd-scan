<?php
/**
 * Categorii ierarhice („A>B>C”), etichete și clase de livrare
 * (port din v1.1: SMIE_Importer::find_term / term_ids / shipping_class_id).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Găsește sau (doar la import, nu în preview) creează termenii.
 */
class TermResolver {

	/**
	 * Creează termenii lipsă.
	 *
	 * @var bool
	 */
	private $create;

	/**
	 * Cache: "taxonomie|părinte|nume" => term_id.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param bool $create Creează termenii lipsă.
	 */
	public function __construct( $create = true ) {
		$this->create = (bool) $create;
	}

	/**
	 * Caută un termen după nume sub părintele corect, apoi după slug (lecția 23).
	 *
	 * @param string $name     Numele.
	 * @param string $taxonomy Taxonomia.
	 * @param int    $parent_id Părintele.
	 * @param bool   $hier     Taxonomie ierarhică.
	 * @return int
	 */
	private function find( $name, $taxonomy, $parent_id, $hier ) {
		$key = $taxonomy . '|' . $parent_id . '|' . strtolower( $name );
		if ( isset( $this->cache[ $key ] ) ) {
			return $this->cache[ $key ];
		}
		$id = 0;
		foreach ( array(
			'name' => $name,
			'slug' => sanitize_title( $name ),
		) as $field => $value ) {
			$args = array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				$field       => $value,
			);
			if ( $hier ) {
				$args['parent'] = $parent_id;
			}
			$t = get_terms( $args );
			if ( ! is_wp_error( $t ) && $t ) {
				$id = (int) $t[0];
				break;
			}
		}
		$this->cache[ $key ] = $id;
		return $id;
	}

	/**
	 * O categorie scrisă fără cale, care nu există ca principală: subcategoriile cu exact acest nume, oriunde în arbore
	 * (decizia lui Marius, 2026-10-08). WooCommerce nativ ar crea o categorie principală nouă (dublură cu slug „-2”).
	 *
	 * @param string $name     Numele.
	 * @param string $taxonomy Taxonomia.
	 * @return int[] ID-urile găsite (0, 1 sau mai multe).
	 */
	private function find_anywhere( $name, $taxonomy ) {
		$key = 'any|' . $taxonomy . '|' . strtolower( $name );
		if ( isset( $this->cache[ $key ] ) ) {
			return $this->cache[ $key ];
		}
		$t = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'name'       => $name,
			)
		);

		$this->cache[ $key ] = is_wp_error( $t ) ? array() : array_map( 'intval', $t );
		return $this->cache[ $key ];
	}

	/**
	 * Calea completă a unei categorii, pentru mesaje („vinuri > Vinuri Rosii Italia”).
	 *
	 * @param int    $term_id  ID-ul.
	 * @param string $taxonomy Taxonomia.
	 * @return string
	 */
	private static function path_of( $term_id, $taxonomy ) {
		$names = array();
		foreach ( array_reverse( get_ancestors( $term_id, $taxonomy, 'taxonomy' ) ) as $id ) {
			$names[] = get_term_field( 'name', $id, $taxonomy );
		}
		$names[] = get_term_field( 'name', $term_id, $taxonomy );
		return implode( ' > ', array_map( 'strval', $names ) );
	}

	/**
	 * ID-urile termenilor dintr-o celulă: categorii („A>B>C”, mai multe separate prin ~|~ sau |) sau etichete.
	 *
	 * @param string $str      Valoarea celulei.
	 * @param string $taxonomy product_cat | product_tag.
	 * @param bool   $hier     Ierarhie cu „>”.
	 * @param bool   $dry      true = nu creează nimic.
	 * @param array  $r        Raportul grupului (errors / new).
	 * @return int[]
	 */
	public function term_ids( $str, $taxonomy, $hier, $dry, array &$r ) {
		$ids       = array();
		$is_cat    = 'product_cat' === $taxonomy;
		$separator = ' > ';
		foreach ( Row::split( $str ) as $path ) {
			$parts   = $hier ? array_values( array_filter( array_map( 'trim', explode( '>', $path ) ), 'strlen' ) ) : array( trim( $path ) );
			$parent  = 0;
			$ok      = true;
			$virtual = false;
			$done    = array();
			foreach ( $parts as $name ) {
				$done[] = $name;
				$tid    = $virtual ? 0 : $this->find( $name, $taxonomy, $parent, $hier );
				if ( ! $tid && $is_cat && $hier && 1 === count( $parts ) ) {
					// Nume fără cale, care nu e categorie principală: subcategoria existentă cu acest nume, dacă e una singură.
					$found = $this->find_anywhere( $name, $taxonomy );
					if ( 1 === count( $found ) ) {
						$tid         = $found[0];
						$r['info'][] = sprintf(
							/* translators: 1: category name from the file, 2: full path of the existing subcategory */
							__( 'Category “%1$s” found as a subcategory: %2$s', 'savu-marius-import-export' ),
							$name,
							self::path_of( $tid, $taxonomy )
						);
					} elseif ( count( $found ) > 1 ) {
						$paths = array();
						foreach ( $found as $id ) {
							$paths[] = self::path_of( $id, $taxonomy );
						}
						$r['errors'][] = sprintf(
							/* translators: 1: category name, 2: list of full category paths, 3: example path */
							__( 'Category “%1$s” exists in several places (%2$s). Write the full path in the file, e.g. “%3$s”.', 'savu-marius-import-export' ),
							$name,
							implode( '; ', $paths ),
							$paths[0]
						);
						$ok = false;
						break;
					}
				}
				if ( ! $tid ) {
					if ( ! $this->create ) {
						$r['errors'][] = $is_cat
							/* translators: %s: category path */
							? sprintf( __( 'Category does not exist: %s (creating terms is disabled).', 'savu-marius-import-export' ), implode( $separator, $done ) )
							/* translators: %s: tag name */
							: sprintf( __( 'Tag does not exist: %s (creating terms is disabled).', 'savu-marius-import-export' ), implode( $separator, $done ) );
						$ok = false;
						break;
					}
					if ( $dry ) {
						$r['new'][] = $is_cat
							/* translators: %s: category path */
							? sprintf( __( 'New category: %s', 'savu-marius-import-export' ), implode( $separator, $done ) )
							/* translators: %s: tag name */
							: sprintf( __( 'New tag: %s', 'savu-marius-import-export' ), implode( $separator, $done ) );
						if ( $is_cat && 1 === count( $done ) ) {
							$r['new_roots'][] = $name; // Categorie principală nouă: de obicei o greșeală de scriere (PRD §5, pasul 4).
						}
						$virtual = true;
						continue;
					}
					$ins = wp_insert_term( $name, $taxonomy, $hier ? array( 'parent' => $parent ) : array() );
					if ( is_wp_error( $ins ) ) {
						if ( 'term_exists' === $ins->get_error_code() && $ins->get_error_data() ) {
							$tid = (int) $ins->get_error_data(); // Lecția 24.
						} else {
							/* translators: 1: term name, 2: error message */
							$r['errors'][] = sprintf( __( 'Term “%1$s”: %2$s', 'savu-marius-import-export' ), $name, $ins->get_error_message() );
							$ok            = false;
							break;
						}
					} else {
						$tid = (int) $ins['term_id'];
					}
					$this->cache[ $taxonomy . '|' . $parent . '|' . strtolower( $name ) ] = $tid;
				}
				$parent = $tid;
			}
			if ( $ok && ! $virtual && $parent ) {
				$ids[] = $parent;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * ID-ul unei clase de livrare existente (nu se creează automat).
	 *
	 * @param string $value Numele sau slug-ul.
	 * @param array  $r     Raportul grupului (warnings).
	 * @return int
	 */
	public function shipping_class_id( $value, array &$r ) {
		foreach ( array(
			'slug' => sanitize_title( $value ),
			'name' => $value,
		) as $f => $v ) {
			$t = get_term_by( $f, $v, 'product_shipping_class' );
			if ( $t ) {
				return (int) $t->term_id;
			}
		}
		/* translators: %s: shipping class */
		$r['warnings'][] = sprintf( __( 'Shipping class “%s” does not exist — ignored.', 'savu-marius-import-export' ), $value );
		return 0;
	}
}
