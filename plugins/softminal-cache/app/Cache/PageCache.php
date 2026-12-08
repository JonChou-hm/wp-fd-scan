<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Database\Schedule;
use SoftminalCache\App\Fonts\GoogleFonts;
use SoftminalCache\App\Images\Bulk;
use SoftminalCache\App\Images\CompressBulk;
use SoftminalCache\App\Images\Gravatar;
use SoftminalCache\App\Preload\Preloader;
use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Page cache component: hooks the store and the automatic purges, keeps the
 * drop-in and wp-config.php in place, and cleans up on deactivate/uninstall.
 */
final class PageCache
{
    const CRON_HOOK = 'softminal_cache_remove_expired';

    /** Hooks that change what every page shows. */
    const PURGE_ALL_HOOKS = [
        'switch_theme',
        'customize_save_after',
        'wp_update_nav_menu',
        'update_option_sidebars_widgets',
        'update_option_permalink_structure',
        'update_option_blogname',
        'update_option_blogdescription',
        'upgrader_process_complete',
        'activated_plugin',
        'deactivated_plugin',
    ];

    public function init(): void
    {
        add_action('template_redirect', [new Store(), 'start'], 0);
        (new UserCopies())->init();
        (new Preloader())->init();
        StaticCopies::init();
        if (defined('SOFTMINAL_CACHE_REVALIDATING')) {
            // The drop-in served a stale copy and finished the response; rebuild it with a request of its own.
            add_action('init', [Revalidator::class, 'run'], 0);
        }

        add_action('transition_post_status', [$this, 'onPostStatus'], 10, 3);
        add_action('post_updated', [$this, 'onPostUpdated'], 10, 3);
        add_action('before_delete_post', [$this, 'onPostDeleted'], 10, 2);
        add_action('transition_comment_status', [$this, 'onCommentStatus'], 10, 3);
        add_action('comment_post', [$this, 'onCommentPosted'], 10, 2);
        add_action('edit_comment', [$this, 'onCommentEdited']);
        foreach (self::PURGE_ALL_HOOKS as $hook) {
            add_action($hook, [$this, 'purgeAll'], 99, 0); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Core hooks from the list above
        }
        // The drop-in only serves hosts listed in its runtime file; a new site address must get there.
        add_action('update_option_home', [$this, 'onUrlChange'], 99, 0);
        add_action('update_option_siteurl', [$this, 'onUrlChange'], 99, 0);

        add_action(self::CRON_HOOK, [Stats::class, 'removeExpired']);
        add_action(self::CRON_HOOK, [Assets::class, 'removeStale']);
    }

    /**
     * How pages are being served right now.
     *
     * @return string "off", "conflict" (another drop-in, cache plugin or host cache), "dropin" (full speed) or "fallback" (from inside WordPress)
     */
    public static function mode(): string
    {
        if (!Config::get()['enabled']) {
            return 'off';
        }
        if (DropIn::status() === 'foreign' || Compat::pageCacheBlocker() !== null) {
            return 'conflict';
        }
        if (!is_multisite() && DropIn::status() === 'ours' && WpConfig::isOn()) {
            return 'dropin';
        }

        return 'fallback';
    }

    /** Whether pages should be stored at all. */
    public static function isActive(): bool
    {
        $mode = self::mode();

        return $mode === 'dropin' || $mode === 'fallback';
    }

