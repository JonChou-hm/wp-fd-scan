<?php
/**
 * Archived boilerplate module.
 *
 * Third-party demo integrations are not part of the current
 * Devlin Geo Pulse MVP. This class remains only as a minimal
 * compatibility placeholder during the project rename.
 *
 * @package DevlinGeoPulse\Integrations
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Integrations;

defined( 'ABSPATH' ) || exit;

if ( class_exists( '\WC_Integration' ) ) {
	final class WCIntegration extends \WC_Integration {

		public function __construct() {
			$this->id                 = 'devlin_geo_pulse_archived_integration';
			$this->method_title       = __( 'Archived Integration', 'devlin-geo-pulse' );
			$this->method_description = __( 'This archived boilerplate integration is not used by the current plugin.', 'devlin-geo-pulse' );
		}
	}
}
