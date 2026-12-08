<?php
/**
 * Plugin Name:       Keytomic
 * Description:       Receives Keytomic blog drafts via API and saves them into WordPress.
 * Version:           0.1.9
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Keytomic
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keytomic
 *
 * @package KeytomicPublisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KEYTOMIC_PUBLISHER_VERSION', '0.1.9' );
define( 'KEYTOMIC_PUBLISHER_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYTOMIC_PUBLISHER_PATH . 'includes/class-keytomic-settings.php';
require_once KEYTOMIC_PUBLISHER_PATH . 'includes/class-keytomic-rest.php';
require_once KEYTOMIC_PUBLISHER_PATH . 'includes/class-keytomic-head-tags.php';

function keytomic_publisher_is_single_post_view(): bool {
	return is_singular( 'post' );
}

/**
 * An imported post keeps the meta description that an SEO plugin already writes for it, so the page never has two.
 * The plugin saves Keytomic's description in that SEO plugin's own field.
 */
function keytomic_publisher_seo_plugin_owns_description( int $post_id ): bool {
	return Keytomic_Publisher_Head_Tags::has_seo_plugin() && '1' === get_post_meta( $post_id, 'keytomic_imported', true );
}

function keytomic_publisher_output_meta_description(): void {
	if ( ! keytomic_publisher_is_single_post_view() ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( ! $post_id || keytomic_publisher_seo_plugin_owns_description( $post_id ) ) {
		return;
	}
	// On a post that Keytomic 0.1.8 or later published, the head tags print the description or give it to the SEO plugin.
	if ( '1' === get_post_meta( $post_id, Keytomic_Publisher_Head_Tags::OWNER_META_KEY, true ) ) {
		return;
	}

	$description = get_post_meta( $post_id, Keytomic_Publisher_Head_Tags::DESCRIPTION_META_KEY, true );
	if ( ! is_string( $description ) || '' === trim( $description ) ) {
		return;
	}

	echo '<meta name="description" content="' . esc_attr( $description ) . "\" />\n";
}

/**
 * The JSON-LD that Keytomic prints on the current page: the saved schema of a single post that Keytomic published.
 * Null when Keytomic prints no schema, so an SEO plugin keeps its own. The answer is the same for the whole request.
 */
function keytomic_publisher_current_schema_jsonld(): ?string {
	static $resolved = false;
	static $schema   = null;
	// Before the main query is parsed, no page is known yet, so nothing is kept for later calls.
	if ( ! did_action( 'wp' ) ) {
		return null;
	}
	if ( $resolved ) {
		return $schema;
	}
	$resolved = true;

	if ( ! keytomic_publisher_is_single_post_view() ) {
		return null;
	}

	$post_id = get_queried_object_id();
	if ( ! $post_id ) {
		return null;
	}

	$stored_schema = get_post_meta( $post_id, 'keytomic_schema_jsonld', true );
	if ( ! is_string( $stored_schema ) || '' === trim( $stored_schema ) ) {
		return null;
	}

	$decoded_schema = json_decode( $stored_schema, true );
	if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded_schema ) ) {
		return null;
	}

	$encoded_schema = wp_json_encode(
		$decoded_schema,
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	if ( ! is_string( $encoded_schema ) || '' === $encoded_schema ) {
		return null;
	}

	$schema = $encoded_schema;
	return $schema;
}

/** True when Keytomic prints the schema of the current page, so an SEO plugin must not print its own. */
function keytomic_publisher_owns_schema(): bool {
	return null !== keytomic_publisher_current_schema_jsonld();
}

function keytomic_publisher_output_schema_jsonld(): void {
	$schema = keytomic_publisher_current_schema_jsonld();
	if ( null === $schema ) {
		return;
	}

	echo '<script type="application/ld+json">' . $schema . "</script>\n";
}

/*
 * On a post where Keytomic prints the schema, each SEO plugin prints none, so the page has one schema. On any other
 * page, and in the admin, each filter returns its input unchanged. SEOPress has no hook for this.
 */
add_filter(
	'wpseo_json_ld_output',
	static function ( $data ) {
		return keytomic_publisher_owns_schema() ? false : $data;
	},
	PHP_INT_MAX
);
add_filter(
	'rank_math/json_ld',
	static function ( $data ) {
		return keytomic_publisher_owns_schema() ? array() : $data;
	},
	PHP_INT_MAX
);
add_filter(
	'aioseo_schema_disable',
	static function ( $disabled ) {
		return keytomic_publisher_owns_schema() ? true : $disabled;
	},
	PHP_INT_MAX
);
add_filter(
	'the_seo_framework_meta_generator_pools',
	static function ( $pools ) {
		if ( ! keytomic_publisher_owns_schema() || ! is_array( $pools ) ) {
			return $pools;
		}
		return array_values( array_diff( $pools, array( 'Schema' ) ) );
	},
	PHP_INT_MAX
);

function keytomic_publisher_bootstrap() {
	$settings = new Keytomic_Publisher_Settings();
	$rest      = new Keytomic_Publisher_Rest( $settings );

	$settings->register();
	$rest->register();
	Keytomic_Publisher_Head_Tags::register();
}
add_action( 'plugins_loaded', 'keytomic_publisher_bootstrap' );
add_action( 'wp_head', 'keytomic_publisher_output_meta_description', 5 );
add_action( 'wp_head', 'keytomic_publisher_output_schema_jsonld', 20 );

register_activation_hook(
	__FILE__,
	static function () {
		Keytomic_Publisher_Settings::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		Keytomic_Publisher_Settings::deactivate();
	}
);
