<?php
/**
 * What the Setup Wizard reads and writes (docs/redevelopment/PLAN.md Phase 11; appendix C §7,
 * D §10 and §16.6).
 *
 * - attributes(): the store's attributes with term counts, the first term names and colours, and the
 *   wizard's pick: the attribute's own swatch type, or for attributes still on WooCommerce's "Select"
 *   a type suggested from the name.
 * - apply_types(): saves the chosen types on the attributes (WooCommerce's own attribute type).
 * - jobs(): the batch tasks for "Match from term names" and "Use variation images".
 * - create(): the new-store scenario's first attribute with its terms and colours.
 * - finish(): the Display step's choices into the settings.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Settings\Repository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup Wizard.
 */
final class SetupWizard {

	/**
	 * Types that show colours / images, which the fill questions are about.
	 */
	const COLOR_TYPES = array( 'color' );
	const IMAGE_TYPES = array( 'image', 'img_with_label' );

	/**
	 * Type suggested by an attribute's name (appendix D §16.6, extended with the base table).
	 *
	 * @param string $name Attribute name.
	 * @return string Type slug.
	 */
	public static function suggest( $name ) {
		$name = (string) $name;
		if ( preg_match( '/colou?r|shade|metal|plating|stone/i', $name ) ) {
			return 'color';
		}
		if ( preg_match( '/print|wood|upholstery|texture|embroidery|logo|pattern|material|finish|fabric/i', $name ) ) {
			return 'image';
		}
		if ( preg_match( '/^\s*style\s*$/i', $name ) ) {
			return 'radio_btn';
		}
		if ( preg_match( '/scent|fragrance|flavou?r/i', $name ) ) {
			return 'select';
		}
		return 'label';
	}

	/**
	 * The store's attributes as the Attributes step lists them.
	 *
	 * @return array[] { id, name, slug, type, pick, count, preview: string[], colors: string[] }
	 */
	public static function attributes() {
		$out = array();
		foreach ( StoreAttributes::all( true ) as $attribute ) {
			$terms   = get_terms(
				array(
					'taxonomy'   => $attribute['taxonomy'],
					'hide_empty' => false,
					'number'     => 4,
				)
			);
			$terms   = is_array( $terms ) ? $terms : array();
			$preview = array();
			$colors  = array();
			foreach ( $terms as $term ) {
				$preview[] = $term->name;
				$swatch    = TermSwatch::get( $term->term_id, $attribute['taxonomy'] );
				$colors[]  = '' !== $swatch['color'] ? $swatch['color'] : ColorNames::to_hex( $term->name );
			}
			$out[] = array(
				'id'      => $attribute['id'],
				'name'    => $attribute['name'],
				'slug'    => $attribute['slug'],
				'type'    => $attribute['type'],
				// The attribute's own swatch type wins: the wizard never changes a type someone chose.
				'pick'    => 'select' === $attribute['type'] ? self::suggest( $attribute['name'] ) : $attribute['type'],
				'count'   => $attribute['terms'],
				'preview' => array_slice( $preview, 0, 3 ),
				'colors'  => $colors,
			);
		}
		return $out;
	}

	/**
	 * Save the chosen types (only those that differ from the attribute's type).
	 *
	 * @param array $types Attribute id => type slug.
	 * @return array { updated: int, errors: string[] }
	 */
	public static function apply_types( array $types ) {
		$result = array(
			'updated' => 0,
			'errors'  => array(),
		);
		$known  = AttributeTypes::labels();
		foreach ( $types as $id => $type ) {
			$attribute = wc_get_attribute( (int) $id );
			if ( ! $attribute || ! isset( $known[ $type ] ) || $attribute->type === $type ) {
				continue;
			}
			// Pro swatch types (Image with Label) are not set from the free plugin.
			if ( Edition::attribute_type( $type ) !== $type ) {
				continue;
			}
			$saved = wc_update_attribute(
				(int) $id,
				array(
					'name'         => $attribute->name,
					'slug'         => wc_attribute_taxonomy_slug( $attribute->slug ),
					'type'         => $type,
					'order_by'     => $attribute->order_by,
					'has_archives' => $attribute->has_archives,
				)
			);
			if ( is_wp_error( $saved ) ) {
				$result['errors'][] = $attribute->name . ': ' . $saved->get_error_message();
			} else {
				++$result['updated'];
			}
		}
		return $result;
	}

