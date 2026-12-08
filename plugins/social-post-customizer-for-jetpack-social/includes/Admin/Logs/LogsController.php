<?php
/**
 * Logs Controller
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Logs;

use JetpackSocialPostCustomizer\Repositories\LogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Logs Controller.
 */
final class LogsController {
    
    /**
     * Log repository.
     *
     * @var LogRepository
     */
    private LogRepository $repository;
    
    /**
     * Constructor.
     *
     * @param LogRepository $repository Log repository.
     */
    public function __construct(
    LogRepository $repository
    ) {
        $this->repository = $repository;
    }
    
    /**
     * Return all logs.
     *
     * @return array<int, array<string,mixed>>
     */
    public function getLogs(): array {
        
        $logs = $this->repository->all();
        
        if ( ! is_array( $logs ) ) {
            return array();
        }
        
        return $logs;
    }
    
    /**
     * Clear all plugin log entries.
     *
     * @return bool
     */
    public function clearLogs(): bool {
        return $this->repository->clear();
    }

    /**
     * Return log count.
     *
     * @return int
     */
    public function count(): int {
        
        return count( $this->getLogs() );
    }
    
    /**
     * Whether logs exist.
     *
     * @return bool
     */
    public function hasLogs(): bool {
        
        return $this->count() > 0;
    }
}