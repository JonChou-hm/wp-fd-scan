<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Credential_Revocation {

    const OPTION = 'neuroon_credential_revoked';

    public static function is_revocation($status_code, $body) {
        $decoded = is_string($body) ? json_decode($body, true) : null;

        return 401 === $status_code && is_array($decoded) && self::names_a_revoked_key($decoded);
    }

    public static function mark() {
        update_option(self::OPTION, time(), false);
    }

    public static function forget($old_value, $new_value) {
        if (!$old_value && $new_value) {
            delete_option(self::OPTION);
        }
    }

    private static function names_a_revoked_key(array $decoded) {
        $neuroon_error = isset($decoded['neuroon_error']) ? $decoded['neuroon_error'] : null;
        $error = isset($decoded['error']) ? $decoded['error'] : null;

        return 'credential.revoked' === $neuroon_error || 'The API Key has been revoked or has expired' === $error;
    }
}
