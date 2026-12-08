<?php

namespace Builderius\Bundle\ThemeBundle\Cache;

/**
 * Who may be served a cached page, and under which key it is stored.
 *
 * Both halves of the page cache ask this class, and that is the point. The
 * reader is a boot service that answers a hit before WordPress has finished
 * loading plugins; the writer is a hook at the end of rendering. They used to
 * decide for themselves:
 *
 *   - the reader refused any request carrying a login, auth or user-switching
 *     cookie;
 *   - the writer refused on `is_user_logged_in()`.
 *
 * Those are not the same question, and the gap between them was a hole. PRO's
 * "preview as guest" sets the current user to 0 at `wp` priority 0, so
 * `is_user_logged_in()` is false while the developer's login cookie is still in
 * the request - and the admin bar is rendered back in around `wp_body_open` and
 * `wp_footer`. The writer stored that page, admin bar and all, under the public
 * key, and the next anonymous visitor was served it.
 *
 * The invariant is now one line of code instead of two opinions: WRITE ONLY WHAT
 * A HIT COULD HAVE SERVED. Anything the reader would turn away is something the
 * writer must not store, whoever WordPress currently thinks is logged in.
 *
 * Nothing here may consult a filter. The reader runs before any plugin has had a
 * chance to add one, so a key or a bypass that depended on `apply_filters` would
 * be computed one way on the way in and another on the way out. The write-side
 * `builderius_should_cache_page` filter lives in the writer for that reason: it
 * can only ever make the cache smaller, which is safe asymmetry.
 */
final class PageCacheKey
{
    /**
     * The prefix every cached page shares, and the one every invalidation
     * clears. Entries that are not pages - builder preview scratch data - live
     * in the same pool and deliberately do not carry it.
     */
    public const PREFIX = 'published-';

    /**
     * The counter that makes a publish invalidate by construction rather than by
     * timing.
     *
     * Autoloaded, and read on the hit path - which costs nothing, because the
     * kernel has already read an option of its own by the time the reader runs,
     * so WordPress's autoloaded options are in memory either way.
     */
    public const EPOCH_OPTION = 'builderius_page_cache_epoch';

    /**
     * Cookies that mean this visitor's page is their own.
     *
     * Matched as a prefix on the cookie NAME, so the per-site hash that
     * WordPress and WooCommerce append is covered.
     *
     * These are not stored at all, rather than stored under a key that varies
     * by cookie. Varying would be the obvious repair, and it is the wrong one: a
     * key built from cookie VALUES gives every visitor carrying an analytics id
     * a cache entry of their own, in a pool with no pruning and a lazy 10-hour
     * expiry. The directory grows until the disk notices. Refusing to cache a
     * personalised page costs one render; varying on it costs the cache.
     *
     * `wp-postpass_` is the one that makes this a disclosure rather than an
     * annoyance. It is set when a visitor types the password for a protected
     * post, and under the old key every cookie-bearing visitor shared one copy
     * of each page - so a post unlocked by one anonymous visitor could be served,
     * unlocked, to the next.
     */
    private const PERSONAL = [
        'wp-postpass_',
        'comment_author_',
        'woocommerce_items_in_cart',
        'woocommerce_cart_hash',
        'wp_woocommerce_session_',
        // PRO's "preview as" switcher. The developer behind it is caught by the
        // login cookie below, but a page rendered as somebody else is never
        // anybody's but theirs.
        'builderius_canvas_preview_user',
    ];

