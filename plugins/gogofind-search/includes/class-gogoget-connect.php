<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Auth0 Connect return handling for the WordPress dashboard flow.
 */
class GogoGet_Connect
{
    public const STATE_ACTION = 'gogoget_connect_state';

    public static function init(): void
    {
        add_action('admin_init', [self::class, 'capture_return_params']);
    }

    public static function build_connect_url(string $action = 'login', ?string $connection = null): string
    {
        $state = wp_create_nonce(self::STATE_ACTION . '_' . get_current_user_id());
        $return_to = add_query_arg(
            'gogo_connect_state',
            $state,
            admin_url('admin.php?page=gogoget-hub')
        );
        $query = [
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name') ?: 'WordPress Site',
            'action' => $action,
            'returnTo' => $return_to,
        ];
        if ($connection) {
            $query['connection'] = $connection;
        }

        return GogoGet_Env::portal_origin() . '/wordpress-dashboard?' . http_build_query($query);
    }

    public static function capture_return_params(): void
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        if (!isset($_GET['page']) || strpos((string) wp_unslash($_GET['page']), 'gogoget') !== 0) {
            return;
        }

        $token = isset($_GET['gogo_connect_token']) ? sanitize_text_field(wp_unslash($_GET['gogo_connect_token'])) : '';
        $org_id = isset($_GET['gogo_org_id']) ? absint($_GET['gogo_org_id']) : 0;
        $api_key = isset($_GET['gogo_api_key']) ? sanitize_text_field(wp_unslash($_GET['gogo_api_key'])) : '';
        $state = isset($_GET['gogo_connect_state']) ? sanitize_text_field(wp_unslash($_GET['gogo_connect_state'])) : '';

        if ($token === '' || $org_id <= 0) {
            return;
        }

        // State rides on returnTo so the portal echoes it back. Reject forged return URLs.
        if ($state === '' || !wp_verify_nonce($state, self::STATE_ACTION . '_' . get_current_user_id())) {
            $clean = remove_query_arg(['gogo_connect_token', 'gogo_org_id', 'gogo_api_key', 'gogo_connect_state']);
            wp_safe_redirect(add_query_arg('gogo_connect_error', 'state', $clean));
            exit;
        }

        GogoGet_Options::set_connect_token($token);
        GogoGet_Options::set_org_id($org_id);
        update_option(GogoGet_Options::OPT_SITE_LINKED, '1');
        update_option(GogoGet_Options::OPT_FRESH_CONNECT, '1');

        if ($api_key !== '' && preg_match('/^[a-zA-Z0-9]{32}$/', $api_key)) {
            GogoGet_Options::set_api_key($api_key);
            GogoGet_Options::apply_install_mode(GogoGet_Options::MODE_FLOATING);
        }

        $clean = remove_query_arg(['gogo_connect_token', 'gogo_org_id', 'gogo_api_key', 'gogo_connect_state', 'gogo_connect_error']);
        wp_safe_redirect($clean);
        exit;
    }
}
