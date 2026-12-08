<?php
/**
 * Singleton Trait
 *
 * @package RuxoSEO\Traits
 * @since 16.1.0
 */

namespace RuxoSEO\Traits;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Singleton trait
 *
 * Ensures only one instance of a class exists
 */
trait Singleton
{

    /**
     * The single instance of the class
     *
     * @var object
     */
    private static $instance = null;

    /**
     * Get the singleton instance
     *
     * @return object The singleton instance
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Protected constructor to prevent creating a new instance
     */
    protected function __construct()
    {
        // Override in child class if needed
    }

    /**
     * Prevent cloning of the instance
     */
    public function __clone()
    {
        // Singleton - no cloning allowed
    }

    /**
     * Prevent unserializing of the instance
     */
    #[\ReturnTypeWillChange]
    public function __wakeup()
    {
        // Singleton - no unserialization allowed
    }
}
