<?php
if (!defined('ABSPATH')) exit;

class Vistobi_Bridge_Auth {
    const OPTION_TOKEN_HASH = 'vistobi_bridge_token_hash';
    const OPTION_TOKEN_PREFIX = 'vistobi_bridge_token_prefix';
    const OPTION_TOKEN_CREATED = 'vistobi_bridge_token_created';
    const OPTION_TOKEN_OWNER = 'vistobi_bridge_token_owner';

    // Versions before 1.3.2 stored the key under wb_* option names. Copy them once, so an
    // existing connection keeps working after the update.
    public static function migrate_options() {
        if (get_option(self::OPTION_TOKEN_HASH)) return;
        $old = get_option('wb_token_hash');
        if (!$old) return;
        update_option(self::OPTION_TOKEN_HASH, $old, false);
        update_option(self::OPTION_TOKEN_PREFIX, get_option('wb_token_prefix', ''), false);
        update_option(self::OPTION_TOKEN_CREATED, get_option('wb_token_created', ''), false);
        update_option(self::OPTION_TOKEN_OWNER, get_option('wb_token_owner', 0), false);
    }

    // No key is made here: a key nobody saw is useless. The connection code is created on
    // Settings > Vistobi Bridge with one click.
    public static function activate() {
        self::migrate_options();
    }

    public static function regenerate_token() {
        $token = 'wb_' . wp_generate_password(64, false, false);
        update_option(self::OPTION_TOKEN_HASH, wp_hash_password($token), false);
        update_option(self::OPTION_TOKEN_PREFIX, substr($token, 0, 11), false);
        update_option(self::OPTION_TOKEN_CREATED, current_time('mysql', true), false);
        // The first code is bound to the admin who creates it; a user chosen later is kept.
        if (!self::owner_id()) update_option(self::OPTION_TOKEN_OWNER, get_current_user_id(), false);
        return $token;
    }

    public static function has_token() {
        return (bool) get_option(self::OPTION_TOKEN_HASH);
    }

    public static function get_token_prefix() {
        return (string) get_option(self::OPTION_TOKEN_PREFIX, '');
    }

    public static function get_token_created() {
        return (string) get_option(self::OPTION_TOKEN_CREATED, '');
    }

    public static function is_authenticated($request) {
        $header = $request->get_header('authorization');
        if (!$header) $header = $request->get_header('Authorization');

        if (!$header && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $key => $value) {
                if (strtolower($key) === 'authorization') {
                    $header = $value;
                    break;
                }
            }
        }

        $token = '';
        if ($header && stripos(trim($header), 'Bearer ') === 0) $token = trim(substr(trim($header), 7));
        // Some hosts strip the Authorization header; the app sends the token in X-Bridge-Token too.
        if (!$token) $token = trim((string) $request->get_header('x_bridge_token'));
        if (!$token) return false;

        $hash = get_option(self::OPTION_TOKEN_HASH);

        return $token && $hash && wp_check_password($token, $hash);
    }

    // The WordPress user whose permissions limit what Vistobi may do, and who is the author of
    // new drafts. By default the user who created the connection code; it can be changed on the
    // settings page (an Editor or Author account gives Vistobi fewer rights).
    // The plugin never logs this user in and never switches the current user: every request
    // runs without a logged-in user, and each action checks this user's capability first.
    public static function owner_id() {
        $id = (int) get_option(self::OPTION_TOKEN_OWNER, 0);
        return ($id && user_can($id, 'edit_posts')) ? $id : 0;
    }

    public static function set_owner($user_id) {
        $user_id = absint($user_id);
        if (!$user_id || !user_can($user_id, 'edit_posts')) return false;
        update_option(self::OPTION_TOKEN_OWNER, $user_id, false);
        return true;
    }

    // True when the connected user has the capability (for example 'edit_post' with a post ID).
    public static function owner_can($capability, ...$args) {
        $owner = self::owner_id();
        return $owner && user_can($owner, $capability, ...$args);
    }

    public static function forbidden($message = 'The WordPress user chosen for Vistobi is not allowed to do this.') {
        return new WP_Error('wb_forbidden', $message, ['status' => 403]);
    }

    // Checks the key, and that the chosen user may at least edit posts. The capability needed
    // for each single action (edit this post, publish, upload files) is checked in the action.
    public static function permission_callback($request) {
        if (!self::is_authenticated($request)) {
            return new WP_Error('wb_unauthorized', 'Invalid or missing Bearer token.', ['status' => 401]);
        }
        if (!self::owner_can('edit_posts')) {
            return self::forbidden('No WordPress user with permission to edit posts is chosen for Vistobi. Open Settings > Vistobi Bridge and choose one.');
        }
        return true;
    }
}
