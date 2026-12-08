<?php
/**
 * Validation Helper Functions
 *
 * Helper functions for validating block data and schemas.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate block name format.
 *
 * @param string $name Block name (namespace/slug).
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_block_name( $name ) {
	if ( empty( $name ) || ! is_string( $name ) ) {
		return false;
	}

	// Block name should be namespace/slug format.
	if ( false === strpos( $name, '/' ) ) {
		return false;
	}

	$parts = explode( '/', $name );

	if ( count( $parts ) !== 2 ) {
		return false;
	}

	list( $namespace, $slug ) = $parts;

	return wpbs_validate_namespace( $namespace ) && wpbs_validate_slug( $slug );
}

/**
 * Validate namespace format.
 *
 * @param string $block_namespace Namespace to validate.
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_namespace( $block_namespace ) {
	if ( empty( $block_namespace ) || ! is_string( $block_namespace ) ) {
		return false;
	}

	// Namespace should be lowercase letters, numbers, and hyphens only.
	// Must start with a letter.
	return (bool) preg_match( '/^[a-z][a-z0-9-]*$/', $block_namespace );
}

/**
 * Validate slug format.
 *
 * @param string $slug Slug to validate.
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_slug( $slug ) {
	if ( empty( $slug ) || ! is_string( $slug ) ) {
		return false;
	}

	// Slug should be lowercase letters, numbers, and hyphens only.
	// Must start with a letter.
	return (bool) preg_match( '/^[a-z][a-z0-9-]*$/', $slug );
}

/**
 * Validate attributes array.
 *
 * @param array $attributes Attributes to validate.
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_attributes( $attributes ) {
	if ( ! is_array( $attributes ) ) {
		return false;
	}

	foreach ( $attributes as $key => $attr ) {
		// Validate attribute key.
		if ( ! wpbs_validate_attribute_key( $key ) ) {
			return false;
		}

		// Validate attribute structure.
		if ( ! is_array( $attr ) || empty( $attr['type'] ) ) {
			return false;
		}

		// Validate attribute type.
		if ( ! wpbs_validate_attribute_type( $attr['type'] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Validate attribute key format.
 *
 * @param string $key Attribute key to validate.
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_attribute_key( $key ) {
	if ( empty( $key ) || ! is_string( $key ) ) {
		return false;
	}

	// Attribute key should be camelCase or snake_case.
	return (bool) preg_match( '/^[a-z][a-zA-Z0-9_]*$/', $key );
}

/**
 * Validate attribute type.
 *
 * @param string $type Attribute type to validate.
 * @return bool True if valid, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_attribute_type( $type ) {
	$valid_types = array(
		'string',
		'number',
		'integer',
		'boolean',
		'array',
		'object',
		'null',
	);

	return in_array( $type, $valid_types, true );
}

/**
 * Validate JSON string.
 *
 * @param string $json_string JSON string to validate.
 * @return bool True if valid JSON, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_is_valid_json( $json_string ) {
	if ( ! is_string( $json_string ) ) {
		return false;
	}

	\json_decode( $json_string );

	return json_last_error() === JSON_ERROR_NONE;
}

/**
 * Validate color value.
 *
 * @param string $color Color value to validate.
 * @return bool True if valid color, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_color( $color ) {
	if ( ! is_string( $color ) ) {
		return false;
	}

	// Hex color (3 or 6 digits).
	if ( preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color ) ) {
		return true;
	}

	// RGB/RGBA color.
	if ( preg_match( '/^rgba?\([\d\s,%.]+\)$/', $color ) ) {
		return true;
	}

	// Named colors.
	$named_colors = array(
		'transparent',
		'white',
		'black',
		'red',
		'green',
		'blue',
		'yellow',
		'orange',
		'purple',
		'pink',
		'gray',
		'grey',
	);

	return in_array( strtolower( $color ), $named_colors, true );
}

/**
 * Validate URL.
 *
 * @param string $url URL to validate.
 * @return bool True if valid URL, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_url( $url ) {
	return (bool) filter_var( $url, FILTER_VALIDATE_URL );
}

/**
 * Validate email address.
 *
 * @param string $email Email to validate.
 * @return bool True if valid email, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}

/**
 * Validate category.
 *
 * @param string $category Category to validate.
 * @return bool True if valid category, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_category( $category ) {
	$valid_categories = array(
		'text',
		'media',
		'design',
		'widgets',
		'theme',
		'embed',
	);

	return in_array( $category, $valid_categories, true );
}

/**
 * Validate icon name.
 *
 * @param string $icon Icon name to validate.
 * @return bool True if valid icon name, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_icon( $icon ) {
	if ( empty( $icon ) || ! is_string( $icon ) ) {
		return false;
	}

	// Allow dashicon names, svg strings, or icon objects.
	// For simplicity, just check if it's a non-empty string.
	return ! empty( trim( $icon ) );
}

/**
 * Validate keywords array.
 *
 * @param array $keywords Keywords to validate.
 * @return bool True if valid keywords, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_keywords( $keywords ) {
	if ( ! is_array( $keywords ) ) {
		return false;
	}

	// Maximum 3 keywords.
	if ( count( $keywords ) > 3 ) {
		return false;
	}

	foreach ( $keywords as $keyword ) {
		if ( ! is_string( $keyword ) || empty( trim( $keyword ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Validate control type.
 *
 * @param string $control Control type to validate.
 * @return bool True if valid control type, false otherwise.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_control_type( $control ) {
	$valid_controls = array(
		'text',
		'textarea',
		'number',
		'select',
		'checkbox',
		'toggle',
		'color',
		'image',
		'date',
		'time',
		'datetime',
	);

	return in_array( $control, $valid_controls, true );
}

/**
 * Sanitize and validate block schema.
 *
 * @param array $schema Block schema to validate.
 * @return array Array with 'valid' boolean and 'errors' array.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_validate_block_schema( $schema ) {
	$errors = array();

	// Validate block section.
	if ( empty( $schema['block'] ) ) {
		$errors['block'] = __( 'Block configuration is required.', 'wpbits-block-studio' );
	} else {
		if ( empty( $schema['block']['namespace'] ) ) {
			$errors['namespace'] = __( 'Namespace is required.', 'wpbits-block-studio' );
		} elseif ( ! wpbs_validate_namespace( $schema['block']['namespace'] ) ) {
			$errors['namespace'] = __( 'Invalid namespace format.', 'wpbits-block-studio' );
		}

		if ( empty( $schema['block']['slug'] ) ) {
			$errors['slug'] = __( 'Slug is required.', 'wpbits-block-studio' );
		} elseif ( ! wpbs_validate_slug( $schema['block']['slug'] ) ) {
			$errors['slug'] = __( 'Invalid slug format.', 'wpbits-block-studio' );
		}

		if ( empty( $schema['block']['title'] ) ) {
			$errors['title'] = __( 'Title is required.', 'wpbits-block-studio' );
		}

		if ( ! empty( $schema['block']['category'] ) && ! wpbs_validate_category( $schema['block']['category'] ) ) {
			$errors['category'] = __( 'Invalid category.', 'wpbits-block-studio' );
		}

		if ( ! empty( $schema['block']['keywords'] ) && ! wpbs_validate_keywords( $schema['block']['keywords'] ) ) {
			$errors['keywords'] = __( 'Invalid keywords (max 3, must be strings).', 'wpbits-block-studio' );
		}
	}

	// Validate attributes.
	if ( ! empty( $schema['attributes'] ) && ! wpbs_validate_attributes( $schema['attributes'] ) ) {
		$errors['attributes'] = __( 'Invalid attributes format.', 'wpbits-block-studio' );
	}

	return array(
		'valid'  => empty( $errors ),
		'errors' => $errors,
	);
}
