<?php
/**
 * W2: WooCommerce attributes ↔ DF Views option groups (product editor), per-variation overrides, and the data the shop
 * front needs to keep the 3D view in step with the shopper's choice (WooCommerce → DF Views).
 *
 * Identifiers are stable keys, labels are for people:
 *  · attribute key — the WooCommerce form field suffix: `pa_metal` for a global attribute, `sanitize_title( name )` for a local one;
 *  · value key — exactly what the variation form posts: the term slug (global) or the option text (local);
 *  · DF Views group and variant — their slugs from the published viewer (`getOptions()`), never their labels.
 *
 * The option groups come from the "Check & preview" snapshot (`_dfvi3dpr_options_cache`): no new API, no token on the server.
 *
 * @package DFViewsWoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Variant mapping.
 */
final class Dfvi3dpr_Variants {

	const SLUG_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

	/**
	 * Hooks for the product editor (variation panels) — admin only.
	 */
	public static function init_admin(): void {
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'render_variation_override' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation_override' ), 10, 2 );
	}

	/**
	 * Attributes of a variable product that are used for variations, with their values.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int,array{key:string,label:string,terms:array<int,array{value:string,label:string}>}>
	 */
	public static function variation_attributes( WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}
			$name  = $attribute->get_name();
			$terms = array();
			if ( $attribute->is_taxonomy() ) {
				$key = $name; // pa_metal
				foreach ( $attribute->get_terms() ?: array() as $term ) {
					$terms[] = array(
						'value' => (string) $term->slug,
						'label' => (string) $term->name,
					);
				}
			} else {
				$key = sanitize_title( $name );
				foreach ( $attribute->get_options() as $option ) {
					$terms[] = array(
						'value' => (string) $option,
						'label' => (string) $option,
					);
				}
			}
			$out[] = array(
				'key'   => $key,
				'label' => wc_attribute_label( $name, $product ),
				'terms' => $terms,
			);
		}
		return $out;
	}

	/**
	 * Option groups from the last "Check & preview" snapshot.
	 *
	 * @param int $product_id Product id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function groups( int $product_id ): array {
		$cache = get_post_meta( $product_id, Dfvi3dpr_Settings::META_OPTIONS, true );
		return is_array( $cache ) && isset( $cache['groups'] ) && is_array( $cache['groups'] ) ? $cache['groups'] : array();
	}

	/**
	 * Saved mapping, normalised.
	 *
	 * @param int $product_id Product id.
	 * @return array{version:int,axes:array<string,array{group:string,terms:array<string,string>}>}
	 */
	public static function get_map( int $product_id ): array {
		$raw = get_post_meta( $product_id, Dfvi3dpr_Settings::META_MAP, true );
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		return self::sanitize_map( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Keep only well-formed keys and slugs. Values that no longer exist in the viewer are KEPT on purpose: the editor shows them
	 * as "outdated" so the merchant sees what changed instead of losing it silently.
	 *
	 * @param array<string,mixed> $raw Decoded input.
	 * @return array{version:int,axes:array<string,array{group:string,terms:array<string,string>}>}
	 */
	public static function sanitize_map( array $raw ): array {
		$axes = array();
		$in   = isset( $raw['axes'] ) && is_array( $raw['axes'] ) ? $raw['axes'] : array();
		foreach ( array_slice( $in, 0, 32, true ) as $key => $axis ) {
			$key = is_string( $key ) ? sanitize_title( $key ) : '';
			if ( '' === $key || ! is_array( $axis ) ) {
				continue;
			}
			$group = isset( $axis['group'] ) && is_string( $axis['group'] ) && preg_match( self::SLUG_PATTERN, $axis['group'] ) ? $axis['group'] : '';
			$terms = array();
			if ( '' !== $group && isset( $axis['terms'] ) && is_array( $axis['terms'] ) ) {
				foreach ( array_slice( $axis['terms'], 0, 256, true ) as $value => $variant ) {
					$value = is_string( $value ) || is_int( $value ) ? sanitize_text_field( (string) $value ) : '';
					if ( '' !== $value && is_string( $variant ) && preg_match( self::SLUG_PATTERN, $variant ) ) {
						$terms[ $value ] = $variant;
					}
				}
			}
			$axes[ $key ] = array(
				'group' => $group,
				'terms' => $terms,
			);
		}
		return array(
			'version' => 1,
			'axes'    => $axes,
		);
	}

	/**
	 * Save the mapping posted by the product editor (hidden JSON field kept in step by the mapping table).
	 *
	 * @param WC_Product $product Product being saved.
	 * @param string     $json    Raw JSON from the form (already unslashed).
	 */
	public static function save_map( WC_Product $product, string $json ): void {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return;
		}
		$map = self::sanitize_map( $decoded );
		if ( empty( $map['axes'] ) ) {
			$product->delete_meta_data( Dfvi3dpr_Settings::META_MAP );
			return;
		}
		$product->update_meta_data( Dfvi3dpr_Settings::META_MAP, wp_json_encode( $map ) );
	}

	/**
	 * Per-variation override (`_dfvi3dpr_config`): `group => variant`, only groups the merchant set.
	 *
	 * @param int $variation_id Variation id.
	 * @return array<string,string>
	 */
	public static function get_override( int $variation_id ): array {
		$raw = get_post_meta( $variation_id, Dfvi3dpr_Settings::META_VARIATION, true );
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		$out = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $group => $variant ) {
				if ( is_string( $group ) && is_string( $variant ) && preg_match( self::SLUG_PATTERN, $group ) && preg_match( self::SLUG_PATTERN, $variant ) ) {
					$out[ $group ] = $variant;
				}
			}
		}
		return $out;
	}

	/**
	 * Variation panel: one dropdown per DF Views group — "Follow the attributes" or a fixed variant.
	 *
	 * @param int     $loop           Variation index in the editor.
	 * @param array   $variation_data Unused.
	 * @param WP_Post $variation      Variation post.
	 */
	public static function render_variation_override( $loop, $variation_data, $variation ): void {
		$parent_id = (int) wp_get_post_parent_id( $variation );
		if ( $parent_id <= 0 || '1' !== (string) get_post_meta( $parent_id, Dfvi3dpr_Settings::META_ENABLED, true ) ) {
			return;
		}
		$groups   = self::groups( $parent_id );
		$override = self::get_override( (int) $variation->ID );
		echo '<div class="df-views-variation-override form-row form-row-full">';
		echo '<p><strong>' . esc_html__( 'DF Views 3D view for this variation', 'df-views-3d-product-viewer' ) . '</strong> ';
		echo '<span class="description">' . esc_html__( 'Normally the 3D view follows the attributes (see the DF Views tab). Set a group here only if this variation must look different.', 'df-views-3d-product-viewer' ) . '</span></p>';
		if ( empty( $groups ) ) {
			echo '<p class="description">' . esc_html__( 'Press “Check & preview” in the DF Views tab first: it loads the option groups of the viewer.', 'df-views-3d-product-viewer' ) . '</p></div>';
			return;
		}
		foreach ( $groups as $g ) {
			if ( ! is_array( $g ) || empty( $g['slug'] ) ) {
				continue;
			}
			$slug  = (string) $g['slug'];
			$label = '' !== (string) ( $g['label'] ?? '' ) ? (string) $g['label'] : $slug;
			$id    = 'dfvi3dpr_vcfg_' . (int) $loop . '_' . sanitize_html_class( $slug );
			$cur   = $override[ $slug ] ?? '';
			$known = false;
			echo '<p class="form-row form-row-first df-views-variation-override__row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label> ';
			echo '<select id="' . esc_attr( $id ) . '" name="dfvi3dpr_vcfg[' . (int) $loop . '][' . esc_attr( $slug ) . ']">';
			echo '<option value="">' . esc_html__( 'Follow the attributes', 'df-views-3d-product-viewer' ) . '</option>';
			foreach ( (array) ( $g['variants'] ?? array() ) as $v ) {
				if ( ! is_array( $v ) || empty( $v['slug'] ) ) {
					continue;
				}
				$known = $known || $cur === $v['slug'];
				$vl    = '' !== (string) ( $v['label'] ?? '' ) ? (string) $v['label'] : (string) $v['slug'];
				echo '<option value="' . esc_attr( (string) $v['slug'] ) . '"' . selected( $cur, (string) $v['slug'], false ) . '>' . esc_html( $vl ) . '</option>';
			}
			if ( '' !== $cur && ! $known ) {
				/* translators: %s: variant id that no longer exists in the viewer. */
				echo '<option value="' . esc_attr( $cur ) . '" selected>' . esc_html( sprintf( __( '%s — no longer in the viewer', 'df-views-3d-product-viewer' ), $cur ) ) . '</option>';
			}
			echo '</select></p>';
		}
		echo '</div>';
	}

	/**
	 * Save the variation override (runs inside WooCommerce's own nonce-checked variation save).
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Loop index.
	 */
	public static function save_variation_override( $variation_id, $i ): void {
		// Keys and values are slugs: sanitised here as text, then held to SLUG_PATTERN below.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its `save-variations` nonce before this action.
		$all = isset( $_POST['dfvi3dpr_vcfg'] ) && is_array( $_POST['dfvi3dpr_vcfg'] ) ? map_deep( wp_unslash( $_POST['dfvi3dpr_vcfg'] ), 'sanitize_text_field' ) : null;
		if ( null === $all || ! isset( $all[ $i ] ) || ! is_array( $all[ $i ] ) || ! current_user_can( 'edit_product', (int) $variation_id ) ) {
			return;
		}
		$out = array();
		foreach ( $all[ $i ] as $group => $variant ) {
			$group   = sanitize_text_field( (string) $group );
			$variant = sanitize_text_field( (string) $variant );
			if ( '' !== $variant && preg_match( self::SLUG_PATTERN, $group ) && preg_match( self::SLUG_PATTERN, $variant ) ) {
				$out[ $group ] = $variant;
			}
		}
		if ( empty( $out ) ) {
			delete_post_meta( (int) $variation_id, Dfvi3dpr_Settings::META_VARIATION );
		} else {
			update_post_meta( (int) $variation_id, Dfvi3dpr_Settings::META_VARIATION, wp_json_encode( $out ) );
		}
	}

	/**
	 * What the shop-front script needs to follow the variation form, or null when there is nothing to follow.
	 *
	 * `axes`: attribute key → { group, terms: value → variant } (only axes with a group); `overrides`: variation id → { group → variant };
	 * `defaults`: group → publication's start variant (used for attributes the shopper has not chosen, and after "Clear").
	 *
	 * @param WC_Product $product Product.
	 * @return array<string,mixed>|null
	 */
	public static function sync_data( WC_Product $product ): ?array {
		if ( ! $product->is_type( 'variable' ) ) {
			return null;
		}
		$map  = self::get_map( $product->get_id() );
		$axes = array();
		foreach ( $map['axes'] as $key => $axis ) {
			if ( '' !== $axis['group'] ) {
				$axes[ $key ] = $axis;
			}
		}
		$overrides = array();
		foreach ( $product->get_children() as $child_id ) {
			$o = self::get_override( (int) $child_id );
			if ( ! empty( $o ) ) {
				$overrides[ (string) $child_id ] = $o;
			}
		}
		if ( empty( $axes ) && empty( $overrides ) ) {
			return null;
		}
		$defaults = array();
		foreach ( self::groups( $product->get_id() ) as $g ) {
			if ( ! is_array( $g ) || empty( $g['slug'] ) ) {
				continue;
			}
			$def = (string) ( $g['defaultVariant'] ?? '' );
			if ( '' === $def && ! empty( $g['variants'][0]['slug'] ) ) {
				$def = (string) $g['variants'][0]['slug'];
			}
			if ( '' !== $def ) {
				$defaults[ (string) $g['slug'] ] = $def;
			}
		}
		return array(
			'axes'      => (object) $axes,
			'overrides' => (object) $overrides,
			'defaults'  => (object) $defaults,
		);
	}

	/**
	 * Editor data for the mapping table (rendered by the admin script).
	 *
	 * @param WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	public static function editor_data( WC_Product $product ): array {
		return array(
			'attributes' => self::variation_attributes( $product ),
			'groups'     => self::groups( $product->get_id() ),
			'map'        => self::get_map( $product->get_id() ),
		);
	}
}
