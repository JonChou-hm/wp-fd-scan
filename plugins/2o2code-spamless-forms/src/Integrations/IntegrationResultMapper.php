<?php
/**
 * Generic integration result helpers.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Engine\SpamDecision;

/**
 * Maps generic engine decisions to integration behavior.
 */
class IntegrationResultMapper {
	/**
	 * Generic visitor-facing block message.
	 */
	private const GENERIC_BLOCK_MESSAGE = 'Your submission could not be accepted. Please try again.';

	/**
	 * Whether the decision should block the native submission.
	 *
	 * @param SpamDecision $decision Engine decision.
	 */
	public function should_block( SpamDecision $decision ): bool {
		return $decision->should_block();
	}

	/**
	 * Get a generic visitor-facing message.
	 *
	 * @param SpamDecision $decision Engine decision.
	 */
	public function get_visitor_message( SpamDecision $decision ): string {
		unset( $decision );

		if ( function_exists( 'esc_html__' ) ) {
			return esc_html__( 'Your submission could not be accepted. Please try again.', '2o2code-spamless-forms' );
		}

		return self::GENERIC_BLOCK_MESSAGE;
	}
}
