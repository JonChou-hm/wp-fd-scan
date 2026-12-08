<?php

namespace PopupControl\Auth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Single place that answers "is this request allowed to manage popups?"
 * regardless of whether it came from the logged-in wp-admin UI or an
 * external system using a Bearer token. REST controllers should call
 * this instead of duplicating auth checks per endpoint.
 */
class CapabilityChecker
{
    public static function can_manage_popups(\WP_REST_Request $request): bool
    {
        if (TokenAuthenticator::authenticate($request) !== null) {
            return true;
        }

        return is_user_logged_in() && current_user_can('manage_popup_control');
    }
}
