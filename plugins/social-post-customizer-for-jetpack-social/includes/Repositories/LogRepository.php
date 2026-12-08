<?php
/**
 * Log Repository
 *
 * Provides persistent storage for plugin logs.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Repositories;

defined('ABSPATH') || exit;

final class LogRepository
{
    private const OPTION_NAME = 'jspc_logs';
    private const DEFAULT_LIMIT = 1000;

    public function all(): array
    {
        $logs = get_option(self::OPTION_NAME, []);
        return is_array($logs) ? $logs : [];
    }

    public function add(string $level, string $message, array $context = []): bool
    {
        $logs = $this->all();

        $logs[] = [
            'timestamp' => current_time('mysql', true),
            'level' => sanitize_key($level),
            'message' => sanitize_text_field($message),
            'context' => $context,
        ];

        return update_option(self::OPTION_NAME, $this->trim($logs), false);
    }

    public function findByLevel(string $level): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(array $log): bool =>
                isset($log['level']) && $log['level'] === sanitize_key($level)
        ));
    }

    public function count(): int
    {
        return count($this->all());
    }

    public function clear(): bool
    {
        return delete_option(self::OPTION_NAME);
    }

    /**
     * Remove only logs exceeding the configured maximum.
     *
     * @return bool
     */
    public function prune(): bool
    {
        $logs = $this->all();
        $limit = max( 1, (int) get_option( 'jspc_max_logs', self::DEFAULT_LIMIT ) );

        if ( count( $logs ) <= $limit ) {
            return true;
        }

        return update_option(
            self::OPTION_NAME,
            array_slice( $logs, -$limit ),
            false
        );
    }

    public function latest(): ?array
    {
        $logs = $this->all();
        if ($logs === []) {
            return null;
        }
        $last = end($logs);
        return is_array($last) ? $last : null;
    }

    public function delete(int $index): bool
    {
        $logs = $this->all();
        if (!isset($logs[$index])) {
            return false;
        }
        unset($logs[$index]);
        return update_option(self::OPTION_NAME, array_values($logs), false);
    }

    private function trim(array $logs): array
    {
        $limit = max(1, (int)get_option('jspc_max_logs', self::DEFAULT_LIMIT));

        if (count($logs) <= $limit) {
            return $logs;
        }

        return array_slice($logs, -$limit);
    }
}
