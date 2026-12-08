<?php

namespace SoftminalCache\App\Ai\OAuth;

use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\Gate;
use SoftminalCache\App\Ai\Tokens;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The permission page in wp-admin (admin.php?page=softminal-cache-connect): "An app that says it is
 * Claude wants to use Softminal Cache", Only look / Look and make changes, an optional end, Allow /
 * Deny. wp-admin logs the owner in first (admin.php runs auth_redirect() and comes back here).
 *
 * The page is answered on admin_init and ends the request: it is a page of its own, not inside the
 * admin menu, and it may not be framed (X-Frame-Options DENY, frame-ancestors 'none'). Every request
 * (GET and the POST from the form) is checked again by Server::checkAuthorize(); the form's nonce is
 * bound to the exact request, so its fields cannot be swapped. Nothing is ever approved without a click.
 *
 * @phpstan-import-type Request from Server
 * @phpstan-import-type Client from Server
 */
final class Consent
{
    const PARAMS = ['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope'];

    public function init(): void
    {
        add_action('admin_menu', [$this, 'register']);
        // After core's own send_frame_options_header (admin_init, 10), so DENY replaces SAMEORIGIN.
        add_action('admin_init', [$this, 'maybeHandle'], 20);
    }

    /**
     * A page outside the menu ("options.php" as parent hides it), so wp-admin lets the request through
     * to admin_init. Any logged-in user passes this check; the page itself refuses everyone but
     * administrators, with its own message.
     */
    public function register(): void
    {
        add_submenu_page('options.php', 'Softminal Cache', 'Softminal Cache', 'read', Urls::ADMIN_PAGE, '__return_null');
    }

    public function maybeHandle(): void
    {
        global $pagenow;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the page; the form below is nonce-checked
        if ($pagenow !== 'admin.php' || !isset($_GET['page']) || $_GET['page'] !== Urls::ADMIN_PAGE) {
            return;
        }
        $this->handle();
        exit;
    }

