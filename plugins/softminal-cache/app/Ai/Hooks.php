<?php

namespace SoftminalCache\App\Ai;

use SoftminalCache\App\Admin\AdminPage;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress hooks for AI access. A body that is not valid JSON is refused by the REST API before
 * any route runs, with its own error shape; for the MCP endpoint the controller answers it instead
 * (after the token check), as a JSON-RPC parse error.
 */
final class Hooks
{
    const ROUTE = '/' . SOFTMINAL_CACHE_API_NAMESPACE . '/mcp';

    /** Client registration answers a broken JSON body itself too, as RFC 7591 says (invalid_client_metadata). */
    const REGISTER_ROUTE = '/' . SOFTMINAL_CACHE_API_NAMESPACE . '/oauth/register';

    public function init(): void
    {
        add_filter('rest_request_before_callbacks', [self::class, 'letEndpointParse'], 10, 3);
        add_filter('rest_allowed_cors_headers', [self::class, 'corsHeaders']);
        // The sign-in ("paste the address only"): the root /.well-known/ documents and the consent page.
        (new OAuth\WellKnown())->init();
        // The same tools as WordPress abilities, and a server on the MCP Adapter when it is active.
        (new Abilities())->init();
        if (is_admin()) {
            (new OAuth\Consent())->init();
            add_action('admin_notices', [self::class, 'approvalNotice']);
        }
    }

    /**
     * One line on wp-admin screens while AI requests wait for the owner's OK. Not on the plugin's own
     * screen: there the AI tab and the Approvals section carry a count.
     */
    public static function approvalNotice(): void
    {
        if (!Access::enabled() || !current_user_can(Gate::CAPABILITY)) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen instanceof \WP_Screen && strpos((string) $screen->id, AdminPage::SLUG) !== false) {
            return;
        }
        try {
            $count = Approvals::instance()->waitingCount();
        } catch (\Throwable $error) {
            return;
        }
        if ($count < 1) {
            return;
        }

        /* translators: %d: number of requests */
        $text = sprintf(_n('%d AI app request is waiting for your OK.', '%d AI app requests are waiting for your OK.', $count, 'softminal-cache'), $count);
        printf(
            '<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html($text),
            esc_url(admin_url('admin.php?page=' . AdminPage::SLUG . '#ai/approvals')),
            esc_html__('Open Approvals in Softminal Cache', 'softminal-cache')
        );
    }

    /**
     * Browser-based MCP clients (MCP Inspector) send MCP-Protocol-Version when they read the discovery
     * documents; the preflight has to allow it. Allowing a header name gives no access by itself.
     *
     * @param mixed $headers
     * @return mixed
     */
    public static function corsHeaders($headers)
    {
        if (is_array($headers)) {
            $headers[] = 'MCP-Protocol-Version';
        }

        return $headers;
    }

    /**
     * @param mixed            $response
     * @param mixed            $handler
     * @param mixed            $request
     * @return mixed
     */
    public static function letEndpointParse($response, $handler, $request)
    {
        unset($handler);
        if ($response instanceof \WP_Error && $response->get_error_code() === 'rest_invalid_json'
            && $request instanceof \WP_REST_Request && in_array($request->get_route(), [self::ROUTE, self::REGISTER_ROUTE], true)) {
            return null;
        }

        return $response;
    }
}
