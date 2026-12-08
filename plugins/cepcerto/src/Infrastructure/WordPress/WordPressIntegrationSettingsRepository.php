<?php
/** WordPress integration settings reader. */

namespace CepCerto\Infrastructure\WordPress;

use CepCerto\Application\Contracts\IntegrationSettingsRepositoryInterface;

final class WordPressIntegrationSettingsRepository implements IntegrationSettingsRepositoryInterface {
	public function get( $key, $default = null ) {
		return get_option( (string) $key, $default );
	}
}
