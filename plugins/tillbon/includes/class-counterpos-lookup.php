<?php
/**
 * Turning a scanned code into one product.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Barcode resolution.
 *
 * Searches, in order: the WooCommerce GTIN field, the SKU, and an optional
 * custom field. On a multilingual shop one barcode usually sits on every
 * language copy of a product, so the match is pulled back to the default
 * language; otherwise the till would book the sale on the French product.
 */
class CounterPOS_Lookup {

	/**
	 * Find a product by scanned code.
	 *
	 * @param string $code Raw scanned code.
	 * @return WC_Product|null
	 */
	public static function find( $code ) {
		$code = self::clean( $code );
		if ( '' === $code ) {
			return null;
		}

		foreach ( self::candidates( $code ) as $try ) {
			$ids = self::ids_for( $try );
			if ( $ids ) {
				$product = wc_get_product( self::pick( $ids ) );
				if ( $product ) {
					return $product;
				}
			}
		}
		return null;
	}

	/**
	 * Every product and variation carrying this code, in every language.
	 *
	 * The till wants one article; a stocktake has to write the counted number
	 * to all four language copies, or they drift apart.
	 *
	 * @param string $code Raw scanned code.
	 * @return int[]
	 */
	public static function find_all( $code ) {
		$code = self::clean( $code );
		if ( '' === $code ) {
			return array();
		}

		foreach ( self::candidates( $code ) as $try ) {
			$ids = self::ids_for( $try );
			if ( $ids ) {
				return $ids;
			}
		}
		return array();
	}

