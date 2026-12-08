<?php
/**
 * Meta Box tags.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic\Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Tags for fields made with Meta Box (metabox.io).
 */
final class MetaBoxTags extends FieldTags {

	// Layout field types have no value.
	private const SKIPPED = array( 'heading', 'divider', 'custom_html', 'button', 'tab', 'group' );

	/**
	 * {@inheritDoc}
	 */
	protected function available(): bool {
		return function_exists( 'rwmb_get_value' ) && function_exists( 'rwmb_get_registry' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function prefix(): string {
		return 'mb';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function plugin_name(): string {
		return 'Meta Box';
	}

	/**
	 * {@inheritDoc}
	 *
	 * Fields of posts, terms and users, labeled with what they belong to.
	 */
	protected function fields(): array {
		$fields   = array();
		$registry = rwmb_get_registry( 'field' );

		foreach ( array( 'post', 'term', 'user' ) as $object_type ) {
			foreach ( (array) $registry->get_by_object_type( $object_type ) as $owner => $list ) {
				foreach ( (array) $list as $id => $field ) {
					if ( ! in_array( $field['type'] ?? '', self::SKIPPED, true ) && ! isset( $fields[ (string) $id ] ) ) {
						$fields[ (string) $id ] = $owner . ': ' . ( '' !== (string) ( $field['name'] ?? '' ) ? $field['name'] : $id );
					}
				}
			}
		}

		return $fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $field  Field id.
	 * @param string $source Source.
	 * @param int    $object_id Object id.
	 */
	protected function raw( string $field, string $source, int $object_id ): mixed {
		$type = match ( $source ) {
			'term'   => 'term',
			'author' => 'user',
			default  => 'post',
		};

		return rwmb_get_value( $field, array( 'object_type' => $type ), $object_id );
	}
}
