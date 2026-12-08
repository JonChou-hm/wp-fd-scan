<?php
/*
Plugin Name: Firetap Knowledge Panel Schema
Plugin URI: https://firetap.co.uk/
Description: Business-focused schema plugin with FAQ, reviews, video SEO, templates, validation, and AI FAQ workflows for firms and agencies.
Version: 2.9.3
Author: Rakshak Mathur (FireTap Ltd)
Author URI: https://firetap.co.uk
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: firetap-knowledge-panel-schema
Domain Path: /languages
Requires at least: 6.0
Requires PHP: 7.4
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KPSP_VERSION', '2.9.3' );
define( 'KPSP_PLUGIN_FILE', __FILE__ );
define( 'KPSP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KPSP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'plugins_loaded',
	static function() {
		load_plugin_textdomain( 'firetap-knowledge-panel-schema', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

function kpsp_safe_require_once( $relative_path ) {
	$path = KPSP_PLUGIN_DIR . ltrim( $relative_path, '/\\' );
	if ( ! file_exists( $path ) ) {
		return;
	}

	ob_start();
	require_once $path;
	ob_end_clean();
}

kpsp_safe_require_once( 'includes/class-kpsp-pro.php' );
kpsp_safe_require_once( 'includes/class-kpsp-faq-display.php' );
kpsp_safe_require_once( 'includes/class-kpsp-review-integrations.php' );
kpsp_safe_require_once( 'includes/class-kpsp-review-manager.php' );
kpsp_safe_require_once( 'includes/class-kpsp-video-manager.php' );

register_activation_hook(
	__FILE__,
	static function() {
		if ( class_exists( 'KPSP_Video_Manager' ) ) {
			KPSP_Video_Manager::activate();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function() {
		if ( class_exists( 'KPSP_Video_Manager' ) ) {
			KPSP_Video_Manager::deactivate();
		}
	}
);

/**
 * Back-compat: migrate legacy option keys to prefixed keys on first run.
 */
function kpsp_maybe_migrate_legacy_options() {
	$map = array(
		'org_name'         => 'kpsp_org_name',
		'org_url'          => 'kpsp_org_url',
		'org_logo'         => 'kpsp_org_logo',
		'org_phone'        => 'kpsp_org_phone',
		'org_contact_type' => 'kpsp_org_contact_type',
		'org_language'     => 'kpsp_org_language',
		'facebook'         => 'kpsp_facebook',
		'instagram'        => 'kpsp_instagram',
		'linkedin'         => 'kpsp_linkedin',
		'twitter'          => 'kpsp_twitter',
		'youtube'          => 'kpsp_youtube',
		'tiktok'           => 'kpsp_tiktok',
		'locations'        => 'kpsp_locations',
		'google_api_key'   => 'kpsp_google_api_key',
		'google_place_id'  => 'kpsp_google_place_id',
	);

	foreach ( $map as $old => $new ) {
		$new_val = get_option( $new, null );
		$old_val = get_option( $old, null );

		if ( ( null === $new_val || '' === $new_val || array() === $new_val ) && null !== $old_val && '' !== $old_val ) {
			update_option( $new, $old_val );
		}
	}
}
add_action( 'admin_init', 'kpsp_maybe_migrate_legacy_options', 1 );

/**
 * Refresh rewrite rules after plugin updates so video URLs and sitemap routes work.
 */
function kpsp_maybe_refresh_rewrites() {
	$stored_version = get_option( 'kpsp_rewrite_version', '' );

	if ( KPSP_VERSION === $stored_version ) {
		return;
	}

	if ( class_exists( 'KPSP_Video_Manager' ) ) {
		KPSP_Video_Manager::boot();
	}

	flush_rewrite_rules( false );
	update_option( 'kpsp_rewrite_version', KPSP_VERSION );
}
add_action( 'init', 'kpsp_maybe_refresh_rewrites', 99 );

/** =========================================================
 * Business Type options
 * ========================================================= */
function kpsp_get_business_type_groups() {
	return array(
		'General' => array(
			'LocalBusiness'       => 'LocalBusiness (generic)',
			'ProfessionalService' => 'ProfessionalService',
		),
		'Home & Construction' => array(
			'HomeAndConstructionBusiness' => 'HomeAndConstructionBusiness',
			'Electrician'                 => 'Electrician',
			'GeneralContractor'           => 'GeneralContractor',
			'HVACBusiness'                => 'HVACBusiness',
			'HousePainter'                => 'HousePainter',
			'Locksmith'                   => 'Locksmith',
			'MovingCompany'               => 'MovingCompany',
			'Plumber'                     => 'Plumber',
			'RoofingContractor'           => 'RoofingContractor',
		),
		'Automotive' => array(
			'AutomotiveBusiness' => 'AutomotiveBusiness',
		),
		'Food & Hospitality' => array(
			'FoodEstablishment'        => 'FoodEstablishment',
			'LodgingBusiness'          => 'LodgingBusiness',
			'TravelAgency'             => 'TravelAgency',
			'TouristInformationCenter' => 'TouristInformationCenter',
		),
		'Health & Beauty' => array(
			'HealthAndBeautyBusiness' => 'HealthAndBeautyBusiness',
			'Dentist'                 => 'Dentist',
			'MedicalBusiness'         => 'MedicalBusiness',
		),
		'Legal & Financial' => array(
			'LegalService'     => 'LegalService',
			'FinancialService' => 'FinancialService',
			'RealEstateAgent'  => 'RealEstateAgent',
		),
		'Entertainment & Media' => array(
			'EntertainmentBusiness' => 'EntertainmentBusiness',
			'RadioStation'          => 'RadioStation',
			'TelevisionStation'     => 'TelevisionStation',
		),
		'Public & Community' => array(
			'GovernmentOffice'    => 'GovernmentOffice',
			'Library'             => 'Library',
			'ArchiveOrganization' => 'ArchiveOrganization',
			'AnimalShelter'       => 'AnimalShelter',
			'RecyclingCenter'     => 'RecyclingCenter',
		),
		'Retail & Services' => array(
			'Store'                 => 'Store',
			'ShoppingCenter'        => 'ShoppingCenter',
			'SelfStorage'           => 'SelfStorage',
			'DryCleaningOrLaundry'  => 'DryCleaningOrLaundry',
			'EmploymentAgency'      => 'EmploymentAgency',
			'EmergencyService'      => 'EmergencyService',
			'ChildCare'             => 'ChildCare',
			'InternetCafe'          => 'InternetCafe',
			'SportsActivityLocation'=> 'SportsActivityLocation',
		),
	);
}

function kpsp_get_allowed_business_types() {
	$groups = kpsp_get_business_type_groups();
	$flat   = array();

	foreach ( $groups as $opts ) {
		foreach ( $opts as $k => $v ) {
			$flat[] = $k;
		}
	}

	return array_values( array_unique( $flat ) );
}

/** =========================================================
 * Sanitizers
 * ========================================================= */
function kpsp_sanitize_text( $value ) {
	return trim( sanitize_text_field( (string) $value ) );
}

function kpsp_sanitize_url( $value ) {
	return esc_url_raw( trim( (string) $value ) );
}

function kpsp_sanitize_phone( $value ) {
	$v = trim( (string) $value );
	return preg_replace( '/[^0-9\+\-\(\)\s]/', '', $v );
}

function kpsp_sanitize_language( $value ) {
	$v = strtolower( trim( (string) $value ) );
	$v = preg_replace( '/[^a-z\-]/', '', $v );
	return $v ? $v : 'en';
}

function kpsp_sanitize_business_type( $value ) {
	$value   = trim( (string) $value );
	$allowed = kpsp_get_allowed_business_types();
	return in_array( $value, $allowed, true ) ? $value : 'LocalBusiness';
}

function kpsp_sanitize_enable_reviews( $value ) {
	return ! empty( $value ) ? '1' : '0';
}

function kpsp_sanitize_locations( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$out = array();

	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$street = isset( $row['streetAddress'] ) ? trim( sanitize_text_field( (string) $row['streetAddress'] ) ) : '';
		$city   = isset( $row['addressLocality'] ) ? trim( sanitize_text_field( (string) $row['addressLocality'] ) ) : '';
		$pc     = isset( $row['postalCode'] ) ? trim( sanitize_text_field( (string) $row['postalCode'] ) ) : '';
		$cty    = isset( $row['addressCountry'] ) ? strtoupper( trim( sanitize_text_field( (string) $row['addressCountry'] ) ) ) : 'GB';

		$cty = preg_replace( '/[^A-Z]/', '', $cty );
		if ( '' === $cty ) {
			$cty = 'GB';
		}

		$out[] = array(
			'streetAddress'   => $street,
			'addressLocality' => $city,
			'postalCode'      => $pc,
			'addressCountry'  => $cty,
		);
	}

	return $out;
}

function kpsp_parse_csv_list( $raw ) {
	$raw   = (string) $raw;
	$raw   = str_replace( array( "\r\n", "\r" ), "\n", $raw );
	$parts = preg_split( '/,|\n/', $raw );
	$items = array();

	foreach ( $parts as $p ) {
		$p = trim( wp_strip_all_tags( $p ) );
		if ( '' !== $p ) {
			$items[] = $p;
		}
	}

	$unique = array();
	foreach ( $items as $i ) {
		if ( ! in_array( $i, $unique, true ) ) {
			$unique[] = $i;
		}
	}

	return $unique;
}

function kpsp_services_to_offers( array $services ) {
	$out = array();

	foreach ( $services as $s ) {
		$out[] = array(
			'@type'       => 'Offer',
			'itemOffered' => array(
				'@type' => 'Service',
				'name'  => $s,
			),
		);
	}

	return $out;
}

/** =========================================================
 * FAQ sanitize + schema
 * ========================================================= */
function kpsp_sanitize_faq_items( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$clean = array();

	foreach ( $value as $row ) {
		$q = isset( $row['q'] ) ? trim( wp_strip_all_tags( $row['q'] ) ) : '';
		$a = isset( $row['a'] ) ? wp_kses_post( (string) $row['a'] ) : '';

		if ( '' !== $q && '' !== trim( wp_strip_all_tags( $a ) ) ) {
			$clean[] = array(
				'q' => $q,
				'a' => $a,
			);
		}
	}

	return $clean;
}

