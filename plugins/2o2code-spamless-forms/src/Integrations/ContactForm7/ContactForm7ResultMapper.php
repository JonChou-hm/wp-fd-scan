<?php
/**
 * Contact Form 7 result mapper.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations\ContactForm7;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Engine\SpamDecision;
use TwoOTwoCode\ZeroSpamForms\Integrations\IntegrationResultMapper;

/**
 * Maps engine decisions to Contact Form 7 validation.
 */
final class ContactForm7ResultMapper extends IntegrationResultMapper {
	/**
	 * Map a decision onto a Contact Form 7 validation result.
	 *
	 * @param SpamDecision $decision          Engine decision.
	 * @param mixed        $validation_result Native validation result.
	 * @param mixed        $tag               Native validation tag.
	 *
	 * @return mixed
	 */
	public function map_validation_result( SpamDecision $decision, $validation_result, $tag = null ) {
		if ( ! $this->should_block( $decision ) ) {
			return $validation_result;
		}

		if ( is_object( $validation_result ) && method_exists( $validation_result, 'invalidate' ) ) {
			$validation_result->invalidate( $tag, $this->get_visitor_message( $decision ) );
		}

		return $validation_result;
	}
}
