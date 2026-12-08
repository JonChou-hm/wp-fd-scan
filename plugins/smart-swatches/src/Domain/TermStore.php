<?php
/**
 * The terms of one attribute with their swatches (docs/redevelopment/PLAN.md Phase 9): what the
 * Configure terms page, Bulk Add and Bulk Edit read and write.
 *
 * Terms are WordPress terms of the attribute's taxonomy (`pa_x`); swatches are Domain\TermSwatch
 * (1.x term meta); the custom order is WooCommerce's `order` term meta.
 *
 * Term shape: { id, name, slug, description, count, order, color, color2, dual, image, tooltip, tooltip_image }.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribute terms.
 */
final class TermStore {

	/**
	 * Term CSV columns (appendix C §8.9).
	 */
	const COLUMNS = array( 'name', 'slug', 'description', 'color', 'image', 'tooltip' );

	/**
	 * Attribute.
	 *
	 * @var object
	 */
	private $attribute;

	/**
	 * Taxonomy.
	 *
	 * @var string
	 */
	private $taxonomy;

	/**
	 * An incoming row (REST, import file) with only its text, number and boolean fields: an array where
	 * text is expected would end the request in a PHP TypeError (sanitize_title(), string casts).
	 * Scalar values are kept exactly as sent.
	 *
	 * @param mixed    $row    Row.
	 * @param string[] $nested Keys that hold a list on purpose (kept as they are).
	 * @return array
	 */
	public static function scalar_fields( $row, array $nested = array() ) {
		if ( ! is_array( $row ) ) {
			return array();
		}
		foreach ( $row as $key => $value ) {
			if ( null !== $value && ! is_scalar( $value ) && ! in_array( $key, $nested, true ) ) {
				unset( $row[ $key ] );
			}
		}
		return $row;
	}

	/**
	 * Store for an attribute.
	 *
	 * @param int $attribute_id Attribute id.
	 * @return self|WP_Error
	 */
	public static function for_attribute( $attribute_id ) {
		$attribute = wc_get_attribute( absint( $attribute_id ) );
		if ( ! $attribute ) {
			return new WP_Error( 'ssw_no_attribute', __( 'That attribute does not exist.', 'smart-swatches' ), array( 'status' => 404 ) );
		}
		if ( ! taxonomy_exists( $attribute->slug ) ) {
			// Created in this request (WooCommerce registers attribute taxonomies on `init`).
			register_taxonomy( $attribute->slug, array( 'product', 'product_variation' ), array( 'hierarchical' => false ) );
		}
		return new self( $attribute );
	}

	/**
	 * Constructor.
	 *
	 * @param object $attribute wc_get_attribute() result.
	 */
	private function __construct( $attribute ) {
		$this->attribute = $attribute;
		$this->taxonomy  = $attribute->slug;
	}

	/**
	 * The attribute as the term screens need it.
	 *
	 * @return array { id, name, slug, type, kind, tooltip, orderBy }
	 */
	public function attribute() {
		$settings = AttributeSettings::get( $this->attribute->id );
		return array(
			'id'      => (int) $this->attribute->id,
			'name'    => $this->attribute->name,
			'slug'    => $this->taxonomy,
			'type'    => $this->attribute->type,
			'kind'    => isset( AttributeTransfer::KINDS[ $this->attribute->type ] ) ? AttributeTransfer::KINDS[ $this->attribute->type ] : 'label',
			'tooltip' => $settings['tooltip'],
			'orderBy' => $this->attribute->order_by,
		);
	}

	/**
	 * Every term, in the attribute's display order.
	 *
	 * @return array
	 */
	public function all() {
		return array_map( array( $this, 'term' ), $this->ordered( 'all' ) );
	}

