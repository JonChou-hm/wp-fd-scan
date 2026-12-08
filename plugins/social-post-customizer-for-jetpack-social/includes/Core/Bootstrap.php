<?php
/**
 * Bootstrap
 *
 * Plugin bootstrapper.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

use Throwable;

defined('ABSPATH') || exit;

/**
 * Single application bootstrap.
 *
 * Responsibilities:
 * - Boot Application
 * - Handle bootstrap exceptions
 */
final class Bootstrap
{
    private static ?self $instance = null;

    private Application $application;

    private function __construct()
    {
        $this->application = Application::instance();
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function init(): void
    {
        try {
            $this->application->boot();

            do_action(
                'jspc_bootstrap_initialized',
                $this->application
            );

        } catch (Throwable $exception) {
            $this->handleException($exception);
        }
    }

    private function handleException(Throwable $exception): void
    {
        do_action(
            'jspc_bootstrap_exception',
            $exception
        );
    }

    public function application(): Application
    {
        return $this->application;
    }

    public function booted(): bool
    {
        return $this->application->booted();
    }
}
