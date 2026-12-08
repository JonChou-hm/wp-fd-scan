<?php
/**
 * EventQora REST API v1 compatibility facade.
 *
 * Canonical route registration lives in EVQRA_Core_REST_API. This class remains
 * only as a compatibility symbol for integrations that referenced the former
 * implementation; it does not register a second REST implementation.
 */
if (!defined('ABSPATH')) { exit; }

if (!class_exists('EVQRA_Core_REST_API')) {
    return;
}

final class EVQRA_REST_API {
    public static function boot() {
        EVQRA_Core_REST_API::boot();
    }

    public static function register_routes() {
        EVQRA_Core_REST_API::register_routes();
    }
}
