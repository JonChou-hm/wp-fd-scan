<?php
/**
 * Native login result mapper.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Integrations\WordPress\Auth;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Engine\SpamDecision;
use TwoOTwoCode\ZeroSpamForms\Integrations\IntegrationResultMapper;

/**
 * Maps engine decisions to native login errors.
 */
final class LoginResultMapper extends IntegrationResultMapper {
	/**
	 * Map a decision onto native authentication.
	 *
	 * @param SpamDecision $decision Engine decision.
	 * @param mixed        $user     Existing authentication result.
	 *
	 * @return mixed|\WP_Error
	 */
	public function map_login_result( SpamDecision $decision, $user ) {
		if ( ! $this->should_block( $decision ) || ! class_exists( 'WP_Error' ) ) {
			return $user;
		}

		return new \WP_Error(
			'zero_spam_forms_login_blocked',
			$this->get_visitor_message( $decision )
		);
	}
}
