<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use InvalidArgumentException;

/** Never accepts API secrets, arbitrary hosts, remote admin sessions or private code. */
final class Pairing
{
    public const ENDPOINT = 'https://cookiedesk.am/api/v1/integrations/wordpress/pair';

    /** CookieDesk page where the owner signs in and picks this site («Connect to CookieDesk»). */
    public const CONNECT_URL = 'https://cookiedesk.am/wordpress/connect';

    /** Where the banner is designed and published. */
    public const DASHBOARD_URL = 'https://cookiedesk.am/dashboard';

    private const STATE_TTL = 900;

    /** The site verification code CookieDesk gave this site's administrator. */
    public const VERIFICATION_OPTION = 'cookiedesk_cmp_site_verification';

    /** Public REST route CookieDesk reads the code from (also as ?rest_route=). */
    public const VERIFICATION_ROUTE = '/site-verification';

    public const REST_NAMESPACE = 'cookiedesk-cmp/v1';

    public static function siteOrigin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new InvalidArgumentException('Site must use a clean public HTTPS origin before pairing.');
        }
        $host = strtolower($parts['host']);
        if (! preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $host)) {
            throw new InvalidArgumentException('Public HTTPS domain required.');
        }

        return 'https://'.$host;
    }

    public static function siteUrl(string $homeUrl): string
    {
        $origin = self::siteOrigin($homeUrl);
        $path = wp_parse_url($homeUrl, PHP_URL_PATH);
        $path = is_string($path) ? rtrim($path, '/') : '';
        if (($path !== '' && (! preg_match('#\A/(?:[A-Za-z0-9_.~-]+/?)*\z#D', $path)
            || str_contains($path, '..') || str_contains($path, '//')))
            || wp_parse_url($homeUrl, PHP_URL_QUERY) !== null
            || wp_parse_url($homeUrl, PHP_URL_FRAGMENT) !== null) {
            throw new InvalidArgumentException('Unsupported WordPress home path.');
        }

        return $origin.$path;
    }

    /** @param array<string,mixed> $response
     * @return array<string,mixed> */
    public static function settingsForResponse(mixed $existing, mixed $legacyRules, array $response, string $siteOrigin, string $siteUrl): array
    {
        if (! isset($response['site_origin'],$response['site_url'],$response['public_key'],$response['cmp_origin'],$response['environment'])
            || ! is_string($response['site_origin']) || ! hash_equals($siteOrigin, $response['site_origin'])
            || ! is_string($response['site_url']) || ! hash_equals($siteUrl, $response['site_url'])
            || $response['cmp_origin'] !== 'https://cookiedesk.am'
            || $response['environment'] !== 'production'
            || ! is_string($response['public_key'])
            || ! preg_match('/\Acd_[A-Za-z0-9]{48}\z/D', $response['public_key'])) {
            throw new InvalidArgumentException('The pairing response does not match this WordPress site.');
        }
        // Preserve existing exact optional resource rules, including legacy options.
        $settings = Settings::fromStorage($existing, $legacyRules)->toArray();
        $settings['configuration'] = Configuration::fromArray([
            'schema_version' => Configuration::SCHEMA_VERSION, 'enabled' => true,
            'public_key' => $response['public_key'], 'cmp_origin' => $response['cmp_origin'],
            'environment' => 'production',
        ])->toArray();

        return Settings::fromStorage($settings)->toArray();
    }

    public function register(): void
    {
        add_action('admin_post_cookiedesk_wp_connect', [$this, 'connect']);
        add_action('admin_post_cookiedesk_wp_connect_start', [$this, 'start']);
        add_action('admin_post_cookiedesk_wp_connect_return', [$this, 'connectReturn']);
        add_action('admin_post_cookiedesk_wp_disconnect', [$this, 'disconnect']);
        add_action('admin_post_cookiedesk_wp_verify_return', [$this, 'verifyReturn']);
        add_action('rest_api_init', [self::class, 'registerVerificationRoute']);
        add_action('wp_head', [self::class, 'renderVerificationMeta'], 1);
    }

    /**
     * CookieDesk sends the administrator here with the site's verification
     * code. The plugin keeps it and shows it on the site, so CookieDesk can
     * confirm the domain without theme, DNS or hosting edits, then sends the
     * administrator back to CookieDesk to finish connecting.
     */
    public function verifyReturn(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Only a site administrator may connect CookieDesk.', '', ['response' => 403]);
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random state stored for this user replaces the nonce on this cross-site return.
        $state = isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $token = isset($_GET['token']) && is_string($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        $site = isset($_GET['site']) && is_string($_GET['site']) ? sanitize_text_field(wp_unslash($_GET['site'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $expected = get_transient(self::stateKey());
        if (! is_string($expected) || $state === '' || ! hash_equals($expected, hash('sha256', $state))) {
            $this->finish('state_mismatch');
        }
        if (! self::validVerificationCode($token) || ! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $site)) {
            $this->finish('invalid_code');
        }
        try {
            $siteUrl = self::siteUrl(home_url('/'));
        } catch (InvalidArgumentException) {
            $this->finish('https_required');
        }
        update_option(self::VERIFICATION_OPTION, $token, false);
        // The same state finishes the connection when CookieDesk sends the code back.
        set_transient(self::stateKey(), $expected, self::STATE_TTL);
        $target = add_query_arg([
            'site_url' => rawurlencode($siteUrl),
            'return' => rawurlencode(admin_url('admin-post.php?action=cookiedesk_wp_connect_return')),
            'state' => rawurlencode($state),
            'plugin_version' => rawurlencode(Plugin::VERSION),
            'check' => rawurlencode($site),
        ], self::CONNECT_URL);
        add_filter('allowed_redirect_hosts', static fn (array $hosts): array => [...$hosts, 'cookiedesk.am']);
        wp_safe_redirect($target);
        exit;
    }

    public static function validVerificationCode(mixed $code): bool
    {
        return is_string($code) && preg_match('/\A[a-f0-9]{64}\z/D', $code) === 1;
    }

    /** The code this site shows, or null before an administrator connected it. */
    public static function verificationCode(): ?string
    {
        $code = get_option(self::VERIFICATION_OPTION, '');

        return self::validVerificationCode($code) ? $code : null;
    }

    public static function registerVerificationRoute(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::VERIFICATION_ROUTE, [
            'methods' => 'GET',
            'callback' => [self::class, 'verificationResponse'],
            // Public on purpose: the code proves the domain, like a meta tag; it grants nothing.
            'permission_callback' => '__return_true',
        ]);
    }

    public static function verificationResponse(): \WP_REST_Response
    {
        $response = new \WP_REST_Response(['token' => self::verificationCode()]);
        $response->header('Cache-Control', 'no-store, max-age=0');
        $response->header('X-Robots-Tag', 'noindex');

        return $response;
    }

    /** The same code as a meta tag, for sites whose REST API a security plugin closed. */
    public static function renderVerificationMeta(): void
    {
        $code = self::verificationCode();
        if ($code !== null) {
            echo '<meta name="cookiedesk-site" content="'.esc_attr($code).'">'."\n";
        }
    }

    /** Manual path: the owner pastes a one-time code from CookieDesk. */
    public function connect(): void
    {
        $this->requireAdmin('cookiedesk_wp_connect');
        check_admin_referer('cookiedesk_wp_connect');
        $raw = isset($_POST['pairing_code']) && is_string($_POST['pairing_code'])
            ? trim(sanitize_text_field(wp_unslash($_POST['pairing_code']))) : '';
        $this->pair($raw);
    }

    /**
     * One-click path: send the administrator to CookieDesk to sign in and pick
     * this site. A random state, kept only for this user and 15 minutes, must
     * come back with the code.
     */
    public function start(): void
    {
        $this->requireAdmin('cookiedesk_wp_connect_start');
        try {
            $siteUrl = self::siteUrl(home_url('/'));
        } catch (InvalidArgumentException) {
            $this->finish('https_required');
        }
        $state = wp_generate_password(32, false, false);
        set_transient(self::stateKey(), hash('sha256', $state), self::STATE_TTL);
        $target = add_query_arg([
            'site_url' => rawurlencode($siteUrl),
            'return' => rawurlencode(admin_url('admin-post.php?action=cookiedesk_wp_connect_return')),
            'state' => rawurlencode($state),
            'plugin_version' => rawurlencode(Plugin::VERSION),
        ], self::CONNECT_URL);
        add_filter('allowed_redirect_hosts', static fn (array $hosts): array => [...$hosts, 'cookiedesk.am']);
        wp_safe_redirect($target);
        exit;
    }

    /** CookieDesk sends the administrator back here with a one-time code. */
    public function connectReturn(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Only a site administrator may connect CookieDesk.', '', ['response' => 403]);
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random state stored for this user replaces the nonce on this cross-site return.
        $state = isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $code = isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $expected = get_transient(self::stateKey());
        delete_transient(self::stateKey());
        if (! is_string($expected) || $state === '' || ! hash_equals($expected, hash('sha256', $state))) {
            $this->finish('state_mismatch');
        }
        $this->pair($code);
    }

    private static function stateKey(): string
    {
        return 'cookiedesk_cmp_connect_'.get_current_user_id();
    }

    /** Exchanges a one-time code for this site's public CookieDesk configuration. */
    private function pair(string $raw): never
    {
        if (! preg_match('/\Awp_[A-Za-z0-9_-]{43}\z/D', $raw)) {
            $this->finish('invalid_code');
        }
        try {
            $siteOrigin = self::siteOrigin(home_url('/'));
            $siteUrl = self::siteUrl(home_url('/'));
        } catch (InvalidArgumentException) {
            $this->finish('https_required');
        }
        $response = wp_safe_remote_post(self::ENDPOINT, [
            'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'blocking' => true,
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body' => wp_json_encode(['pairing_code' => $raw, 'site_origin' => $siteOrigin, 'site_url' => $siteUrl, 'plugin_version' => Plugin::VERSION]),
        ]);
        if (is_wp_error($response)) {
            $this->finish('network_failed');
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status === 426) {
            $this->finish('update_required');
        }
        if ($status === 409) {
            $this->finish('code_or_site_changed');
        }
        if ($status === 429) {
            $this->finish('rate_limited');
        }
        if ($status !== 200) {
            $this->finish('verification_failed');
        }
        $body = wp_remote_retrieve_body($response);
        if (! is_string($body) || strlen($body) > 2048) {
            $this->finish('invalid_response');
        }
        $data = json_decode($body, true);
        if (! is_array($data)) {
            $this->finish('invalid_response');
        }
        try {
            $stored = self::settingsForResponse(
                get_option(Configuration::OPTION_NAME, Settings::defaults()),
                get_option('cookiedesk_cmp_resource_rules', ResourceRules::defaults()),
                $data, $siteOrigin, $siteUrl
            );
        } catch (InvalidArgumentException) {
            $this->finish('invalid_response');
        }
        update_option(Configuration::OPTION_NAME, $stored, false);
        do_action('cookiedesk_cmp_lifecycle_changed', 'paired', get_current_blog_id(), false);
        $this->finish('connected');
    }

    public function disconnect(): void
    {
        $this->requireAdmin('cookiedesk_wp_disconnect');
        try {
            $stored = Settings::fromStorage(get_option(Configuration::OPTION_NAME, Settings::defaults()),
                get_option('cookiedesk_cmp_resource_rules', ResourceRules::defaults()))->toArray();
            $stored['configuration']['enabled'] = false;
            // Remove old site binding; never leave stale public key active on another blog.
            $stored['configuration']['public_key'] = '';
            $stored['configuration']['cmp_origin'] = '';
            $stored = Settings::fromStorage($stored)->toArray();
            update_option(Configuration::OPTION_NAME, $stored, false);
        } catch (InvalidArgumentException) {
            $this->finish('invalid_settings');
        }
        do_action('cookiedesk_cmp_lifecycle_changed', 'disconnected', get_current_blog_id(), false);
        $this->finish('disconnected');
    }

    private function requireAdmin(string $nonceAction): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Only a site administrator may connect CookieDesk.', '', ['response' => 403]);
        }
        check_admin_referer($nonceAction);
    }

    private function finish(string $status): never
    {
        wp_safe_redirect(add_query_arg(['page' => 'cookiedesk-cmp', 'cd_connect' => $status], admin_url('options-general.php')));
        exit;
    }
}