function kpsp_build_faqpage_schema( $faq_items, $base_url = '' ) {
	if ( ! is_array( $faq_items ) || empty( $faq_items ) ) {
		return null;
	}

	$questions = array();

	foreach ( $faq_items as $row ) {
		$q = isset( $row['q'] ) ? trim( (string) $row['q'] ) : '';
		$a = isset( $row['a'] ) ? wp_kses_post( (string) $row['a'] ) : '';

		if ( '' === $q || '' === trim( wp_strip_all_tags( $a ) ) ) {
			continue;
		}

		$questions[] = array(
			'@type' => 'Question',
			'name'  => $q,
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => $a,
			),
		);
	}

	if ( empty( $questions ) ) {
		return null;
	}

	$faq_id = $base_url ? ( rtrim( $base_url, '/' ) . '#faq' ) : '#faq';

	return array(
		'@type'      => 'FAQPage',
		'@id'        => $faq_id,
		'mainEntity' => $questions,
	);
}

/** =========================================================
 * URL targeting
 * ========================================================= */
function kpsp_sanitize_url_list( $value ) {
	$value = (string) $value;
	$lines = preg_split( '/\r\n|\r|\n/', $value );
	$urls  = array();

	foreach ( $lines as $l ) {
		$u = trim( $l );
		if ( ! $u ) {
			continue;
		}
		$u = esc_url_raw( $u );
		if ( $u ) {
			$urls[] = $u;
		}
	}

	$unique = array();
	foreach ( $urls as $u ) {
		if ( ! in_array( $u, $unique, true ) ) {
			$unique[] = $u;
		}
	}

	return implode( "\n", $unique );
}

function kpsp_current_url() {
	$scheme = is_ssl() ? 'https' : 'http';
	$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( (string) $_SERVER['HTTP_HOST'] ) : '';
	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';

	return $scheme . '://' . $host . $uri;
}

function kpsp_url_matches_list( $raw_list ) {
	$raw_list = trim( (string) $raw_list );

	if ( '' === $raw_list ) {
		return true;
	}

	$current = kpsp_current_url();
	$list    = preg_split( '/\r\n|\r|\n/', $raw_list );

	foreach ( $list as $u ) {
		$u = trim( $u );
		if ( ! $u ) {
			continue;
		}
		if ( 0 === strcasecmp( $u, $current ) ) {
			return true;
		}
	}

	return false;
}

/** =========================================================
 * Opening hours
 * ========================================================= */
function kpsp_sanitize_weekly_hours( $value ) {
	$days = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
	$out  = array();

	foreach ( $days as $d ) {
		$row    = isset( $value[ $d ] ) && is_array( $value[ $d ] ) ? $value[ $d ] : array();
		$open   = ! empty( $row['open'] ) ? 1 : 0;
		$opens  = isset( $row['opens'] ) ? preg_replace( '/[^0-9:]/', '', (string) $row['opens'] ) : '';
		$closes = isset( $row['closes'] ) ? preg_replace( '/[^0-9:]/', '', (string) $row['closes'] ) : '';

		if ( $opens && ! preg_match( '/^\d{2}:\d{2}$/', $opens ) ) {
			$opens = '';
		}
		if ( $closes && ! preg_match( '/^\d{2}:\d{2}$/', $closes ) ) {
			$closes = '';
		}

		$out[ $d ] = array(
			'open'   => $open,
			'opens'  => $opens,
			'closes' => $closes,
		);
	}

	return $out;
}

function kpsp_sanitize_special_hours( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$out = array();

	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$valid_from    = isset( $row['validFrom'] ) ? preg_replace( '/[^0-9\-]/', '', (string) $row['validFrom'] ) : '';
		$valid_through = isset( $row['validThrough'] ) ? preg_replace( '/[^0-9\-]/', '', (string) $row['validThrough'] ) : '';
		$closed        = ! empty( $row['closed'] ) ? 1 : 0;
		$opens         = isset( $row['opens'] ) ? preg_replace( '/[^0-9:]/', '', (string) $row['opens'] ) : '';
		$closes        = isset( $row['closes'] ) ? preg_replace( '/[^0-9:]/', '', (string) $row['closes'] ) : '';

		if ( $valid_from && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $valid_from ) ) {
			$valid_from = '';
		}
		if ( $valid_through && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $valid_through ) ) {
			$valid_through = '';
		}
		if ( $opens && ! preg_match( '/^\d{2}:\d{2}$/', $opens ) ) {
			$opens = '';
		}
		if ( $closes && ! preg_match( '/^\d{2}:\d{2}$/', $closes ) ) {
			$closes = '';
		}

		if ( ! $valid_from || ! $valid_through ) {
			continue;
		}

		$out[] = array(
			'validFrom'    => $valid_from,
			'validThrough' => $valid_through,
			'closed'       => $closed,
			'opens'        => $opens,
			'closes'       => $closes,
		);
	}

	return $out;
}

function kpsp_build_opening_hours_schema( $weekly_hours ) {
	if ( ! is_array( $weekly_hours ) ) {
		return array();
	}

	$out = array();

	foreach ( $weekly_hours as $day => $row ) {
		if ( empty( $row['open'] ) || empty( $row['opens'] ) || empty( $row['closes'] ) ) {
			continue;
		}

		$out[] = array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => $day,
			'opens'     => $row['opens'],
			'closes'    => $row['closes'],
		);
	}

	return $out;
}

function kpsp_build_special_hours_schema( $special_hours ) {
	if ( ! is_array( $special_hours ) ) {
		return array();
	}

	$out = array();

	foreach ( $special_hours as $row ) {
		if ( empty( $row['validFrom'] ) || empty( $row['validThrough'] ) ) {
			continue;
		}

		$item = array(
			'@type'        => 'OpeningHoursSpecification',
			'validFrom'    => $row['validFrom'],
			'validThrough' => $row['validThrough'],
		);

		if ( empty( $row['closed'] ) && ! empty( $row['opens'] ) && ! empty( $row['closes'] ) ) {
			$item['opens']  = $row['opens'];
			$item['closes'] = $row['closes'];
		}

		$out[] = $item;
	}

	return $out;
}

/** =========================================================
 * Products
 * ========================================================= */
function kpsp_sanitize_products_rows( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$out = array();

	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$name         = isset( $row['name'] ) ? trim( wp_strip_all_tags( (string) $row['name'] ) ) : '';
		$url          = isset( $row['url'] ) ? esc_url_raw( trim( (string) $row['url'] ) ) : '';
		$image        = isset( $row['image'] ) ? esc_url_raw( trim( (string) $row['image'] ) ) : '';
		$description  = isset( $row['description'] ) ? trim( wp_strip_all_tags( (string) $row['description'] ) ) : '';
		$price        = isset( $row['price'] ) ? preg_replace( '/[^0-9.]/', '', (string) $row['price'] ) : '';
		$currency     = isset( $row['currency'] ) ? strtoupper( trim( wp_strip_all_tags( (string) $row['currency'] ) ) ) : 'GBP';
		$availability = isset( $row['availability'] ) ? trim( (string) $row['availability'] ) : 'https://schema.org/InStock';

		if ( '' === $name ) {
			continue;
		}

		if ( '' === $currency || ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$currency = 'GBP';
		}

		$allowed_avail = array(
			'https://schema.org/InStock',
			'https://schema.org/OutOfStock',
			'https://schema.org/PreOrder',
			'https://schema.org/OnlineOnly',
			'https://schema.org/LimitedAvailability',
		);

		if ( ! in_array( $availability, $allowed_avail, true ) ) {
			$availability = 'https://schema.org/InStock';
		}

		$out[] = array(
			'name'         => $name,
			'url'          => $url,
			'image'        => $image,
			'description'  => $description,
			'price'        => $price,
			'currency'     => $currency,
			'availability' => $availability,
		);
	}

	return $out;
}

function kpsp_products_rows_to_graph_nodes( $rows, $org_id, $org_name, $org_url ) {
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return array();
	}

	$logo_fallback = trim( (string) get_option( 'kpsp_org_logo' ) );
	$nodes         = array();

	foreach ( $rows as $row ) {
		$name = isset( $row['name'] ) ? $row['name'] : '';
		if ( ! $name ) {
			continue;
		}

		$url   = isset( $row['url'] ) ? trim( (string) $row['url'] ) : '';
		$img   = isset( $row['image'] ) ? trim( (string) $row['image'] ) : '';
		$desc  = isset( $row['description'] ) ? trim( (string) $row['description'] ) : '';
		$price = isset( $row['price'] ) ? trim( (string) $row['price'] ) : '';

		if ( '' !== $url ) {
			$id = $url . ( false === strpos( $url, '#' ) ? '#product' : '' );
		} elseif ( $org_url ) {
			$id = rtrim( $org_url, '/' ) . '#product-' . sanitize_title( $name );
		} else {
			$id = '#product-' . sanitize_title( $name );
		}

		$node = array(
			'@type' => 'Product',
			'@id'   => $id,
			'name'  => $name,
			'brand' => array(
				'@id' => $org_id,
			),
		);

		if ( '' !== $url ) {
			$node['url']              = $url;
			$node['mainEntityOfPage'] = $url;
		}

		if ( '' !== $img ) {
			$node['image'] = $img;
		} elseif ( '' !== $logo_fallback ) {
			$node['image'] = $logo_fallback;
		}

		if ( '' !== $desc ) {
			$node['description'] = $desc;
		}

		if ( '' !== $price ) {
			$offer = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => isset( $row['currency'] ) ? $row['currency'] : 'GBP',
				'availability'  => isset( $row['availability'] ) ? $row['availability'] : 'https://schema.org/InStock',
			);

			if ( '' !== $url ) {
				$offer['url'] = $url;
			}

			$node['offers'] = $offer;
		}

		$nodes[] = $node;
	}

	return $nodes;
}

/** =========================================================
 * Courses
 * ========================================================= */