    /**
     * Serve from inside WordPress when the drop-in can't (wp-config.php not
     * writable, multisite). Called as early as the plugin loads.
     */
    public static function serveFallback(): void
    {
        if (defined('SOFTMINAL_CACHE_DROPIN') || is_admin() || !is_readable(Config::runtimeFile())) {
            return;
        }
        if (!in_array(self::mode(), ['fallback'], true)) {
            return;
        }

        try {
            $config = include Config::runtimeFile();
        } catch (\Throwable $error) {
            return; // A damaged settings file means "no cache", never a broken site.
        }
        if (is_array($config)) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Rules validates every part it uses
            if (Server::serve($config, $_SERVER, $_COOKIE) === 'MISS') {
                Rules::forgetIgnoredQuery($config);
            }
        }
    }

    /** Put the cache in place: settings, runtime config, drop-in, WP_CACHE. */
    public static function setup(): void
    {
        if (get_option(Config::OPTION) === false) {
            add_option(Config::OPTION, Config::fresh());
        }
        Config::writeRuntime();
        ServerRules::sync(Config::get());
        StaticCopies::sync(Config::get());

        $state = ['dropin' => 'skipped', 'wp_config' => 'skipped'];
        if (!is_multisite()) {
            $dropIn = DropIn::status();
            if ($dropIn === 'foreign') {
                $state['dropin'] = 'foreign';
            } else {
                $state['dropin'] = DropIn::install() ? 'installed' : 'not_writable';
                if ($state['dropin'] === 'installed') {
                    $state['wp_config'] = WpConfig::add();
                }
            }
        }
        Config::updateState(['setup' => $state]);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    /** Undo setup: drop-in, our WP_CACHE line, stored pages, cron. Settings are kept. */
    public static function teardown(): void
    {
        StaticCopies::stop();
        ServerRules::remove();
        Preloader::stop();
        Bulk::removeAll();
        CompressBulk::removeAll();
        Gravatar::removeAll();
        Schedule::clear();
        DropIn::remove();
        WpConfig::remove();
        Files::deleteTree(Config::root() . 'pages');
        Files::deleteTree(Config::root() . '404');
        Files::deleteTree(Config::root() . 'feeds');
        Files::deleteTree(Config::root() . 'locks');
        Files::deleteTree(Config::root() . 'stats');
        Files::deleteTree(Config::root() . 'logs');
        Files::deleteTree(Config::root() . 'users');
        Files::deleteTree(Config::root() . StaticCopies::FOLDER);
        Assets::purge();
        wp_delete_file(Config::runtimeFile());
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_clear_scheduled_hook(StaticCopies::SWEEP_HOOK);
        wp_clear_scheduled_hook(GoogleFonts::FETCH_HOOK);
    }

    /** Remove everything, including the cache directory (uninstall). */
    public static function removeAll(): void
    {
        self::teardown();
        Files::deleteTree(Config::root());
        Files::deleteTree(Assets::root()); // On the main site this is the whole folder, network sites' ones included.
    }

    public function purgeAll(): void
    {
        if (self::isActive()) {
            Purger::all();
        }
    }

    /** The site or WordPress address changed: rewrite the drop-in's host list, then start over. */
    public function onUrlChange(): void
    {
        Config::writeRuntime();
        $this->purgeAll();
    }

    /** @param mixed $post */
    public function onPostStatus(string $new, string $old, $post): void
    {
        if (($new === 'publish' || $old === 'publish') && $post instanceof \WP_Post && self::isActive()) {
            Purger::post((int) $post->ID);
        }
    }

    /**
     * A published post removed for good (not through the trash) takes its page with it.
     * Runs before the delete, while the post can still be read.
     *
     * @param mixed $post
     */
    public function onPostDeleted(int $postId, $post = null): void
    {
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::isActive()) {
            Purger::post($postId);
        }
    }

    /** The old address too, when a published post's slug or parent changed. */
    public function onPostUpdated(int $postId, \WP_Post $after, \WP_Post $before): void
    {
        if ($before->post_status !== 'publish' || !self::isActive()) {
            return;
        }
        $old = (string) get_permalink($before);
        if ($old !== '' && $old !== (string) get_permalink($after)) {
            Purger::url($old);
        }
    }

    /** @param mixed $comment */
    public function onCommentStatus(string $new, string $old, $comment): void
    {
        if ($comment instanceof \WP_Comment && self::isActive()) {
            Purger::post((int) $comment->comment_post_ID);
        }
    }

    /** @param int|string $approved */
    public function onCommentPosted(int $commentId, $approved): void
    {
        $comment = get_comment($commentId);
        if ((int) $approved === 1 && $comment instanceof \WP_Comment && self::isActive()) {
            Purger::post((int) $comment->comment_post_ID);
        }
    }

    public function onCommentEdited(int $commentId): void
    {
        $comment = get_comment($commentId);
        if ($comment instanceof \WP_Comment && self::isActive()) {
            Purger::post((int) $comment->comment_post_ID);
        }
    }
}
