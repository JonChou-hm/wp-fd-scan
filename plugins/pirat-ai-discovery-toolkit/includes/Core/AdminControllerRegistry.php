<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Optional implementation dispatch for guarded, stable public Admin callbacks.
 * Callers must perform their own authorization and request validation first.
 * Missing providers deny access without loading optional services.
 */
final class AdminControllerRegistry
{
    /** @var array<string,array{id:string,callback:callable}> */
    private static array $routes = [];

    /**
     * @param array<mixed> $callbacks
     */
    public static function register(string $id, array $callbacks): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Admin controller provider ID must not be empty.');
        }
        foreach ($callbacks as $route => $callback) {
            if (!is_string($route) || !preg_match('/^[a-z][a-z0-9_]*$/', $route) || !is_callable($callback)) {
                throw new \InvalidArgumentException('Admin controller routes require a valid name and callback.');
            }
            if (isset(self::$routes[$route]) && self::$routes[$route]['id'] !== $id) {
                throw new \InvalidArgumentException('Admin controller route belongs to another provider.');
            }
        }
        // Replace a provider atomically, including routes it no longer supplies.
        foreach (self::$routes as $route => $entry) {
            if ($entry['id'] === $id) unset(self::$routes[$route]);
        }
        foreach ($callbacks as $route => $callback) {
            self::$routes[$route] = ['id' => $id, 'callback' => $callback];
        }
    }

    /**
     * @param array<mixed> $context
     */
    public static function dispatch(string $route, array $context = []): void
    {
        if (!isset(self::$routes[$route])) {
            wp_die(esc_html(AdminLanguage::text('feature_unavailable')), '', ['response' => 403]);
        }
        (self::$routes[$route]['callback'])($context);
    }
}
