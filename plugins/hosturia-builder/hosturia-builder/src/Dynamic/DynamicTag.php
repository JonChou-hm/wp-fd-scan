<?php
/**
 * A dynamic tag built from a closure.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic;

use Hosturia\Builder\Contracts\DynamicTagInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Most tags are one line of WordPress code, so add-ons can register them
 * without a class each:
 *
 *   $tags->add( new DynamicTag( 'post_title', 'post', __( 'Post title', 'x' ), 'text', fn() => get_the_title() ) );
 */
final class DynamicTag implements DynamicTagInterface {

	/**
	 * Constructor.
	 *
	 * @param string                           $id       Tag id.
	 * @param string                           $group    Group id.
	 * @param string                           $label    Translated label.
	 * @param string                           $type     Value type (DynamicTagInterface::TYPE_*).
	 * @param \Closure                         $resolver fn( array $options ): mixed.
	 * @param array<int, array<string, mixed>> $options  Option field definitions.
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $group,
		private readonly string $label,
		private readonly string $type,
		private readonly \Closure $resolver,
		private readonly array $options = array()
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return $this->group;
	}

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * {@inheritDoc}
	 */
	public function options(): array {
		return $this->options;
	}

	/**
	 * Resolve with defaults filled in for missing options.
	 *
	 * @param array<string, string> $options Option values.
	 * @return mixed
	 */
	public function resolve( array $options ): mixed {
		foreach ( $this->options as $option ) {
			if ( ! isset( $options[ $option['id'] ] ) || '' === $options[ $option['id'] ] ) {
				$options[ $option['id'] ] = (string) ( $option['default'] ?? '' );
			}
		}

		return ( $this->resolver )( $options );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_array(): array {
		return array(
			'id'      => $this->id,
			'group'   => $this->group,
			'label'   => $this->label,
			'type'    => $this->type,
			'options' => $this->options,
		);
	}
}
