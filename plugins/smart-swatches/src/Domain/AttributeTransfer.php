<?php
/**
 * Attribute export and import (docs/redevelopment/PLAN.md Phase 8; formats: appendix C §8.9).
 *
 * Export files:
 * - one attribute, JSON: { type: "smart-swatches-attribute", exported, attribute: {…}, terms: […] }
 * - one attribute, CSV ({pa_slug}.csv): name,slug,description,color,image,tooltip
 * - several or all, JSON: { type: "smart-swatches-attributes", exported, attributes: [ {…, terms} ] }
 * - several or all, CSV (smart-swatches-attributes.csv): attribute,attribute_slug,type,term,term_slug,color,image,tooltip
 * Attribute objects carry the design's keys (name, slug, type, orderBy, kind, tooltip) plus the swatch
 * settings (shape, size, productStyle, shopStyle), so an export imports back unchanged. A two-tone
 * colour is written as "#RRGGBB/#RRGGBB".
 *
 * Import takes attributes already parsed by the browser (resources/js/admin/attributes/transfer.js
 * reads both formats, maps CSV columns and shows the preview) and creates them with their terms.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribute export / import.
 */
final class AttributeTransfer {

	/**
	 * WooCommerce sort order => label.
	 */
	const ORDER_LABELS = array(
		'menu_order' => 'Custom ordering',
		'name'       => 'Name',
		'name_num'   => 'Name (numeric)',
		'id'         => 'Term ID',
	);

	/**
	 * Type => the design's swatch kind.
	 */
	const KINDS = array(
		'select'         => 'label',
		'color'          => 'colour',
		'image'          => 'image',
		'label'          => 'button',
		'radio_btn'      => 'radio',
		'img_with_label' => 'image',
	);

	/**
	 * Term columns (CSV of one attribute).
	 */
	const TERM_COLUMNS = array( 'name', 'slug', 'description', 'color', 'image', 'tooltip' );

	/**
	 * Columns of the all-attributes CSV.
	 */
	const ALL_COLUMNS = array( 'attribute', 'attribute_slug', 'type', 'term', 'term_slug', 'color', 'image', 'tooltip' );

	/**
	 * An attribute as exported, with its terms.
	 *
	 * @param int $attribute_id Attribute id.
	 * @return array|null
	 */
	public static function attribute( $attribute_id ) {
		$attribute = wc_get_attribute( $attribute_id );
		if ( ! $attribute ) {
			return null;
		}
		$labels   = AttributeTypes::labels();
		$settings = AttributeSettings::get( $attribute_id );
		return array(
			'name'         => $attribute->name,
			'slug'         => $attribute->slug,
			'type'         => isset( $labels[ $attribute->type ] ) ? $labels[ $attribute->type ] : $attribute->type,
			'orderBy'      => isset( self::ORDER_LABELS[ $attribute->order_by ] ) ? self::ORDER_LABELS[ $attribute->order_by ] : self::ORDER_LABELS['menu_order'],
			'kind'         => isset( self::KINDS[ $attribute->type ] ) ? self::KINDS[ $attribute->type ] : 'label',
			'tooltip'      => 'text_image' === $settings['tooltip'] ? 'both' : $settings['tooltip'],
			'shape'        => 'radius' === $settings['shape'] ? 'rounded' : $settings['shape'],
			'size'         => $settings['size'],
			'productStyle' => $settings['product_style'],
			'shopStyle'    => $settings['shop_style'],
			'terms'        => self::terms( $attribute->slug ),
		);
	}

	/**
	 * Terms of a taxonomy as exported, in the attribute's order.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	public static function terms( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$swatch = TermSwatch::get( $term->term_id, $taxonomy );
			$out[]  = array(
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'color'       => $swatch['color'] . ( $swatch['color2'] ? '/' . $swatch['color2'] : '' ),
				'image'       => $swatch['image'],
				'tooltip'     => $swatch['tooltip'],
			);
		}
		return $out;
	}

	/**
	 * Build an export file.
	 *
	 * @param int[]  $ids    Attribute ids (empty: all).
	 * @param string $format json|csv.
	 * @return array { filename, mime, content }
	 */
	public static function export( array $ids, $format ) {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			$ids = wp_list_pluck( wc_get_attribute_taxonomies(), 'attribute_id' );
			$ids = array_map( 'absint', array_values( $ids ) );
		}
		$attributes = array_values( array_filter( array_map( array( __CLASS__, 'attribute' ), $ids ) ) );
		$csv        = 'csv' === $format;
		$now        = gmdate( 'Y-m-d\TH:i:s.000\Z' );

