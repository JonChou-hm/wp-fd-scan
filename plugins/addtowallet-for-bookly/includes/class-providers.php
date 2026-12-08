<?php
/**
 * Registry of booking providers.
 *
 * Adding support for another booking plugin means writing one class and registering it
 * here (or from outside, via the atw_bookly_providers filter) — nothing else changes.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATW_Bookly_Providers {

    /** @var ATW_Bookly_Provider[]|null */
    private static $providers = null;

    /**
     * @return ATW_Bookly_Provider[] Keyed by provider id.
     */
    public static function all() {
        if (self::$providers !== null) {
            return self::$providers;
        }

        $providers = [];
        foreach ([new ATW_Bookly_Provider_Bookly()] as $provider) {
            $providers[$provider->id()] = $provider;
        }

        /**
         * Register additional booking providers.
         *
         * @param ATW_Bookly_Provider[] $providers Keyed by id.
         */
        $providers = apply_filters('atw_bookly_providers', $providers);

        self::$providers = array_filter($providers, function ($provider) {
            return $provider instanceof ATW_Bookly_Provider;
        });

        return self::$providers;
    }

    /**
     * @return ATW_Bookly_Provider[] Only those whose booking plugin is active.
     */
    public static function available() {
        return array_filter(self::all(), function ($provider) {
            return $provider->is_available();
        });
    }

    /**
     * @param string $id
     * @return ATW_Bookly_Provider|null
     */
    public static function get($id) {
        $all = self::all();
        return isset($all[$id]) ? $all[$id] : null;
    }
}
