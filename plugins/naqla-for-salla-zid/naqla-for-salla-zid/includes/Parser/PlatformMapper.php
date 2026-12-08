<?php
/**
 * Smart Platform Auto-Detector & Bilingual Column Mapper for Salla (سلة) and Zid (زد).
 *
 * Automatically recognizes official Arabic & English column headers exported from Salla & Zid
 * for Products, Variable Options, Customers, Orders, and Coupons — and normalizes them into
 * a unified WooCommerce-ready schema.
 *
 * @package NaqlaSallaZid\Parser
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Parser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlatformMapper {

	/**
	 * Auto-detect whether headers belong to Salla or Zid.
	 *
	 * @param array<int, string> $headers File headers.
	 * @return string 'salla' | 'zid'
	 */
	public static function detect_platform( array $headers ): string {
		$joined = mb_strtolower( implode( ' | ', $headers ) );

		$zid_signals   = array( 'parent_sku', 'has_variants', 'is_published', 'option1_name', 'option1_value', 'product_name', 'zid', 'رمز المنتج الأب' );
		$salla_signals = array( 'رقم المنتج', 'سعر التخفيض', 'نهاية التخفيض', 'رمز المنتج sku', 'العنوان التعريفي', 'خاضع للضريبة', 'salla', 'نوع المنتج', 'سعر المنتج' );

		$zid_score   = 0;
		$salla_score = 0;

		foreach ( $zid_signals as $sig ) {
			if ( str_contains( $joined, $sig ) ) {
				++$zid_score;
			}
		}
		foreach ( $salla_signals as $sig ) {
			if ( str_contains( $joined, $sig ) ) {
				++$salla_score;
			}
		}

		return $zid_score > $salla_score ? 'zid' : 'salla';
	}

	/**
	 * Automatically map file headers to canonical product, customer, order, or coupon fields.
	 *
	 * @param array<int, string> $headers     Uploaded file headers.
	 * @param string             $entity_type 'products' | 'orders' | 'customers' | 'coupons'.
	 * @return array<string, string> Map of canonical_field => source_header_name.
	 */
	public static function auto_map_columns( array $headers, string $entity_type = 'products' ): array {
		$dictionaries = self::get_field_dictionaries( $entity_type );
		$mapping      = array();

		// Normalize header strings for fuzzy Arabic/English matching.
		$norm_headers = array();
		foreach ( $headers as $h ) {
			$norm_headers[ $h ] = self::normalize_header( $h );
		}

		foreach ( $dictionaries as $field => $aliases ) {
			$matched = '';
			// Pass 1: Exact normalized match.
			foreach ( $aliases as $alias ) {
				$na = self::normalize_header( $alias );
				foreach ( $norm_headers as $orig => $nh ) {
					if ( $nh === $na ) {
						$matched = $orig;
						break 2;
					}
				}
			}
			// Pass 2: Substring match.
			if ( '' === $matched ) {
				foreach ( $aliases as $alias ) {
					$na = self::normalize_header( $alias );
					if ( mb_strlen( $na ) < 3 ) {
						continue;
					}
					foreach ( $norm_headers as $orig => $nh ) {
						if ( str_contains( $nh, $na ) ) {
							$matched = $orig;
							break 2;
						}
					}
				}
			}
			$mapping[ $field ] = $matched;
		}

		return $mapping;
	}

	/**
	 * Convert raw parsed rows into grouped canonical products (handling Parent/Child variations AND inline options!).
	 *
	 * @param array<int, array<string, string>> $rows    Raw associative rows.
	 * @param array<string, string>             $mapping Column map.
	 * @param string                            $platform 'salla' | 'zid'.
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize_products( array $rows, array $mapping, string $platform = 'salla' ): array {
		$val = static function ( array $row, string $field ) use ( $mapping ): string {
			$col = $mapping[ $field ] ?? '';
			return ( '' !== $col && isset( $row[ $col ] ) ) ? trim( (string) $row[ $col ] ) : '';
		};

		$products_by_key = array();
		$ordered_keys    = array();

		foreach ( $rows as $idx => $row ) {
			$remote_id   = $val( $row, 'remote_id' );
			$sku         = $val( $row, 'sku' );
			$parent_sku  = $val( $row, 'parent_sku' );
			$name        = $val( $row, 'name' );
			$price       = self::clean_price( $val( $row, 'price' ) );
			$sale_price  = self::clean_price( $val( $row, 'sale_price' ) );
			$qty_raw     = $val( $row, 'quantity' );
			$qty         = '' !== $qty_raw && is_numeric( str_replace( ',', '', $qty_raw ) ) ? (int) str_replace( ',', '', $qty_raw ) : null;
			$images      = self::extract_urls( $val( $row, 'images' ) );
			$categories  = self::split_multi( $val( $row, 'categories' ) );
			$desc        = $val( $row, 'description' );
			$short_desc  = $val( $row, 'short_description' );
			$weight      = self::clean_price( $val( $row, 'weight' ) );
			$slug        = $val( $row, 'slug' );
			$old_url     = $val( $row, 'old_url' );
			$seo_title   = $val( $row, 'seo_title' );
			$seo_desc    = $val( $row, 'seo_description' );
			$options_raw = $val( $row, 'options' );
			$opt1_n      = $val( $row, 'option1_name' );
			$opt1_v      = $val( $row, 'option1_value' );
			$opt2_n      = $val( $row, 'option2_name' );
			$opt2_v      = $val( $row, 'option2_value' );
			$opt3_n      = $val( $row, 'option3_name' );
			$opt3_v      = $val( $row, 'option3_value' );

			// Check if this row is a child variation referencing an existing parent_sku (Zid style) or matching Salla option row.
			if ( '' !== $parent_sku && isset( $products_by_key[ $parent_sku ] ) ) {
				$v_attrs = self::extract_row_option_pairs( $opt1_n, $opt1_v, $opt2_n, $opt2_v, $opt3_n, $opt3_v, $options_raw );
				if ( ! empty( $v_attrs ) ) {
					foreach ( $v_attrs as $an => $av ) {
						$products_by_key[ $parent_sku ]['attributes'][ $an ][] = $av;
					}
					$products_by_key[ $parent_sku ]['variants'][] = array(
						'sku'           => $sku,
						'regular_price' => '' !== $price ? $price : $products_by_key[ $parent_sku ]['regular_price'],
						'sale_price'    => $sale_price,
						'quantity'      => $qty,
						'image'         => $images[0] ?? '',
						'attributes'    => $v_attrs,
					);
				}
				continue;
			}

			if ( '' === $name ) {
				continue;
			}

			$key = '' !== $sku ? $sku : ( '' !== $remote_id ? $remote_id : 'row_' . $idx );

			// If same key appears again with different option values, append as variation!
			if ( isset( $products_by_key[ $key ] ) ) {
				$v_attrs = self::extract_row_option_pairs( $opt1_n, $opt1_v, $opt2_n, $opt2_v, $opt3_n, $opt3_v, $options_raw );
				if ( ! empty( $v_attrs ) ) {
					foreach ( $v_attrs as $an => $av ) {
						$products_by_key[ $key ]['attributes'][ $an ][] = $av;
					}
					$products_by_key[ $key ]['variants'][] = array(
						'sku'           => '' !== $sku ? $sku . '-v' . ( count( $products_by_key[ $key ]['variants'] ) + 1 ) : '',
						'regular_price' => '' !== $price ? $price : $products_by_key[ $key ]['regular_price'],
						'sale_price'    => $sale_price,
						'quantity'      => $qty,
						'image'         => $images[0] ?? '',
						'attributes'    => $v_attrs,
					);
				}
				continue;
			}

			$item = array(
				'platform'          => $platform,
				'remote_id'         => '' !== $remote_id ? $remote_id : $key,
				'sku'               => $sku,
				'name'              => $name,
				'slug'              => $slug,
				'old_url'           => $old_url,
				'description'       => $desc,
				'short_description' => $short_desc,
				'regular_price'     => '' !== $price ? $price : '0',
				'sale_price'        => $sale_price,
				'quantity'          => $qty,
				'weight'            => $weight,
				'images'            => $images,
				'categories'        => $categories,
				'seo_title'         => $seo_title,
				'seo_description'   => $seo_desc,
				'attributes'        => array(),
				'variants'          => array(),
			);

			// Parse inline Salla/Zid options column (e.g. "اللون: أحمر, أزرق | المقاس: M, L") OR option1/option2 columns.
			$inline_attrs = self::parse_inline_options( $options_raw );
			$row_opts     = self::extract_row_option_pairs( $opt1_n, $opt1_v, $opt2_n, $opt2_v, $opt3_n, $opt3_v, '' );

			if ( ! empty( $inline_attrs ) ) {
				$item['attributes'] = $inline_attrs;
				$combos             = self::cartesian_product( $inline_attrs );
				$v_idx              = 1;
				foreach ( $combos as $combo ) {
					$item['variants'][] = array(
						'sku'           => '' !== $sku ? $sku . '-' . $v_idx : '',
						'regular_price' => $item['regular_price'],
						'sale_price'    => $item['sale_price'],
						'quantity'      => $qty,
						'image'         => '',
						'attributes'    => $combo,
					);
					++$v_idx;
					if ( $v_idx > 60 ) {
						break; // Safety cap for overly huge cartesian expansions.
					}
				}
			} elseif ( ! empty( $row_opts ) ) {
				foreach ( $row_opts as $an => $av ) {
					$item['attributes'][ $an ][] = $av;
				}
				$item['variants'][] = array(
					'sku'           => '' !== $sku ? $sku . '-1' : '',
					'regular_price' => $item['regular_price'],
					'sale_price'    => $item['sale_price'],
					'quantity'      => $qty,
					'image'         => $images[0] ?? '',
					'attributes'    => $row_opts,
				);
			}

			$products_by_key[ $key ] = $item;
			$ordered_keys[]          = $key;
		}

		$result = array();
		foreach ( $ordered_keys as $k ) {
			$result[] = $products_by_key[ $k ];
		}
		return $result;
	}

	/**
	 * Map Arabic & English Salla/Zid order statuses to WooCommerce status slugs.
	 */
	public static function map_order_status( string $raw_status ): string {
		$s = self::normalize_header( $raw_status );

		$map = array(
			'بانتظار المراجعه' => 'on-hold',
			'بانتظار الدفع'    => 'pending',
			'قيد التنفيذ'      => 'processing',
			'جاري التجهيز'     => 'processing',
			'تم التنفيذ'       => 'completed',
			'جاري التوصيل'     => 'processing',
			'تم التوصيل'       => 'completed',
			'مكتمل'            => 'completed',
			'ملغي'             => 'cancelled',
			'ملغى'             => 'cancelled',
			'مسترجع'           => 'refunded',
			'مرتجع'            => 'refunded',
			'pending'          => 'pending',
			'new'              => 'processing',
			'under_review'     => 'on-hold',
			'in_progress'      => 'processing',
			'preparing'        => 'processing',
			'ready'            => 'processing',
			'delivering'       => 'processing',
			'delivered'        => 'completed',
			'completed'        => 'completed',
			'canceled'         => 'cancelled',
			'cancelled'        => 'cancelled',
			'refunded'         => 'refunded',
			'returned'         => 'refunded',
		);

		foreach ( $map as $needle => $wc_st ) {
			if ( $s === $needle || str_contains( $s, $needle ) ) {
				return $wc_st;
			}
		}

		return 'processing';
	}

	/**
	 * Field synonym dictionaries for Salla & Zid exports (Arabic + English).
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function get_field_dictionaries( string $entity_type ): array {
		if ( 'orders' === $entity_type ) {
			return array(
				'order_id'       => array( 'رقم الطلب', 'order_id', 'order number', 'id', 'معرف الطلب' ),
				'customer_name'  => array( 'اسم العميل', 'العميل', 'customer_name', 'customer', 'full_name' ),
				'email'          => array( 'البريد الإلكتروني', 'البريد الالكتروني', 'email', 'customer_email' ),
				'phone'          => array( 'رقم الجوال', 'الجوال', 'الهاتف', 'phone', 'mobile', 'customer_phone' ),
				'city'           => array( 'المدينة', 'city', 'المنطقة' ),
				'country'        => array( 'الدولة', 'country' ),
				'address'        => array( 'العنوان', 'عنوان الشحن', 'address', 'shipping_address' ),
				'status'         => array( 'حالة الطلب', 'الحالة', 'status', 'order_status' ),
				'total'          => array( 'الإجمالي', 'اجمالي الطلب', 'المجموع', 'total', 'order_total' ),
				'shipping_cost'  => array( 'تكلفة الشحن', 'الشحن', 'shipping_cost', 'shipping' ),
				'payment_method' => array( 'طريقة الدفع', 'الدفع', 'payment_method', 'payment' ),
				'items'          => array( 'المنتجات', 'أسماء المنتجات', 'items', 'products', 'sku' ),
				'created_at'     => array( 'تاريخ الطلب', 'تاريخ الإنشاء', 'created_at', 'date', 'order_date' ),
			);
		}

		if ( 'customers' === $entity_type ) {
			return array(
				'customer_id' => array( 'رقم العميل', 'id', 'customer_id' ),
				'first_name'  => array( 'الاسم الأول', 'الاسم', 'اسم العميل', 'first_name', 'name', 'full_name' ),
				'last_name'   => array( 'الاسم الأخير', 'اسم العائلة', 'last_name' ),
				'email'       => array( 'البريد الإلكتروني', 'البريد الالكتروني', 'email' ),
				'phone'       => array( 'رقم الجوال', 'الجوال', 'الهاتف', 'phone', 'mobile' ),
				'city'        => array( 'المدينة', 'city' ),
				'country'     => array( 'الدولة', 'country' ),
			);
		}

		if ( 'coupons' === $entity_type ) {
			return array(
				'code'        => array( 'كود الخصم', 'الكوبون', 'رمز الكوبون', 'code', 'coupon_code' ),
				'type'        => array( 'نوع الخصم', 'النوع', 'discount_type', 'type' ),
				'amount'      => array( 'قيمة الخصم', 'المبلغ', 'النسبة', 'amount', 'discount' ),
				'min_spend'   => array( 'الحد الأدنى', 'minimum_amount', 'min_spend' ),
				'usage_limit' => array( 'حد الاستخدام', 'عدد الاستخدامات', 'usage_limit' ),
				'expiry_date' => array( 'تاريخ الانتهاء', 'expiry_date', 'expires_at', 'end_date' ),
			);
		}

		// Default: Products (covers both Salla & Zid Arabic/English columns).
		return array(
			'remote_id'         => array( 'رقم المنتج', 'معرف المنتج', 'product_id', 'id' ),
			'sku'               => array( 'رمز المنتج sku', 'رمز المنتج', 'رمز التخزين', 'sku' ),
			'parent_sku'        => array( 'رمز المنتج الأب', 'parent_sku', 'sku_parent', 'parent' ),
			'name'              => array( 'اسم المنتج', 'أسم المنتج', 'العنوان', 'product_name', 'name', 'title' ),
			'price'             => array( 'سعر المنتج', 'السعر', 'سعر البيع', 'price', 'regular_price' ),
			'sale_price'        => array( 'سعر التخفيض', 'السعر بعد التخفيض', 'سعر العرض', 'sale_price', 'discounted_price' ),
			'quantity'          => array( 'الكمية', 'الكميه', 'المخزون', 'الكمية المتوفرة', 'quantity', 'stock', 'qty' ),
			'categories'        => array( 'التصنيف', 'التصنيفات', 'الفئة', 'الأقسام', 'categories', 'category' ),
			'images'            => array( 'صورة المنتج', 'صور المنتج', 'الصور', 'رابط الصورة', 'images', 'image', 'main_image' ),
			'description'       => array( 'الوصف', 'وصف المنتج', 'التفاصيل', 'description', 'product_description' ),
			'short_description' => array( 'الوصف المختصر', 'نبذة', 'short_description', 'subtitle' ),
			'weight'            => array( 'الوزن', 'weight' ),
			'options'           => array( 'خيارات المنتج', 'الخيارات', 'التنويعات', 'المتغيرات', 'options', 'variants' ),
			'option1_name'      => array( 'اسم الخيار 1', 'option1_name', 'option 1 name', 'attribute_1_name' ),
			'option1_value'     => array( 'قيمة الخيار 1', 'option1_value', 'option 1 value', 'attribute_1_value' ),
			'option2_name'      => array( 'اسم الخيار 2', 'option2_name', 'option 2 name', 'attribute_2_name' ),
			'option2_value'     => array( 'قيمة الخيار 2', 'option2_value', 'option 2 value', 'attribute_2_value' ),
			'option3_name'      => array( 'اسم الخيار 3', 'option3_name', 'option 3 name', 'attribute_3_name' ),
			'option3_value'     => array( 'قيمة الخيار 3', 'option3_value', 'option 3 value', 'attribute_3_value' ),
			'slug'              => array( 'الرابط المخصص', 'slug', 'url_slug', 'handle' ),
			'old_url'           => array( 'رابط المنتج', 'product_url', 'url', 'link' ),
			'seo_title'         => array( 'العنوان التعريفي', 'عنوان seo', 'seo_title', 'meta_title', 'page_title' ),
			'seo_description'   => array( 'الوصف التعريفي', 'وصف seo', 'seo_description', 'meta_description' ),
		);
	}

	/**
	 * Normalize Arabic & English text for header matching (unifies Alef, Ta Marbuta, Yaa).
	 */
	public static function normalize_header( string $text ): string {
		$t = mb_strtolower( trim( $text ) );
		$t = str_replace( array( 'أ', 'إ', 'آ' ), 'ا', $t );
		$t = str_replace( 'ة', 'ه', $t );
		$t = str_replace( 'ى', 'ي', $t );
		$t = preg_replace( '/[_\-\s]+/u', ' ', $t ) ?? $t;
		return trim( $t );
	}

	/**
	 * Parse inline options like "اللون: أحمر, أزرق | المقاس: S, M, L".
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function parse_inline_options( string $raw ): array {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}

		// Handle JSON array/object if exported by Zid/Salla API exports.
		if ( str_starts_with( $raw, '[' ) || str_starts_with( $raw, '{' ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$out = array();
				foreach ( $decoded as $k => $v ) {
					if ( is_array( $v ) && ! empty( $v['name'] ) && ! empty( $v['values'] ) ) {
						$vals = is_array( $v['values'] ) ? $v['values'] : explode( ',', (string) $v['values'] );
						$out[ trim( (string) $v['name'] ) ] = array_values( array_filter( array_map( 'trim', $vals ) ) );
					} elseif ( is_string( $k ) && is_array( $v ) ) {
						$out[ trim( $k ) ] = array_values( array_filter( array_map( 'trim', $v ) ) );
					}
				}
				return $out;
			}
		}

		$result = array();
		$groups = preg_split( '/[\|\n;]+/u', $raw );
		if ( ! is_array( $groups ) ) {
			return array();
		}

		foreach ( $groups as $group ) {
			$group = trim( $group );
			if ( '' === $group || ! str_contains( $group, ':' ) ) {
				continue;
			}
			list( $name, $vals_str ) = explode( ':', $group, 2 );
			$name = trim( $name );
			$vals = preg_split( '/[,،]+/u', trim( $vals_str ) );
			if ( '' !== $name && is_array( $vals ) ) {
				$clean_vals = array_values( array_filter( array_map( 'trim', $vals ) ) );
				if ( ! empty( $clean_vals ) ) {
					$result[ $name ] = $clean_vals;
				}
			}
		}

		return $result;
	}

	/**
	 * Extract option name => value pairs from option1..option3 columns.
	 *
	 * @return array<string, string>
	 */
	private static function extract_row_option_pairs( string $n1, string $v1, string $n2, string $v2, string $n3, string $v3, string $fallback_raw ): array {
		$out = array();
		if ( '' !== $n1 && '' !== $v1 ) {
			$out[ $n1 ] = $v1;
		}
		if ( '' !== $n2 && '' !== $v2 ) {
			$out[ $n2 ] = $v2;
		}
		if ( '' !== $n3 && '' !== $v3 ) {
			$out[ $n3 ] = $v3;
		}
		if ( empty( $out ) && '' !== $fallback_raw ) {
			$parsed = self::parse_inline_options( $fallback_raw );
			foreach ( $parsed as $k => $vals ) {
				if ( ! empty( $vals[0] ) ) {
					$out[ $k ] = $vals[0];
				}
			}
		}
		return $out;
	}

	/**
	 * Cartesian product of attribute values to build WooCommerce variations.
	 *
	 * @param array<string, array<int, string>> $attrs Attribute map.
	 * @return array<int, array<string, string>>
	 */
	private static function cartesian_product( array $attrs ): array {
		$result = array( array() );
		foreach ( $attrs as $name => $values ) {
			$append = array();
			foreach ( $result as $product ) {
				foreach ( $values as $v ) {
					$copy          = $product;
					$copy[ $name ] = $v;
					$append[]      = $copy;
				}
			}
			$result = $append;
		}
		return $result;
	}

	/**
	 * Extract multiple image URLs separated by commas, newlines, spaces, or pipes.
	 *
	 * @return array<int, string>
	 */
	private static function extract_urls( string $raw ): array {
		if ( '' === $raw ) {
			return array();
		}
		if ( preg_match_all( '#https?://[^\s,;"\'<>|]+#i', $raw, $m ) ) {
			return array_values( array_unique( $m[0] ) );
		}
		return array();
	}

	/**
	 * Split comma/Arabic-comma/pipe separated values.
	 *
	 * @return array<int, string>
	 */
	private static function split_multi( string $raw ): array {
		if ( '' === $raw ) {
			return array();
		}
		$parts = preg_split( '/[,،|\n]+/u', $raw );
		return is_array( $parts ) ? array_values( array_filter( array_map( 'trim', $parts ) ) ) : array();
	}

	/**
	 * Convert Arabic-Indic digits and strip currency text (e.g. "٣٩٠٫٥ ر.س") from prices.
	 */
	public static function clean_price( string $raw ): string {
		if ( '' === trim( $raw ) ) {
			return '';
		}
		$arabic_digits = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '٫', '٬' );
		$latin_digits  = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '' );
		$clean         = str_replace( $arabic_digits, $latin_digits, $raw );
		$clean         = str_replace( ',', '', $clean );
		if ( preg_match( '/\d+(?:\.\d+)?/', $clean, $m ) ) {
			return (string) (float) $m[0];
		}
		return '';
	}
}
