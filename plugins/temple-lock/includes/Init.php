<?php

/**
 * @package Temple
 */

namespace Inc;


final class Init
{
    public static function get_services()
    {
        return [
            Admin\Settings::class,
            ContentLock::class,
        ];
    }

    /**
     * Loop throught the classes, initialze them, 
     * and call the register() method if it exists
     * @return 
     */
    public static function register_services()
    {
        foreach (self::get_services() as $class) {
            $service = self::instantiate($class);
            if (method_exists($service, 'register')) {
                $service->register();
            }
        }
    }

    /**
     * Initialize the class
     * @param class $class class from the services array
     * @return class instance new instance of the class
     */
    private static function instantiate($class)
    {
        return new $class();
    }
}
