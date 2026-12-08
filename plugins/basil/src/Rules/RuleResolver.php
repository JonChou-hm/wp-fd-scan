<?php
/**
 * Deterministic cache-rule cascade resolution.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Selects one winning rule for a validated request context.
 */
final class RuleResolver {

	/**
	 * Condition matcher.
	 *
	 * @var RuleMatcher
	 */
	private RuleMatcher $matcher;

	/**
	 * Create the cascade resolver.
	 *
	 * @param RuleMatcher|null $matcher Optional condition matcher.
	 */
	public function __construct( ?RuleMatcher $matcher = null ) {
		$this->matcher = $matcher ?? new RuleMatcher();
	}

	/**
	 * Resolve the highest-ranked applicable rule.
	 *
	 * Ranking is higher numeric priority, then expression specificity, then
	 * later creation sequence. An empty or unmatched collection safely bypasses.
	 *
	 * @param iterable     $rules   Canonical rules in stable storage order.
	 * @param MatchContext $context Validated request facts.
	 * @phpstan-param iterable<Rule> $rules
	 */
	public function resolve( iterable $rules, MatchContext $context ): CacheDecision {
		$winner             = null;
		$winner_specificity = null;

		foreach ( $rules as $rule ) {
			$specificity = $this->matcher->specificity_for( $rule, $context );
			if ( null === $specificity ) {
				continue;
			}

			if (
				null === $winner
				|| null === $winner_specificity
				|| $this->outranks( $rule, $specificity, $winner, $winner_specificity )
			) {
				$winner             = $rule;
				$winner_specificity = $specificity;
			}
		}

		return null === $winner
			? CacheDecision::default_bypass()
			: CacheDecision::from_rule( $winner );
	}

	/**
	 * Determine whether a candidate outranks the current winner.
	 *
	 * @param Rule        $candidate             Candidate rule.
	 * @param Specificity $candidate_specificity Candidate expression strength.
	 * @param Rule        $winner                Current winning rule.
	 * @param Specificity $winner_specificity    Current expression strength.
	 */
	private function outranks(
		Rule $candidate,
		Specificity $candidate_specificity,
		Rule $winner,
		Specificity $winner_specificity
	): bool {
		if ( $candidate->priority !== $winner->priority ) {
			return $candidate->priority > $winner->priority;
		}

		$specificity_order = $candidate_specificity->compare( $winner_specificity );
		if ( 0 !== $specificity_order ) {
			return 0 < $specificity_order;
		}

		return $candidate->creation_sequence > $winner->creation_sequence;
	}
}
