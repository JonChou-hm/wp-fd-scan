<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The settings explained for AI apps: what each one does in one line, and the screen's "May break"
 * note where it has one. Written in English for the AI (it answers the owner in their own language).
 * Paths are dotted: `modules.js.defer`.
 */
final class SettingsGuide
{
    /** One line per setting. */
    const MEANINGS = [
        'enabled'                => 'Page cache: serve saved copies of pages to visitors who are not logged in.',
        'safe_mode'              => 'Safe Mode: all file optimisations off, page cache still on. Change it with the set_safe_mode tool.',
        'mobile_cache'           => 'Keep a separate saved copy for phones (only needed when the theme sends different HTML to phones).',
        'stale_while_revalidate' => 'Serve the old copy while a new one is built in the background.',
        'cache_404_feeds'        => 'Also save "not found" pages and RSS feeds.',
        'logged_in_cache'        => 'Private saved copies for logged-in users who cannot edit posts (customers, members).',
        'browser_cache'          => 'Tell browsers to keep images, styles and scripts (server rules).',
        'compression'            => 'Send smaller files with GZIP or Brotli (server rules).',
        'static_serving'         => 'The web server sends saved pages to visitors with no cookies without running PHP. Only the owner can change this, on the Cache screen: it edits server rules and must pass a test there.',
        'status_header'          => 'Send the X-Softminal-Cache header (HIT, MISS, BYPASS) so the cache can be checked.',
        'preload_after_purge'    => 'Rebuild pages in the background after the cache is cleared.',
        'preload_speed'          => 'How fast preload runs: auto, slow, normal or fast.',
        'lifetime'               => 'How long a saved page is kept, in seconds.',
        'exclusions'             => 'Addresses that are never cached, one per line (a part of the address, or ~regex).',
        'cookies'                => 'Extra cookie names that mean "never cache this visit", one per line.',
        'ignored_params'         => 'Query parameters ignored when saving pages (tracking tags like utm_*), one per line.',
        'user_agents'            => 'Browsers (parts of the user agent) that never get a saved page, one per line.',
        'lifetime_rules'         => 'Different cache lifetimes for some addresses: list of {pattern, lifetime}.',
        'purge_urls'             => 'Pages also cleared whenever any post changes, one path per line.',
        'admin_bar_roles'        => 'Roles besides administrators that see the Purge menu in the admin bar. Not changed through AI.',

        'modules.bloat.emoji'          => 'Remove the WordPress emoji script.',
        'modules.bloat.embeds'         => 'Remove the WordPress embeds script.',
        'modules.bloat.dashicons'      => 'Remove the Dashicons icon font for visitors.',
        'modules.bloat.xmlrpc'         => 'Turn off XML-RPC.',
        'modules.bloat.head_links'     => 'Remove extra links from the page head (RSD, WLW, shortlink, generator).',
        'modules.bloat.self_pingbacks' => 'Stop pingbacks from the site to itself.',
        'modules.bloat.query_strings'  => 'Remove version numbers (?ver=) from file addresses.',
        'modules.bloat.heartbeat'      => 'Background admin activity (Heartbeat): default, 60 or 120 seconds, or frontend (off for visitors).',
        'modules.bloat.revisions'      => 'Revisions kept per post: 0 (WordPress default), 3, 5, 10 or 20.',
        'modules.bloat.block_css'      => 'Leave out block styles on pages without blocks.',
        'modules.bloat.feeds'          => 'Turn off RSS feeds.',
        'modules.bloat.google_fonts'   => 'Remove Google Fonts completely.',
        'modules.bloat.rest_anonymous' => 'Close the WordPress REST API to visitors who are not logged in.',
        'modules.bloat.cart_fragments' => 'Stop WooCommerce cart fragments on pages without a cart.',
        'modules.bloat.woo_assets'     => 'Load WooCommerce files only on shop pages.',
        'modules.bloat.autosave'       => 'Editor autosave interval in seconds: 0 (WordPress default), 120, 300 or 600.',

        'modules.js.minify'         => 'Make script files smaller (minify JS).',
        'modules.js.defer'          => 'Load scripts after the page is visible (defer JS).',
        'modules.js.jquery_migrate' => 'Remove jQuery Migrate.',
        'modules.js.delay'          => 'Wait for the visitor (scroll, tap, key) before running scripts (delay JS).',
        'modules.js.combine'        => 'Combine scripts into one file.',
        'modules.js.exclusions'     => 'Scripts the JS options leave alone (part of the address or handle), list.',

        'modules.css.minify'     => 'Make style files smaller (minify CSS).',
        'modules.css.combine'    => 'Combine style files into one.',
        'modules.css.critical'   => 'Show the first screen sooner with critical CSS. Needs critical CSS made in the browser (Optimize screen).',
        'modules.css.unused'     => 'Remove unused CSS. Needs the CSS made in the browser (Optimize screen).',
        'modules.css.exclusions' => 'Style files the CSS options leave alone, list.',
        'modules.css.safelist'   => 'CSS selectors always kept when unused CSS is removed, list.',

        'modules.html.minify' => 'Make the page code smaller (minify HTML).',

        'modules.fonts.local_google' => 'Host Google Fonts on this site.',
        'modules.fonts.swap'         => 'Show text while fonts load (font-display: swap).',
        'modules.fonts.preload'      => 'Load the main fonts first.',

        'modules.images.lazy'             => 'Lazy-load images.',
        'modules.images.first'            => 'How many of the first images load straight away (not lazy).',
        'modules.images.iframes'          => 'Lazy-load videos and embeds.',
        'modules.images.dimensions'       => 'Add missing image width and height.',
        'modules.images.webp'             => 'Serve WebP copies of images.',
        'modules.images.avif'             => 'Serve AVIF copies of images.',
        'modules.images.quality'          => 'Quality of WebP and AVIF copies (1 to 100).',
        'modules.images.youtube'          => 'Show a preview picture instead of the YouTube player until clicked.',
        'modules.images.backgrounds'      => 'Lazy-load background images.',
        'modules.images.preload_lcp'      => 'Load the main (largest) image first.',
        'modules.images.lazy_render'      => 'Draw far-down sections only when they are needed.',
        'modules.images.render_selectors' => 'Sections drawn late (CSS selectors), list.',
        'modules.images.compress'         => 'Compress new uploads.',
        'modules.images.compress_quality' => 'Compression quality for uploads.',
        'modules.images.resize'           => 'Shrink very large uploads.',
        'modules.images.max_side'         => 'Longest side in pixels for very large uploads.',
        'modules.images.gravatar'         => 'Keep Gravatar pictures on this site.',

        'modules.script-manager.rules' => 'Script Manager: scripts and styles not loaded on some pages, list of rules.',

        'modules.cdn.enabled'    => 'Serve files from a CDN address.',
        'modules.cdn.urls'       => 'CDN addresses.',
        'modules.cdn.types'      => 'Which files go through the CDN.',
        'modules.cdn.exclusions' => 'Files never sent through the CDN, list.',

        'modules.hints.preconnect'             => 'Connect early to these sites, list.',
        'modules.hints.dns_prefetch'           => 'Look up these sites early, list.',
        'modules.hints.preload'                => 'Load these files first, list.',
        'modules.hints.speculation'            => 'Open the next page before the click (speculative loading): auto, off, prefetch or prerender.',
        'modules.hints.eagerness'              => 'When speculative loading starts: auto, conservative, moderate or eager.',
        'modules.hints.speculation_exclusions' => 'Addresses never opened early, list.',

        'modules.fragments.widgets'   => 'Cache widgets.',
        'modules.fragments.logged_in' => 'Also cache widgets for logged-in users.',
        'modules.fragments.lifetime'  => 'How long a cached widget is kept, in seconds.',
    ];