	/**
	 * The attribute's terms in screen order (the attribute's sort order, as WooCommerce lists them).
	 *
	 * @param string $fields `all` (WP_Term objects, in order) or `id=>name` (term id => name, in order).
	 * @return array
	 */
	private function ordered( $fields ) {
		$args  = array(
			'taxonomy'   => $this->taxonomy,
			'hide_empty' => false,
			'fields'     => $fields,
		);
		$order = $this->attribute->order_by;
		if ( 'menu_order' === $order ) {
			$args['orderby']  = 'meta_value_num';
			$args['meta_key'] = 'order'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- WooCommerce's term order.
		} elseif ( 'id' === $order ) {
			$args['orderby'] = 'term_id';
		} else {
			$args['orderby'] = 'name';
		}
		$terms = get_terms( $args );
		$terms = is_array( $terms ) ? $terms : array();
		$by_id = 'all' !== $fields;
		if ( 'menu_order' === $order ) {
			// Terms that never got an `order` value are left out by the meta query: add them last.
			$rest = get_terms(
				array(
					'taxonomy'   => $this->taxonomy,
					'hide_empty' => false,
					'exclude'    => $by_id ? array_keys( $terms ) : wp_list_pluck( $terms, 'term_id' ),
					'orderby'    => 'name',
					'fields'     => $fields,
				)
			);
			$rest = is_array( $rest ) ? $rest : array();
			// Keyed by term id: `+` keeps the keys (array_merge() would renumber them).
			$terms = $by_id ? $terms + $rest : array_merge( $terms, $rest );
		}
		if ( 'name_num' === $order ) {
			if ( $by_id ) {
				uasort( $terms, 'strnatcasecmp' );
			} else {
				usort(
					$terms,
					static function ( $a, $b ) {
						return strnatcasecmp( $a->name, $b->name );
					}
				);
			}
		}
		return $terms;
	}

	/**
	 * One batch of terms in screen order, without loading the others: the fill jobs run batch after
	 * batch over attributes with thousands of terms.
	 *
	 * @param int $offset First term (in screen order).
	 * @param int $limit  Batch size.
	 * @return array [ total, terms (as all() lists them) ]
	 */
	private function batch( $offset, $limit ) {
		$ids   = array_keys( $this->ordered( 'id=>name' ) );
		$slice = array_slice( $ids, max( 0, (int) $offset ), max( 1, (int) $limit ) );
		$terms = array();
		if ( $slice ) {
			$found = get_terms(
				array(
					'taxonomy'   => $this->taxonomy,
					'hide_empty' => false,
					'include'    => $slice,
				)
			);
			$found = is_array( $found ) ? array_column( $found, null, 'term_id' ) : array();
			foreach ( $slice as $id ) {
				if ( isset( $found[ $id ] ) ) {
					$terms[] = $this->term( $found[ $id ] );
				}
			}
		}
		return array( count( $ids ), $terms );
	}

	/**
	 * One term as the screens see it.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	public function term( $term ) {
		$swatch = TermSwatch::get( $term->term_id, $this->taxonomy );
		return array(
			'id'            => (int) $term->term_id,
			'name'          => $term->name,
			'slug'          => $term->slug,
			'description'   => $term->description,
			'count'         => (int) $term->count,
			'order'         => (int) get_term_meta( $term->term_id, 'order', true ),
			'color'         => $swatch['color'],
			'color2'        => $swatch['color2'],
			'dual'          => $swatch['dual'],
			'image'         => $swatch['image'],
			'tooltip'       => $swatch['tooltip'],
			'tooltip_image' => $swatch['tooltip_image'],
		);
	}

	/**
	 * Create terms (Bulk Add). Rows without a name are skipped.
	 *
	 * @param array $rows [ { name, slug?, description?, color?, color2?, dual?, image?, tooltip?, tooltip_image? } ].
	 * @return array { created: [ term ], errors: [ { name, message } ] }
	 */
	public function create( array $rows ) {
		$out   = array(
			'created' => array(),
			'errors'  => array(),
		);
		$order = $this->next_order();
		foreach ( $rows as $row ) {
			$row  = self::scalar_fields( $row );
			$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			if ( '' === trim( $name ) ) {
				continue;
			}
			$inserted = wp_insert_term(
				$name,
				$this->taxonomy,
				array(
					'slug'        => isset( $row['slug'] ) ? sanitize_title( $row['slug'] ) : '',
					'description' => isset( $row['description'] ) ? sanitize_textarea_field( $row['description'] ) : '',
				)
			);
			if ( is_wp_error( $inserted ) ) {
				$out['errors'][] = array(
					'name'    => $name,
					'message' => $inserted->get_error_message(),
				);
				continue;
			}
			update_term_meta( $inserted['term_id'], 'order', $order++ );
			TermSwatch::save( $inserted['term_id'], $this->taxonomy, self::swatch( $row ) );
			$out['created'][] = $this->term( get_term( $inserted['term_id'], $this->taxonomy ) );
		}
		return $out;
	}