function kpsp_sanitize_courses_rows( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$out = array();

	foreach ( $value as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$name        = isset( $row['name'] ) ? trim( wp_strip_all_tags( (string) $row['name'] ) ) : '';
		$url         = isset( $row['url'] ) ? esc_url_raw( trim( (string) $row['url'] ) ) : '';
		$image       = isset( $row['image'] ) ? esc_url_raw( trim( (string) $row['image'] ) ) : '';
		$description = isset( $row['description'] ) ? trim( wp_strip_all_tags( (string) $row['description'] ) ) : '';
		$price       = isset( $row['price'] ) ? preg_replace( '/[^0-9.]/', '', (string) $row['price'] ) : '';
		$currency    = isset( $row['currency'] ) ? strtoupper( trim( wp_strip_all_tags( (string) $row['currency'] ) ) ) : 'GBP';

		if ( '' === $name ) {
			continue;
		}
		if ( '' === $currency || ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$currency = 'GBP';
		}

		$out[] = array(
			'name'        => $name,
			'url'         => $url,
			'image'       => $image,
			'description' => $description,
			'price'       => $price,
			'currency'    => $currency,
		);
	}

	return $out;
}

function kpsp_courses_rows_to_graph_nodes( $rows, $org_id, $org_url ) {
	if ( ! is_array( $rows ) || empty( $rows ) ) {
		return array();
	}

	$logo_fallback = trim( (string) get_option( 'kpsp_org_logo' ) );
	$nodes         = array();

	foreach ( $rows as $row ) {
		$name = isset( $row['name'] ) ? $row['name'] : '';
		if ( ! $name ) {
			continue;
		}

		$url   = isset( $row['url'] ) ? trim( (string) $row['url'] ) : '';
		$img   = isset( $row['image'] ) ? trim( (string) $row['image'] ) : '';
		$desc  = isset( $row['description'] ) ? trim( (string) $row['description'] ) : '';
		$price = isset( $row['price'] ) ? trim( (string) $row['price'] ) : '';

		if ( '' !== $url ) {
			$id = $url . ( false === strpos( $url, '#' ) ? '#course' : '' );
		} elseif ( $org_url ) {
			$id = rtrim( $org_url, '/' ) . '#course-' . sanitize_title( $name );
		} else {
			$id = '#course-' . sanitize_title( $name );
		}

		$node = array(
			'@type'    => 'Course',
			'@id'      => $id,
			'name'     => $name,
			'provider' => array(
				'@id' => $org_id,
			),
		);

		if ( '' !== $url ) {
			$node['url']              = $url;
			$node['mainEntityOfPage'] = $url;
		}

		if ( '' !== $desc ) {
			$node['description'] = $desc;
		}

		if ( '' !== $img ) {
			$node['image'] = $img;
		} elseif ( '' !== $logo_fallback ) {
			$node['image'] = $logo_fallback;
		}

		if ( '' !== $price ) {
			$offer = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => isset( $row['currency'] ) ? $row['currency'] : 'GBP',
				'availability'  => 'https://schema.org/InStock',
			);

			if ( '' !== $url ) {
				$offer['url'] = $url;
			}

			$node['offers'] = $offer;
		}

		$nodes[] = $node;
	}

	return $nodes;
}

/** =========================================================
 * Admin assets
 * ========================================================= */
