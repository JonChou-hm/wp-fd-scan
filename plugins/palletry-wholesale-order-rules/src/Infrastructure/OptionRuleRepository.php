<?php
/**
 * Rules stored in a WordPress option.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Infrastructure;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Application\RuleRepository;
use WholesaleOrderRules\Application\RuleSerializer;

/**
 * Keeps all rules in one autoloaded option. Rule lists are small, so one read per request is enough.
 */
final class OptionRuleRepository implements RuleRepository {

	const OPTION = 'wsor_rules';

	/**
	 * Serializer.
	 *
	 * @var RuleSerializer
	 */
	private $serializer;

	/**
	 * Constructor.
	 *
	 * @param RuleSerializer $serializer Serializer.
	 */
	public function __construct( RuleSerializer $serializer ) {
		$this->serializer = $serializer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		return $this->serializer->many_from_array( get_option( self::OPTION, array() ) );
	}

	/**
	 * Replaces the stored rules.
	 *
	 * @param \WholesaleOrderRules\Domain\Rule[] $rules Rules.
	 * @return void
	 */
	public function save( array $rules ): void {
		update_option( self::OPTION, array_map( array( $this->serializer, 'to_array' ), array_values( $rules ) ), true );
	}
}
