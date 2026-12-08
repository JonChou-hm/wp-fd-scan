<?php
/**
 * WooCommerce: one schema graph instead of two, and the shop's return policy.
 *
 * WooCommerce (11.x) already builds good Product markup: offers, GTIN, brand, reviews. AriSEO
 * leaves that to WooCommerce and only joins it to the page and the business behind the shop.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration.
 */
class AriSEO_WooCommerce {

	/**
	 * Hooks. Harmless when WooCommerce is not installed: the filters never run.
	 */
	public static function init() {
		add_filter( 'woocommerce_structured_data_website', array( __CLASS__, 'drop_website' ), 99 );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( __CLASS__, 'drop_breadcrumbs' ), 99 );
		// After WooCommerce Brands (20) so the brand stays.
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'product' ), 30, 2 );
		add_filter( 'ariseo_sitemap_exclude_ids', array( __CLASS__, 'sitemap_exclude' ) );
		add_filter( 'ariseo_context', array( __CLASS__, 'noindex' ) );
	}

	/**
	 * Cart, checkout and account pages: WooCommerce marks them noindex itself.
	 *
	 * @return int[]
	 */
	public static function private_pages() {
		if ( ! self::active() || ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		$ids = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$id = (int) wc_get_page_id( $page );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Products set to "Hidden" (Catalog visibility): out of the shop and out of search.
	 *
	 * @return int[]
	 */
	public static function hidden_products() {
		if ( ! self::active() || ! taxonomy_exists( 'product_visibility' ) ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => 'publish',
					'fields'           => 'ids',
					'posts_per_page'   => 5000,
					'no_found_rows'    => true,
					'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- hidden products in every language.
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- few products are hidden; cached by the sitemap.
						'relation' => 'AND',
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'slug',
							'terms'    => array( 'exclude-from-catalog' ),
						),
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'slug',
							'terms'    => array( 'exclude-from-search' ),
						),
					),
				)
			)
		);
	}

	/**
	 * Keep pages search engines are told to skip out of the sitemap.
	 *
	 * @param int[] $ids Excluded IDs.
	 * @return int[]
	 */
	public static function sitemap_exclude( $ids ) {
		return array_values( array_unique( array_merge( (array) $ids, self::private_pages(), self::hidden_products() ) ) );
	}

	/**
	 * Hidden products and the cart, checkout and account pages are noindex.
	 *
	 * @param array $ctx Context.
	 * @return array
	 */
	public static function noindex( $ctx ) {
		if ( ! self::active() || empty( $ctx['post'] ) || ! $ctx['post'] instanceof WP_Post || 'singular' !== $ctx['kind'] ) {
			return $ctx;
		}
		$id = (int) $ctx['post']->ID;
		if ( in_array( $id, self::private_pages(), true ) ) {
			$ctx['noindex'] = true;
		} elseif ( 'product' === $ctx['post']->post_type && has_term( 'exclude-from-catalog', 'product_visibility', $id ) && has_term( 'exclude-from-search', 'product_visibility', $id ) ) {
			$ctx['noindex'] = true;
		}
		return $ctx;
	}

	/**
	 * Whether WooCommerce is running.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Whether AriSEO prints the schema graph on this request.
	 *
	 * @return bool
	 */
	private static function graph_printed() {
		return AriSEO_Compat::output_enabled() && AriSEO_Options::get( 'schema_enabled' );
	}

	/**
	 * WooCommerce's WebSite node repeats AriSEO's.
	 *
	 * @param array $markup Markup.
	 * @return array
	 */
	public static function drop_website( $markup ) {
		return self::graph_printed() ? array() : $markup;
	}

	/**
	 * WooCommerce's BreadcrumbList repeats AriSEO's when AriSEO breadcrumbs are on.
	 *
	 * @param array $markup Markup.
	 * @return array
	 */
	public static function drop_breadcrumbs( $markup ) {
		return self::graph_printed() && AriSEO_Options::get( 'bc_enabled' ) ? array() : $markup;
	}

	/**
	 * Join WooCommerce's Product to AriSEO's page and business.
	 *
	 * @param array  $markup  Product markup.
	 * @param object $product WC_Product.
	 * @return array
	 */
	public static function product( $markup, $product ) {
		if ( ! is_array( $markup ) || ! self::graph_printed() || ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $markup;
		}
		// Only the product this page is about; [product_page] elsewhere is left as WooCommerce made it.
		if ( ! is_singular( 'product' ) || (int) get_queried_object_id() !== (int) $product->get_id() ) {
			return $markup;
		}
		$ctx = AriSEO_Context::current();
		if ( '' !== $ctx['url'] ) {
			$markup['mainEntityOfPage'] = array( '@id' => $ctx['url'] . '#webpage' );
		}
		$publisher = AriSEO_Schema::publisher_node();
		if ( $publisher && ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
			foreach ( $markup['offers'] as $i => $offer ) {
				if ( is_array( $offer ) ) {
					$markup['offers'][ $i ]['seller'] = array( '@id' => $publisher['@id'] );
				}
			}
		}
		return $markup;
	}

	// ------------------------------------------------------------ Return policy

	/**
	 * Choices for the settings screen.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function choices() {
		return array(
			'category' => array(
				''          => __( 'Do not describe returns', 'ariseo' ),
				'finite'    => __( 'Returns accepted within a number of days', 'ariseo' ),
				'unlimited' => __( 'Returns accepted at any time', 'ariseo' ),
				'none'      => __( 'No returns', 'ariseo' ),
			),
			'fees'     => array(
				'free'     => __( 'Free for the customer', 'ariseo' ),
				'customer' => __( 'Customer pays return shipping', 'ariseo' ),
				'fixed'    => __( 'A fixed return shipping fee', 'ariseo' ),
			),
			'method'   => array(
				'mail'  => __( 'By post', 'ariseo' ),
				'store' => __( 'In a shop', 'ariseo' ),
				'kiosk' => __( 'At a drop-off point or kiosk', 'ariseo' ),
			),
			'refund'   => array(
				'full'     => __( 'Money back', 'ariseo' ),
				'exchange' => __( 'Exchange for another item', 'ariseo' ),
				'credit'   => __( 'Store credit', 'ariseo' ),
			),
		);
	}

	/**
	 * Country the policy applies to: the setting, else the shop's base country, else the address.
	 *
	 * @return string Two letters or ''.
	 */
	public static function country() {
		$country = strtoupper( trim( (string) AriSEO_Options::get( 'shop_return_country' ) ) );
		if ( '' === $country && function_exists( 'WC' ) && WC()->countries ) {
			$country = strtoupper( (string) WC()->countries->get_base_country() );
		}
		if ( '' === $country ) {
			$country = strtoupper( trim( (string) AriSEO_Options::get( 'local_country' ) ) );
		}
		return preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
	}

	/**
	 * Shop currency, or '' without WooCommerce.
	 *
	 * @return string
	 */
	private static function currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	/**
	 * MerchantReturnPolicy for the Organization node, or null when not set up.
	 *
	 * Google reads it from the Organization; return settings in Merchant Center or Search Console
	 * take priority over it.
	 *
	 * @return array|null
	 */
	public static function return_policy() {
		$category = (string) AriSEO_Options::get( 'shop_return_category' );
		$page_id  = absint( AriSEO_Options::get( 'shop_return_page' ) );
		$link     = $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : '';
		$country  = self::country();
		$s        = 'https://schema.org/';

		$policy = array( '@type' => 'MerchantReturnPolicy' );
		if ( '' !== $link ) {
			$policy['merchantReturnLink'] = $link;
		}
		$types = array(
			'finite'    => 'MerchantReturnFiniteReturnWindow',
			'unlimited' => 'MerchantReturnUnlimitedWindow',
			'none'      => 'MerchantReturnNotPermitted',
		);
		if ( isset( $types[ $category ] ) && '' !== $country ) {
			$policy['applicableCountry']    = $country;
			$policy['returnPolicyCategory'] = $s . $types[ $category ];
			if ( 'none' !== $category ) {
				if ( 'finite' === $category ) {
					$policy['merchantReturnDays'] = max( 1, min( 365, absint( AriSEO_Options::get( 'shop_return_days' ) ) ) );
				}
				$methods                  = array(
					'mail'  => 'ReturnByMail',
					'store' => 'ReturnInStore',
					'kiosk' => 'ReturnAtKiosk',
				);
				$method                   = (string) AriSEO_Options::get( 'shop_return_method' );
				$policy['returnMethod']   = $s . ( isset( $methods[ $method ] ) ? $methods[ $method ] : 'ReturnByMail' );
				$refunds                  = array(
					'full'     => 'FullRefund',
					'exchange' => 'ExchangeRefund',
					'credit'   => 'StoreCreditRefund',
				);
				$refund                   = (string) AriSEO_Options::get( 'shop_return_refund' );
				$policy['refundType']     = $s . ( isset( $refunds[ $refund ] ) ? $refunds[ $refund ] : 'FullRefund' );
				$fees                     = (string) AriSEO_Options::get( 'shop_return_fees' );
				$amount                   = (string) AriSEO_Options::get( 'shop_return_fee' );
				$currency                 = self::currency();
				if ( 'fixed' === $fees && is_numeric( $amount ) && (float) $amount > 0 && '' !== $currency ) {
					$policy['returnFees']               = $s . 'ReturnShippingFees';
					$policy['returnShippingFeesAmount'] = array(
						'@type'    => 'MonetaryAmount',
						'value'    => (float) $amount,
						'currency' => $currency,
					);
				} elseif ( 'customer' === $fees ) {
					$policy['returnFees'] = $s . 'ReturnFeesCustomerResponsibility';
				} elseif ( 'free' === $fees ) {
					$policy['returnFees'] = $s . 'FreeReturn';
				}
			}
		}
		// Valid with either a country and category, or a link to the policy page.
		return isset( $policy['returnPolicyCategory'] ) || isset( $policy['merchantReturnLink'] ) ? $policy : null;
	}
}