function kpsp_admin_css() {
	return '
.nav-tab-wrapper{border-bottom:1px solid #d3e6ea;padding-bottom:0;}
.nav-tab-wrapper .nav-tab{padding:10px 16px;margin-right:6px;border:1px solid #c8d8de;border-bottom:none;border-radius:8px 8px 0 0;background:#f4fbfc;color:#264653;font-weight:600;box-shadow:none;}
.nav-tab-wrapper .nav-tab:hover{background:#dff7f8;color:#15345d;}
.nav-tab-wrapper .nav-tab.nav-tab-active{background:#264653;color:#fff;border-color:#264653;box-shadow:0 10px 20px rgba(38,70,83,.14);}
.kpsp-tab-content{background:linear-gradient(180deg,#ffffff 0%,#f5fbfc 100%);padding:24px;border:1px solid #d3e6ea;margin-top:10px;border-radius:16px;box-shadow:0 16px 32px rgba(38,70,83,.08);}
.kpsp-tab-content h2,.kpsp-tab-content h3{color:#15345d;}
.kpsp-tab-content p.description{color:#4f6671;}
.kpsp-tab-content input[type=\"text\"],.kpsp-tab-content input[type=\"url\"],.kpsp-tab-content input[type=\"number\"],.kpsp-tab-content input[type=\"time\"],.kpsp-tab-content input[type=\"date\"],.kpsp-tab-content select,.kpsp-tab-content textarea{border:1px solid #bdd7dd;border-radius:10px;padding:9px 12px;box-shadow:none;}
.kpsp-tab-content input[type=\"text\"]:focus,.kpsp-tab-content input[type=\"url\"]:focus,.kpsp-tab-content input[type=\"number\"]:focus,.kpsp-tab-content input[type=\"time\"]:focus,.kpsp-tab-content input[type=\"date\"]:focus,.kpsp-tab-content select:focus,.kpsp-tab-content textarea:focus{border-color:#2bb8c4;box-shadow:0 0 0 1px #2bb8c4;}
.kpsp-tab-content .button,.kpsp-tab-content .button-secondary{border-color:#264653;color:#264653;border-radius:10px;padding:6px 14px;}
.kpsp-tab-content .button:hover,.kpsp-tab-content .button-secondary:hover{border-color:#1b3240;color:#1b3240;background:#dff7f8;}
.kpsp-tab-content .button-primary{background:#264653;border-color:#264653;color:#fff;border-radius:10px;box-shadow:none;}
.kpsp-tab-content .button-primary:hover,.kpsp-tab-content .button-primary:focus{background:#15345d;border-color:#15345d;color:#fff;}
.kpsp-location-row{display:flex;gap:10px;margin-bottom:10px;flex-wrap:wrap;padding:12px;border:1px solid #d3e6ea;border-radius:14px;background:#f8fcfd;}
.kpsp-location-row input{flex:1;min-width:180px;padding:9px 12px;border:1px solid #bdd7dd;border-radius:10px;}
.kpsp-location-row button.kpsp-remove-location,.kpsp-faq-remove{background:#264653!important;color:#fff!important;border:none!important;padding:9px 14px;border-radius:10px!important;cursor:pointer;box-shadow:none!important;}
.kpsp-location-row button.kpsp-remove-location:hover,.kpsp-faq-remove:hover{background:#15345d!important;}
#kpsp-json-preview{font-family:monospace;white-space:pre-wrap;max-height:420px;overflow:auto;background:#102a43;color:#dff7f8;border-radius:14px;padding:18px;border:1px solid #264653;}
.kpsp-faq-item{border:1px solid #d3e6ea;border-radius:14px;padding:14px;margin:12px 0;background:#f8fcfd;box-shadow:0 10px 24px rgba(38,70,83,.05);}
.kpsp-faq-head{display:flex;gap:10px;align-items:center;margin-bottom:10px;}
.kpsp-faq-head input{flex:1;min-width:280px;}
.kpsp-hours-table{width:100%;max-width:720px;border-collapse:collapse;background:#fff;border:1px solid #d3e6ea;border-radius:14px;overflow:hidden;}
.kpsp-hours-table th,.kpsp-hours-table td{padding:10px 12px;border-bottom:1px solid #e7f1f4;vertical-align:middle;}
.kpsp-hours-table th{background:#f2fbfc;color:#15345d;}
.kpsp-hours-table input[type=\"time\"]{min-width:120px;}
.kpsp-special-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:10px 0;padding:12px;border:1px solid #d3e6ea;border-radius:14px;background:#f8fcfd;}
.kpsp-special-row input{min-width:160px;}
.kpsp-product-row,.kpsp-course-row{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin:10px 0;padding:12px;border:1px solid #d3e6ea;border-radius:14px;background:#f8fcfd;box-shadow:0 10px 24px rgba(38,70,83,.05);}
.kpsp-product-row label,.kpsp-course-row label{display:flex;flex-direction:column;font-size:12px;gap:4px;color:#264653;font-weight:600;}
.kpsp-product-row input,.kpsp-course-row input{min-width:180px;}
.kpsp-media-btn{margin-top:4px;}
.kpsp-accent-note{color:#9f8a11;}
';
}

function kpsp_admin_js() {
	return <<<'JS'
jQuery(document).ready(function($){

	function activateTab(hash) {
		if (!hash || !$(hash).length) {
			hash = '#org-tab';
		}
		$('.nav-tab').removeClass('nav-tab-active');
		$('.nav-tab[href="' + hash + '"]').addClass('nav-tab-active');
		$('.kpsp-tab-content').hide();
		$(hash).show();
	}

	$('.nav-tab').on('click', function(e){
		e.preventDefault();
		var hash = $(this).attr('href');
		if (window.history && window.history.replaceState) {
			window.history.replaceState(null, null, hash);
		} else {
			window.location.hash = hash;
		}
		activateTab(hash);
	});

	if (window.location.hash && $(window.location.hash).length) {
		activateTab(window.location.hash);
	} else {
		activateTab('#org-tab');
	}

	$('#kpsp-add-location').on('click', function(e){
		e.preventDefault();
		var index = $('#kpsp-locations-wrapper .kpsp-location-row').length;
		var html = '' +
			'<div class="kpsp-location-row">' +
				'<input type="text" name="kpsp_locations['+index+'][streetAddress]" placeholder="Street">' +
				'<input type="text" name="kpsp_locations['+index+'][addressLocality]" placeholder="City">' +
				'<input type="text" name="kpsp_locations['+index+'][postalCode]" placeholder="Postal">' +
				'<input type="text" name="kpsp_locations['+index+'][addressCountry]" placeholder="Country (2-letter)">' +
				'<button type="button" class="button kpsp-remove-location">Remove</button>' +
			'</div>';
		$('#kpsp-locations-wrapper').append(html);
		updatePreview();
	});

	$(document).on('click', '.kpsp-remove-location', function(e){
		e.preventDefault();
		$(this).closest('.kpsp-location-row').remove();
		updatePreview();
	});

	$('#kpsp-add-special').on('click', function(e){
		e.preventDefault();
		var index = $('#kpsp-special-wrapper .kpsp-special-row').length;
		var html = '' +
			'<div class="kpsp-special-row">' +
				'<label>Valid From <input type="date" name="kpsp_special_hours['+index+'][validFrom]"></label>' +
				'<label>Valid Through <input type="date" name="kpsp_special_hours['+index+'][validThrough]"></label>' +
				'<label style="display:flex;align-items:center;gap:6px;margin-right:6px;"><input type="checkbox" name="kpsp_special_hours['+index+'][closed]" value="1"> Closed</label>' +
				'<label>Opens <input type="time" name="kpsp_special_hours['+index+'][opens]" value="08:00"></label>' +
				'<label>Closes <input type="time" name="kpsp_special_hours['+index+'][closes]" value="17:00"></label>' +
				'<button type="button" class="button kpsp-remove-special">Remove</button>' +
			'</div>';
		$('#kpsp-special-wrapper').append(html);
		updatePreview();
	});

	$(document).on('click', '.kpsp-remove-special', function(e){
		e.preventDefault();
		$(this).closest('.kpsp-special-row').remove();
		updatePreview();
	});

	function getFaqItems(){
		var items = [];
		$('.kpsp-faq-item').each(function(){
			var q = ($(this).find('.kpsp-faq-question').val() || '').trim();
			var editorId = $(this).find('textarea.kpsp-faq-answer').attr('id');
			var a = '';
			if (window.tinymce && editorId && tinymce.get(editorId)) {
				a = tinymce.get(editorId).getContent() || '';
			} else {
				a = $(this).find('textarea.kpsp-faq-answer').val() || '';
			}
			if (q && a.replace(/<[^>]*>/g,'').trim()) {
				items.push({ q:q, a:a });
			}
		});
		return items;
	}

	$('#kpsp-add-faq').on('click', function(e){
		e.preventDefault();
		var index = $('.kpsp-faq-item').length;
		var editorId = 'kpsp_faq_answer_' + index + '_' + Date.now();
		var html = '' +
			'<div class="kpsp-faq-item">' +
				'<div class="kpsp-faq-head">' +
					'<label style="min-width:80px;">Question:</label>' +
					'<input type="text" class="kpsp-faq-question" name="kpsp_faq_items['+index+'][q]" placeholder="Enter FAQ question" />' +
					'<button type="button" class="button kpsp-faq-remove">Remove</button>' +
				'</div>' +
				'<div>' +
					'<label style="display:block;margin:8px 0 6px;">Answer:</label>' +
					'<textarea id="'+editorId+'" class="kpsp-faq-answer" name="kpsp_faq_items['+index+'][a]" rows="6"></textarea>' +
				'</div>' +
			'</div>';

		$('#kpsp-faq-wrapper').append(html);

		if (window.wp && wp.editor && wp.editor.initialize) {
			wp.editor.initialize(editorId, {
				tinymce: {
					wpautop: true,
					toolbar1: 'formatselect,bold,italic,bullist,numlist,link,unlink,undo,redo',
					toolbar2: ''
				},
				quicktags: true,
				mediaButtons: false
			});
		}

		updatePreview();
	});

	$(document).on('click', '.kpsp-faq-remove', function(e){
		e.preventDefault();
		var box = $(this).closest('.kpsp-faq-item');
		var editorId = box.find('textarea.kpsp-faq-answer').attr('id');
		if (window.tinymce && editorId && tinymce.get(editorId)) {
			tinymce.get(editorId).remove();
		}
		box.remove();
		updatePreview();
	});

	function openMediaForInput($input){
		var frame = wp.media({
			title: 'Select image',
			button: { text: 'Use this image' },
			multiple: false
		});

		frame.on('select', function(){
			var attachment = frame.state().get('selection').first().toJSON();
			if (attachment && attachment.url) {
				$input.val(attachment.url).trigger('input');
			}
		});

		frame.open();
	}

	$(document).on('click', '.kpsp-media-upload', function(e){
		e.preventDefault();
		var $input = $(this).closest('label').find('input[type="text"]');
		openMediaForInput($input);
	});

	$('#kpsp-add-product').on('click', function(e){
		e.preventDefault();
		var index = $('#kpsp-products-wrapper .kpsp-product-row').length;
		var html = '' +
			'<div class="kpsp-product-row">' +
				'<label>Name <input type="text" name="kpsp_products_rows['+index+'][name]" placeholder="Product name"></label>' +
				'<label>URL <input type="text" name="kpsp_products_rows['+index+'][url]" placeholder="https://..."></label>' +
				'<label>Image URL <input type="text" name="kpsp_products_rows['+index+'][image]" placeholder="https://.../image.jpg"> <button class="button kpsp-media-btn kpsp-media-upload" type="button">Upload</button></label>' +
				'<label>Description <input type="text" name="kpsp_products_rows['+index+'][description]" placeholder="Short description"></label>' +
				'<label>Price <input type="text" name="kpsp_products_rows['+index+'][price]" placeholder="199"></label>' +
				'<label>Currency <input type="text" name="kpsp_products_rows['+index+'][currency]" value="GBP"></label>' +
				'<label>Availability ' +
					'<select name="kpsp_products_rows['+index+'][availability]">' +
						'<option value="https://schema.org/InStock">InStock</option>' +
						'<option value="https://schema.org/OutOfStock">OutOfStock</option>' +
						'<option value="https://schema.org/PreOrder">PreOrder</option>' +
						'<option value="https://schema.org/OnlineOnly">OnlineOnly</option>' +
						'<option value="https://schema.org/LimitedAvailability">LimitedAvailability</option>' +
					'</select>' +
				'</label>' +
				'<button type="button" class="button kpsp-remove-product">Remove</button>' +
			'</div>';
		$('#kpsp-products-wrapper').append(html);
		updatePreview();
	});

	$(document).on('click', '.kpsp-remove-product', function(e){
		e.preventDefault();
		$(this).closest('.kpsp-product-row').remove();
		updatePreview();
	});

	$('#kpsp-add-course').on('click', function(e){
		e.preventDefault();
		var index = $('#kpsp-courses-wrapper .kpsp-course-row').length;
		var html = '' +
			'<div class="kpsp-course-row">' +
				'<label>Name <input type="text" name="kpsp_courses_rows['+index+'][name]" placeholder="Course name"></label>' +
				'<label>URL <input type="text" name="kpsp_courses_rows['+index+'][url]" placeholder="https://..."></label>' +
				'<label>Image URL <input type="text" name="kpsp_courses_rows['+index+'][image]" placeholder="https://.../image.jpg"> <button class="button kpsp-media-btn kpsp-media-upload" type="button">Upload</button></label>' +
				'<label>Description <input type="text" name="kpsp_courses_rows['+index+'][description]" placeholder="Short description"></label>' +
				'<label>Price (optional) <input type="text" name="kpsp_courses_rows['+index+'][price]" placeholder="199"></label>' +
				'<label>Currency <input type="text" name="kpsp_courses_rows['+index+'][currency]" value="GBP"></label>' +
				'<button type="button" class="button kpsp-remove-course">Remove</button>' +
			'</div>';
		$('#kpsp-courses-wrapper').append(html);
		updatePreview();
	});

	$(document).on('click', '.kpsp-remove-course', function(e){
		e.preventDefault();
		$(this).closest('.kpsp-course-row').remove();
		updatePreview();
	});

	function getWeeklyHoursSchema(){
		var days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
		var out = [];
		days.forEach(function(day){
			var open = $('input[name="kpsp_weekly_hours['+day+'][open]"]').is(':checked');
			var opens = $('input[name="kpsp_weekly_hours['+day+'][opens]"]').val() || '';
			var closes = $('input[name="kpsp_weekly_hours['+day+'][closes]"]').val() || '';
			if (!open || !opens || !closes) {
				return;
			}
			out.push({ '@type':'OpeningHoursSpecification', dayOfWeek:day, opens:opens, closes:closes });
		});
		return out;
	}

	function getSpecialHoursSchema(){
		var out = [];
		$('#kpsp-special-wrapper .kpsp-special-row').each(function(){
			var validFrom = $(this).find('input[type="date"][name*="[validFrom]"]').val() || '';
			var validThrough = $(this).find('input[type="date"][name*="[validThrough]"]').val() || '';
			var closed = $(this).find('input[type="checkbox"][name*="[closed]"]').is(':checked');
			var opens = $(this).find('input[type="time"][name*="[opens]"]').val() || '';
			var closes = $(this).find('input[type="time"][name*="[closes]"]').val() || '';
			if (!validFrom || !validThrough) {
				return;
			}
			var item = { '@type':'OpeningHoursSpecification', validFrom:validFrom, validThrough:validThrough };
			if (!closed && opens && closes) {
				item.opens = opens;
				item.closes = closes;
			}
			out.push(item);
		});
		return out;
	}

	function getLocations(){
		var locations = [];
		$('#kpsp-locations-wrapper .kpsp-location-row').each(function(){
			locations.push({
				streetAddress: $(this).find('input[name*="[streetAddress]"]').val() || '',
				addressLocality: $(this).find('input[name*="[addressLocality]"]').val() || '',
				postalCode: $(this).find('input[name*="[postalCode]"]').val() || '',
				addressCountry: $(this).find('input[name*="[addressCountry]"]').val() || 'GB'
			});
		});
		return locations;
	}

	function getProductsPreview(orgId, orgName, orgUrl, orgLogo){
		var out = [];
		$('#kpsp-products-wrapper .kpsp-product-row').each(function(){
			var name = ($(this).find('input[name*="[name]"]').val() || '').trim();
			if (!name) {
				return;
			}
			var url = ($(this).find('input[name*="[url]"]').val() || '').trim();
			var image = ($(this).find('input[name*="[image]"]').val() || '').trim();
			var description = ($(this).find('input[name*="[description]"]').val() || '').trim();
			var price = ($(this).find('input[name*="[price]"]').val() || '').trim();
			var currency = ($(this).find('input[name*="[currency]"]').val() || 'GBP').trim();
			var availability = ($(this).find('select[name*="[availability]"]').val() || 'https://schema.org/InStock').trim();
			var id = url ? (url + (url.indexOf('#') === -1 ? '#product' : '')) : ((orgUrl ? orgUrl.replace(/\/$/,'') : '') + '#product-' + name.toLowerCase().replace(/[^a-z0-9]+/g,'-'));
			var node = { '@type':'Product', '@id':id, name:name, brand:{'@id':orgId} };
			if (url) {
				node.url = url;
				node.mainEntityOfPage = url;
			}
			node.image = image || orgLogo || undefined;
			if (!node.image) {
				delete node.image;
			}
			if (description) {
				node.description = description;
			}
			if (price) {
				node.offers = { '@type':'Offer', price:price, priceCurrency:currency || 'GBP', availability:availability || 'https://schema.org/InStock' };
				if (url) {
					node.offers.url = url;
				}
			}
			out.push(node);
		});
		return out;
	}

	function getCoursesPreview(orgId, orgUrl, orgLogo){
		var out = [];
		$('#kpsp-courses-wrapper .kpsp-course-row').each(function(){
			var name = ($(this).find('input[name*="[name]"]').val() || '').trim();
			if (!name) {
				return;
			}
			var url = ($(this).find('input[name*="[url]"]').val() || '').trim();
			var image = ($(this).find('input[name*="[image]"]').val() || '').trim();
			var description = ($(this).find('input[name*="[description]"]').val() || '').trim();
			var price = ($(this).find('input[name*="[price]"]').val() || '').trim();
			var currency = ($(this).find('input[name*="[currency]"]').val() || 'GBP').trim();
			var id = url ? (url + (url.indexOf('#') === -1 ? '#course' : '')) : ((orgUrl ? orgUrl.replace(/\/$/,'') : '') + '#course-' + name.toLowerCase().replace(/[^a-z0-9]+/g,'-'));
			var node = { '@type':'Course', '@id':id, name:name, provider:{'@id':orgId} };
			if (url) {
				node.url = url;
				node.mainEntityOfPage = url;
			}
			node.image = image || orgLogo || undefined;
			if (!node.image) {
				delete node.image;
			}
			if (description) {
				node.description = description;
			}
			if (price) {
				node.offers = { '@type':'Offer', price:price, priceCurrency:currency || 'GBP', availability:'https://schema.org/InStock' };
				if (url) {
					node.offers.url = url;
				}
			}
			out.push(node);
		});
		return out;
	}

	function updatePreview(){
		var locations = getLocations();
		var primary = locations.length ? locations[0] : {streetAddress:'',addressLocality:'',postalCode:'',addressCountry:'GB'};

		var social = [];
		['kpsp_facebook','kpsp_instagram','kpsp_linkedin','kpsp_twitter','kpsp_youtube','kpsp_tiktok'].forEach(function(name){
			var val = $('input[name="'+name+'"]').val();
			if (val) {
				social.push(val);
			}
		});

		var businessType = $('select[name="kpsp_business_type"]').val() || 'LocalBusiness';
		var baseUrl = ($('input[name="kpsp_org_url"]').val() || '').replace(/\/$/,'');
		var orgId = baseUrl ? (baseUrl + '#org') : '#org';
		var lbId  = baseUrl ? (baseUrl + '#local') : '#local';
		var faqId = baseUrl ? (baseUrl + '#faq') : '#faq';
		var orgLogo = ($('input[name="kpsp_org_logo"]').val() || '').trim();
		var orgName = ($('input[name="kpsp_org_name"]').val() || '').trim();
		var orgUrl  = ($('input[name="kpsp_org_url"]').val() || '').trim();
		var phone   = ($('input[name="kpsp_org_phone"]').val() || '').trim();
		var contactType = ($('input[name="kpsp_org_contact_type"]').val() || 'Customer Support').trim();
		var language = ($('input[name="kpsp_org_language"]').val() || 'en').trim();

		var openingHours = getWeeklyHoursSchema();
		var specialHours = getSpecialHoursSchema();

		var faqItems = getFaqItems();
		var faqNode = null;
		if (faqItems.length) {
			faqNode = {
				'@type':'FAQPage',
				'@id':faqId,
				mainEntity: faqItems.map(function(it){
					return { '@type':'Question', name:it.q, acceptedAnswer:{'@type':'Answer', text:(it.a||'').trim()} };
				})
			};
		}

		var orgNode = { '@type':'Organization', '@id':orgId, name:orgName };
		if (orgUrl) {
			orgNode.url = orgUrl;
		}
		if (orgLogo) {
			orgNode.logo = orgLogo;
			orgNode.image = orgLogo;
		}
		if (social.length) {
			orgNode.sameAs = social;
		}
		if (phone) {
			orgNode.contactPoint = { '@type':'ContactPoint', telephone:phone, contactType:contactType, areaServed:'GB', availableLanguage:language };
		}

		var localNode = {
			'@type': businessType,
			'@id': lbId,
			name: orgName,
			branchOf: { '@id': orgId },
			address: { '@type':'PostalAddress', streetAddress:primary.streetAddress, addressLocality:primary.addressLocality, postalCode:primary.postalCode, addressCountry:(primary.addressCountry || 'GB').toUpperCase() }
		};

		if (orgUrl) {
			localNode.url = orgUrl;
		}
		if (orgLogo) {
			localNode.logo = orgLogo;
			localNode.image = orgLogo;
		}
		if (social.length) {
			localNode.sameAs = social;
		}
		if (phone) {
			localNode.telephone = phone;
		}

		if (locations.length > 1) {
			localNode.hasPart = locations.slice(1).map(function(loc){
				return {
					'@type':'Place',
					name:orgName,
					address:{
						'@type':'PostalAddress',
						streetAddress:loc.streetAddress,
						addressLocality:loc.addressLocality,
						postalCode:loc.postalCode,
						addressCountry:(loc.addressCountry || 'GB').toUpperCase()
					}
				};
			});
		}

		if (openingHours.length) {
			localNode.openingHoursSpecification = openingHours;
		}
		if (specialHours.length) {
			localNode.specialOpeningHoursSpecification = specialHours;
		}

		var servicesCSV = $('textarea[name="kpsp_services_csv"]').val() || '';
		var servicesList = servicesCSV.replace(/\r\n/g,'\n').replace(/\r/g,'\n').split(/,|\n/).map(function(x){ return (x||'').trim(); }).filter(Boolean);
		var uniqS = [];
		servicesList.forEach(function(s){
			if (uniqS.indexOf(s) === -1) {
				uniqS.push(s);
			}
		});
		if (uniqS.length) {
			localNode.makesOffer = uniqS.map(function(s){
				return { '@type':'Offer', itemOffered:{ '@type':'Service', name:s } };
			});
		}

		var productNodes = getProductsPreview(orgId, orgName, baseUrl, orgLogo);
		var courseNodes  = getCoursesPreview(orgId, baseUrl, orgLogo);

		var graph = [orgNode, localNode];
		if (faqNode) {
			graph.push(faqNode);
		}
		productNodes.forEach(function(n){ graph.push(n); });
		courseNodes.forEach(function(n){ graph.push(n); });

		$('#kpsp-json-preview').text(JSON.stringify({ '@context':'https://schema.org', '@graph':graph }, null, 2));
	}

	$(document).on('input change', 'input, textarea, select', updatePreview);
	updatePreview();
});
JS;
}

add_action(
	'admin_enqueue_scripts',
	function( $hook ) {
		if ( 'toplevel_page_kpsp-schema-settings' !== $hook ) {
			return;
		}

		wp_enqueue_editor();
		wp_enqueue_media();

		wp_register_style( 'kpsp-admin-style', false, array(), KPSP_VERSION );
		wp_enqueue_style( 'kpsp-admin-style' );
		wp_add_inline_style( 'kpsp-admin-style', kpsp_admin_css() );

		wp_register_script( 'kpsp-admin-script', false, array( 'jquery' ), KPSP_VERSION, true );
		wp_enqueue_script( 'kpsp-admin-script' );
		wp_add_inline_script( 'kpsp-admin-script', kpsp_admin_js() );
	}
);

/** =========================================================
 * Admin menu
 * ========================================================= */
add_action(
	'admin_menu',
	function() {
		add_menu_page(
			'Knowledge Panel Schema',
			'KPSP Schema',
			'manage_options',
			'kpsp-schema-settings',
			'kpsp_admin_page',
			'dashicons-admin-site',
			100
		);
	}
);

/** =========================================================
 * Register settings
 * ========================================================= */
add_action(
	'admin_init',
	function() {
		register_setting( 'kpsp-settings-group', 'kpsp_business_type', array( 'sanitize_callback' => 'kpsp_sanitize_business_type' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_name', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_url', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_logo', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_phone', array( 'sanitize_callback' => 'kpsp_sanitize_phone' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_contact_type', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_org_language', array( 'sanitize_callback' => 'kpsp_sanitize_language' ) );

		register_setting( 'kpsp-settings-group', 'kpsp_facebook', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_instagram', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_linkedin', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_twitter', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_youtube', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_tiktok', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );

		register_setting( 'kpsp-settings-group', 'kpsp_google_api_key', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_google_place_id', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_trustpilot_api_key', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_trustpilot_business_unit_id', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_trustpilot_domain', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_reviewsolicitors_api_url', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_reviewsolicitors_api_key', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_reviewsolicitors_profile_url', array( 'sanitize_callback' => 'kpsp_sanitize_url' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_enable_reviews', array( 'sanitize_callback' => 'kpsp_sanitize_enable_reviews' ) );
		register_setting( 'kpsp-settings-group', 'kpsp_services_csv', array( 'sanitize_callback' => 'kpsp_sanitize_text' ) );

		register_setting(
			'kpsp-settings-group',
			'kpsp_locations',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_locations',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_faq_items',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_faq_items',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_weekly_hours',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_weekly_hours',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_special_hours',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_special_hours',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_products_rows',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_products_rows',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_courses_rows',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kpsp_sanitize_courses_rows',
				'default'           => array(),
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_faq_urls',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'kpsp_sanitize_url_list',
				'default'           => '',
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_products_urls',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'kpsp_sanitize_url_list',
				'default'           => '',
			)
		);

		register_setting(
			'kpsp-settings-group',
			'kpsp_courses_urls',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'kpsp_sanitize_url_list',
				'default'           => '',
			)
		);
	}
);

/** =========================================================
 * Admin page
 * ========================================================= */
function kpsp_admin_page() {
	$business_type  = get_option( 'kpsp_business_type', 'LocalBusiness' );
	$enable_reviews = get_option( 'kpsp_enable_reviews', '0' );
	$groups         = kpsp_get_business_type_groups();

	$faq_items = get_option( 'kpsp_faq_items', array() );
	if ( ! is_array( $faq_items ) ) {
		$faq_items = array();
	}

	$weekly   = get_option( 'kpsp_weekly_hours', array() );
	$days     = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
	$defaults = array();

	foreach ( $days as $d ) {
		$defaults[ $d ] = array(
			'open'   => 0,
			'opens'  => '08:00',
			'closes' => '17:00',
		);
	}

	if ( ! is_array( $weekly ) ) {
		$weekly = array();
	}
	$weekly = array_merge( $defaults, $weekly );

	$special = get_option( 'kpsp_special_hours', array() );
	if ( ! is_array( $special ) ) {
		$special = array();
	}

	$products = get_option( 'kpsp_products_rows', array() );
	if ( ! is_array( $products ) ) {
		$products = array();
	}

	$courses = get_option( 'kpsp_courses_rows', array() );
	if ( ! is_array( $courses ) ) {
		$courses = array();
	}

	$faq_urls      = get_option( 'kpsp_faq_urls', '' );
	$products_urls = get_option( 'kpsp_products_urls', '' );
	$courses_urls  = get_option( 'kpsp_courses_urls', '' );

	$locations = get_option( 'kpsp_locations', array() );
	if ( ! is_array( $locations ) ) {
		$locations = array();
	}
	if ( empty( $locations ) ) {
		$locations = array(
			array(
				'streetAddress'   => '',
				'addressLocality' => '',
				'postalCode'      => '',
				'addressCountry'  => 'GB',
			),
		);
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Knowledge Panel Schema', 'firetap-knowledge-panel-schema' ); ?></h1>

		<h2 class="nav-tab-wrapper">
			<a href="#org-tab" class="nav-tab nav-tab-active"><?php echo esc_html__( 'Organization', 'firetap-knowledge-panel-schema' ); ?></a>
			<a href="#social-tab" class="nav-tab"><?php echo esc_html__( 'Social Media', 'firetap-knowledge-panel-schema' ); ?></a>
			<a href="#reviews-tab" class="nav-tab"><?php echo esc_html__( 'Review Integrations', 'firetap-knowledge-panel-schema' ); ?></a>
			<a href="#hours-tab" class="nav-tab"><?php echo esc_html__( 'Opening Hours & Holidays', 'firetap-knowledge-panel-schema' ); ?></a>
			<a href="#faq-tab" class="nav-tab"><?php echo esc_html__( 'FAQ / Services / Products / Courses', 'firetap-knowledge-panel-schema' ); ?></a>
			<a href="#preview-tab" class="nav-tab"><?php echo esc_html__( 'Live Preview', 'firetap-knowledge-panel-schema' ); ?></a>
		</h2>

		<form method="post" action="options.php">
			<?php settings_fields( 'kpsp-settings-group' ); ?>
			<?php do_settings_sections( 'kpsp-settings-group' ); ?>

			<div class="kpsp-tab-content" id="org-tab">
				<h2><?php echo esc_html__( 'Organization / Business Info', 'firetap-knowledge-panel-schema' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php echo esc_html__( 'Schema Business Type', 'firetap-knowledge-panel-schema' ); ?></th>
						<td>
							<select name="kpsp_business_type">
								<?php foreach ( $groups as $label => $options ) : ?>
									<optgroup label="<?php echo esc_attr( $label ); ?>">
										<?php foreach ( $options as $val => $text ) : ?>
											<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $business_type, $val ); ?>>
												<?php echo esc_html( $text ); ?>
											</option>
										<?php endforeach; ?>
									</optgroup>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr><th><?php echo esc_html__( 'Name', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_name" value="<?php echo esc_attr( get_option( 'kpsp_org_name' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Website URL', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_url" value="<?php echo esc_attr( get_option( 'kpsp_org_url' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Logo URL', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_logo" value="<?php echo esc_attr( get_option( 'kpsp_org_logo' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Phone', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_phone" value="<?php echo esc_attr( get_option( 'kpsp_org_phone' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Contact Type', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_contact_type" value="<?php echo esc_attr( get_option( 'kpsp_org_contact_type', 'Customer Support' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Language', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_org_language" value="<?php echo esc_attr( get_option( 'kpsp_org_language', 'en' ) ); ?>" size="50"></td></tr>
				</table>

				<h3><?php echo esc_html__( 'Locations', 'firetap-knowledge-panel-schema' ); ?></h3>
				<p class="description"><strong><?php echo esc_html__( 'Important:', 'firetap-knowledge-panel-schema' ); ?></strong> <?php echo esc_html__( 'Schema outputs the first location as the single address object. Extra locations output as hasPart Places.', 'firetap-knowledge-panel-schema' ); ?></p>

				<div id="kpsp-locations-wrapper">
					<?php foreach ( $locations as $i => $loc ) : ?>
						<?php
						$loc = array_merge(
							array(
								'streetAddress'   => '',
								'addressLocality' => '',
								'postalCode'      => '',
								'addressCountry'  => 'GB',
							),
							(array) $loc
						);
						?>
						<div class="kpsp-location-row">
							<input type="text" name="kpsp_locations[<?php echo (int) $i; ?>][streetAddress]" placeholder="Street" value="<?php echo esc_attr( $loc['streetAddress'] ); ?>">
							<input type="text" name="kpsp_locations[<?php echo (int) $i; ?>][addressLocality]" placeholder="City" value="<?php echo esc_attr( $loc['addressLocality'] ); ?>">
							<input type="text" name="kpsp_locations[<?php echo (int) $i; ?>][postalCode]" placeholder="Postal" value="<?php echo esc_attr( $loc['postalCode'] ); ?>">
							<input type="text" name="kpsp_locations[<?php echo (int) $i; ?>][addressCountry]" placeholder="Country (2-letter code)" value="<?php echo esc_attr( $loc['addressCountry'] ); ?>">
							<button type="button" class="button kpsp-remove-location"><?php echo esc_html__( 'Remove', 'firetap-knowledge-panel-schema' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>

				<button type="button" class="button button-primary" id="kpsp-add-location"><?php echo esc_html__( 'Add Location', 'firetap-knowledge-panel-schema' ); ?></button>
			</div>

			<div class="kpsp-tab-content" id="social-tab" style="display:none">
				<h2><?php echo esc_html__( 'Social Media Links', 'firetap-knowledge-panel-schema' ); ?></h2>
				<table class="form-table">
					<tr><th>Facebook</th><td><input type="text" name="kpsp_facebook" value="<?php echo esc_attr( get_option( 'kpsp_facebook' ) ); ?>" size="50"></td></tr>
					<tr><th>Instagram</th><td><input type="text" name="kpsp_instagram" value="<?php echo esc_attr( get_option( 'kpsp_instagram' ) ); ?>" size="50"></td></tr>
					<tr><th>LinkedIn</th><td><input type="text" name="kpsp_linkedin" value="<?php echo esc_attr( get_option( 'kpsp_linkedin' ) ); ?>" size="50"></td></tr>
					<tr><th>Twitter / X</th><td><input type="text" name="kpsp_twitter" value="<?php echo esc_attr( get_option( 'kpsp_twitter' ) ); ?>" size="50"></td></tr>
					<tr><th>YouTube</th><td><input type="text" name="kpsp_youtube" value="<?php echo esc_attr( get_option( 'kpsp_youtube' ) ); ?>" size="50"></td></tr>
					<tr><th>TikTok</th><td><input type="text" name="kpsp_tiktok" value="<?php echo esc_attr( get_option( 'kpsp_tiktok' ) ); ?>" size="50"></td></tr>
				</table>
			</div>

			<div class="kpsp-tab-content" id="reviews-tab" style="display:none">
				<h2><?php echo esc_html__( 'Review Integrations', 'firetap-knowledge-panel-schema' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php echo esc_html__( 'Enable Reviews Markup', 'firetap-knowledge-panel-schema' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="kpsp_enable_reviews" value="1" <?php checked( $enable_reviews, '1' ); ?>>
								<?php echo esc_html__( 'Output Google review and aggregateRating in the main business JSON-LD', 'firetap-knowledge-panel-schema' ); ?>
							</label>
						</td>
					</tr>
					<tr><th><?php echo esc_html__( 'Google API Key', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_google_api_key" value="<?php echo esc_attr( get_option( 'kpsp_google_api_key' ) ); ?>" size="50"><p class="description"><?php echo esc_html__( 'Used with Google Places API (New); the plugin falls back to the legacy Place Details endpoint if needed.', 'firetap-knowledge-panel-schema' ); ?></p></td></tr>
					<tr><th><?php echo esc_html__( 'Google Place ID', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_google_place_id" value="<?php echo esc_attr( get_option( 'kpsp_google_place_id' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Trustpilot API Key', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_trustpilot_api_key" value="<?php echo esc_attr( get_option( 'kpsp_trustpilot_api_key' ) ); ?>" size="50"><p class="description"><?php echo esc_html__( 'Used for Trustpilot Business Unit/Data Solutions review imports.', 'firetap-knowledge-panel-schema' ); ?></p></td></tr>
					<tr><th><?php echo esc_html__( 'Trustpilot Business Unit ID', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_trustpilot_business_unit_id" value="<?php echo esc_attr( get_option( 'kpsp_trustpilot_business_unit_id' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'Trustpilot Domain', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_trustpilot_domain" value="<?php echo esc_attr( get_option( 'kpsp_trustpilot_domain' ) ); ?>" size="50"><p class="description"><?php echo esc_html__( 'Optional fallback if you do not know the Business Unit ID yet. Use the base domain only, for example example.co.uk.', 'firetap-knowledge-panel-schema' ); ?></p></td></tr>
					<tr><th><?php echo esc_html__( 'ReviewSolicitors API URL', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="url" name="kpsp_reviewsolicitors_api_url" value="<?php echo esc_attr( get_option( 'kpsp_reviewsolicitors_api_url' ) ); ?>" size="70"><p class="description"><?php echo esc_html__( 'Enter the custom review API feed URL supplied by ReviewSolicitors.', 'firetap-knowledge-panel-schema' ); ?></p></td></tr>
					<tr><th><?php echo esc_html__( 'ReviewSolicitors API Key', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="text" name="kpsp_reviewsolicitors_api_key" value="<?php echo esc_attr( get_option( 'kpsp_reviewsolicitors_api_key' ) ); ?>" size="50"></td></tr>
					<tr><th><?php echo esc_html__( 'ReviewSolicitors Profile URL', 'firetap-knowledge-panel-schema' ); ?></th><td><input type="url" name="kpsp_reviewsolicitors_profile_url" value="<?php echo esc_attr( get_option( 'kpsp_reviewsolicitors_profile_url' ) ); ?>" size="70"></td></tr>
				</table>
			</div>

			<div class="kpsp-tab-content" id="hours-tab" style="display:none">
				<h2><?php echo esc_html__( 'Opening Hours & Holidays', 'firetap-knowledge-panel-schema' ); ?></h2>

				<h3><?php echo esc_html__( 'Weekly Hours', 'firetap-knowledge-panel-schema' ); ?></h3>
				<table class="kpsp-hours-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Day', 'firetap-knowledge-panel-schema' ); ?></th>
							<th><?php echo esc_html__( 'Open?', 'firetap-knowledge-panel-schema' ); ?></th>
							<th><?php echo esc_html__( 'Opens', 'firetap-knowledge-panel-schema' ); ?></th>
							<th><?php echo esc_html__( 'Closes', 'firetap-knowledge-panel-schema' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $days as $d ) : ?>
							<tr>
								<td><?php echo esc_html( $d ); ?></td>
								<td><label><input type="checkbox" name="kpsp_weekly_hours[<?php echo esc_attr( $d ); ?>][open]" value="1" <?php checked( ! empty( $weekly[ $d ]['open'] ) ); ?>></label></td>
								<td><input type="time" name="kpsp_weekly_hours[<?php echo esc_attr( $d ); ?>][opens]" value="<?php echo esc_attr( $weekly[ $d ]['opens'] ? $weekly[ $d ]['opens'] : '08:00' ); ?>"></td>
								<td><input type="time" name="kpsp_weekly_hours[<?php echo esc_attr( $d ); ?>][closes]" value="<?php echo esc_attr( $weekly[ $d ]['closes'] ? $weekly[ $d ]['closes'] : '17:00' ); ?>"></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php echo esc_html__( 'Closed days are automatically omitted from Schema output.', 'firetap-knowledge-panel-schema' ); ?></p>

				<hr/>

				<h3><?php echo esc_html__( 'Holiday / Special Hours', 'firetap-knowledge-panel-schema' ); ?></h3>
				<div id="kpsp-special-wrapper">
					<?php foreach ( $special as $i => $row ) : ?>
						<?php
						$row = array_merge(
							array(
								'validFrom'    => '',
								'validThrough' => '',
								'closed'       => 0,
								'opens'        => '08:00',
								'closes'       => '17:00',
							),
							(array) $row
						);
						?>
						<div class="kpsp-special-row">
							<label>Valid From <input type="date" name="kpsp_special_hours[<?php echo (int) $i; ?>][validFrom]" value="<?php echo esc_attr( $row['validFrom'] ); ?>"></label>
							<label>Valid Through <input type="date" name="kpsp_special_hours[<?php echo (int) $i; ?>][validThrough]" value="<?php echo esc_attr( $row['validThrough'] ); ?>"></label>
							<label style="display:flex;align-items:center;gap:6px;margin-right:6px;"><input type="checkbox" name="kpsp_special_hours[<?php echo (int) $i; ?>][closed]" value="1" <?php checked( ! empty( $row['closed'] ) ); ?>> Closed</label>
							<label>Opens <input type="time" name="kpsp_special_hours[<?php echo (int) $i; ?>][opens]" value="<?php echo esc_attr( $row['opens'] ); ?>"></label>
							<label>Closes <input type="time" name="kpsp_special_hours[<?php echo (int) $i; ?>][closes]" value="<?php echo esc_attr( $row['closes'] ); ?>"></label>
							<button type="button" class="button kpsp-remove-special"><?php echo esc_html__( 'Remove', 'firetap-knowledge-panel-schema' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>

				<p><button type="button" class="button button-primary" id="kpsp-add-special"><?php echo esc_html__( 'Add Special Hours', 'firetap-knowledge-panel-schema' ); ?></button></p>
			</div>

			<div class="kpsp-tab-content" id="faq-tab" style="display:none">
				<h2><?php echo esc_html__( 'FAQ / Services / Products / Courses', 'firetap-knowledge-panel-schema' ); ?></h2>

				<h3><?php echo esc_html__( 'FAQ Target URLs (one per line)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<textarea name="kpsp_faq_urls" rows="3" cols="70"><?php echo esc_textarea( $faq_urls ); ?></textarea>
				<p class="description"><?php echo esc_html__( 'Leave blank = show FAQ schema sitewide. Add exact page URLs to avoid FAQ duplicates.', 'firetap-knowledge-panel-schema' ); ?></p>

				<h3 style="margin-top:18px;"><?php echo esc_html__( 'FAQs', 'firetap-knowledge-panel-schema' ); ?></h3>
				<div id="kpsp-faq-wrapper">
					<?php foreach ( $faq_items as $i => $row ) : ?>
						<?php
						$q         = isset( $row['q'] ) ? $row['q'] : '';
						$a         = isset( $row['a'] ) ? $row['a'] : '';
						$editor_id = 'kpsp_faq_answer_' . (int) $i;
						?>
						<div class="kpsp-faq-item">
							<div class="kpsp-faq-head">
								<label style="min-width:80px;"><?php echo esc_html__( 'Question:', 'firetap-knowledge-panel-schema' ); ?></label>
								<input type="text" class="kpsp-faq-question" name="kpsp_faq_items[<?php echo (int) $i; ?>][q]" value="<?php echo esc_attr( $q ); ?>" placeholder="Enter FAQ question" />
								<button type="button" class="button kpsp-faq-remove"><?php echo esc_html__( 'Remove', 'firetap-knowledge-panel-schema' ); ?></button>
							</div>
							<div>
								<label style="display:block;margin:8px 0 6px;"><?php echo esc_html__( 'Answer:', 'firetap-knowledge-panel-schema' ); ?></label>
								<?php
								wp_editor(
									$a,
									$editor_id,
									array(
										'textarea_name' => 'kpsp_faq_items[' . (int) $i . '][a]',
										'media_buttons' => false,
										'textarea_rows' => 6,
										'teeny'         => true,
										'quicktags'     => true,
									)
								);
								?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button button-primary" id="kpsp-add-faq"><?php echo esc_html__( 'Add Question', 'firetap-knowledge-panel-schema' ); ?></button></p>

				<hr/>

				<h3><?php echo esc_html__( 'Services (comma-separated)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<textarea name="kpsp_services_csv" rows="4" cols="70"><?php echo esc_textarea( get_option( 'kpsp_services_csv', '' ) ); ?></textarea>

				<hr/>

				<h3><?php echo esc_html__( 'Products Target URLs (one per line)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<textarea name="kpsp_products_urls" rows="3" cols="70"><?php echo esc_textarea( $products_urls ); ?></textarea>
				<p class="description"><?php echo esc_html__( 'Leave blank = show Products schema sitewide. Add exact page URLs to restrict output.', 'firetap-knowledge-panel-schema' ); ?></p>

				<h3 style="margin-top:10px;"><?php echo esc_html__( 'Products (repeatable rows)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<div id="kpsp-products-wrapper">
					<?php foreach ( $products as $i => $row ) : ?>
						<?php
						$row = array_merge(
							array(
								'name'         => '',
								'url'          => '',
								'image'        => '',
								'description'  => '',
								'price'        => '',
								'currency'     => 'GBP',
								'availability' => 'https://schema.org/InStock',
							),
							(array) $row
						);
						?>
						<div class="kpsp-product-row">
							<label>Name <input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $row['name'] ); ?>"></label>
							<label>URL <input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $row['url'] ); ?>"></label>
							<label>Image URL
								<input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][image]" value="<?php echo esc_attr( $row['image'] ); ?>" placeholder="If blank, site logo will be used">
								<button class="button kpsp-media-btn kpsp-media-upload" type="button"><?php echo esc_html__( 'Upload', 'firetap-knowledge-panel-schema' ); ?></button>
							</label>
							<label>Description <input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][description]" value="<?php echo esc_attr( $row['description'] ); ?>"></label>
							<label>Price <input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][price]" value="<?php echo esc_attr( $row['price'] ); ?>"></label>
							<label>Currency <input type="text" name="kpsp_products_rows[<?php echo (int) $i; ?>][currency]" value="<?php echo esc_attr( $row['currency'] ); ?>"></label>
							<label>Availability
								<select name="kpsp_products_rows[<?php echo (int) $i; ?>][availability]">
									<?php
									$avail = $row['availability'];
									$opts  = array(
										'https://schema.org/InStock'             => 'InStock',
										'https://schema.org/OutOfStock'          => 'OutOfStock',
										'https://schema.org/PreOrder'            => 'PreOrder',
										'https://schema.org/OnlineOnly'          => 'OnlineOnly',
										'https://schema.org/LimitedAvailability' => 'LimitedAvailability',
									);
									foreach ( $opts as $k => $label ) {
										echo '<option value="' . esc_attr( $k ) . '" ' . selected( $avail, $k, false ) . '>' . esc_html( $label ) . '</option>';
									}
									?>
								</select>
							</label>
							<button type="button" class="button kpsp-remove-product"><?php echo esc_html__( 'Remove', 'firetap-knowledge-panel-schema' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button button-primary" id="kpsp-add-product"><?php echo esc_html__( 'Add Product', 'firetap-knowledge-panel-schema' ); ?></button></p>

				<hr/>

				<h3><?php echo esc_html__( 'Courses Target URLs (one per line)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<textarea name="kpsp_courses_urls" rows="3" cols="70"><?php echo esc_textarea( $courses_urls ); ?></textarea>
				<p class="description"><?php echo esc_html__( 'Leave blank = show Course schema sitewide. Add exact page URLs to restrict output.', 'firetap-knowledge-panel-schema' ); ?></p>

				<h3 style="margin-top:10px;"><?php echo esc_html__( 'Courses (repeatable rows)', 'firetap-knowledge-panel-schema' ); ?></h3>
				<div id="kpsp-courses-wrapper">
					<?php foreach ( $courses as $i => $row ) : ?>
						<?php
						$row = array_merge(
							array(
								'name'        => '',
								'url'         => '',
								'image'       => '',
								'description' => '',
								'price'       => '',
								'currency'    => 'GBP',
							),
							(array) $row
						);
						?>
						<div class="kpsp-course-row">
							<label>Name <input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $row['name'] ); ?>"></label>
							<label>URL <input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $row['url'] ); ?>"></label>
							<label>Image URL
								<input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][image]" value="<?php echo esc_attr( $row['image'] ); ?>" placeholder="If blank, site logo will be used">
								<button class="button kpsp-media-btn kpsp-media-upload" type="button"><?php echo esc_html__( 'Upload', 'firetap-knowledge-panel-schema' ); ?></button>
							</label>
							<label>Description <input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][description]" value="<?php echo esc_attr( $row['description'] ); ?>"></label>
							<label>Price (optional) <input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][price]" value="<?php echo esc_attr( $row['price'] ); ?>"></label>
							<label>Currency <input type="text" name="kpsp_courses_rows[<?php echo (int) $i; ?>][currency]" value="<?php echo esc_attr( $row['currency'] ); ?>"></label>
							<button type="button" class="button kpsp-remove-course"><?php echo esc_html__( 'Remove', 'firetap-knowledge-panel-schema' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button button-primary" id="kpsp-add-course"><?php echo esc_html__( 'Add Course', 'firetap-knowledge-panel-schema' ); ?></button></p>
			</div>

			<div class="kpsp-tab-content" id="preview-tab" style="display:none">
				<h2><?php echo esc_html__( 'Live JSON-LD Preview', 'firetap-knowledge-panel-schema' ); ?></h2>
				<pre id="kpsp-json-preview" style="background:#102a43;color:#dff7f8;padding:18px;border:1px solid #264653;border-radius:14px;"></pre>
			</div>

			<?php submit_button( 'Save Changes' ); ?>
		</form>
	</div>
	<?php
}

/** =========================================================
 * Front-end JSON-LD output
 * ========================================================= */
add_action(
	'wp_head',
	function() {
		$org_name = trim( (string) get_option( 'kpsp_org_name' ) );
		$org_url  = trim( (string) get_option( 'kpsp_org_url' ) );

		if ( '' === $org_name && '' === $org_url ) {
			return;
		}

		$business_type = get_option( 'kpsp_business_type', 'LocalBusiness' );

		$social = array_values(
			array_filter(
				array(
					get_option( 'kpsp_facebook' ),
					get_option( 'kpsp_instagram' ),
					get_option( 'kpsp_linkedin' ),
					get_option( 'kpsp_twitter' ),
					get_option( 'kpsp_youtube' ),
					get_option( 'kpsp_tiktok' ),
				)
			)
		);

		$locations = get_option( 'kpsp_locations', array() );
		if ( ! is_array( $locations ) ) {
			$locations = array();
		}

		foreach ( $locations as &$loc ) {
			$loc = array_merge(
				array(
					'streetAddress'   => '',
					'addressLocality' => '',
					'postalCode'      => '',
					'addressCountry'  => 'GB',
				),
				(array) $loc
			);
		}
		unset( $loc );

		$primary_loc = ! empty( $locations[0] ) ? $locations[0] : array(
			'streetAddress'   => '',
			'addressLocality' => '',
			'postalCode'      => '',
			'addressCountry'  => 'GB',
		);

		$weekly_hours         = get_option( 'kpsp_weekly_hours', array() );
		$opening_hours_schema = kpsp_build_opening_hours_schema( $weekly_hours );

		$special_hours        = get_option( 'kpsp_special_hours', array() );
		$special_hours_schema = kpsp_build_special_hours_schema( $special_hours );

		$services_list   = kpsp_parse_csv_list( get_option( 'kpsp_services_csv', '' ) );
		$services_offers = ! empty( $services_list ) ? kpsp_services_to_offers( $services_list ) : array();

		$base_url = $org_url ? rtrim( $org_url, '/' ) : '';
		$org_id   = $base_url ? ( $base_url . '#org' ) : '#org';
		$lb_id    = $base_url ? ( $base_url . '#local' ) : '#local';

		$enable_reviews = '1' === get_option( 'kpsp_enable_reviews', '0' );
		$reviews_data   = $enable_reviews ? kpsp_fetch_google_reviews() : array( 'reviews' => array(), 'aggregate' => array() );

		$org_node = array(
			'@type' => 'Organization',
			'@id'   => $org_id,
			'name'  => $org_name,
		);

		if ( $org_url ) {
			$org_node['url'] = $org_url;
		}

		$logo = trim( (string) get_option( 'kpsp_org_logo' ) );
		if ( '' !== $logo ) {
			$org_node['logo']  = $logo;
			$org_node['image'] = $logo;
		}

		if ( ! empty( $social ) ) {
			$org_node['sameAs'] = $social;
		}

		$phone = trim( (string) get_option( 'kpsp_org_phone' ) );
		if ( '' !== $phone ) {
			$org_node['contactPoint'] = array(
				'@type'             => 'ContactPoint',
				'telephone'         => $phone,
				'contactType'       => get_option( 'kpsp_org_contact_type', 'Customer Support' ),
				'areaServed'        => 'GB',
				'availableLanguage' => get_option( 'kpsp_org_language', 'en' ),
			);
		}

		if ( $enable_reviews && ! empty( $reviews_data['aggregate'] ) ) {
			$org_node['aggregateRating'] = $reviews_data['aggregate'];
		}
		if ( $enable_reviews && ! empty( $reviews_data['reviews'] ) ) {
			$org_node['review'] = $reviews_data['reviews'];
		}

		$local_node = array(
			'@type'    => $business_type,
			'@id'      => $lb_id,
			'name'     => $org_name,
			'branchOf' => array( '@id' => $org_id ),
			'address'  => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $primary_loc['streetAddress'],
				'addressLocality' => $primary_loc['addressLocality'],
				'postalCode'      => $primary_loc['postalCode'],
				'addressCountry'  => strtoupper( $primary_loc['addressCountry'] ? $primary_loc['addressCountry'] : 'GB' ),
			),
		);

		if ( $org_url ) {
			$local_node['url'] = $org_url;
		}
		if ( '' !== $logo ) {
			$local_node['logo']  = $logo;
			$local_node['image'] = $logo;
		}
		if ( ! empty( $social ) ) {
			$local_node['sameAs'] = $social;
		}
		if ( '' !== $phone ) {
			$local_node['telephone'] = $phone;
		}

		if ( count( $locations ) > 1 ) {
			$parts = array();

			foreach ( array_slice( $locations, 1 ) as $loc ) {
				$parts[] = array(
					'@type'   => 'Place',
					'name'    => $org_name,
					'address' => array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => $loc['streetAddress'],
						'addressLocality' => $loc['addressLocality'],
						'postalCode'      => $loc['postalCode'],
						'addressCountry'  => strtoupper( $loc['addressCountry'] ? $loc['addressCountry'] : 'GB' ),
					),
				);
			}

			$local_node['hasPart'] = $parts;
		}

		if ( ! empty( $opening_hours_schema ) ) {
			$local_node['openingHoursSpecification'] = $opening_hours_schema;
		}
		if ( ! empty( $special_hours_schema ) ) {
			$local_node['specialOpeningHoursSpecification'] = $special_hours_schema;
		}
		if ( ! empty( $services_offers ) ) {
			$local_node['makesOffer'] = $services_offers;
		}

		$graph = array( $org_node, $local_node );

		$faq_items = get_option( 'kpsp_faq_items', array() );
		$faq_urls  = get_option( 'kpsp_faq_urls', '' );
		if ( kpsp_url_matches_list( $faq_urls ) ) {
			$faq_node = kpsp_build_faqpage_schema( $faq_items, $org_url );
			if ( $faq_node ) {
				$graph[] = $faq_node;
			}
		}

		$products_urls = get_option( 'kpsp_products_urls', '' );
		if ( kpsp_url_matches_list( $products_urls ) ) {
			$products_rows = get_option( 'kpsp_products_rows', array() );
			$product_nodes = kpsp_products_rows_to_graph_nodes( $products_rows, $org_id, $org_name, $org_url );
			foreach ( $product_nodes as $n ) {
				$graph[] = $n;
			}
		}

		$courses_urls = get_option( 'kpsp_courses_urls', '' );
		if ( kpsp_url_matches_list( $courses_urls ) ) {
			$courses_rows = get_option( 'kpsp_courses_rows', array() );
			$course_nodes = kpsp_courses_rows_to_graph_nodes( $courses_rows, $org_id, $org_url );
			foreach ( $course_nodes as $n ) {
				$graph[] = $n;
			}
		}

		$graph = apply_filters(
			'kpsp_schema_graph',
			$graph,
			array(
				'org_id'        => $org_id,
				'local_id'      => $lb_id,
				'org_name'      => $org_name,
				'org_url'       => $org_url,
				'business_type' => $business_type,
				'social'        => $social,
				'phone'         => $phone,
				'logo'          => $logo,
				'locations'     => $locations,
			)
		);

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . '</script>';
	}
);

/** =========================================================
 * Google Reviews fetch
 * ========================================================= */
function kpsp_fetch_google_reviews() {
	if ( class_exists( 'KPSP_Review_Integrations' ) ) {
		return KPSP_Review_Integrations::get_google_schema_payload();
	}

	return array(
		'reviews'   => array(),
		'aggregate' => array(),
	);
}