	/**
	 * Strip whatever a scanner may have added around the code.
	 *
	 * @param string $code Raw code.
	 * @return string
	 */
	public static function clean( $code ) {
		$code = preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $code );
		return trim( $code );
	}

	/**
	 * Spellings of the same barcode worth trying.
	 *
	 * A 12 digit UPC is the same article as the 13 digit EAN with a leading
	 * zero, and shops store it either way.
	 *
	 * @param string $code Cleaned code.
	 * @return string[]
	 */
	public static function candidates( $code ) {
		$list = array( $code );

		if ( ctype_digit( $code ) ) {
			$bare = ltrim( $code, '0' );
			if ( '' !== $bare ) {
				$list[] = $bare;
			}
			// 12 too: a spreadsheet drops the leading zero of a UPC, leaving 11 digits.
			foreach ( array( 12, 13, 14 ) as $width ) {
				if ( strlen( $code ) < $width ) {
					$list[] = str_pad( $code, $width, '0', STR_PAD_LEFT );
				}
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * Every product or variation id carrying this exact code.
	 *
	 * @param string $code Code to match.
	 * @return int[]
	 */
	private static function ids_for( $code ) {
		$keys = array( '_global_unique_id', '_sku' );

		$extra = CounterPOS_Settings::get( 'barcode_meta' );
		if ( $extra ) {
			$keys[] = $extra;
		}

		/**
		 * Filter the meta keys searched for a scanned barcode, in order.
		 *
		 * @param string[] $keys Meta keys.
		 * @param string   $code The scanned code.
		 */
		$keys = (array) apply_filters( 'counterpos_barcode_meta_keys', $keys, $code );

		foreach ( $keys as $key ) {
			$ids = self::ids_by_meta( $key, $code );
			if ( $ids ) {
				return $ids;
			}
		}
		return array();
	}

	/**
	 * Products and variations with a given meta value.
	 *
	 * Variations come first: on a variable product the barcode belongs to the
	 * single colour or size, not to the parent.
	 *
	 * @param string $key   Meta key.
	 * @param string $value Meta value.
	 * @return int[]
	 */
	private static function ids_by_meta( $key, $value ) {
		global $wpdb;

		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID
				   FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				  WHERE m.meta_key = %s
				    AND m.meta_value = %s
				    AND p.post_type IN ('product','product_variation')
				    AND p.post_status IN ('publish','private')
			   ORDER BY ( p.post_type = 'product_variation' ) DESC, p.ID ASC
				  LIMIT 20",
				$key,
				$value
			)
		);

		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Choose one id out of several language copies.
	 *
	 * @param int[] $ids Candidate ids.
	 * @return int
	 */
	private static function pick( array $ids ) {
		if ( count( $ids ) < 2 ) {
			return (int) reset( $ids );
		}

		$default = self::default_language();
		if ( $default ) {
			foreach ( $ids as $id ) {
				if ( self::language_of( $id ) === $default ) {
					return (int) $id;
				}
			}
		}

		return (int) reset( $ids );
	}

	/**
	 * Default language of the shop, if a translation plugin is active.
	 *
	 * @return string
	 */
	public static function default_language() {
		if ( function_exists( 'pll_default_language' ) ) {
			return (string) pll_default_language();
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return (string) apply_filters( 'wpml_default_language', null );
		}
		return '';
	}

	/**
	 * Language of a product. Variations inherit it from their parent.
	 *
	 * @param int $id Product or variation id.
	 * @return string
	 */
	public static function language_of( $id ) {
		$post_id = (int) $id;
		$parent  = (int) wp_get_post_parent_id( $post_id );
		if ( $parent && 'product_variation' === get_post_type( $post_id ) ) {
			$post_id = $parent;
		}

		if ( function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $post_id );
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			return isset( $details['language_code'] ) ? (string) $details['language_code'] : '';
		}
		return '';
	}

	/**
	 * Shape a product for the till screen.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return array
	 */
	public static function to_line( $product ) {
		$stock = $product->get_manage_stock() ? $product->get_stock_quantity() : null;

		// Recent WooCommerce already puts the colour or size in a variation's
		// name. Only older versions hand back the bare parent name, and then
		// the attributes have to be appended or every line would read alike.
		$name = $product->get_name();
		if ( $product->is_type( 'variation' ) ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$summary = $product->get_attribute_summary();
			if ( $summary && $parent && $name === $parent->get_name() ) {
				$name .= ' - ' . $summary;
			}
		}

		return array(
			'id'       => $product->get_id(),
			'name'     => wp_strip_all_tags( $name ),
			'sku'      => $product->get_sku(),
			'price'    => (float) wc_get_price_to_display( $product ),
			'price_ht' => (float) wc_get_price_excluding_tax( $product ),
			'stock'    => $stock,
			'image'    => self::thumbnail( $product ),
			'editable' => current_user_can( 'edit_post', $product->get_id() ),
		);
	}

	/**
	 * Small image for a product, falling back to the parent's.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	private static function thumbnail( $product ) {
		$id = $product->get_image_id();
		if ( ! $id && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				$id = $parent->get_image_id();
			}
		}
		if ( ! $id ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'thumbnail' );
		return $src ? $src[0] : '';
	}

	/**
	 * Find a customer by the code on their loyalty card.
	 *
	 * @param string $code Scanned code.
	 * @return array|null Customer line, or null.
	 */
	public static function find_customer( $code ) {
		$code = self::clean( $code );
		if ( '' === $code ) {
			return null;
		}

		$sleutel = CounterPOS_Settings::get( 'card_meta' );
		if ( ! $sleutel ) {
			return null;
		}

		$users = get_users(
			array(
				'meta_key'   => $sleutel, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $code,    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
				'fields'     => 'ID',
			)
		);

		return $users ? self::customer_line( (int) $users[0] ) : null;
	}

	/**
	 * Shape a registered customer for the till.
	 *
	 * @param int $user_id User id.
	 * @return array|null
	 */
	public static function customer_line( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}

		$klant = new WC_Customer( $user_id );
		$naam  = trim( $klant->get_billing_first_name() . ' ' . $klant->get_billing_last_name() );
		if ( '' === $naam ) {
			$naam = trim( $user->first_name . ' ' . $user->last_name );
		}
		if ( '' === $naam ) {
			$naam = $user->display_name;
		}

		return array(
			'user_id' => (int) $user_id,
			'name'    => $naam,
			'email'   => $user->user_email,
			'phone'   => $klant->get_billing_phone(),
			'city'    => $klant->get_billing_city(),
			'card'    => (string) get_user_meta( $user_id, CounterPOS_Settings::get( 'card_meta' ), true ),
			'guest'   => false,
		);
	}

	/**
	 * Search customers: registered users first, then people who have ordered
	 * as a guest before, so their details can still be copied onto the sale.
	 *
	 * @param string $term Search term.
	 * @return array[]
	 */
	public static function search_customers( $term ) {
		$term = trim( (string) $term );
		if ( strlen( $term ) < 2 ) {
			return array();
		}

		$ids = array();

		$op_naam = new WP_User_Query(
			array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ),
				'number'         => 15,
				'fields'         => 'ID',
			)
		);
		foreach ( (array) $op_naam->get_results() as $id ) {
			$ids[ (int) $id ] = true;
		}

		$op_adres = new WP_User_Query(
			array(
				'number'     => 15,
				'fields'     => 'ID',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => 'billing_first_name',
						'value'   => $term,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'billing_last_name',
						'value'   => $term,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'billing_phone',
						'value'   => $term,
						'compare' => 'LIKE',
					),
				),
			)
		);
		foreach ( (array) $op_adres->get_results() as $id ) {
			$ids[ (int) $id ] = true;
		}

		$lijst = array();
		foreach ( array_keys( $ids ) as $id ) {
			$regel = self::customer_line( $id );
			if ( $regel ) {
				$lijst[] = $regel;
			}
		}

		foreach ( self::search_guests( $term, 10 ) as $gast ) {
			$lijst[] = $gast;
		}

		return $lijst;
	}

	/**
	 * People who ordered without an account. Their details live in the
	 * WooCommerce customer lookup table, which only exists when Analytics is
	 * switched on, so its absence is not an error.
	 *
	 * @param string $term  Search term.
	 * @param int    $limit Maximum rows.
	 * @return array[]
	 */
	private static function search_guests( $term, $limit = 10 ) {
		global $wpdb;

		$tabel = $wpdb->prefix . 'wc_customer_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabel ) ) !== $tabel ) {
			return array();
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rijen = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT first_name, last_name, email, city
				   FROM {$tabel}
				  WHERE user_id IS NULL
				    AND ( first_name LIKE %s OR last_name LIKE %s OR email LIKE %s )
				  LIMIT %d",
				$like,
				$like,
				$like,
				$limit
			)
		);

		$lijst = array();
		foreach ( (array) $rijen as $rij ) {
			$naam = trim( $rij->first_name . ' ' . $rij->last_name );
			$lijst[] = array(
				'user_id' => 0,
				'name'    => '' !== $naam ? $naam : $rij->email,
				'email'   => $rij->email,
				'phone'   => '',
				'city'    => $rij->city,
				'card'    => '',
				'guest'   => true,
			);
		}

		return $lijst;
	}

	/**
	 * One guest customer by email, straight from the lookup table.
	 *
	 * @param string $email Email address.
	 * @return array|null
	 */
	public static function guest_by_email( $email ) {
		global $wpdb;

		$email = sanitize_email( $email );
		$tabel = $wpdb->prefix . 'wc_customer_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $email || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabel ) ) !== $tabel ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rij = $wpdb->get_row(
			$wpdb->prepare( "SELECT first_name, last_name, email, city FROM {$tabel} WHERE email = %s LIMIT 1", $email )
		);

		if ( ! $rij ) {
			return null;
		}

		return array(
			'first_name' => $rij->first_name,
			'last_name'  => $rij->last_name,
			'email'      => $rij->email,
			'city'       => $rij->city,
		);
	}

	/**
	 * Products and variations whose article code contains a fragment.
	 *
	 * @param string $fragment Part of a SKU or barcode.
	 * @return int[]
	 */
	private static function ids_like( $fragment ) {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $fragment ) . '%';

		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID
				   FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				  WHERE m.meta_key IN ('_sku','_global_unique_id')
				    AND m.meta_value LIKE %s
				    AND p.post_type IN ('product','product_variation')
				    AND p.post_status IN ('publish','private')
				  LIMIT 20",
				$like
			)
		);

		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Free text product search, for when a barcode is missing or unreadable.
	 *
	 * @param string $term Search term.
	 * @return array[]
	 */
	public static function search( $term ) {
		$term = trim( (string) $term );
		if ( strlen( $term ) < 2 ) {
			return array();
		}

		// Two passes: on the name, and on the article code. A till operator
		// reaches for the search box precisely when the label is unreadable,
		// and then the printed code is often all there is to go on. The code
		// pass runs straight on the meta table so that variations, which
		// wc_get_products leaves out, are found as well.
		$ids = array_merge(
			self::ids_like( $term ),
			array_map(
				'intval',
				(array) wc_get_products(
					array(
						'status' => array( 'publish', 'private' ),
						'limit'  => 20,
						's'      => $term,
						'return' => 'ids',
					)
				)
			)
		);
		$ids   = array_values( array_unique( $ids ) );
		$lines = array();
		$seen  = array();
		$skus  = array();

		// On a multilingual shop the same article exists four times over. Only
		// the default language is sellable at the till, so the rest is noise.
		$default = self::default_language();

		foreach ( (array) $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			if ( $default && self::language_of( $id ) !== $default ) {
				continue;
			}

			// A variable product is not sellable itself: offer its variations.
			$targets = $product->is_type( 'variable' ) ? $product->get_children() : array( $id );

			foreach ( $targets as $target ) {
				$item = wc_get_product( $target );
				if ( ! $item || isset( $seen[ $item->get_id() ] ) ) {
					continue;
				}

				// Second net, for shops without a translation plugin that still
				// carry the same article code twice.
				$sku = (string) $item->get_sku();
				if ( '' !== $sku && isset( $skus[ $sku ] ) ) {
					continue;
				}

				$seen[ $item->get_id() ] = true;
				if ( '' !== $sku ) {
					$skus[ $sku ] = true;
				}
				$lines[] = self::to_line( $item );
				if ( count( $lines ) >= 40 ) {
					return $lines;
				}
			}
		}

		return $lines;
	}
}
