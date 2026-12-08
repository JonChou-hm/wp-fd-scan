<?php
/**
 * Elementor Form Lite result mapper.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations\ElementorFormLite;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Engine\SpamDecision;
use TwoOTwoCode\ZeroSpamForms\Integrations\IntegrationResultMapper;

/**
 * Maps hard blocks to the Hello Plus validation error collection.
 */
final class ElementorFormLiteResultMapper extends IntegrationResultMapper {
	/**
	 * Map a decision onto the provider AJAX handler.
	 *
	 * @param SpamDecision $decision     Engine decision.
	 * @param mixed        $ajax_handler Hello Plus AJAX handler.
	 */
	public function map_validation_result( SpamDecision $decision, $ajax_handler ): void {
		if ( ! $this->should_block( $decision ) || ! is_object( $ajax_handler ) || ! method_exists( $ajax_handler, 'add_error' ) ) {
			return;
		}

		$ajax_handler->add_error( '2o2code-spamless-forms', $this->get_visitor_message( $decision ) );
	}
}
