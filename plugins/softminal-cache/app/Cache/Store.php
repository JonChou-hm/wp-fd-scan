<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Debug\Log;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Captures a page WordPress just built and stores it for the next visitor.
 */
final class Store
{
    /** @var string */
    private $buffer = '';

    /** @var string|null */
    private $file = null;

    /** @var string|null Where this page also goes for the web server to send without PHP (StaticCopies). */
    private $staticFile = null;

    /** @var string "page", "404" or "feed": what the current request is, when 404s and feeds are cached. */
    private $kind = 'page';

    /** @var string|null Key of the logged-in session whose private copy this request will create. */
    private $userKey = null;

    /** Most 404 copies kept, so bots requesting random URLs cannot fill the disk. */
    const MAX_404_COPIES = 1000;

    public function start(): void
    {
        if (!PageCache::isActive()) {
            return;
        }

        $this->userKey = null;
        $this->kind = Config::get()['cache_404_feeds'] && !is_user_logged_in() ? $this->requestKind() : 'page';
        $reason = $this->bypassReason();
        $this->sendHeader($reason === null ? 'MISS' : 'BYPASS: ' . $reason);
        Log::request($reason === null ? 'MISS' : 'BYPASS', (string) $reason);
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only looked at by Rules, which checks it
        if ($reason === null && !Rules::isOwnVisit($_SERVER)) {
            Rules::count(Config::root(), 'm');
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only read by Rules, which validates every part before use
        $server = $_SERVER;
        // phpcs:enable
        $runtime = Config::runtime();
        $root = $this->userKey !== null ? Rules::userRoot(Config::root(), $this->userKey) : Config::root();
        $file = Rules::cacheFile($root, Rules::host($server), Rules::path($server), Rules::isHttps($server), Rules::wantsMobileCopy($server, $runtime));
        if ($file !== null && $this->kind === 'feed') {
            $file = Rules::sideFile(Config::root(), 'feeds', (string) Rules::cacheFile(Config::root(), Rules::host($server), Rules::path($server), Rules::isHttps($server)));
        } elseif ($file !== null && $this->kind === '404') {
            $file = Rules::sideFile(Config::root(), '404', $file);
        }

        if ($reason !== null) {
            return;
        }
        if ($file === null) {
            return;
        }

        $this->file = $file;
        if ($this->kind === 'page' && $this->userKey === null && StaticCopies::active(Config::get())) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only read by Rules and StaticCopies, which validate every part
            $this->staticFile = StaticCopies::targetFor($server, $_COOKIE, $runtime, StaticCopies::https(), StaticCopies::slash());
        }
        ob_start([$this, 'capture']);
    }

    /** Output-buffer callback: collect the page, store it at the end, pass it through unchanged. */
    public function capture(string $chunk, int $phase): string
    {
        // ob_clean() / ob_end_clean() by a theme or plugin: that output is thrown away, not sent, so it is not the page.
        if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
            $this->buffer = '';

            return '';
        }
        $this->buffer .= $chunk;
        if (($phase & PHP_OUTPUT_HANDLER_FINAL) && $this->file !== null) {
            $contents = $this->storable($this->buffer) ? $this->contents($this->buffer) : null;
            if ($contents !== null && $this->userKey !== null) {
                // Private pages: make sure the folder cannot be listed or fetched before anything goes into it.
                Files::ensureDir(Config::root() . 'users');
            }
            if ($contents !== null && Files::write($this->file, $contents)) {
                Log::stored();
                if ($this->staticFile !== null) {
                    StaticCopies::store($this->staticFile, $contents);
                }
                if ($this->userKey !== null) {
                    UserCopies::remember(get_current_user_id(), $this->userKey);
                }
            }
            if ($this->userKey !== null && !headers_sent()) {
                // One person's page: browsers may keep it, shared caches and CDNs must not.
                header('Cache-Control: private, max-age=0, must-revalidate');
            }
        }

