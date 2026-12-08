<?php

/**
 * Minimal PSR-4 fallback autoloader.
 *
 * Used when Composer vendor/autoload.php is not present.
 *
 * @package Nestero\Fakturownia
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

spl_autoload_register(
    static function ( string $class_name ): void {
        $prefix   = 'Nestero\\Fakturownia\\';
        $base_dir = __DIR__ . '/';
        $len      = strlen( $prefix );

        if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
            return;
        }

        $relative_class = substr( $class_name, $len );
        $file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

        if ( is_readable( $file ) ) {
            require_once $file;
        }
    }
);
