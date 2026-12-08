<?php
/**
 * Advanced Custom Fields tags.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic\Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Tags for fields made with Advanced Custom Fields (free or PRO).
 */
final class AcfTags extends FieldTags {

	// Layout and nested field types have no single value to show.
	private const SKIPPED = array( 'tab', 'message', 'accordion', 'group', 'repeater', 'flexible_content', 'clone' );

	/**
	 * {@inheritDoc}
	 */
	protected function available(): bool {
		return function_exists( 'get_field' ) && function_exists( 'acf_get_field_groups' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function prefix(): string {
		return 'acf';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function plugin_name(): string {
		return 'ACF';
	}

	/**
	 * {@inheritDoc}
	 *
	 * ACF PRO options pages add an "Options" source.
	 */
	protected function sources(): array {
		$sources = parent::sources();
		if ( function_exists( 'acf_get_options_pages' ) && acf_get_options_pages() ) {
			$sources['option'] = __( 'Options page', 'hosturia-builder' );
		}

		return $sources;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function fields(): array {
		$fields = array();
		foreach ( (array) acf_get_field_groups() as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( '' !== (string) ( $field['name'] ?? '' ) && ! in_array( $field['type'] ?? '', self::SKIPPED, true ) ) {
					$fields[ (string) $field['name'] ] = $group['title'] . ': ' . $field['label'];
				}
			}
		}

		return $fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $field  Field name.
	 * @param string $source Source.
	 * @param int    $object_id Object id.
	 */
	protected function raw( string $field, string $source, int $object_id ): mixed {
		$target = match ( $source ) {
			'term'   => 'term_' . $object_id,
			'author' => 'user_' . $object_id,
			'option' => 'option',
			default  => $object_id,
		};

		return get_field( $field, $target );
	}
}
