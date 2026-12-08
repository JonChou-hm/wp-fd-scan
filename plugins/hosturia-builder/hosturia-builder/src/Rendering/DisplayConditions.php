<?php
/**
 * Element display conditions ("Show only if…").
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Contracts\WidgetInterface;
use Hosturia\Builder\Dynamic\DynamicSettings;

/**
 * One place for the rules of an element's Advanced > Display conditions:
 * the renderer uses them to print or skip an element, and the public routes
 * (form, Load more) use them so a request cannot reach an element the
 * visitor is not allowed to see.
 */
final class DisplayConditions {

	public const RULE = '_condition';

	/**
	 * Whether an element's display condition lets it show for this request.
	 *
	 * Field rules resolve the dynamic tag bound to "Field to check" in the
	 * current context (post, loop item, archive), like any dynamic value.
	 *
	 * @param WidgetInterface      $widget   Widget.
	 * @param array<string, mixed> $settings Node settings.
	 * @param \Closure|null        $dynamic  Returns the TagResolver (null: no dynamic tags).
	 */
	public static function allows( WidgetInterface $widget, array $settings, ?\Closure $dynamic ): bool {
		$rule = (string) ( $settings[ self::RULE ] ?? '' );

		switch ( $rule ) {
			case 'logged_in':
				return is_user_logged_in();
			case 'logged_out':
				return ! is_user_logged_in();
			case 'has_value':
			case 'empty':
				$value = (string) ( $settings['_condition_value'] ?? '' );
				if ( ! empty( $settings[ DynamicSettings::KEY ]['_condition_value'] ) && null !== $dynamic ) {
					// Only the field itself counts: no before/after or fallback text.
					$entry = array_intersect_key( (array) $settings[ DynamicSettings::KEY ]['_condition_value'], array_flip( array( 'tag', 'options' ) ) );
					$only  = array( DynamicSettings::KEY => array( '_condition_value' => $entry ) );
					$value = (string) ( $dynamic()->apply( $widget->get_controls(), $only + array( '_condition_value' => '' ) )['_condition_value'] ?? '' );
				}
				$filled = '' !== trim( wp_strip_all_tags( $value ) );

				return 'has_value' === $rule ? $filled : ! $filled;
			default:
				return true;
		}
	}

	/**
	 * Whether an element has a display condition (its output then depends on
	 * the request, so it must not be cached publicly).
	 *
	 * @param array<string, mixed> $settings Node settings.
	 */
	public static function has_rule( array $settings ): bool {
		return '' !== (string) ( $settings[ self::RULE ] ?? '' );
	}
}
