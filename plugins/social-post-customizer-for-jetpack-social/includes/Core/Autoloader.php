<?php
/**
 * Autoloader
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

defined('ABSPATH') || exit;

final class Autoloader
{
    /**
     * Base namespace.
     */
    private const BASE_NAMESPACE = 'JetpackSocialPostCustomizer\\';
    
    /**
     * Plugin includes directory.
     */
    private static string $includesDir = '';
    
    /**
     * Build source directory.
     */
    private static string $buildDir = '';
    
    /**
     * Register autoloader.
     */
    public static function register(): void
    {
        if (self::$includesDir === '') {
            self::$includesDir = trailingslashit(dirname(__DIR__));
        }
        
        if (self::$buildDir === '') {
            self::$buildDir = trailingslashit(
            dirname(dirname(__DIR__))
            ) . 'build/';
        }
        
        spl_autoload_register(
        [self::class, 'autoload'],
        true,
        true
        );
    }
    
    /**
     * PSR-4 autoload.
     */
    private static function autoload(string $class): void
    {
        if (!str_starts_with($class, self::BASE_NAMESPACE)) {
            return;
        }
        
        $relative = substr(
        $class,
        strlen(self::BASE_NAMESPACE)
        );
        
        if ($relative === false || $relative === '') {
            return;
        }
        
        if (str_starts_with($relative, 'Build\\')) {
            
            $relativePath = substr($relative, 6);
            
            $file =
            self::$buildDir .
            str_replace(
            '\\',
            DIRECTORY_SEPARATOR,
            $relativePath
            ) .
            '.php';
            
            if (is_readable($file)) {
                require_once $file;
            }
            
            return;
        }
        $file =
        self::$includesDir .
        str_replace(
        '\\',
        DIRECTORY_SEPARATOR,
        $relative
        ) .
        '.php';
        
        if (is_readable($file)) {
            require_once $file;
        }
    }
}

Autoloader::register();