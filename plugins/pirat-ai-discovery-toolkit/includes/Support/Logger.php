<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

if (!defined('ABSPATH')) {
    exit;
}

final class Logger
{
    /**
     * @param array<mixed> $context
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        if (!Helpers::ensure_storage_dir()) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Last-resort diagnostic only when private storage is unavailable and WP_DEBUG is enabled.
                error_log('[AI Discovery Toolkit] ' . strtoupper($level) . ': ' . sanitize_text_field($message));
            }
            return;
        }

        $line = wp_json_encode([
            'time' => current_time('mysql'),
            'level' => strtoupper($level),
            'message' => $message,
            'context' => $context,
        ], JSON_UNESCAPED_UNICODE);

        if (!is_string($line)) {
            return;
        }

        $path = Helpers::log_path('plugin.log');
        \AIST\Support\Filesystem::writeFile($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * @param array<mixed> $context
     */
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    /**
     * @param array<mixed> $context
     */
    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    /**
     * @param array<mixed> $context
     */
    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    /**
     * @return array<mixed>
     */
    public static function tail(int $lines = 50): array
    {
        $path = Helpers::log_path('plugin.log');

        if (!file_exists($path)) {
            return [];
        }

        $rows = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($rows)) {
            return [];
        }

        return array_slice($rows, -$lines);
    }

    public static function clear(): void
    {
        $path = Helpers::log_path('plugin.log');
		if ( ! is_file( $path ) || is_link( $path ) ) {
			return;
        }
		// Clear the active log view, but preserve the original audit bytes
		// as a file-backed archive. Never delete a previous log on failure.
		$archive = Helpers::log_path(
			'plugin-' . gmdate( 'YmdHis' ) . '-'
			. strtolower( wp_generate_password( 12, false, false ) ) . '.log'
		);
		\AIST\Support\Filesystem::move( $path, $archive, false );
    }
}
