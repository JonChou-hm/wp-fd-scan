<?php
/**
 * Registry of dynamic tags.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic;

use Hosturia\Builder\Contracts\DynamicTagInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The built-in tags are registered by Dynamic\Tags\*; add-ons can add
 * their own. Example:
 * add_action( 'hosturia_builder/dynamic_tags/register', fn( $tags ) => $tags->add( $tag ) );
 *
 * Built only when a document uses dynamic values or the editor opens.
 */
final class DynamicTagRegistry {

	private const ID_PATTERN = '/^[a-z][a-z0-9_]{1,40}$/';

	private const TYPES = array(
		DynamicTagInterface::TYPE_TEXT,
		DynamicTagInterface::TYPE_HTML,
		DynamicTagInterface::TYPE_URL,
		DynamicTagInterface::TYPE_IMAGE,
		DynamicTagInterface::TYPE_NUMBER,
	);

	/**
	 * Tags keyed by id.
	 *
	 * @var array<string, DynamicTagInterface>|null
	 */
	private ?array $tags = null;

	/**
	 * Add a tag. Invalid ids or types are ignored.
	 *
	 * @param DynamicTagInterface $tag Tag.
	 */
	public function add( DynamicTagInterface $tag ): void {
		if ( 1 === preg_match( self::ID_PATTERN, $tag->id() ) && in_array( $tag->type(), self::TYPES, true ) ) {
			$this->tags[ $tag->id() ] = $tag;
		}
	}

	/**
	 * A tag by id, or null (for example when the add-on that made it is off).
	 *
	 * @param string $id Tag id.
	 */
	public function get( string $id ): ?DynamicTagInterface {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * All tags.
	 *
	 * @return array<string, DynamicTagInterface>
	 */
	public function all(): array {
		if ( null === $this->tags ) {
			$this->tags = array();

			/**
			 * Register dynamic tags.
			 *
			 * @param DynamicTagRegistry $registry The registry.
			 */
			do_action( 'hosturia_builder/dynamic_tags/register', $this );
		}

		return $this->tags;
	}

	/**
	 * Tags and group labels for the editor.
	 *
	 * @return array{tags: array<int, array<string, mixed>>, groups: array<string, string>}
	 */
	public function to_array(): array {
		return array(
			'tags'   => array_values( array_map( static fn( DynamicTagInterface $tag ): array => $tag->to_array(), $this->all() ) ),
			'groups' => self::group_labels(),
		);
	}

	/**
	 * Translated group names.
	 *
	 * @return array<string, string>
	 */
	public static function group_labels(): array {
		return array(
			'site'        => __( 'Site', 'hosturia-builder' ),
			'post'        => __( 'Post', 'hosturia-builder' ),
			'archive'     => __( 'Archive', 'hosturia-builder' ),
			'author'      => __( 'Author', 'hosturia-builder' ),
			'user'        => __( 'Current user', 'hosturia-builder' ),
			'search'      => __( 'Search', 'hosturia-builder' ),
			'fields'      => __( 'Custom fields', 'hosturia-builder' ),
			'woocommerce' => __( 'WooCommerce', 'hosturia-builder' ),
		);
	}
}
