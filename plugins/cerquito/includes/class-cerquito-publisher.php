<?php
/**
 * Creates / updates the WooCommerce VARIABLE products that Cerquito publishes into this store
 * (called by the signed route POST /cerquito/v1/products, see class-cerquito-rest.php).
 *
 * Body (JSON, built by Cerquito core `wooProductPayload`): cerquito_product_id, name, status
 * (draft|publish), description (HTML), tags, meta_data, attributes (Color, Talla), variations
 * (sku, regular_price as a decimal string, attributes), images (https URLs).
 *
 * Rules: the product is found by the meta `_cerquito_product_id` (never by name or SKU alone, so a
 * product of the store owner is never touched); an UPDATE does not change the publish status the
 * owner may have set; only `CQ-` SKUs are accepted; prices must look like 123.45; images are
 * sideloaded from https URLs only and only when the list changed. Variations that are no longer in
 * the body are left alone (nothing is deleted).
 *
 * UNVERIFIED: never executed (no PHP on the dev Mac). Written against the WooCommerce CRUD docs.
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_Publisher {

	const META_PRODUCT_ID = '_cerquito_product_id';
	const META_IMAGES     = '_cerquito_images_hash';
	const MAX_VARIATIONS  = 250;
	const MAX_IMAGES      = 10;

	/**
	 * A 400 in the REST shape.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function bad( $message ) {
		return new WP_Error( 'cerquito_bad_request', $message, array( 'status' => 400 ) );
	}

	/**
	 * Find OUR product by the Cerquito product id meta (any status except trash).
	 *
	 * @param string $key Cerquito product id.
	 * @return int Product id or 0.
	 */
	public static function find_product( $key ) {
		$ids = get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'         => self::META_PRODUCT_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'           => 'ids',
				'numberposts'      => 1,
				'suppress_filters' => false,
			)
		);
		return empty( $ids ) ? 0 : (int) $ids[0];
	}

	/**
	 * Validate the decoded body. Returns the cleaned array or a WP_Error.
	 *
	 * @param mixed $p Decoded JSON.
	 * @return array|WP_Error
	 */
	public static function clean( $p ) {
		if ( ! is_array( $p ) ) {
			return self::bad( __( 'The request is not valid.', 'cerquito' ) );
		}
		$key = isset( $p['cerquito_product_id'] ) ? (string) $p['cerquito_product_id'] : '';
		if ( ! preg_match( '/^cq:[a-z0-9]{6,32}:[a-z0-9]+(?:-[a-z0-9]+)*$/', $key ) ) {
			return self::bad( __( 'The request is not valid.', 'cerquito' ) );
		}
		$name = isset( $p['name'] ) ? trim( sanitize_text_field( (string) $p['name'] ) ) : '';
		if ( '' === $name ) {
			return self::bad( __( 'The request is not valid.', 'cerquito' ) );
		}
		$status = ( isset( $p['status'] ) && 'publish' === $p['status'] ) ? 'publish' : 'draft';

		$attrs = array();
		if ( isset( $p['attributes'] ) && is_array( $p['attributes'] ) ) {
			foreach ( $p['attributes'] as $a ) {
				if ( ! is_array( $a ) || empty( $a['name'] ) || empty( $a['options'] ) || ! is_array( $a['options'] ) ) {
					return self::bad( __( 'The request is not valid.', 'cerquito' ) );
				}
				$options = array();
				foreach ( $a['options'] as $o ) {
					$o = trim( sanitize_text_field( (string) $o ) );
					if ( '' !== $o && ! in_array( $o, $options, true ) ) {
						$options[] = $o;
					}
				}
				$attrs[] = array(
					'name'    => sanitize_text_field( (string) $a['name'] ),
					'options' => $options,
				);
			}
		}
		if ( count( $attrs ) < 1 || count( $attrs ) > 2 ) {
			return self::bad( __( 'The request is not valid.', 'cerquito' ) );
		}

		$variations = array();
		$seen       = array();
		if ( isset( $p['variations'] ) && is_array( $p['variations'] ) ) {
			foreach ( $p['variations'] as $v ) {
				if ( ! is_array( $v ) ) {
					return self::bad( __( 'The request is not valid.', 'cerquito' ) );
				}
				$sku   = isset( $v['sku'] ) ? (string) $v['sku'] : '';
				$price = isset( $v['regular_price'] ) ? (string) $v['regular_price'] : '';
				if ( ! Cerquito_Products::is_cerquito_sku( $sku ) || isset( $seen[ $sku ] ) || ! preg_match( '/^\d{1,9}\.\d{2}$/', $price ) || (float) $price <= 0 ) {
					return self::bad( __( 'The request is not valid.', 'cerquito' ) );
				}
				$seen[ $sku ] = true;
				$vattrs       = array();
				if ( isset( $v['attributes'] ) && is_array( $v['attributes'] ) ) {
					foreach ( $v['attributes'] as $va ) {
						if ( is_array( $va ) && isset( $va['name'], $va['option'] ) ) {
							$vattrs[ sanitize_title( (string) $va['name'] ) ] = trim( sanitize_text_field( (string) $va['option'] ) );
						}
					}
				}
				if ( count( $vattrs ) !== count( $attrs ) ) {
					return self::bad( __( 'The request is not valid.', 'cerquito' ) );
				}
				$variations[] = array(
					'sku'   => $sku,
					'price' => $price,
					'attrs' => $vattrs,
				);
			}
		}
		if ( count( $variations ) < 1 || count( $variations ) > self::MAX_VARIATIONS ) {
			return self::bad( __( 'The request is not valid.', 'cerquito' ) );
		}

		$images = array();
		if ( isset( $p['images'] ) && is_array( $p['images'] ) ) {
			foreach ( $p['images'] as $img ) {
				$src = is_array( $img ) && isset( $img['src'] ) ? (string) $img['src'] : '';
				if ( 0 !== strpos( $src, 'https://' ) || strlen( $src ) > 1000 ) {
					return self::bad( __( 'Images must be https addresses.', 'cerquito' ) );
				}
				$images[] = array(
					'src' => esc_url_raw( $src, array( 'https' ) ),
					'alt' => isset( $img['alt'] ) ? substr( sanitize_text_field( (string) $img['alt'] ), 0, 120 ) : '',
				);
			}
		}
		if ( count( $images ) > self::MAX_IMAGES ) {
			return self::bad( __( 'Too many images.', 'cerquito' ) );
		}

		// Only our own meta keys, text values.
		$allowed = array( '_cerquito_template_id', '_cerquito_design_id', '_cerquito_print_area', '_cerquito_print_areas', '_cerquito_fulfilled_by' );
		$meta    = array();
		if ( isset( $p['meta_data'] ) && is_array( $p['meta_data'] ) ) {
			foreach ( $p['meta_data'] as $m ) {
				if ( is_array( $m ) && isset( $m['key'], $m['value'] ) && in_array( $m['key'], $allowed, true ) ) {
					$meta[ $m['key'] ] = substr( sanitize_text_field( (string) $m['value'] ), 0, 200 );
				}
			}
		}

		return array(
			'key'         => $key,
			'name'        => substr( $name, 0, 255 ),
			'status'      => $status,
			'description' => isset( $p['description'] ) ? wp_kses_post( (string) $p['description'] ) : '',
			'attributes'  => $attrs,
			'variations'  => $variations,
			'images'      => $images,
			'meta'        => $meta,
		);
	}

	/**
	 * Sideload the images (https only) and attach them: first = featured, rest = gallery.
	 * Skipped when the same list was already attached (an update does not download again).
	 *
	 * @param WC_Product $product Saved product.
	 * @param array      $images  Cleaned images.
	 */
	private static function attach_images( $product, $images ) {
		if ( empty( $images ) ) {
			return;
		}
		$hash = md5( wp_json_encode( $images ) );
		if ( (string) $product->get_meta( self::META_IMAGES ) === $hash && $product->get_image_id() ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ids = array();
		foreach ( $images as $img ) {
			$att = media_sideload_image( $img['src'], $product->get_id(), $img['alt'], 'id' );
			if ( ! is_wp_error( $att ) && (int) $att > 0 ) {
				$ids[] = (int) $att;
			}
		}
		if ( ! empty( $ids ) ) {
			$product->set_image_id( $ids[0] );
			$product->set_gallery_image_ids( array_slice( $ids, 1 ) );
			$product->update_meta_data( self::META_IMAGES, $hash );
			$product->save();
		}
	}

	/**
	 * Create or update the product. Returns the reply array or a WP_Error.
	 *
	 * @param mixed $body Decoded JSON body.
	 * @return array|WP_Error
	 */
	public static function publish( $body ) {
		$c = self::clean( $body );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		try {
			$existing = self::find_product( $c['key'] );
			$created  = ( 0 === $existing );
			$product  = $created ? new WC_Product_Variable() : wc_get_product( $existing );
			if ( ! ( $product instanceof WC_Product_Variable ) ) {
				return new WP_Error( 'cerquito_product_conflict', __( 'The store product is not a variable product.', 'cerquito' ), array( 'status' => 409 ) );
			}
			$product->set_name( $c['name'] );
			$product->set_description( $c['description'] );
			if ( $created ) {
				$product->set_status( $c['status'] ); // an update keeps the status the owner chose
				$product->set_catalog_visibility( 'visible' );
			}
			$attrs = array();
			foreach ( $c['attributes'] as $i => $a ) {
				$attr = new WC_Product_Attribute();
				$attr->set_id( 0 );
				$attr->set_name( $a['name'] );
				$attr->set_options( $a['options'] );
				$attr->set_position( $i );
				$attr->set_visible( true );
				$attr->set_variation( true );
				$attrs[] = $attr;
			}
			$product->set_attributes( $attrs );
			$product->update_meta_data( self::META_PRODUCT_ID, $c['key'] );
			foreach ( $c['meta'] as $k => $v ) {
				$product->update_meta_data( $k, $v );
			}
			$product->update_meta_data( Cerquito_Products::META_SKU, $c['variations'][0]['sku'] );
			$product_id = $product->save();

			wp_set_object_terms( $product_id, array( 'cerquito' ), 'product_tag', true );

			// Variations: ours are the children of this product, matched by SKU.
			$by_sku = array();
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && '' !== (string) $child->get_sku() ) {
					$by_sku[ (string) $child->get_sku() ] = (int) $child_id;
				}
			}
			$ids = array();
			foreach ( $c['variations'] as $v ) {
				$var = isset( $by_sku[ $v['sku'] ] ) ? new WC_Product_Variation( $by_sku[ $v['sku'] ] ) : new WC_Product_Variation();
				$var->set_parent_id( $product_id );
				$var->set_sku( $v['sku'] );
				$var->set_regular_price( $v['price'] );
				$var->set_attributes( $v['attrs'] );
				$var->set_manage_stock( false );
				$var->set_stock_status( 'instock' );
				$var->set_status( 'publish' );
				$var->update_meta_data( Cerquito_Products::META_SKU, $v['sku'] );
				$ids[ $v['sku'] ] = (int) $var->save();
			}
			WC_Product_Variable::sync( $product_id );
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}

			$fresh = wc_get_product( $product_id );
			if ( $fresh ) {
				self::attach_images( $fresh, $c['images'] );
				$fresh = wc_get_product( $product_id );
			}
			Cerquito_Settings::log( 'ok', $created ? 'product_created' : 'product_updated', '#' . $product_id );
			return array(
				'ok'            => true,
				'product_id'    => (int) $product_id,
				'created'       => $created,
				'status'        => $fresh ? $fresh->get_status() : $c['status'],
				'variation_ids' => (object) $ids,
				'permalink'     => $fresh ? get_permalink( $product_id ) : '',
			);
		} catch ( Exception $e ) {
			// WC_Data_Exception (for example a SKU the store already uses) is an Exception; the reason is logged, not echoed.
			Cerquito_Settings::log( 'error', 'product_failed', $e->getMessage() );
			return new WP_Error( 'cerquito_product_failed', __( 'The product could not be saved in this store.', 'cerquito' ), array( 'status' => 422 ) );
		}
	}
}