    /** The screen's "May break" notes, for when the setting is turned on. */
    const MAY_BREAK = [
        'modules.js.defer'             => 'sliders and pop-ups that run before the page shows',
        'modules.js.delay'             => 'chat widgets, analytics, cookie banners',
        'modules.js.combine'           => 'scripts that expect a specific load order',
        'modules.css.combine'          => 'layouts that depend on the order styles load in',
        'modules.css.critical'         => 'a short flash of unstyled content lower down',
        'modules.css.unused'           => 'styles of things scripts add later',
        'modules.html.minify'          => 'text with special spacing, like poems',
        'modules.images.lazy_render'   => 'links that jump to these sections',
        'modules.fragments.widgets'    => 'widgets that differ for each visitor, like a random quote',
        'modules.bloat.query_strings'  => 'visitors can keep old files after updates',
        'modules.bloat.block_css'      => 'blocks from widgets or the theme lose styles',
        'modules.bloat.google_fonts'   => 'your site will look different',
        'modules.bloat.rest_anonymous' => 'themes or plugins that load posts with JavaScript',
        'modules.bloat.cart_fragments' => 'a header mini cart can show an old count',
        'modules.bloat.woo_assets'     => 'product widgets in a sidebar or footer',
        'modules.cdn.enabled'          => 'images and styles, if the CDN does not copy from this site',
    ];

    /**
     * Every setting with its value, meaning and note.
     *
     * @param array<string, mixed> $settings
     * @return list<array{setting: string, value: mixed, meaning: string, may_break?: string}>
     */
    public static function describe(array $settings): array
    {
        $list = [];
        foreach (self::flatten($settings) as $path => $value) {
            if ($path === 'version') {
                continue;
            }
            $item = ['setting' => $path, 'value' => $value, 'meaning' => self::MEANINGS[$path] ?? ''];
            if (isset(self::MAY_BREAK[$path])) {
                $item['may_break'] = self::MAY_BREAK[$path];
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * What changed between two settings arrays, with the "May break" note of each setting that was turned on.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return list<array{setting: string, before: mixed, after: mixed, may_break?: string}>
     */
    public static function changes(array $before, array $after): array
    {
        $old     = self::flatten($before);
        $changes = [];
        foreach (self::flatten($after) as $path => $value) {
            if (array_key_exists($path, $old) && $old[$path] === $value) {
                continue;
            }
            $item = ['setting' => $path, 'before' => $old[$path] ?? null, 'after' => $value];
            if (isset(self::MAY_BREAK[$path]) && $value === true) {
                $item['may_break'] = self::MAY_BREAK[$path];
            }
            $changes[] = $item;
        }

        return $changes;
    }

    /**
     * Settings as dotted paths. Lists stay whole values; only the modules are opened up.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function flatten(array $settings): array
    {
        $flat = [];
        foreach ($settings as $key => $value) {
            if ($key === 'modules' && is_array($value)) {
                foreach ($value as $module => $fields) {
                    foreach (is_array($fields) ? $fields : [] as $field => $fieldValue) {
                        $flat['modules.' . $module . '.' . $field] = $fieldValue;
                    }
                }
                continue;
            }
            $flat[(string) $key] = $value;
        }

        return $flat;
    }
}