    /**
     * Whether a cached copy of this request could legitimately be served to
     * whoever is making it.
     *
     * @param array $server  $_SERVER
     * @param array $cookies $_COOKIE
     */
    public static function canServe(array $server, array $cookies): bool
    {
        if (strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            return false;
        }

        foreach (self::authCookieNames() as $name) {
            if (isset($cookies[$name])) {
                return false;
            }
        }

        // A safety net for the constants above, which wp-settings.php defines in
        // wp_cookie_constants() before it loads active plugins - so they are
        // there when the reader runs. If that ever stops being true, a logged-in
        // visitor must not quietly become cacheable.
        foreach (array_keys($cookies) as $name) {
            if (str_starts_with((string)$name, 'wordpress_logged_in_')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the HTML just rendered may be stored for anonymous visitors.
     *
     * The writer used to decide this for itself, with `!is_user_logged_in()`,
     * and that is a different question from the one the reader asks. PRO's
     * "preview as guest" is where they disagree: it sets the current user to 0
     * at `wp` priority 0, so `is_user_logged_in()` is false while the
     * developer's login cookie is still in the request, and the admin bar is
     * rendered back in around `wp_body_open` and `wp_footer`. The writer stored
     * that page under the public key and the next visitor was served it.
     *
     * It lives here rather than in the hook so that it can be exercised against
     * a real WordPress - the hook ends in `echo $html; exit;`, which no test can
     * call - and so that there is one place where the question is answered.
     *
     * `is_user_logged_in()` is kept beside canServe(). It is redundant for every
     * case anybody has found, and it is one function call against storing
     * somebody's personalised page in public.
     *
     * @param array     $server     $_SERVER
     * @param array     $cookies    $_COOKIE
     * @param int|false $statusCode what http_response_code() answered
     */
    public static function shouldStore(array $server, array $cookies, $statusCode): bool
    {
        if (!self::canServe($server, $cookies) || is_user_logged_in()) {
            return false;
        }

        // Only 200s. The reader serves a hit with `echo $value; exit;` long
        // before WordPress decides a status, so it cannot replay one - a cached
        // 404 body would go out as 200 on every later request, turning every
        // missing URL into a soft 404. It would also let any bot hitting random
        // paths grow the cache without bound.
        if (false !== $statusCode && 200 !== (int)$statusCode) {
            return false;
        }

        /**
         * Last word on whether this page is cacheable.
         *
         * Write-side only, because the reader runs before any plugin can add a
         * filter - so this can make the cache smaller but never larger, and the
         * two sides cannot disagree about a page that IS stored. It is the only
         * way to exclude a URL, or to turn the page cache off, until there is a
         * setting for it.
         *
         * @param bool $shouldCache
         */
        return (bool)apply_filters('builderius_should_cache_page', true);
    }

    /**
     * The key this request's HTML is stored under, or null if it must not be
     * cached at all.
     *
     * @param string $requestUri $_SERVER['REQUEST_URI']
     * @param array  $cookies    $_COOKIE
     */
    public static function forRequest(string $requestUri, array $cookies): ?string
    {
        foreach (array_keys($cookies) as $name) {
            foreach (self::PERSONAL as $personal) {
                if (str_starts_with(strtolower((string)$name), $personal)) {
                    return null;
                }
            }
        }

        // The `/`, `.` and `:` stripping is the original. It collides -
        // `/blog/post-1` and `/blogpost-1` land on one entry - and that is a
        // separate fix with a separate blast radius.
        $path = str_replace(['/', '.', ':'], '', $requestUri);

        return self::PREFIX . self::epoch() . '-' . ($path === '' ? 'index' : $path);
    }

    /**
     * The generation every key currently belongs to.
     *
     * This is what closes the publish race, and it closes it by construction
     * rather than by being quick. Publishing used to clear the cache on
     * `builderius_release_before_publish` - before `wp_update_post` had moved the
     * release to `publish`, and long before the CSS and JS were rewritten. A
     * visitor arriving in that window rendered the OLD release and stored it for
     * the full ten hours, and the release post's own `clean_post_cache` does not
     * help because the hook that listens to it skips every `builderius*` post
     * type. Clearing at the END of the publish instead only moves the window: a
     * request that started before the clear and finishes after it still writes
     * what it rendered.
     *
     * With a generation in the key there is no window to move. A request that
     * read epoch 5 writes under epoch 5 whatever happens meanwhile, and once the
     * publish has bumped it to 6 nothing will ever ask for a 5 key again. The
     * stale entry is not served; it is simply unreachable, and the clear that
     * accompanies the bump removes it.
     *
     * A missing option reads as generation 0, on both sides, which is all that
     * matters.
     */
    private static function epoch(): string
    {
        $epoch = get_option(self::EPOCH_OPTION, null);

        if ($epoch === null) {
            /*
             * Absent, so create it - autoloaded, with the generation it already
             * reads as.
             *
             * Not housekeeping: an option that does not exist is not in
             * `alloptions`, so WordPress runs a single-row query for it and
             * remembers the miss only for the rest of the request. That is one
             * query per request, measured, on the hit path - where the entire
             * point is to answer without working. It would have been every site
             * that had published before this code shipped, until its next
             * publish.
             */
            if (function_exists('add_option')) {
                add_option(self::EPOCH_OPTION, '0', '', true);
            }

            return '0';
        }

        return $epoch === false || $epoch === '' ? '0' : (string)(int)$epoch;
    }

    /**
     * Move every cached page out of reach. Called by the publish flow.
     *
     * Two publishes landing in the same instant can read the same counter and
     * write the same next value, which reopens the window for that one pair. The
     * clear that goes with the bump still happens, so the cost is one stale page
     * for ten hours in a case that needs two publishes inside one read-modify-
     * write. A lock would be a heavier promise than the problem deserves.
     *
     * Autoloaded on purpose: the reader asks for this on the hit path, and an
     * option it has to fetch on its own is a query per cached page view.
     */
    public static function bumpEpoch(): void
    {
        update_option(self::EPOCH_OPTION, (string)((int)get_option(self::EPOCH_OPTION) + 1), true);
    }

    /**
     * The cookie names WordPress uses for a session, as far as this request can
     * tell. Guarded because a test, and WP-CLI, reach this code with no cookie
     * constants defined at all.
     *
     * @return string[]
     */
    private static function authCookieNames(): array
    {
        $names = [];
        foreach (['LOGGED_IN_COOKIE', 'AUTH_COOKIE', 'SECURE_AUTH_COOKIE', 'BUILDERIUS_USER_SWITCHING_OLDUSER_COOKIE'] as $constant) {
            if (defined($constant)) {
                $names[] = (string)constant($constant);
            }
        }

        return $names;
    }
}