    private function handle(): void
    {
        self::headers();

        $closed = Urls::closed();
        if ($closed !== '') {
            self::page(__('AI apps cannot connect', 'softminal-cache'), '<p>' . esc_html(self::closedText($closed)) . '</p>');

            return;
        }

        $post   = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
        $params = self::params($post);
        $server = Server::instance();
        $check  = $server->checkAuthorize($params);
        if (!$check['ok'] || !isset($check['request'])) {
            // Errors are shown here, never redirected without a click: open registration means anyone
            // can register a return address, and this page must not become an open redirector. When the
            // return address itself is fine, a link takes the error back to the app.
            $back = isset($check['redirect']) ? '<p><a class="smc-secondary smc-link" rel="noreferrer" href="' . esc_url($check['redirect']) . '">' . esc_html__('Go back to the app', 'softminal-cache') . '</a></p>' : '';
            self::page(
                __('This connection cannot go on', 'softminal-cache'),
                '<p>' . esc_html__('The app sent a request this site cannot accept. Nothing was allowed. Go back to the app and start connecting again.', 'softminal-cache') . '</p>'
                . '<p class="smc-muted">' . esc_html((string) ($check['description'] ?? '')) . '</p>' . $back
            );

            return;
        }
        $request = $check['request'];

        if (!current_user_can(Gate::CAPABILITY)) {
            self::page(
                __('Only an administrator can connect apps', 'softminal-cache'),
                '<p>' . esc_html__('Log in with an administrator account of this site to allow an AI app. Nothing was allowed.', 'softminal-cache') . '</p>'
            );

            return;
        }

        if ($post) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce values are checked, never stored or printed
            $nonce = isset($_POST['_wpnonce']) ? (string) wp_unslash($_POST['_wpnonce']) : '';
            if (!wp_verify_nonce($nonce, self::nonceAction($request))) {
                self::page(__('This page has expired', 'softminal-cache'), '<p>' . esc_html__('Nothing was allowed. Go back to the app and start connecting again.', 'softminal-cache') . '</p>');

                return;
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked just above
            $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash($_POST['decision'])) : '';
            if ($decision === 'deny') {
                self::go(Server::deny($request));

                return;
            }
            if ($decision === 'enable' && !Access::enabled()) {
                Access::setEnabled(true);
            } elseif ($decision === 'allow' && Access::enabled()) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above
                $level = isset($_POST['level']) && sanitize_key(wp_unslash($_POST['level'])) === Tokens::CHANGE ? Tokens::CHANGE : Tokens::READ;
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above
                $days = isset($_POST['ends']) ? absint(wp_unslash($_POST['ends'])) : 0;
                $days = in_array($days, Server::END_DAYS, true) ? $days : 0;
                $back = $server->approve($request, get_current_user_id(), $level, $days);
                if ($back === null) {
                    self::page(__('Too many connected apps', 'softminal-cache'), '<p>' . esc_html__('Disconnect an app you no longer use in Softminal Cache → AI → Connected apps, then start connecting again.', 'softminal-cache') . '</p>');

                    return;
                }
                self::go($back);

                return;
            }
        }

        if (!Access::enabled()) {
            self::page(__('AI access is off', 'softminal-cache'), self::enableForm($request));

            return;
        }
        if (!$server->roomForConnection()) {
            self::page(__('Too many connected apps', 'softminal-cache'), '<p>' . esc_html__('Disconnect an app you no longer use in Softminal Cache → AI → Connected apps, then start connecting again.', 'softminal-cache') . '</p>');

            return;
        }

        self::page(__('Allow an AI app?', 'softminal-cache'), self::consentForm($request));
    }

    /**
     * The OAuth parameters: from the address on GET, from the form's hidden fields on POST. They are
     * opaque values (state, PKCE challenge, return address), so they are not "sanitised" (that would
     * change them); Server::checkAuthorize() checks each one and they are only printed escaped.
     *
     * @return array<string, string>
     */
    private static function params(bool $post): array
    {
        $params = [];
        foreach (self::PARAMS as $name) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Opaque OAuth values checked by Server::checkAuthorize(); the POST is nonce-checked against them
            $value = $post ? wp_unslash($_POST[$name] ?? null) : wp_unslash($_GET[$name] ?? null);
            if (is_string($value)) {
                $params[$name] = $value;
            }
        }

        return $params;
    }

    /**
     * The nonce belongs to this exact request (app, return address, state, challenge).
     *
     * @param Request $request
     */
    private static function nonceAction(array $request): string
    {
        return 'softminal_cache_oauth_' . hash('sha256', implode("\n", [$request['client_id'], $request['redirect_uri'], $request['state'], $request['code_challenge'], $request['resource']]));
    }

    /**
     * @param Request $request
     */
    private static function hidden(array $request): string
    {
        $fields = [
            'response_type'         => 'code',
            'client_id'             => $request['client_id'],
            'redirect_uri'          => $request['redirect_given'] ? $request['redirect_uri'] : '',
            'state'                 => $request['state'],
            'code_challenge'        => $request['code_challenge'],
            'code_challenge_method' => 'S256',
            'resource'              => $request['resource'],
            'scope'                 => $request['scope'],
        ];
        $html = wp_nonce_field(self::nonceAction($request), '_wpnonce', false, false);
        foreach ($fields as $name => $value) {
            if ($value !== '') {
                $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
            }
        }

        return $html;
    }

    /**
     * @param Request $request
     */
    private static function enableForm(array $request): string
    {
        return '<p>' . esc_html__('An AI app wants to connect, but AI access is switched off on this site.', 'softminal-cache') . '</p>'
            . '<p>' . esc_html__('Turn it on to continue. You still choose what the app may do on the next step.', 'softminal-cache') . '</p>'
            . '<form method="post" action="' . esc_url(Urls::consent()) . '">' . self::hidden($request)
            . '<div class="smc-actions"><button type="submit" name="decision" value="enable" class="smc-primary">' . esc_html__('Turn on AI access and continue', 'softminal-cache') . '</button>'
            . '<button type="submit" name="decision" value="deny" class="smc-secondary">' . esc_html__('Cancel', 'softminal-cache') . '</button></div></form>';
    }

    /**
     * @param Request $request
     */
    private static function consentForm(array $request): string
    {
        $host     = strtolower((string) wp_parse_url($request['redirect_uri'], PHP_URL_HOST));
        $loopback = in_array(trim($host, '[]'), ['localhost', '127.0.0.1', '::1'], true);
        $name     = $request['client_name'];
        $user     = wp_get_current_user();

        $html = '<p class="smc-lead">';
        if ($name !== '') {
            /* translators: %s: the name the app gave itself, e.g. "Claude" */
            $html .= sprintf(esc_html__('An app that says it is %s wants to use Softminal Cache on this site.', 'softminal-cache'), '<strong>' . esc_html($name) . '</strong>');
        } else {
            $html .= esc_html__('An app (it did not give its name) wants to use Softminal Cache on this site.', 'softminal-cache');
        }
        $html .= '</p><dl class="smc-facts"><dt>' . esc_html__('After you choose, you go back to', 'softminal-cache') . '</dt><dd><strong>'
            . esc_html($loopback ? __('an app on this computer', 'softminal-cache') . ' (' . $host . ')' : $host) . '</strong></dd>'
            . '<dt>' . esc_html__('Site', 'softminal-cache') . '</dt><dd>' . esc_html((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) . '</dd>'
            . '<dt>' . esc_html__('You are logged in as', 'softminal-cache') . '</dt><dd>' . esc_html((string) $user->display_name) . '</dd></dl>';
        if ($loopback) {
            $html .= '<p class="smc-warn">' . esc_html__('Only allow this if you just started connecting from an app on this computer, such as Claude Code.', 'softminal-cache') . '</p>';
        }

        $html .= '<form method="post" action="' . esc_url(Urls::consent()) . '">' . self::hidden($request)
            . '<fieldset class="smc-choice"><legend>' . esc_html__('What may it do?', 'softminal-cache') . '</legend>'
            . '<label><input type="radio" name="level" value="read" checked> <span><strong>' . esc_html__('Only look', 'softminal-cache') . '</strong><br>'
            . esc_html__('Read the cache status, settings, the speed audit and the history. No changes.', 'softminal-cache') . '</span></label>'
            . '<label><input type="radio" name="level" value="change"> <span><strong>' . esc_html__('Look and make changes', 'softminal-cache') . '</strong><br>'
            . esc_html__('Also clear the cache and change settings. Every change goes into Settings history and can be undone.', 'softminal-cache') . '</span></label></fieldset>'
            . '<label class="smc-ends">' . esc_html__('Stops working', 'softminal-cache') . ' <select name="ends">';
        foreach (Server::END_DAYS as $days) {
            /* translators: %d: number of days */
            $label = $days === 0 ? __('When I disconnect it', 'softminal-cache') : sprintf(__('After %d days', 'softminal-cache'), $days);
            $html .= '<option value="' . esc_attr((string) $days) . '">' . esc_html($label) . '</option>';
        }
        $html .= '</select></label>'
            . '<div class="smc-actions"><button type="submit" name="decision" value="allow" class="smc-primary">' . esc_html__('Allow', 'softminal-cache') . '</button>'
            . '<button type="submit" name="decision" value="deny" class="smc-secondary">' . esc_html__('Deny', 'softminal-cache') . '</button></div></form>'
            . '<p class="smc-muted">' . esc_html__('If you did not start this, click Deny. You can disconnect the app at any time in Softminal Cache → AI → Connected apps. Nothing is sent to us.', 'softminal-cache') . '</p>';

        return $html;
    }

    private static function closedText(string $reason): string
    {
        if (Access::killed()) {
            return __('AI access is turned off in wp-config.php (SOFTMINAL_CACHE_AI_DISABLED).', 'softminal-cache');
        }
        if (!Urls::available()) {
            return __('Connecting by address needs pretty permalinks. Choose any setting other than "Plain" in Settings → Permalinks.', 'softminal-cache');
        }
        unset($reason);

        return __('AI apps can only connect over https.', 'softminal-cache');
    }

    private static function headers(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
    }

    /** Send the browser back to the app: only ever to the app's registered return address. */
    private static function go(string $url): void
    {
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The app's exact registered redirect URI (Server::matchRedirect), on another host by design
        wp_redirect($url, 302, 'Softminal Cache');
    }

    /** A small page of its own, in the plugin's colours. $body is built from escaped parts above. */
    private static function page(string $title, string $body): void
    {
        if (!headers_sent()) {
            status_header(200);
            header('Content-Type: text/html; charset=utf-8');
        }
        $css = 'body{margin:0;background:#f4f5f7;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327}'
            . '.smc-box{max-width:520px;margin:48px auto;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:28px 32px}'
            . 'h1{font-size:20px;margin:0 0 16px}.smc-brand{font-size:13px;font-weight:600;color:#50575e;margin:0 0 8px}'
            . '.smc-lead{font-size:16px}.smc-facts{display:grid;grid-template-columns:auto 1fr;gap:4px 16px;margin:16px 0;font-size:14px}.smc-facts dt{color:#50575e}.smc-facts dd{margin:0}'
            . '.smc-warn{background:#fcf0e3;border-radius:8px;padding:10px 12px;font-size:14px}.smc-muted{color:#50575e;font-size:13px}'
            . '.smc-choice{border:0;padding:0;margin:20px 0}.smc-choice legend{font-weight:600;margin-bottom:8px}'
            . '.smc-choice label{display:flex;gap:10px;align-items:flex-start;border:1px solid #dcdcde;border-radius:8px;padding:12px;margin-bottom:8px;cursor:pointer;font-size:14px}'
            . '.smc-choice input{margin-top:4px}.smc-ends{display:block;margin:0 0 20px;font-size:14px}.smc-ends select{margin-left:8px;padding:4px 8px}'
            . '.smc-actions{display:flex;gap:10px;margin:8px 0 16px}.smc-actions button{height:40px;padding:0 18px;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer}'
            . '.smc-primary{background:#1d2327;color:#fff;border:1px solid #1d2327}.smc-secondary{background:#fff;color:#1d2327;border:1px solid #c3c4c7}'
            . '.smc-link{display:inline-block;padding:8px 16px;border-radius:8px;font-size:14px;font-weight:600;text-decoration:none}';

        echo '<!DOCTYPE html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow"><title>' . esc_html($title) . '</title><style>' . $css . '</style></head><body><main class="smc-box">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $css is the fixed stylesheet above
            . '<p class="smc-brand">Softminal Cache</p><h1>' . esc_html($title) . '</h1>'
            . $body // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built only from escaped parts in this class
            . '</main></body></html>';
    }
}