		if ( 1 === count( $attributes ) && 1 === count( $ids ) ) {
			$attribute = $attributes[0];
			$terms     = $attribute['terms'];
			unset( $attribute['terms'] );
			if ( $csv ) {
				$rows = array( self::TERM_COLUMNS );
				foreach ( $terms as $term ) {
					$rows[] = array_values( $term );
				}
				return self::file( $attribute['slug'] . '.csv', 'text/csv', self::csv( $rows ) );
			}
			return self::file(
				$attribute['slug'] . '.json',
				'application/json',
				self::json(
					array(
						'type'      => 'smart-swatches-attribute',
						'exported'  => $now,
						'attribute' => $attribute,
						'terms'     => $terms,
					)
				)
			);
		}

		if ( $csv ) {
			$rows = array( self::ALL_COLUMNS );
			foreach ( $attributes as $attribute ) {
				foreach ( $attribute['terms'] as $term ) {
					$rows[] = array( $attribute['name'], $attribute['slug'], $attribute['type'], $term['name'], $term['slug'], $term['color'], $term['image'], $term['tooltip'] );
				}
			}
			return self::file( 'smart-swatches-attributes.csv', 'text/csv', self::csv( $rows ) );
		}
		return self::file(
			'smart-swatches-attributes.json',
			'application/json',
			self::json(
				array(
					'type'       => 'smart-swatches-attributes',
					'exported'   => $now,
					'attributes' => $attributes,
				)
			)
		);
	}

	/**
	 * Create attributes with their terms.
	 *
	 * @param array $attributes [ { name, slug?, type?, orderBy?, tooltip?, shape?, size?, productStyle?, shopStyle?, terms: [ { name, slug?, description?, color?, image?, tooltip? } ] } ].
	 * @return array { attributes: int, terms: int, skipped: int, created: [ { id, name, slug } ], errors: string[] }
	 */
	public static function import( array $attributes ) {
		$result = array(
			'attributes' => 0,
			'terms'      => 0,
			'skipped'    => 0,
			'created'    => array(),
			'errors'     => array(),
		);
		foreach ( $attributes as $incoming ) {
			// Text fields only (an array would end the import in a TypeError); the term list stays.
			$incoming = is_array( $incoming ) ? TermStore::scalar_fields( $incoming, array( 'terms' ) ) : null;
			if ( ! is_array( $incoming ) || '' === trim( (string) ( isset( $incoming['name'] ) ? $incoming['name'] : '' ) ) ) {
				++$result['skipped'];
				continue;
			}
			$name = sanitize_text_field( $incoming['name'] );
			$type = AttributeTypes::from_label( isset( $incoming['type'] ) ? $incoming['type'] : '' );
			$id   = wc_create_attribute(
				array(
					'name'         => $name,
					'slug'         => self::free_slug( isset( $incoming['slug'] ) && '' !== $incoming['slug'] ? $incoming['slug'] : $name ),
					'type'         => '' === $type ? 'select' : $type,
					'order_by'     => self::order_by( isset( $incoming['orderBy'] ) ? $incoming['orderBy'] : '' ),
					'has_archives' => false,
				)
			);
			if ( is_wp_error( $id ) ) {
				$result['errors'][] = $name . ': ' . $id->get_error_message();
				continue;
			}
			$attribute = wc_get_attribute( $id );
			$taxonomy  = $attribute->slug;
			if ( ! taxonomy_exists( $taxonomy ) ) {
				// WooCommerce registers attribute taxonomies on `init`: make this one usable now.
				register_taxonomy( $taxonomy, array( 'product', 'product_variation' ), array( 'hierarchical' => false ) );
			}
			$fresh = AttributeSettings::fresh();
			AttributeSettings::save(
				$id,
				array(
					'tooltip'       => isset( $incoming['tooltip'] ) ? $incoming['tooltip'] : $fresh['tooltip'],
					'shape'         => isset( $incoming['shape'] ) ? $incoming['shape'] : $fresh['shape'],
					'size'          => isset( $incoming['size'] ) ? $incoming['size'] : $fresh['size'],
					'product_style' => isset( $incoming['productStyle'] ) ? $incoming['productStyle'] : $fresh['product_style'],
					'shop_style'    => isset( $incoming['shopStyle'] ) ? $incoming['shopStyle'] : $fresh['shop_style'],
				)
			);
			$count = 0;
			foreach ( isset( $incoming['terms'] ) && is_array( $incoming['terms'] ) ? $incoming['terms'] : array() as $term ) {
				if ( self::import_term( $taxonomy, is_array( $term ) ? $term : array() ) ) {
					++$count;
				} else {
					++$result['skipped'];
				}
			}
			++$result['attributes'];
			$result['terms']    += $count;
			$result['created'][] = array(
				'id'    => (int) $id,
				'name'  => $name,
				'slug'  => $taxonomy,
				'terms' => $count,
			);
		}
		return $result;
	}

	/**
	 * Create one term with its swatch.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $term     { name, slug?, description?, color?, image?, tooltip? }.
	 * @return bool Created.
	 */
	private static function import_term( $taxonomy, array $term ) {
		$term = TermStore::scalar_fields( $term );
		$name = isset( $term['name'] ) ? sanitize_text_field( $term['name'] ) : '';
		if ( '' === $name ) {
			return false;
		}
		$inserted = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'        => sanitize_title( isset( $term['slug'] ) && '' !== $term['slug'] ? $term['slug'] : $name ),
				'description' => isset( $term['description'] ) ? sanitize_textarea_field( $term['description'] ) : '',
			)
		);
		if ( is_wp_error( $inserted ) ) {
			return false;
		}
		$colors = explode( '/', isset( $term['color'] ) ? (string) $term['color'] : '' );
		TermSwatch::save(
			$inserted['term_id'],
			$taxonomy,
			array(
				'color'   => $colors[0],
				'color2'  => isset( $colors[1] ) ? $colors[1] : '',
				'image'   => isset( $term['image'] ) ? $term['image'] : '',
				'tooltip' => isset( $term['tooltip'] ) ? $term['tooltip'] : '',
			)
		);
		return true;
	}

	/**
	 * A slug no attribute uses yet (a random 3-character suffix on collision, as the design does).
	 *
	 * @param string $value Slug or name, with or without "pa_".
	 * @return string
	 */
	public static function free_slug( $value ) {
		$slug = wc_sanitize_taxonomy_name( preg_replace( '/^pa_/', '', sanitize_title( $value ) ) );
		$slug = substr( '' === $slug ? 'attribute' : $slug, 0, 24 );
		$base = $slug;
		while ( wc_attribute_taxonomy_id_by_name( $slug ) || taxonomy_exists( wc_attribute_taxonomy_name( $slug ) ) ) {
			$slug = $base . '-' . strtolower( wp_generate_password( 3, false ) );
		}
		return $slug;
	}

	/**
	 * Sort order of a label or WooCommerce value.
	 *
	 * @param string $value Label or value.
	 * @return string
	 */
	private static function order_by( $value ) {
		$value = trim( (string) $value );
		if ( isset( self::ORDER_LABELS[ $value ] ) ) {
			return $value;
		}
		$found = array_search( strtolower( $value ), array_map( 'strtolower', self::ORDER_LABELS ), true );
		return false === $found ? 'menu_order' : $found;
	}

	/**
	 * CSV text (RFC 4180 quoting, CRLF rows).
	 *
	 * A cell that spreadsheet apps would run as a formula (=, +, -, @, tab or CR first, after any
	 * apostrophes) gets one more leading apostrophe, so it opens as text: term names and tooltips
	 * come from anyone who can manage terms (CSV injection). The importer (transfer.js parseCsv())
	 * takes it off again, so exported files round-trip.
	 *
	 * @param array $rows Rows of cells.
	 * @return string
	 */
	public static function csv( array $rows ) {
		$lines = array();
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cell = (string) $cell;
				if ( preg_match( "/^'*[=+\\-@\\t\\r]/", $cell ) ) {
					$cell = "'" . $cell;
				}
				$cells[] = preg_match( '/[",\r\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
			}
			$lines[] = implode( ',', $cells );
		}
		return implode( "\r\n", $lines );
	}

	/**
	 * JSON with 2-space indentation (the design's files).
	 *
	 * @param array $data Data.
	 * @return string
	 */
	private static function json( array $data ) {
		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return preg_replace_callback(
			'/^ +/m',
			static function ( $indent ) {
				return str_repeat( ' ', (int) ( strlen( $indent[0] ) / 2 ) );
			},
			$json
		);
	}

	/**
	 * File descriptor.
	 *
	 * @param string $filename File name.
	 * @param string $mime     MIME type.
	 * @param string $content  Content.
	 * @return array
	 */
	private static function file( $filename, $mime, $content ) {
		return array(
			'filename' => $filename,
			'mime'     => $mime,
			'content'  => $content,
		);
	}
}
