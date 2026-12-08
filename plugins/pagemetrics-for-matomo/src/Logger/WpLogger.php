<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Logger;

use Psr\Log\AbstractLogger;

use function defined;
use function do_action;
use function is_scalar;
use function json_encode;
use function strtolower;
use function strtr;
use const JSON_THROW_ON_ERROR;

final class WpLogger extends AbstractLogger
{
    /**
     * Only emit log messages when WP_DEBUG is enabled.
     *
     * @param array<string,mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        if (!defined('WP_DEBUG') || WP_DEBUG !== true) {
            return;
        }

        $interpolated = $this->interpolate((string) $message, $context);

        /**
         * Fires when the Pagemetrics for Matomo plugin emits a debug log message.
         *
         * @param string $level   Normalized log level (e.g. debug, warning).
         * @param string $message Interpolated log message string.
         * @param array  $context Original context array.
         */
        do_action('pm_matomo_tracking_log_message', strtolower((string) $level), $interpolated, $context);
    }

    /**
     * @param array<string,mixed> $context
     */
    private function interpolate(string $message, array $context): string
    {
        if ($context === []) {
            return $message;
        }

        $replacements = [];

        foreach ($context as $key => $value) {
            if (!is_scalar($value)) {
                $value = json_encode($value, JSON_THROW_ON_ERROR);
            }

            $replacements['{' . $key . '}'] = (string) $value;
        }

        return strtr($message, $replacements);
    }
}
