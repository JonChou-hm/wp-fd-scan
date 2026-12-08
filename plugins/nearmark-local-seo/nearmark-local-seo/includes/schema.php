<?php
/**
 * Structured data (JSON-LD): the business, the website and the FAQ.
 * Google, Bing and AI tools read this.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The LocalBusiness (or chosen type) object.
 *
 * @return array
 */
function nearmark_business_schema() {
	$home = home_url( '/' );
	$type = nearmark_opt( 'type' ) ? nearmark_opt( 'type' ) : 'LocalBusiness';
	$b    = array(
		'@type' => $type,
		'@id'   => $home . '#business',
		'name'  => nearmark_name(),
		'url'   => $home,
	);
	if ( nearmark_opt( 'description' ) ) {
		$b['description'] = nearmark_opt( 'description' );
	}
	if ( nearmark_opt( 'phone' ) ) {
		$b['telephone'] = nearmark_opt( 'phone' );
	}
	if ( nearmark_opt( 'email' ) ) {
		$b['email'] = nearmark_opt( 'email' );
	}
	if ( nearmark_img( nearmark_opt( 'logo' ) ) ) {
		$b['logo'] = nearmark_img( nearmark_opt( 'logo' ) );
	}
	$img = nearmark_img( nearmark_opt( 'image' ) ) ? nearmark_img( nearmark_opt( 'image' ) ) : nearmark_img( nearmark_opt( 'logo' ) );
	if ( $img ) {
		$b['image'] = $img;
	}
	if ( nearmark_opt( 'city' ) || nearmark_opt( 'region' ) ) {
		$addr = array( '@type' => 'PostalAddress' );
		if ( nearmark_opt( 'street' ) && ! nearmark_opt( 'hide_street' ) ) {
			$addr['streetAddress'] = nearmark_opt( 'street' );
		}
		$map = array(
			'city'     => 'addressLocality',
			'region'   => 'addressRegion',
			'postcode' => 'postalCode',
			'country'  => 'addressCountry',
		);
		foreach ( $map as $k => $s ) {
			if ( nearmark_opt( $k ) ) {
				$addr[ $s ] = nearmark_opt( $k );
			}
		}
		$b['address'] = $addr;
	}
	$areas = nearmark_areas();
	if ( $areas ) {
		$b['areaServed'] = array_map(
			function ( $a ) {
				return array(
					'@type' => 'City',
					'name'  => $a,
				);
			},
			$areas
		);
	}
	$hours = nearmark_hours();
	if ( $hours && ! nearmark_is_online() ) {
		$b['openingHoursSpecification'] = $hours;
	}
	if ( nearmark_opt( 'price_range' ) && ! nearmark_is_online() ) {
		$b['priceRange'] = nearmark_opt( 'price_range' );
	}
	$same = nearmark_profiles();
	if ( $same ) {
		$b['sameAs'] = $same;
	}
	if ( nearmark_opt( 'gbp' ) ) {
		$b['hasMap'] = nearmark_opt( 'gbp' );
	}

	/**
	 * Change the business object (Nearmark Local SEO Pro adds services and the key person).
	 *
	 * @param array $b Schema object.
	 */
	return apply_filters( 'nearmark_business_schema', $b );
}

/**
 * The FAQPage object for the current page.
 *
 * @return array|null
 */
function nearmark_faq_schema() {
	$faq = nearmark_faq();
	if ( ! $faq ) {
		return null;
	}
	return array(
		'@type'      => 'FAQPage',
		'@id'        => get_permalink() . '#faq',
		'mainEntity' => array_map(
			function ( $qa ) {
				return array(
					'@type'          => 'Question',
					'name'           => $qa[0],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $qa[1],
					),
				);
			},
			$faq
		),
	);
}

/**
 * Does the current page show the FAQ (setting or shortcode)?
 *
 * @return bool
 */
function nearmark_page_has_faq() {
	if ( ! is_singular() ) {
		return false;
	}
	$id = get_queried_object_id();
	if ( (int) nearmark_opt( 'faq_page' ) === $id ) {
		return true;
	}
	$post = get_post( $id );
	return $post && ( has_shortcode( $post->post_content, 'nearmark_faq' ) || has_shortcode( $post->post_content, 'findable_faq' ) );
}

add_action( 'wp_head', 'nearmark_print_schema', 3 );

/**
 * Print the JSON-LD graph.
 */
function nearmark_print_schema() {
	if ( ! nearmark_opt( 'schema_on' ) ) {
		return;
	}
	$graph = array();
	$home  = home_url( '/' );

	if ( nearmark_is_home() ) {
		$graph[] = array(
			'@type'     => 'WebSite',
			'@id'       => $home . '#website',
			'url'       => $home,
			'name'      => nearmark_name(),
			'publisher' => array( '@id' => $home . '#business' ),
		);
		$graph[] = nearmark_business_schema();
	} else {
		// Other pages point back to the business so every page is tied to it.
		$graph[] = array(
			'@type'     => 'WebPage',
			'@id'       => ( is_singular() ? get_permalink() : $home ) . '#webpage',
			'url'       => is_singular() ? get_permalink() : $home,
			'name'      => wp_specialchars_decode( wp_get_document_title(), ENT_QUOTES ),
			'isPartOf'  => array( '@id' => $home . '#website' ),
			'about'     => array( '@id' => $home . '#business' ),
			'publisher' => array(
				'@type' => nearmark_opt( 'type' ) ? nearmark_opt( 'type' ) : 'LocalBusiness',
				'@id'   => $home . '#business',
				'name'  => nearmark_name(),
				'url'   => $home,
			),
		);
	}
	if ( nearmark_page_has_faq() ) {
		$graph[] = nearmark_faq_schema();
	}

	/**
	 * Change the whole JSON-LD graph.
	 *
	 * @param array $graph Schema objects.
	 */
	$graph = apply_filters( 'nearmark_schema_graph', array_values( array_filter( $graph ) ) );
	if ( ! $graph ) {
		return;
	}
	$json = wp_json_encode(
		array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
	);
	if ( $json ) {
		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
	}
}
