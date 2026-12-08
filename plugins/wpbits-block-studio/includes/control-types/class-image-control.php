<?php
/**
 * Image Control Type
 *
 * Handles image upload control for block attributes.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio\Control_Types;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image Control Type Class
 *
 * Handles image upload control for block attributes.
 */
class Image_Control extends Base_Control {

	/**
	 * Helper function for MIME mapping.
	 *
	 * @param array $extensions Array of file extensions.
	 * @return array Array of MIME types.
	 */
	public function map_extensions_to_mimes( array $extensions ): array {
		$map   = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'svg'  => 'image/svg+xml',
			'bmp'  => 'image/bmp',
			'ico'  => 'image/x-icon',
		);
		$mimes = array();
		foreach ( $extensions as $ext ) {
			$ext = strtolower( trim( $ext ) );
			if ( isset( $map[ $ext ] ) ) {
				$mimes[] = "'{$map[$ext]}'";
			}
		}
		return array_unique( $mimes );
	}

	/**
	 * Render the image control.
	 *
	 * @return string Rendered control HTML.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = $attr['label'] ?? $key;
		$is_required = ! empty( $attr['required'] );

		$error_check = '';

		$control_code  = "el('div', { className: 'wpbs-image-control' },\n";
		$control_code .= "\tel('label', { className: 'components-base-control__label' }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";
		$control_code .= "\tel(wp.blockEditor.MediaUploadCheck, {},\n";
		$control_code .= "\t\tel(wp.blockEditor.MediaUpload, {\n";

		// Determine return format.
		$return_format = $attr['returnFormat'] ?? 'url';

		// Build allowed MIME types.
		$extensions    = ! empty( $attr['allowedTypes'] ) ? explode( ',', $attr['allowedTypes'] ) : array();
		$valid_mimes   = $this->map_extensions_to_mimes( $extensions );
		$allowed_types = ! empty( $valid_mimes ) ? '[' . implode( ', ', $valid_mimes ) . ']' : "['image']";

		// Build MIME validation JS.
		$mime_validation = '';
		if ( ! empty( $valid_mimes ) ) {
			$mime_validation = "if (media.mime && !{$allowed_types}.includes(media.mime)) { alert(__('Invalid file type. Please select: " . esc_js( implode( ', ', $extensions ) ) . "', '{$namespace}')); return; } ";
		}

		// Build onSelect handler.
		$on_select_map = array(
			'array' => "setAttributes({ {$key}: { id: media.id, url: media.url, alt: media.alt, title: media.title, width: media.width, height: media.height, sizes: media.sizes || {} } })",
			'url'   => "setAttributes({ {$key}: media.url })",
		);
		$on_select     = $on_select_map[ $return_format ] ?? $on_select_map['url'];
		$control_code .= "\t\t\tonSelect: (media) => { {$mime_validation}{$on_select}; },\n";
		$control_code .= "\t\t\tallowedTypes: {$allowed_types},\n";
		$control_code .= "\t\t\tvalue: attributes.{$key},\n";
		$control_code .= "\t\t\trender: ({ open }) => (\n";
		$control_code .= "\t\t\t\tel('div', {},\n";

		// Image preview.
		if ( 'array' === $return_format ) {
			$control_code .= "\t\t\t\t\tattributes.{$key}?.url ? el('img', { src: attributes.{$key}.url, alt: attributes.{$key}.alt || '', style: { maxWidth: '100%', marginBottom: '10px' } }) : null,\n";
		} else {
			$control_code .= "\t\t\t\t\tattributes.{$key} ? el('img', { src: attributes.{$key}, style: { maxWidth: '100%', marginBottom: '10px' } }) : null,\n";
		}

		$control_code .= "\t\t\t\t\tel('div', { style: { display: 'flex', gap: '8px' } },\n";

		// Buttons.
		$has_image = match ( $return_format ) {
			'array' => "attributes.{$key}?.url",
			default => "attributes.{$key}",
		};
		$clear_value = match ( $return_format ) {
			'array' => 'null',
			default => "''",
		};

		$control_code .= "\t\t\t\t\t\tel(Button, { onClick: open, variant: 'secondary' }, {$has_image} ? __('Replace Image', '{$namespace}') : __('Select Image', '{$namespace}')),\n";
		$control_code .= "\t\t\t\t\t\t{$has_image} ? el(Button, { onClick: () => setAttributes({ {$key}: {$clear_value} }), isDestructive: true }, __('Remove', '{$namespace}')) : null\n";
		$control_code .= "\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t)\n";
		$control_code .= "\t\t\t)\n";
		$control_code .= "\t\t\t})\n";
		$control_code .= "\t\t)";

		if ( $is_required ) {
			$required_condition = match ( $return_format ) {
				'array' => "!attributes.{$key}?.url",
				default => "!attributes.{$key}",
			};
			$control_code .= "\n\t\t{$required_condition} ? el('span', { style: { color: '#cc1818', fontSize: '12px', marginTop: '8px', display: 'block' } }, __('This field is required', '{$namespace}')) : null";
		}
		$control_code .= "\n\t)";

		return $control_code;
	}
}
