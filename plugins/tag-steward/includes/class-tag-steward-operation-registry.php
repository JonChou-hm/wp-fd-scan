<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical metadata for the operations implemented by this plugin.
 *
 * This registry describes capabilities only. It never grants a capability,
 * changes content or bypasses the guarded mutation engine.
 */
final class Tag_Steward_Operation_Registry {

	/**
	 * Return the registered operation definitions.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all() {
		$definitions = array(
			'add' => array(
				'label'                  => __( 'Add destination tag to scoped content', 'tag-steward' ),
				'requires_single_source' => false,
				'requires_destination'   => true,
				'destination_is_source'  => false,
				'supports_term_rename'   => false,
				'requires_new_name'      => false,
				'assignment_mode'        => 'add',
			),
			'remove' => array(
				'label'                  => __( 'Remove selected tag(s)', 'tag-steward' ),
				'requires_single_source' => false,
				'requires_destination'   => false,
				'destination_is_source'  => false,
				'supports_term_rename'   => false,
				'requires_new_name'      => false,
				'assignment_mode'        => 'remove',
			),
			'rename' => array(
				'label'                  => __( 'Rename selected tag', 'tag-steward' ),
				'requires_single_source' => true,
				'requires_destination'   => false,
				'destination_is_source'  => true,
				'supports_term_rename'   => true,
				'requires_new_name'      => true,
				'assignment_mode'        => 'rename',
			),
		);

		return self::normalise( $definitions );
	}

	/**
	 * @param string $operation Operation key.
	 * @return array<string,mixed>|null
	 */
	public static function get( $operation ) {
		$definitions = self::all();
		return isset( $definitions[ $operation ] ) ? $definitions[ $operation ] : null;
	}

	private static function normalise( array $definitions ) {
		$normalised = array();
		foreach ( $definitions as $key => $definition ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! is_array( $definition ) || empty( $definition['label'] ) ) {
				continue;
			}
			$assignment_mode = isset( $definition['assignment_mode'] ) ? sanitize_key( $definition['assignment_mode'] ) : '';
			if ( ! in_array( $assignment_mode, array( 'add', 'remove', 'rename' ), true ) ) {
				continue;
			}
			$normalised[ $key ] = array(
				'label'                                => sanitize_text_field( $definition['label'] ),
				'requires_single_source'               => ! empty( $definition['requires_single_source'] ),
				'requires_destination'                 => ! empty( $definition['requires_destination'] ),
				'destination_is_source'                => ! empty( $definition['destination_is_source'] ),
				'supports_term_rename'                 => ! empty( $definition['supports_term_rename'] ),
				'requires_new_name'                    => ! empty( $definition['requires_new_name'] ),
				'assignment_mode'                      => $assignment_mode,
			);
		}
		return $normalised;
	}
}
