<?php
/**
 * Hooks that are registered without reading the class that answers them.
 *
 * A class whose work is all at the checkout still has to put its hooks in the table on every single
 * request, and `array( $this, 'method' )` means building it - which means reading it. For the three
 * biggest of those, 90 KB of PHP was being read on the shop's front page, on every article and on
 * every product, to be ready for a checkout nobody was on.
 *
 * A class using this trait says which class it answers for and lists its hooks. The list is what
 * every request reads; the class behind it is built the first time one of those hooks actually
 * fires. The callback stays an ordinary array callable, so it can be found and removed like any
 * other - a closure could not be.
 *
 * None of the hooks involved takes a parameter by reference, which a forwarded call could not carry;
 * a test holds that, together with the hook table itself.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

trait DefersHooks {

	/** The one instance, made when the first hook fires. */
	private static ?object $answering = null;

	/**
	 * Put the list in the hook table. add_filter() is what add_action() is underneath, so one call
	 * serves both: an action is a filter whose answer nobody reads.
	 */
	public static function register(): void {
		foreach ( static::hooks() as $hook ) {
			add_filter( (string) $hook[0], array( static::class, (string) $hook[1] ), (int) ( $hook[2] ?? 10 ), (int) ( $hook[3] ?? 1 ) );
		}
	}

	/**
	 * The methods that have nothing to do outside a checkout.
	 *
	 * Some of these hooks - the scripts, the body classes, wp itself - fire on every page of the shop,
	 * and the method behind each of them begins by asking whether this is a checkout and leaving if it
	 * is not. Named here, that question is asked before the class is read rather than inside it, which
	 * is the whole point. The hook is still registered, so nothing about the hook table changes.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array();
	}

	/**
	 * A hook fired: now the class is read, built once, and asked.
	 *
	 * @param array<int,mixed> $arguments
	 * @return mixed
	 */
	public static function __callStatic( string $method, array $arguments ) {
		if ( in_array( $method, static::only_on_checkout(), true ) && ! \BulCommerce\Shipping\Checkout\OnCheckout::now() ) {
			// A filter must hand back what it was given; an action's answer nobody reads.
			return $arguments[0] ?? null;
		}
		$class = static::target();
		if ( ! self::$answering instanceof $class ) {
			self::$answering = new $class();
		}
		return self::$answering->{$method}( ...$arguments );
	}
}
