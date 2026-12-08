<?php
/**
 * Local suggestion engine for LS-WebStudio Product Optimizer.
 *
 * Reads the snapshot built by AddPlug_CRO_Data_Collector and returns a list
 * of suggestions for the merchant to review. It runs entirely on this server,
 * makes no network calls and writes nothing: the scheduler stores the
 * results, and the merchant decides what, if anything, to apply.
 *
 * Ground rules:
 *
 * 1. Never invent a claim. Every proposed value is assembled only from data
 *    the merchant already entered: the product name, visible attributes,
 *    dimensions and weight. When there is nothing to build from, the
 *    suggestion is advice only (proposedValue is null) and its reasoning
 *    says what is missing.
 * 2. Additive and safe to apply. A description suggestion is a short list
 *    of details appended below the existing text, never a replacement. Alt
 *    text is proposed only for images whose alt text is empty, so alt text
 *    the merchant already wrote is never overwritten.
 * 3. Fair price comparisons. A price is compared with the median price of
 *    its own category, only when that category has enough priced products
 *    to be meaningful, and it is shown in the store's own currency format.
 * 4. Every matching product is returned, not just the first one per type.
 *    Results are sorted by severity, then by the product's sales, then by
 *    product ID, so the scheduler inserts the most important issues first
 *    and paces the rest over later scans.
 *
 * All text shown to the merchant goes through the WordPress translation
 * functions. Most suggestion types have two wording variants, so a long
 * list does not read as one sentence repeated. The variant is chosen from
 * the product ID and the type, so a suggestion keeps the same wording from
 * one scan to the next.
 *
 * @package AddPlug_CRO
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AddPlug_CRO_Analyzer
 */
class AddPlug_CRO_Analyzer {

	/** A product title shorter than this many characters is flagged. */
	const MIN_TITLE_LENGTH = 25;

	/** A description shorter than this many characters is flagged, including an empty one. */
	const MIN_DESCRIPTION_LENGTH = 200;

	/** A category needs at least this many priced products before its prices are compared. */
	const MIN_PRICE_GROUP_SIZE = 5;

	/** A price at this multiple of its category median, or at the median divided by it, is flagged. */
	const PRICE_RATIO = 3;

	/** At most this many attribute values are added to a title or to alt text. */
	const MAX_ENRICHMENT_VALUES = 2;

	/** Attribute values longer than this read as a sentence, not as a detail for a title. */
	const MAX_ENRICHMENT_VALUE_LENGTH = 30;

	/** Severity tier: the product cannot be sold as it is. */
	const TIER_CRITICAL = 3;

	/** Severity tier: the product is visibly broken or likely mispriced. */
	const TIER_IMPORTANT = 2;

	/** Severity tier: the listing works but could be clearer. */
	const TIER_IMPROVEMENT = 1;

	/**
	 * Tie breaker for suggestions on the same product within the same tier,
	 * so the sort order never depends on the order checks happened to run.
	 */
	const TYPE_ORDER = array(
		'missing_price'       => 0,
		'missing_image'       => 1,
		'price_anomaly'       => 2,
		'description_details' => 3,
		'title_rewrite'       => 4,
		'image_alt_text'      => 5,
	);