        return $chunk;
    }

    /**
     * Why a logged-in visitor's page must stay live, or null when it may be stored: either they are
     * not logged in, or the feature is on and this is a session WordPress itself has validated.
     * Sets $userKey for the second case.
     */
    private function loggedInReason(): ?string
    {
        if (!is_user_logged_in()) {
            return null;
        }
        if (!Config::get()['logged_in_cache']) {
            return 'logged-in';
        }
        // Authors, editors and admins see live data in the admin bar and edit links.
        if (current_user_can('edit_posts')) {
            return 'staff';
        }

        $runtime = Config::runtime();
        $key = Rules::userKey($_COOKIE, $runtime); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules checks the shape before using it
        $cookie = $_COOKIE[Config::loginCookie()] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only handed to WordPress's own validator
        // The copy is keyed by this cookie, so the cookie must be the credential that logged this user in.
        if ($key === null || !is_string($cookie) || wp_validate_auth_cookie($cookie, 'logged_in') !== get_current_user_id()) {
            return 'session';
        }

        $this->userKey = $key;

        return null;
    }

    /** What this request is, once WordPress has decided (template_redirect). */
    private function requestKind(): string
    {
        if (is_feed()) {
            return 'feed';
        }

        return is_404() ? '404' : 'page';
    }

    /** The bytes to store for this kind of request, or null when they cannot be stored safely. */
    private function contents(string $body): ?string
    {
        if ($this->kind === 'feed') {
            // Feed copies start with one Content-Type line so they are served as XML, not HTML.
            $type = $this->responseHeader('content-type');

            return $type !== null && preg_match('#^[a-z0-9.+/-]+(; ?charset=[A-Za-z0-9_-]+)?$#i', $type) ? 'Content-Type: ' . $type . "\n" . $body : null;
        }

        return $body . "\n<!-- Cached by Softminal Cache on " . gmdate('Y-m-d H:i:s') . " UTC -->\n";
    }

    /** Value of a header WordPress has queued for this response, or null. */
    private function responseHeader(string $name): ?string
    {
        foreach (headers_list() as $header) {
            if (stripos($header, $name . ':') === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }

        return null;
    }

    /** WordPress-level reasons a page must stay live, on top of the request rules. */
    private function bypassReason(): ?string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Rules only compares names and validates values
        $reason = Rules::bypassReason($_SERVER, $_COOKIE, Config::runtime());
        if ($reason !== null) {
            return $reason;
        }

        $loggedIn = $this->loggedInReason();
        if ($loggedIn !== null) {
            return $loggedIn;
        }

        $checks = [
            'admin'     => is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST),
            'search'    => is_search(),
            'preview'   => is_preview() || is_customize_preview(),
            'feed'      => (is_feed() && $this->kind !== 'feed') || is_trackback() || is_robots(),
            'not-found' => is_404() && $this->kind !== '404',
            'password'  => post_password_required(),
            'private'   => is_singular() && get_post_status() !== 'publish',
            'builder'   => Compat::builderRequest() !== null,
            'shop'      => $this->isShopPage(),
            'donotcachepage' => defined('DONOTCACHEPAGE') && DONOTCACHEPAGE,
            'post-setting' => PostOptOut::currentIsOff(),
            'mobile-mismatch' => $this->mobileMismatch(),
        ];
        foreach ($checks as $reason => $hit) {
            if ($hit) {
                return $reason;
            }
        }

        /**
         * Return a short reason to keep the current page out of the cache.
         *
         * @param string|null $reason
         */
        $reason = apply_filters('softminal_cache_bypass', null);

        return is_string($reason) && $reason !== '' ? sanitize_key($reason) : null;
    }

    /**
     * With separate phone copies, the copy is chosen by Rules::isMobile() but the page is built using
     * WordPress's wp_is_mobile() (which themes and plugins can filter). If they disagree, storing the page
     * would put it under the wrong copy, so it is left out.
     */
    private function mobileMismatch(): bool
    {
        if (!Config::get()['mobile_cache']) {
            return false;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared by Rules
        return wp_is_mobile() !== Rules::isMobile($_SERVER);
    }

    /** Cart, checkout, account and receipt pages of WooCommerce, FluentCart and EDD. */
    private function isShopPage(): bool
    {
        foreach (['is_cart', 'is_checkout', 'is_account_page'] as $woo) {
            if (function_exists($woo) && $woo()) {
                return true;
            }
        }
        if (function_exists('edd_is_checkout') && edd_is_checkout()) {
            return true;
        }

        $store = get_option('fluent_cart_store_settings', []);
        if (is_array($store)) {
            $ids = [];
            foreach (['cart_page_id', 'checkout_page_id', 'receipt_page_id', 'customer_profile_page_id', 'custom_payment_page_id', 'registration_page_id', 'login_page_id'] as $key) {
                if (!empty($store[$key])) {
                    $ids[] = (int) $store[$key];
                }
            }
            if ($ids && is_page($ids)) {
                return true;
            }
        }

        return false;
    }

    /** Checks that can only be made once the page is complete. */
    private function storable(string $html): bool
    {
        if (defined('DONOTCACHEPAGE') && DONOTCACHEPAGE) {
            return false;
        }
        if (http_response_code() !== ($this->kind === '404' ? 404 : 200)) {
            return false;
        }
        foreach (headers_list() as $header) {
            $lower = strtolower($header);
            $wanted = $this->kind === 'feed' ? 'xml' : 'text/html';
            if (strpos($lower, 'content-type:') === 0 && strpos($lower, $wanted) === false) {
                return false;
            }
            if (strpos($lower, 'cache-control:') === 0 && $this->blocksStoring(trim(substr($header, 14)))) {
                return false;
            }
            // A page that hands out a cookie was made for one visitor's new session; language cookies are the exception.
            if (strpos($lower, 'set-cookie:') === 0 && !self::harmlessCookie(trim(substr($header, 11)))) {
                return false;
            }
            // A per-response CSP nonce cannot be replayed from a stored copy.
            if (strpos($lower, 'content-security-policy:') === 0 && strpos($lower, "'nonce-") !== false) {
                return false;
            }
        }

        if ($this->kind === 'feed') {
            return strlen($html) > 100;
        }
        if ($this->kind === '404' && $this->tooMany404s()) {
            return false;
        }
        if ($this->userKey !== null && !UserCopies::canStore($this->userKey)) {
            return false;
        }

        return strlen($html) > 255 && stripos($html, '</html>') !== false;
    }

    /** Cookies that only remember a language choice: the page itself is the same for everyone at that address. */
    private static function harmlessCookie(string $setCookie): bool
    {
        $name = trim((string) strtok($setCookie, '='));
        /**
         * Cookie names a page may set and still be stored for everyone.
         *
         * @param list<string> $names
         */
        $harmless = apply_filters('softminal_cache_harmless_cookies', ['pll_language', '_icl_current_language', 'wp_lang']);

        return $name !== '' && in_array($name, (array) $harmless, true);
    }

    /**
     * Whether a Cache-Control value means "do not store". WordPress itself sends its no-cache headers on 404
     * pages and on every page for a logged-in user; for those two cases (which the site opted in to) exactly
     * that header is tolerated. Anything else saying no-store or private, such as a plugin's own header, still wins.
     */
    private function blocksStoring(string $value): bool
    {
        $lower = strtolower($value);
        if (strpos($lower, 'no-store') === false && strpos($lower, 'private') === false) {
            return false;
        }
        if ($this->kind === '404' || $this->userKey !== null) {
            $core = wp_get_nocache_headers();

            return $lower !== strtolower((string) ($core['Cache-Control'] ?? ''));
        }

        return true;
    }

    private function tooMany404s(): bool
    {
        return count((array) glob(Config::root() . '404/*.html')) >= self::MAX_404_COPIES;
    }

    private function sendHeader(string $value): void
    {
        if (!headers_sent()) {
            if (Config::get()['status_header']) {
                header('X-Softminal-Cache: ' . $value);
            }
            if (Config::get()['mobile_cache']) {
                header('Vary: User-Agent, Sec-CH-UA-Mobile', false);
            }
            if (Config::get()['logged_in_cache']) {
                header('Vary: Cookie', false);
            }
        }
    }
}