	/**
	 * Update terms (Bulk Edit). Each row carries the term id and the fields to change; swatch fields
	 * given as '' are cleared. `$order`, when given, is the new custom order (term ids, top first).
	 *
	 * @param array $rows  [ { id, name?, slug?, description?, color?, color2?, dual?, image?, tooltip?, tooltip_image? } ].
	 * @param array $order Term ids.
	 * @return array { updated: int, errors: [ { id, message } ] }
	 */
	public function update( array $rows, array $order = array() ) {
		$out = array(
			'updated' => 0,
			'errors'  => array(),
		);
		foreach ( $rows as $row ) {
			$row  = self::scalar_fields( $row );
			$id   = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$term = $id ? get_term( $id, $this->taxonomy ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				$out['errors'][] = array(
					'id'      => $id,
					'message' => __( 'That term does not exist.', 'smart-swatches' ),
				);
				continue;
			}
			$args = array();
			if ( isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ) {
				$args['name'] = sanitize_text_field( $row['name'] );
			}
			if ( isset( $row['slug'] ) && '' !== trim( (string) $row['slug'] ) ) {
				$args['slug'] = sanitize_title( $row['slug'] );
			}
			if ( isset( $row['description'] ) ) {
				$args['description'] = sanitize_textarea_field( $row['description'] );
			}
			if ( $args ) {
				$result = wp_update_term( $id, $this->taxonomy, $args );
				if ( is_wp_error( $result ) ) {
					$out['errors'][] = array(
						'id'      => $id,
						'message' => $result->get_error_message(),
					);
					continue;
				}
			}
			TermSwatch::save( $id, $this->taxonomy, self::swatch( $row ), true );
			++$out['updated'];
		}
		foreach ( array_values( array_map( 'absint', $order ) ) as $index => $id ) {
			if ( term_exists( $id, $this->taxonomy ) ) {
				update_term_meta( $id, 'order', $index );
			}
		}
		return $out;
	}