	/**
	 * Analyze a store snapshot and return every qualifying suggestion.
	 *
	 * @param array $store AddPlug_CRO_Data_Collector::build_snapshot()['store'],
	 *                     with 'settings' and 'products'.
	 * @return array[] Sorted by severity tier DESC, totalSales DESC, productId ASC.
	 *                 Each entry has exactly: productId (int), type (string),
	 *                 title (string), reasoning (string), currentValue (string|null),
	 *                 proposedValue (string|null). A null proposedValue means the
	 *                 suggestion is advice only and has no automatic fix.
	 */
	public static function generate_suggestions( array $store ): array {
		$settings = self::normalize_settings(
			( isset( $store['settings'] ) && is_array( $store['settings'] ) ) ? $store['settings'] : array()
		);

		$products = array();
		if ( isset( $store['products'] ) && is_array( $store['products'] ) ) {
			foreach ( $store['products'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$product = self::normalize_product( $row );
				if ( $product['id'] > 0 ) {
					$products[] = $product;
				}
			}
		}

		$candidates = array();

		foreach ( $products as $product ) {
			$checks = array(
				self::check_missing_price( $product ),
				self::check_missing_image( $product ),
				self::check_title( $product ),
				self::check_description( $product ),
				self::check_image_alt_text( $product ),
			);

			foreach ( $checks as $candidate ) {
				if ( null !== $candidate ) {
					$candidates[] = $candidate;
				}
			}
		}

		$candidates = array_merge( $candidates, self::find_price_anomalies( $products, $settings ) );

		usort(
			$candidates,
			static function ( $a, $b ) {
				if ( $a['_tier'] !== $b['_tier'] ) {
					return $b['_tier'] <=> $a['_tier'];
				}
				if ( $a['_sales'] !== $b['_sales'] ) {
					return $b['_sales'] <=> $a['_sales'];
				}
				if ( $a['productId'] !== $b['productId'] ) {
					return $a['productId'] <=> $b['productId'];
				}
				return self::type_rank( $a['type'] ) <=> self::type_rank( $b['type'] );
			}
		);

		// _tier and _sales are internal sort keys, not part of the public contract.
		return array_map(
			static function ( $candidate ) {
				unset( $candidate['_tier'], $candidate['_sales'] );
				return $candidate;
			},
			$candidates
		);
	}

	/* ------------------------------------------------------------------ *
	 * Checks, one per suggestion type
	 * ------------------------------------------------------------------ */

	/**
	 * A simple product with no price at all cannot be added to the cart.
	 *
	 * @param array $product Normalized product.
	 * @return array|null Candidate, or null when the product has a price.
	 */
	private static function check_missing_price( array $product ) {
		if ( 'simple' !== $product['type'] || '' !== trim( $product['price'] ) || '' !== trim( $product['regularPrice'] ) ) {
			return null;
		}

		$reasoning = self::fill(
			/* translators: 1: product name */
			__( '%1$s has no price, so customers cannot add it to the cart. Set a regular price on the product page to make it purchasable.', 'ls-webstudio-product-optimizer' ),
			array( self::name_at_sentence_start( $product ) )
		);

		return self::candidate(
			$product,
			'missing_price',
			self::TIER_CRITICAL,
			__( 'Product cannot be purchased', 'ls-webstudio-product-optimizer' ),
			$reasoning,
			null,
			null
		);
	}

	/**
	 * A product without a featured image is shown with a placeholder.
	 *
	 * @param array $product Normalized product.
	 * @return array|null Candidate, or null when the product has an image.
	 */
	private static function check_missing_image( array $product ) {
		if ( 0 !== $product['featuredImageId'] ) {
			return null;
		}

		if ( 0 === self::variant( $product, 'missing_image' ) ) {
			/* translators: 1: product name */
			$format = __( '%1$s has no product image. In the shop it appears with a placeholder, and shoppers rarely buy what they cannot see.', 'ls-webstudio-product-optimizer' );
		} else {
			/* translators: 1: product name */
			$format = __( '%1$s is shown without a photo. A clear product image is one of the simplest ways to make a listing more convincing.', 'ls-webstudio-product-optimizer' );
		}

		return self::candidate(
			$product,
			'missing_image',
			self::TIER_IMPORTANT,
			__( 'Product has no image', 'ls-webstudio-product-optimizer' ),
			self::fill( $format, array( self::name_at_sentence_start( $product ) ) ),
			null,
			null
		);
	}

	/**
	 * A short product title. The proposal adds up to two attribute values
	 * the merchant already entered. Without usable attributes it is advice only.
	 *
	 * @param array $product Normalized product.
	 * @return array|null Candidate, or null when the title is long enough (or empty).
	 */
	private static function check_title( array $product ) {
		$name   = trim( $product['name'] );
		$length = self::str_len( $name );

		// An empty name cannot be quoted back to the merchant or extended.
		if ( 0 === $length || $length >= self::MIN_TITLE_LENGTH ) {
			return null;
		}

		$values   = self::enrichment_values( $product );
		$proposed = empty( $values ) ? null : self::join_list( array_merge( array( $name ), $values ) );
		$variant  = self::variant( $product, 'title_rewrite' );

		if ( null !== $proposed ) {
			if ( 0 === $variant ) {
				/* translators: 1: product title */
				$format = __( 'The title "%1$s" is short and says little about the product. The suggested version adds details you already entered in its attributes, which helps it stand out in search results and category pages.', 'ls-webstudio-product-optimizer' );
			} else {
				/* translators: 1: product title */
				$format = __( '"%1$s" is a short title. Shoppers scan titles quickly, and the suggested version adds the specific details from the product attributes.', 'ls-webstudio-product-optimizer' );
			}
		} elseif ( 0 === $variant ) {
			/* translators: 1: product title */
			$format = __( 'The title "%1$s" is short and says little about the product. Adding a detail shoppers look for, such as material, size, or color, helps it stand out in search results and category pages.', 'ls-webstudio-product-optimizer' );
		} else {
			/* translators: 1: product title */
			$format = __( '"%1$s" is a short title. Consider adding one or two specific details, like the material, size, or main use, so shoppers know what they are looking at.', 'ls-webstudio-product-optimizer' );
		}

		return self::candidate(
			$product,
			'title_rewrite',
			self::TIER_IMPROVEMENT,
			__( 'Product title is too short', 'ls-webstudio-product-optimizer' ),
			self::fill( $format, array( self::isolate( $name ) ) ),
			$product['name'],
			$proposed
		);
	}

	/**
	 * An empty or thin description. The proposal is a list of the product's
	 * own specifications, appended below the existing description on Apply.
	 * Without specifications that are not already in the text, it is advice only.
	 *
	 * @param array $product Normalized product.
	 * @return array|null Candidate, or null when the description is long enough.
	 */
	private static function check_description( array $product ) {
		$text   = trim( self::pick_description( $product ) );
		$length = self::str_len( $text );

		if ( $length >= self::MIN_DESCRIPTION_LENGTH ) {
			return null;
		}

		$lines    = self::detail_lines( $product, $text );
		$proposed = empty( $lines ) ? null : self::details_html( $lines );
		$is_empty = ( 0 === $length );
		$variant  = self::variant( $product, 'description_details' );

		if ( $is_empty && null !== $proposed ) {
			if ( 0 === $variant ) {
				/* translators: 1: product name */
				$format = __( '%1$s has no description. The suggested text lists the details you already entered in the product data, so shoppers have something concrete to read.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_at_sentence_start( $product );
			} else {
				/* translators: 1: product name */
				$format = __( 'There is no description on %1$s. The suggestion turns its existing specifications into a short list you can add with one click.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_in_sentence( $product );
			}
		} elseif ( $is_empty ) {
			if ( 0 === $variant ) {
				/* translators: 1: product name */
				$format = __( '%1$s has no description. Add a few sentences about what it is made of, its size, and who it is for.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_at_sentence_start( $product );
			} else {
				/* translators: 1: product name */
				$format = __( 'There is no description on %1$s yet. Even a short paragraph about materials, size, and use makes a listing far more convincing.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_in_sentence( $product );
			}
		} elseif ( null !== $proposed ) {
			if ( 0 === $variant ) {
				/* translators: 1: product name */
				$format = __( 'The description of %1$s is very short. The suggested addition lists the specifications you already entered, so shoppers get the facts without leaving the page.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_in_sentence( $product );
			} else {
				/* translators: 1: product name */
				$format = __( '%1$s has only a brief description. The suggestion adds its existing specifications as a short list below the current text.', 'ls-webstudio-product-optimizer' );
				$label  = self::name_at_sentence_start( $product );
			}
		} elseif ( 0 === $variant ) {
			/* translators: 1: product name */
			$format = __( 'The description of %1$s is very short. Add what it is made of, its size, and what it is best used for.', 'ls-webstudio-product-optimizer' );
			$label  = self::name_in_sentence( $product );
		} else {
			/* translators: 1: product name */
			$format = __( '%1$s has only a brief description. A few concrete details about materials, size, and use help shoppers decide.', 'ls-webstudio-product-optimizer' );
			$label  = self::name_at_sentence_start( $product );
		}

		$title = $is_empty
			? __( 'Product has no description', 'ls-webstudio-product-optimizer' )
			: __( 'Product description is too thin', 'ls-webstudio-product-optimizer' );

		return self::candidate(
			$product,
			'description_details',
			self::TIER_IMPROVEMENT,
			$title,
			self::fill( $format, array( $label ) ),
			$text,
			$proposed
		);
	}

	/**
	 * Images with empty alt text. The proposal lists only those images, each
	 * with alt text built from the product name and its key details, so alt
	 * text the merchant already wrote is never touched.
	 *
	 * @param array $product Normalized product.
	 * @return array|null Candidate, or null when every image has alt text.
	 */
	private static function check_image_alt_text( array $product ) {
		$missing = 0;
		foreach ( $product['images'] as $image ) {
			if ( '' === trim( $image['alt'] ) ) {
				++$missing;
			}
		}

		if ( 0 === $missing ) {
			return null;
		}

		$proposed = null;
		$name     = trim( $product['name'] );

		// Without a product name there is nothing truthful to describe the
		// images with, so the suggestion stays advice only.
		if ( '' !== $name ) {
			$values = self::enrichment_values( $product );
			$base   = self::join_list( array_merge( array( $name ), $values ) );
			$fixes  = array();

			foreach ( $product['images'] as $index => $image ) {
				if ( '' !== trim( $image['alt'] ) ) {
					continue;
				}

				$alt = $base;
				if ( ! $image['featured'] ) {
					$alt = self::fill(
						/* translators: 1: product name and key details, 2: image position */
						__( '%1$s, image %2$d', 'ls-webstudio-product-optimizer' ),
						array( $base, $index + 1 )
					);
					if ( '' === $alt ) {
						$alt = $base;
					}
				}

				$fixes[] = array(
					'id'  => $image['id'],
					'alt' => $alt,
				);
			}

			$encoded  = wp_json_encode( array( 'images' => $fixes ) );
			$proposed = is_string( $encoded ) ? $encoded : null;
		}

		// The second variant mentions the suggested fix, so it is only used
		// when there is one.
		if ( null === $proposed || 0 === self::variant( $product, 'image_alt_text' ) ) {
			$reasoning = self::fill(
				/* translators: 1: product name, 2: number of images */
				_n( '%2$d image of %1$s has no alt text. Screen reader users get no description of it, and it is harder to find through image search.', '%2$d images of %1$s have no alt text. Screen reader users get no description of them, and they are harder to find through image search.', $missing, 'ls-webstudio-product-optimizer' ),
				array( self::name_in_sentence( $product ), $missing )
			);
		} else {
			$reasoning = self::fill(
				/* translators: 1: product name, 2: number of images */
				_n( '%1$s has %2$d image without alt text. The suggestion fills it in with the product name and its key details.', '%1$s has %2$d images without alt text. The suggestion fills them in with the product name and its key details.', $missing, 'ls-webstudio-product-optimizer' ),
				array( self::name_at_sentence_start( $product ), $missing )
			);
		}

		return self::candidate(
			$product,
			'image_alt_text',
			self::TIER_IMPROVEMENT,
			__( 'Images are missing alt text', 'ls-webstudio-product-optimizer' ),
			$reasoning,
			'',
			$proposed
		);
	}

	/**
	 * Prices far from the median of their own category. Products are grouped
	 * by their primary category (the first one that is not the store's
	 * default category). Only groups with enough priced products are
	 * compared. Advice only: a new price is never proposed.
	 *
	 * @param array[] $products Normalized products.
	 * @param array   $settings Normalized store settings.
	 * @return array[] Candidates.
	 */
	private static function find_price_anomalies( array $products, array $settings ) {
		$groups = array();

		foreach ( $products as $product ) {
			$price = self::parse_price( $product['price'] );
			if ( null === $price || ! is_finite( $price ) || $price <= 0 ) {
				continue;
			}

			$category = self::primary_category( $product, $settings['defaultCategoryId'] );
			if ( null === $category ) {
				continue;
			}

			if ( ! isset( $groups[ $category['id'] ] ) ) {
				$groups[ $category['id'] ] = array(
					'name'  => $category['name'],
					'items' => array(),
				);
			}

			$groups[ $category['id'] ]['items'][] = array(
				'product' => $product,
				'price'   => $price,
			);
		}

		$results = array();

		foreach ( $groups as $group ) {
			if ( count( $group['items'] ) < self::MIN_PRICE_GROUP_SIZE ) {
				continue;
			}

			$median = self::median( array_column( $group['items'], 'price' ) );
			if ( $median <= 0 ) {
				continue;
			}

			$typical = self::format_price( $median, $settings );

			foreach ( $group['items'] as $item ) {
				$is_above = $item['price'] >= self::PRICE_RATIO * $median;
				$is_below = $item['price'] <= $median / self::PRICE_RATIO;

				if ( ! $is_above && ! $is_below ) {
					continue;
				}

				$product   = $item['product'];
				$formatted = self::format_price( $item['price'], $settings );
				$variant   = self::variant( $product, 'price_anomaly' );

				if ( $is_above ) {
					if ( 0 === $variant ) {
						/* translators: 1: product name, 2: product price, 3: category name, 4: typical price in that category */
						$format = __( '%1$s costs %2$s, while most products in %3$s cost around %4$s. That is far above the rest of the category, so it is worth checking for a typo.', 'ls-webstudio-product-optimizer' );
						$label  = self::name_at_sentence_start( $product );
					} else {
						/* translators: 1: product name, 2: product price, 3: category name, 4: typical price in that category */
						$format = __( 'The price of %1$s (%2$s) is much higher than what this store usually charges in %3$s, where the typical price is %4$s. If it is intentional, you can dismiss this.', 'ls-webstudio-product-optimizer' );
						$label  = self::name_in_sentence( $product );
					}
				} elseif ( 0 === $variant ) {
					/* translators: 1: product name, 2: product price, 3: category name, 4: typical price in that category */
					$format = __( '%1$s costs %2$s, while most products in %3$s cost around %4$s. That is far below the rest of the category, so it is worth checking for a typo or a forgotten sale price.', 'ls-webstudio-product-optimizer' );
					$label  = self::name_at_sentence_start( $product );
				} else {
					/* translators: 1: product name, 2: product price, 3: category name, 4: typical price in that category */
					$format = __( 'The price of %1$s (%2$s) is much lower than what this store usually charges in %3$s, where the typical price is %4$s. If it is intentional, you can dismiss this.', 'ls-webstudio-product-optimizer' );
					$label  = self::name_in_sentence( $product );
				}

				$results[] = self::candidate(
					$product,
					'price_anomaly',
					self::TIER_IMPORTANT,
					__( 'Price looks unusual for its category', 'ls-webstudio-product-optimizer' ),
					self::fill( $format, array( $label, self::isolate( $formatted ), self::isolate( $group['name'] ), self::isolate( $typical ) ) ),
					$formatted,
					null
				);
			}
		}

		return $results;
	}

	/* ------------------------------------------------------------------ *
	 * Building proposals from store data
	 * ------------------------------------------------------------------ */

	/**
	 * Up to MAX_ENRICHMENT_VALUES attribute values that can be added to the
	 * product name as is: a single value (not a list), not already part of
	 * the name, and specific enough to mean something without its label.
	 * Example: "Leather Wallet" with Color: Brown gives array( 'Brown' ).
	 *
	 * @param array $product Normalized product.
	 * @return string[]
	 */
	private static function enrichment_values( array $product ) {
		$name   = trim( $product['name'] );
		$values = array();

		foreach ( $product['attributes'] as $attribute ) {
			if ( count( $values ) >= self::MAX_ENRICHMENT_VALUES ) {
				break;
			}

			$value = trim( $attribute['value'] );

			if ( ! self::is_enrichment_value( $value ) || self::contains( $name, $value ) ) {
				continue;
			}

			foreach ( $values as $chosen ) {
				if ( self::contains( $chosen, $value ) ) {
					continue 2;
				}
			}

			$values[] = $value;
		}

		return $values;
	}

	/**
	 * Whether an attribute value reads well on its own after the product
	 * name. Lists, long phrases, bare numbers ("42" means nothing without
	 * "Size") and yes or no flags ("Jacket, Yes") are left out.
	 *
	 * @param string $value Trimmed attribute value.
	 * @return bool
	 */
	private static function is_enrichment_value( $value ) {
		if ( '' === $value || false !== strpos( $value, ', ' ) ) {
			return false;
		}

		if ( self::str_len( $value ) > self::MAX_ENRICHMENT_VALUE_LENGTH ) {
			return false;
		}

		if ( 1 !== preg_match( '/\p{L}/u', $value ) ) {
			return false;
		}

		return ! in_array( self::lower( $value ), array( 'yes', 'no', 'true', 'false' ), true );
	}

	/**
	 * Specification lines for the details block: every visible attribute,
	 * then dimensions and weight, leaving out any value the description
	 * already mentions.
	 *
	 * @param array  $product     Normalized product.
	 * @param string $description The plain description text being checked.
	 * @return array[] Each entry: array( label, value ).
	 */
	private static function detail_lines( array $product, $description ) {
		$lines = array();

		foreach ( $product['attributes'] as $attribute ) {
			if ( ! self::contains( $description, $attribute['value'] ) ) {
				$lines[] = array( $attribute['label'], $attribute['value'] );
			}
		}

		if ( '' !== $product['dimensions'] && ! self::contains( $description, $product['dimensions'] ) ) {
			$lines[] = array( __( 'Dimensions', 'ls-webstudio-product-optimizer' ), $product['dimensions'] );
		}

		if ( '' !== $product['weight'] && ! self::contains( $description, $product['weight'] ) ) {
			$lines[] = array( __( 'Weight', 'ls-webstudio-product-optimizer' ), $product['weight'] );
		}

		return $lines;
	}

	/**
	 * Render specification lines as the HTML list that Apply appends below
	 * the product description.
	 *
	 * @param array[] $lines Each entry: array( label, value ).
	 * @return string
	 */
	private static function details_html( array $lines ) {
		$html = "<ul>\n";

		foreach ( $lines as $line ) {
			$label = '<strong>' . esc_html( $line[0] ) . '</strong>';
			$value = esc_html( $line[1] );
			$item  = self::fill(
				/* translators: One line in a list of product details. 1: detail name, such as Weight or Color, 2: detail value */
				__( '%1$s: %2$s', 'ls-webstudio-product-optimizer' ),
				array( $label, $value )
			);

			$html .= '<li>' . ( '' !== $item ? $item : $label . ': ' . $value ) . "</li>\n";
		}

		return $html . '</ul>';
	}

	/**
	 * The first category that is not the store's default category.
	 *
	 * @param array $product             Normalized product.
	 * @param int   $default_category_id The store's default product category ID.
	 * @return array|null array( 'id' => int, 'name' => string ), or null if there is none.
	 */
	private static function primary_category( array $product, $default_category_id ) {
		foreach ( $product['categories'] as $category ) {
			if ( $category['id'] !== $default_category_id ) {
				return $category;
			}
		}
		return null;
	}

	/**
	 * Format an amount the way the store displays prices, using its currency
	 * symbol, symbol position, decimals and separators.
	 *
	 * @param float $amount   Amount.
	 * @param array $settings Normalized store settings.
	 * @return string
	 */
	private static function format_price( $amount, array $settings ) {
		$number = number_format(
			(float) $amount,
			$settings['decimals'],
			$settings['decimalSeparator'],
			$settings['thousandSeparator']
		);

		// Equivalent to sprintf( priceFormat, symbol, number ) for every
		// WooCommerce price format, but it cannot fail if a filter returns a
		// format with other placeholders in it.
		return trim(
			strtr(
				$settings['priceFormat'],
				array(
					'%1$s' => $settings['currencySymbol'],
					'%2$s' => $number,
				)
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Small helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Assemble one candidate, with the internal sort keys attached.
	 *
	 * @param array       $product   Normalized product.
	 * @param string      $type      Suggestion type.
	 * @param int         $tier      Severity tier.
	 * @param string      $title     Short translated label.
	 * @param string      $reasoning Translated plain text explanation.
	 * @param string|null $current   Current value, or null.
	 * @param string|null $proposed  Proposed value, or null for advice only.
	 * @return array
	 */
	private static function candidate( array $product, $type, $tier, $title, $reasoning, $current, $proposed ) {
		return array(
			'productId'     => $product['id'],
			'type'          => $type,
			'title'         => $title,
			'reasoning'     => $reasoning,
			'currentValue'  => $current,
			'proposedValue' => $proposed,
			'_tier'         => $tier,
			'_sales'        => $product['totalSales'],
		);
	}

	/**
	 * Position of a type in TYPE_ORDER, for the final sort tie breaker.
	 *
	 * @param string $type Suggestion type.
	 * @return int
	 */
	private static function type_rank( $type ) {
		return isset( self::TYPE_ORDER[ $type ] ) ? self::TYPE_ORDER[ $type ] : count( self::TYPE_ORDER );
	}

	/**
	 * Which of two wording variants to use. Neighboring products get
	 * different wording, and the same product keeps its wording on every
	 * scan, so a suggestion does not change text while it waits for review.
	 *
	 * @param array  $product Normalized product.
	 * @param string $type    Suggestion type.
	 * @return int 0 or 1.
	 */
	private static function variant( array $product, $type ) {
		return ( $product['id'] + self::type_rank( $type ) ) % 2;
	}

	/**
	 * Wrap a value placed inside a sentence (a product name, a category name,
	 * a price) in Unicode directional isolates. An English product name in a
	 * Hebrew sentence, or the other way around, then keeps its own direction,
	 * and the quotes and punctuation around it stay where they belong. The
	 * isolate characters themselves are invisible.
	 *
	 * @param string $text Value to isolate.
	 * @return string
	 */
	private static function isolate( $text ) {
		return "\u{2068}" . $text . "\u{2069}";
	}

	/**
	 * Join values with the list separator of the site language (", " in
	 * English), the same separator WordPress uses for lists of terms.
	 *
	 * @param string[] $values Values to join.
	 * @return string
	 */
	private static function join_list( array $values ) {
		$separator = function_exists( 'wp_get_list_item_separator' ) ? wp_get_list_item_separator() : ', ';
		return implode( $separator, $values );
	}

	/**
	 * Fill a translated format string. A translation with mismatched
	 * placeholders makes sprintf fail on PHP 8; this returns an empty
	 * string instead, so one bad translation cannot stop a whole scan.
	 *
	 * @param string $format Format string.
	 * @param array  $args   Values for the placeholders.
	 * @return string
	 */
	private static function fill( $format, array $args ) {
		try {
			$text = vsprintf( $format, $args );
		} catch ( Throwable $e ) {
			$text = '';
		}
		return is_string( $text ) ? $text : '';
	}

	/**
	 * The product name for the start of a sentence, or a translated
	 * fallback when the product has no name.
	 *
	 * @param array $product Normalized product.
	 * @return string
	 */
	private static function name_at_sentence_start( array $product ) {
		$name = trim( $product['name'] );
		if ( '' !== $name ) {
			return self::isolate( $name );
		}
		/* translators: Used in place of a missing product name at the start of a sentence. */
		return __( 'This product', 'ls-webstudio-product-optimizer' );
	}

	/**
	 * The product name for the middle of a sentence, or a translated
	 * fallback when the product has no name.
	 *
	 * @param array $product Normalized product.
	 * @return string
	 */
	private static function name_in_sentence( array $product ) {
		$name = trim( $product['name'] );
		if ( '' !== $name ) {
			return self::isolate( $name );
		}
		/* translators: Used in place of a missing product name in the middle of a sentence. */
		return __( 'this product', 'ls-webstudio-product-optimizer' );
	}

	/**
	 * Prefer the full description; fall back to the short description when
	 * the full description is empty.
	 *
	 * @param array $product Normalized product.
	 * @return string
	 */
	private static function pick_description( array $product ) {
		if ( '' !== trim( $product['description'] ) ) {
			return $product['description'];
		}
		return $product['shortDescription'];
	}

	/**
	 * Median of a non empty list of numbers.
	 *
	 * @param float[] $values Values.
	 * @return float
	 */
	private static function median( array $values ) {
		$count = count( $values );
		if ( 0 === $count ) {
			return 0.0;
		}

		sort( $values, SORT_NUMERIC );
		$middle = intdiv( $count, 2 );

		if ( 1 === $count % 2 ) {
			return (float) $values[ $middle ];
		}

		return ( $values[ $middle - 1 ] + $values[ $middle ] ) / 2;
	}

	/**
	 * Parse a leading numeric value out of a price string, the way
	 * JavaScript's parseFloat() does: leading whitespace skipped, trailing
	 * non numeric characters ignored, null if nothing numeric is found.
	 *
	 * @param mixed $value Raw price value (typically a numeric string).
	 * @return float|null
	 */
	private static function parse_price( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$trimmed = ltrim( $value );
		if ( 1 === preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?/', $trimmed, $matches ) && '' !== $matches[0] ) {
			return (float) $matches[0];
		}
		return null;
	}

	/**
	 * Case insensitive, multibyte safe "contains".
	 *
	 * @param string $haystack Text to search in.
	 * @param string $needle   Text to search for. An empty needle never matches.
	 * @return bool
	 */
	private static function contains( $haystack, $needle ) {
		if ( '' === $needle ) {
			return false;
		}
		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle, 0, 'UTF-8' );
		}
		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Multibyte safe lowercase.
	 *
	 * @param string $value Input string.
	 * @return string
	 */
	private static function lower( $value ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $value, 'UTF-8' );
		}
		return strtolower( $value );
	}

	/**
	 * Multibyte safe string length, so Hebrew and other non Latin titles
	 * are measured in characters, not bytes.
	 *
	 * @param string $value Input string.
	 * @return int
	 */
	private static function str_len( $value ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $value, 'UTF-8' );
		}
		return strlen( $value );
	}

	/* ------------------------------------------------------------------ *
	 * Input normalization
	 * ------------------------------------------------------------------ */

	/**
	 * Store settings with every key present and correctly typed.
	 *
	 * @param array $settings Raw settings from the snapshot.
	 * @return array
	 */
	private static function normalize_settings( array $settings ) {
		$format = self::string_value( $settings, 'priceFormat', '%1$s%2$s' );
		if ( false === strpos( $format, '%2$s' ) ) {
			$format = '%1$s%2$s';
		}

		return array(
			'currencySymbol'    => self::string_value( $settings, 'currencySymbol' ),
			'priceFormat'       => $format,
			'decimals'          => max( 0, self::int_value( $settings, 'decimals', 2 ) ),
			'decimalSeparator'  => self::string_value( $settings, 'decimalSeparator', '.' ),
			'thousandSeparator' => self::string_value( $settings, 'thousandSeparator', ',' ),
			'defaultCategoryId' => self::int_value( $settings, 'defaultCategoryId' ),
		);
	}

	/**
	 * A product row with every key the checks read present and correctly
	 * typed, so the checks never have to test for missing keys.
	 *
	 * @param array $row Raw product row from the snapshot.
	 * @return array
	 */
	private static function normalize_product( array $row ) {
		$images = array();
		if ( isset( $row['images'] ) && is_array( $row['images'] ) ) {
			foreach ( $row['images'] as $image ) {
				if ( ! is_array( $image ) || self::int_value( $image, 'id' ) <= 0 ) {
					continue;
				}
				$images[] = array(
					'id'       => self::int_value( $image, 'id' ),
					'alt'      => self::string_value( $image, 'alt' ),
					'featured' => ! empty( $image['featured'] ),
				);
			}
		}

		$categories = array();
		if ( isset( $row['categories'] ) && is_array( $row['categories'] ) ) {
			foreach ( $row['categories'] as $category ) {
				if ( ! is_array( $category ) || self::int_value( $category, 'id' ) <= 0 ) {
					continue;
				}
				$categories[] = array(
					'id'   => self::int_value( $category, 'id' ),
					'name' => self::string_value( $category, 'name' ),
				);
			}
		}

		$attributes = array();
		if ( isset( $row['attributes'] ) && is_array( $row['attributes'] ) ) {
			foreach ( $row['attributes'] as $attribute ) {
				if ( ! is_array( $attribute ) ) {
					continue;
				}
				$label = trim( self::string_value( $attribute, 'label' ) );
				$value = trim( self::string_value( $attribute, 'value' ) );
				if ( '' === $label || '' === $value ) {
					continue;
				}
				$attributes[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}

		return array(
			'id'               => self::int_value( $row, 'id' ),
			'name'             => self::string_value( $row, 'name' ),
			'type'             => self::string_value( $row, 'type' ),
			'description'      => self::string_value( $row, 'description' ),
			'shortDescription' => self::string_value( $row, 'shortDescription' ),
			'price'            => self::string_value( $row, 'price' ),
			'regularPrice'     => self::string_value( $row, 'regularPrice' ),
			'totalSales'       => self::int_value( $row, 'totalSales' ),
			'featuredImageId'  => self::int_value( $row, 'featuredImageId' ),
			'images'           => $images,
			'categories'       => $categories,
			'attributes'       => $attributes,
			'weight'           => trim( self::string_value( $row, 'weight' ) ),
			'dimensions'       => trim( self::string_value( $row, 'dimensions' ) ),
		);
	}

	/**
	 * Read a scalar array value as a string.
	 *
	 * @param array  $row      Source array.
	 * @param string $key      Key to read.
	 * @param string $fallback Value when the key is missing or not scalar.
	 * @return string
	 */
	private static function string_value( array $row, $key, $fallback = '' ) {
		return ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ) ? (string) $row[ $key ] : $fallback;
	}

	/**
	 * Read a numeric array value as an integer.
	 *
	 * @param array  $row      Source array.
	 * @param string $key      Key to read.
	 * @param int    $fallback Value when the key is missing or not numeric.
	 * @return int
	 */
	private static function int_value( array $row, $key, $fallback = 0 ) {
		return ( isset( $row[ $key ] ) && is_numeric( $row[ $key ] ) ) ? (int) $row[ $key ] : $fallback;
	}
}
