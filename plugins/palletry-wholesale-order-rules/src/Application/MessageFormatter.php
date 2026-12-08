<?php
/**
 * Turns violations into customer messages.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Violation;

/**
 * Fills message templates. Templates and money formatting are injected, so this class stays pure.
 */
final class MessageFormatter {

	/**
	 * Templates keyed by violation code. Placeholders: {required}, {current}, {missing}.
	 *
	 * @var array<string, string>
	 */
	private $templates;

	/**
	 * Money formatter.
	 *
	 * @var callable
	 */
	private $format_money;

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $templates    Templates keyed by violation code.
	 * @param callable              $format_money Formats an amount as plain text.
	 */
	public function __construct( array $templates, callable $format_money ) {
		$this->templates    = $templates;
		$this->format_money = $format_money;
	}

	/**
	 * Customer message for a violation.
	 *
	 * @param Violation $violation Violation.
	 * @return string
	 */
	public function format( Violation $violation ): string {
		$template = $this->templates[ $violation->code() ] ?? '';

		if ( Violation::MIN_AMOUNT === $violation->code() ) {
			$required = ( $this->format_money )( $violation->required() );
			$current  = ( $this->format_money )( $violation->current() );
			$missing  = ( $this->format_money )( $violation->required() - $violation->current() );
		} else {
			$required = (string) (int) $violation->required();
			$current  = (string) (int) $violation->current();
			$missing  = (string) (int) max( 0, $violation->required() - $violation->current() );
		}

		return strtr(
			$template,
			array(
				'{required}' => $required,
				'{current}'  => $current,
				'{missing}'  => $missing,
			)
		);
	}
}