	/**
	 * Delete terms.
	 *
	 * @param int[] $ids Term ids.
	 * @return int Deleted.
	 */
	public function delete( array $ids ) {
		$deleted = 0;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			if ( true === wp_delete_term( $id, $this->taxonomy ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Import terms (Bulk Edit › Import; appendix C §8.7). A slug that exists already is updated
	 * (non-empty fields merged), kept, or added again with a random suffix, per `$conflict`.
	 *
	 * @param array  $rows     [ { name, slug?, description?, color?, image?, tooltip? } ] ("#a/#b" for two colours).
	 * @param string $conflict update|skip|duplicate.
	 * @return array { added, updated, skipped }
	 */
	public function import( array $rows, $conflict ) {
		$out = array(
			'added'   => 0,
			'updated' => 0,
			'skipped' => 0,
		);
		foreach ( $rows as $row ) {
			$row  = self::scalar_fields( $row );
			$name = isset( $row['name'] ) ? trim( sanitize_text_field( $row['name'] ) ) : '';
			if ( '' === $name ) {
				++$out['skipped'];
				continue;
			}
			$slug     = sanitize_title( isset( $row['slug'] ) && '' !== $row['slug'] ? $row['slug'] : $name );
			$existing = get_term_by( 'slug', $slug, $this->taxonomy );
			$colors   = explode( '/', isset( $row['color'] ) ? (string) $row['color'] : '' );
			$row      = array_merge(
				$row,
				array(
					'name'   => $name,
					'color'  => $colors[0],
					'color2' => isset( $colors[1] ) ? $colors[1] : '',
				)
			);
			if ( $existing && 'skip' === $conflict ) {
				++$out['skipped'];
			} elseif ( $existing && 'update' === $conflict ) {
				$args = array( 'name' => $name );
				if ( ! empty( $row['description'] ) ) {
					$args['description'] = sanitize_textarea_field( $row['description'] );
				}
				wp_update_term( $existing->term_id, $this->taxonomy, $args );
				TermSwatch::save( $existing->term_id, $this->taxonomy, self::swatch( $row ) );
				++$out['updated'];
			} else {
				$row['slug'] = $existing ? $slug . '-' . strtolower( wp_generate_password( 3, false ) ) : $slug;
				$created     = $this->create( array( $row ) );
				if ( $created['created'] ) {
					++$out['added'];
				} else {
					++$out['skipped'];
				}
			}
		}
		return $out;
	}

	/**
	 * Export file (appendix C §8.9): terms CSV / JSON, or the CSV template.
	 *
	 * @param string $format csv|json|template.
	 * @return array { filename, mime, content }
	 */
	public function export( $format ) {
		$base = sanitize_title( $this->attribute->name );
		if ( 'template' === $format ) {
			return array(
				'filename' => 'smart-swatches-template.csv',
				'mime'     => 'text/csv',
				'content'  => AttributeTransfer::csv(
					array(
						array( 'name', 'slug', 'description', 'color', 'tooltip' ),
						array( 'Navy', 'navy', 'Deep navy blue', '#2C3E50', 'Navy' ),
						array( 'Rust', 'rust', 'Warm terracotta', '#8B4A3B', 'Rust' ),
						array( 'Forest', 'forest', '', '#4A6741', 'Forest green' ),
					)
				),
			);
		}
		$terms = array_map(
			static function ( $term ) {
				return array(
					'name'        => $term['name'],
					'slug'        => $term['slug'],
					'description' => $term['description'],
					'color'       => $term['color'] . ( $term['color2'] ? '/' . $term['color2'] : '' ),
					'image'       => $term['image'],
					'tooltip'     => $term['tooltip'],
				);
			},
			$this->all()
		);
		if ( 'csv' === $format ) {
			$rows = array( self::COLUMNS );
			foreach ( $terms as $term ) {
				$rows[] = array_values( $term );
			}
			return array(
				'filename' => $base . '-terms.csv',
				'mime'     => 'text/csv',
				'content'  => AttributeTransfer::csv( $rows ),
			);
		}
		$json = wp_json_encode(
			array(
				'type'      => 'smart-swatches-terms',
				'attribute' => $this->attribute->name,
				'exported'  => gmdate( 'Y-m-d\TH:i:s.000\Z' ),
				'terms'     => $terms,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		return array(
			'filename' => $base . '-terms.json',
			'mime'     => 'application/json',
			'content'  => preg_replace_callback(
				'/^ +/m',
				static function ( $indent ) {
					return str_repeat( ' ', (int) ( strlen( $indent[0] ) / 2 ) );
				},
				$json
			),
		);
	}

	/**
	 * "Pull Images from Variations", one batch: terms without an image take the image of a
	 * variation that uses them. Batches keep big attributes (thousands of terms) within request limits.
	 *
	 * @param int $offset First term (in display order).
	 * @param int $limit  Batch size.
	 * @return array { processed, filled, total, done, next }
	 */
	public function fill_images( $offset, $limit ) {
		global $wpdb;
		list( $total, $batch ) = $this->batch( $offset, $limit );
		$empty                 = array();
		foreach ( $batch as $term ) {
			if ( '' === $term['image'] ) {
				$empty[ $term['slug'] ] = $term['id'];
			}
		}
		$filled = 0;
		if ( $empty ) {
			$placeholders = implode( ',', array_fill( 0, count( $empty ), '%s' ) );
			// One query per batch: the first variation (by id) with an image for each term slug.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- batch job; the IN () placeholders are built above.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT attr.meta_value AS slug, thumb.meta_value AS image_id
					FROM {$wpdb->postmeta} attr
					INNER JOIN {$wpdb->posts} p ON p.ID = attr.post_id AND p.post_type = 'product_variation'
					INNER JOIN {$wpdb->postmeta} thumb ON thumb.post_id = p.ID AND thumb.meta_key = '_thumbnail_id'
					WHERE attr.meta_key = %s AND attr.meta_value IN ($placeholders) AND thumb.meta_value > 0
					ORDER BY p.ID ASC",
					array_merge( array( 'attribute_' . $this->taxonomy ), array_keys( $empty ) )
				)
			);
			// phpcs:enable
			$seen = array();
			foreach ( $rows as $row ) {
				// MySQL matches the slugs case-insensitively; only exact slugs of this batch are filled.
				if ( isset( $seen[ $row->slug ] ) || ! isset( $empty[ $row->slug ] ) ) {
					continue;
				}
				$url = wp_get_attachment_url( (int) $row->image_id );
				if ( $url ) {
					$seen[ $row->slug ] = true;
					TermSwatch::save( $empty[ $row->slug ], $this->taxonomy, array( 'image' => $url ) );
					++$filled;
				}
			}
		}
		$next = (int) $offset + count( $batch );
		return array(
			'processed' => count( $batch ),
			'filled'    => $filled,
			'total'     => $total,
			'done'      => $next >= $total,
			'next'      => $next,
		);
	}

	/**
	 * "Match from term names" in batches: terms without a colour get the colour their name names
	 * (Domain\ColorNames). Terms that already have one are left alone. Dual terms get their empty
	 * colours from ColorNames::fill_dual().
	 *
	 * @param int $offset First term (in screen order).
	 * @param int $limit  Terms per batch.
	 * @return array { processed, matched, unmatched, total, done, next }
	 */
	public function fill_colors( $offset, $limit ) {
		list( $total, $batch ) = $this->batch( $offset, $limit );
		$matched               = 0;
		$unmatched             = 0;
		foreach ( $batch as $term ) {
			if ( $term['dual'] ) {
				if ( '' !== $term['color'] && '' !== $term['color2'] ) {
					continue;
				}
				list( $color, $color2 ) = ColorNames::fill_dual( $term['name'], $term['color'], $term['color2'] );
				if ( $color === $term['color'] && $color2 === $term['color2'] ) {
					++$unmatched;
					continue;
				}
				TermSwatch::save(
					$term['id'],
					$this->taxonomy,
					array(
						'color'  => $color,
						'color2' => $color2,
						'dual'   => true,
					)
				);
				++$matched;
				continue;
			}
			if ( '' !== $term['color'] ) {
				continue;
			}
			$hex = ColorNames::to_hex( $term['name'] );
			if ( '' === $hex ) {
				++$unmatched;
				continue;
			}
			TermSwatch::save( $term['id'], $this->taxonomy, array( 'color' => $hex ) );
			++$matched;
		}
		$next = (int) $offset + count( $batch );
		return array(
			'processed' => count( $batch ),
			'matched'   => $matched,
			'unmatched' => $unmatched,
			'total'     => $total,
			'done'      => $next >= $total,
			'next'      => $next,
		);
	}

	/**
	 * Swatch fields of a row.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function swatch( array $row ) {
		return array_intersect_key( $row, array_flip( array( 'color', 'color2', 'dual', 'image', 'tooltip', 'tooltip_image' ) ) );
	}

	/**
	 * Custom order after the last term.
	 *
	 * @return int
	 */
	private function next_order() {
		global $wpdb;
		$max = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one value per request.
			$wpdb->prepare(
				"SELECT MAX( CAST( tm.meta_value AS SIGNED ) ) FROM {$wpdb->termmeta} tm
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = %s
				WHERE tm.meta_key = 'order'",
				$this->taxonomy
			)
		);
		return null === $max ? 0 : (int) $max + 1;
	}
}
