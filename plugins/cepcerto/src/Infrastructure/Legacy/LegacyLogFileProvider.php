<?php
/** Adapter for the legacy logger. */

namespace CepCerto\Infrastructure\Legacy;

use CepCerto\Application\Contracts\LogFileProviderInterface;

final class LegacyLogFileProvider implements LogFileProviderInterface {
	/** @return string|false */
	public function latest() {
		return class_exists( 'CEPCERTO_Logger' ) ? \CEPCERTO_Logger::get_latest_log_file() : false;
	}
}