	/**
	 * Batch tasks for the fill questions: colours from names for colour attributes ("match"),
	 * variation images for image attributes ("variation").
	 *
	 * @param array  $types      Attribute id => type slug (the wizard's choices).
	 * @param string $color_fill 'match' | 'manual'.
	 * @param string $image_fill 'variation' | 'manual'.
	 * @return array[] [ { attribute, kind: colors|images } ]
	 */
	public static function jobs( array $types, $color_fill, $image_fill ) {
		$tasks = array();
		foreach ( StoreAttributes::all() as $attribute ) {
			$type = isset( $types[ $attribute['id'] ] ) ? $types[ $attribute['id'] ] : $attribute['type'];
			if ( 'match' === $color_fill && in_array( $type, self::COLOR_TYPES, true ) ) {
				$tasks[] = array(
					'attribute' => $attribute['id'],
					'kind'      => 'colors',
				);
			} elseif ( 'variation' === $image_fill && in_array( $type, self::IMAGE_TYPES, true ) ) {
				$tasks[] = array(
					'attribute' => $attribute['id'],
					'kind'      => 'images',
				);
			}
		}
		return $tasks;
	}

	/**
	 * The new-store scenario's attribute, with its terms (colours from the wizard or from the names).
	 *
	 * @param string $name  Attribute name.
	 * @param string $type  color | image | label.
	 * @param array  $terms [ { name, color } ].
	 * @return array|WP_Error { id, name, slug, type, terms }
	 */
	public static function create( $name, $type, array $terms ) {
		$name = sanitize_text_field( (string) $name );
		$rows = array();
		$seen = array();
		foreach ( $terms as $term ) {
			// Rows with a list or object for a value (a crafted request) would otherwise become "Array".
			$term      = TermStore::scalar_fields( $term );
			$term_name = isset( $term['name'] ) ? sanitize_text_field( (string) $term['name'] ) : '';
			if ( '' === $term_name || isset( $seen[ strtolower( $term_name ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $term_name ) ] = true;
			$color                            = 'color' === $type ? TermSwatch::hex( isset( $term['color'] ) ? $term['color'] : '' ) : '';
			$rows[]                           = array(
				'name'  => $term_name,
				'color' => 'color' === $type && '' === $color ? ColorNames::to_hex( $term_name ) : $color,
			);
		}
		if ( '' === $name || ! $rows ) {
			return new WP_Error( 'ssw_wizard_invalid', __( 'An attribute needs a name and at least one term.', 'smart-swatches' ), array( 'status' => 400 ) );
		}
		$defaults = AttributeSettings::fresh();
		$result   = AttributeTransfer::import(
			array(
				array(
					'name'         => $name,
					'type'         => in_array( $type, array( 'color', 'image', 'label' ), true ) ? $type : 'color',
					'shape'        => $defaults['shape'],
					'size'         => $defaults['size'],
					'productStyle' => $defaults['product_style'],
					'shopStyle'    => $defaults['shop_style'],
					'tooltip'      => $defaults['tooltip'],
					'terms'        => $rows,
				),
			)
		);
		if ( ! $result['created'] ) {
			return new WP_Error( 'ssw_wizard_create', $result['errors'] ? implode( ' ', $result['errors'] ) : __( 'The attribute could not be created.', 'smart-swatches' ), array( 'status' => 400 ) );
		}
		$created = $result['created'][0];
		return array(
			'id'    => $created['id'],
			'name'  => $created['name'],
			'slug'  => $created['slug'],
			'type'  => $type,
			'terms' => $created['terms'],
		);
	}

	/**
	 * The store's current Display-step settings, as wizard answers: the step starts from what the
	 * store has, so continuing without a change keeps it (a fresh install has the defaults).
	 *
	 * @return array { prodOn, shopOn, convImg, convBtn }.
	 */
	public static function display_answers() {
		$settings = new Repository();
		return array(
			'prodOn'  => (bool) $settings->get( 'product_swatches_enabled' ),
			'shopOn'  => (bool) $settings->get( 'shop_swatches_enabled' ),
			'convImg' => (bool) $settings->get( 'convert_to_images' ),
			'convBtn' => (bool) $settings->get( 'convert_to_buttons' ),
		);
	}

	/**
	 * The Display step: where swatches show and what attributes without a type become.
	 *
	 * @param array $answers { prodOn, shopOn, convImg, convBtn }.
	 * @return true|WP_Error
	 */
	public static function finish( array $answers ) {
		return ( new Repository() )->update(
			array(
				'product_swatches_enabled' => ! empty( $answers['prodOn'] ),
				'shop_swatches_enabled'    => ! empty( $answers['shopOn'] ),
				'convert_to_images'        => ! empty( $answers['convImg'] ),
				'convert_to_buttons'       => ! empty( $answers['convBtn'] ),
			)
		);
	}

	/**
	 * A product page that shows swatches ("View Your Store"): the newest published variable
	 * product, else the shop page.
	 *
	 * @return string URL.
	 */
	public static function store_url() {
		$ids = wc_get_products(
			array(
				'type'   => 'variable',
				'status' => 'publish',
				'limit'  => 1,
				'return' => 'ids',
			)
		);
		return $ids ? get_permalink( $ids[0] ) : get_permalink( wc_get_page_id( 'shop' ) );
	}
}
