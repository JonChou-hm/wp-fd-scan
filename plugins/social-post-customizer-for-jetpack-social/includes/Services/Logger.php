<?php
/**
 * Logger Service
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Services;

use JetpackSocialPostCustomizer\Contracts\LoggerInterface;
use JetpackSocialPostCustomizer\Repositories\LogRepository;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;

defined('ABSPATH') || exit;

final class Logger implements LoggerInterface
{
    private LogRepository $repository;
    private bool $enabled;

    public function __construct(
        LogRepository $repository,
        ?OptionRepository $options = null
    ) {
        $this->repository = $repository;
        $this->enabled = $options
            ? (bool) $options->get('enable_logging', true)
            : true;
    }

    public function log(string $level, string $message, array $context = []): bool
    {
        if (!$this->enabled) {
            return false;
        }

        return $this->repository->add($level, $message, $context);
    }

    public function getLogs(int $limit = 100): array
    {
        return array_slice($this->repository->all(), -$limit);
    }

    public function getLogsByLevel(string $level): array
    {
        return $this->repository->findByLevel($level);
    }

    public function clear(): bool { return $this->repository->clear(); }

    public function export(string $format='json'): string
    {
        $format = strtolower(trim($format));
        
        if ('json' !== $format) {
            return '';
        }
        $json = wp_json_encode($this->repository->all(), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
        return $json === false ? '' : $json;
    }

    public function count(): int { return $this->repository->count(); }
    public function isEnabled(): bool { return $this->enabled; }
    public function enable(): void { $this->enabled = true; }
    public function disable(): void { $this->enabled = false; }

    public function emergency(string $message,array $context=[]): bool { return $this->log(self::EMERGENCY,$message,$context); }
    public function error(string $message,array $context=[]): bool { return $this->log(self::ERROR,$message,$context); }
    public function info(string $message,array $context=[]): bool { return $this->log(self::INFO,$message,$context); }
    public function debug(string $message,array $context=[]): bool { return $this->log(self::DEBUG,$message,$context); }
}
