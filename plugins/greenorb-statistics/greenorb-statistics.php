<?php
/**
 * Plugin Name:  GreenOrb Statistics – Google Analytics Alternative with Bot Filtering
 * Plugin URI:   https://greenorbwebdesign.com/greenorb-statistics/
 * Description:  Honest WordPress analytics: bot traffic filtered, flagged and itemised; data stays in your own database. Views, visitors, sessions and geography.
 * Version:      1.0.8
 * Author:       Phillip Johnson
 * Author URI:   https://greenorbwebdesign.com/
 * License:      GPL v2 or later
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:  greenorb-statistics
 * Domain Path:  /languages
 * Requires PHP: 7.4
 * Requires at least: 5.8
 */


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ── Twin-install guard ──────────────────────────────────────────────────────
 *
 * The free and Pro builds install to DIFFERENT folders — greenorb-statistics/
 * and greenorb-statistics-pro/ — which is deliberate: if Pro used the free
 * folder, WordPress.org would recognise its own slug and cheerfully "update"
 * the paid plugin back down to the free one.
 *
 * The cost of that split is that WordPress sees two unrelated plugins and will
 * happily activate both. Every class here would then be declared twice, and
 * "Cannot redeclare class" is a FATAL, not a catchable Error — require_once
 * keys on the file path, so two copies at two paths both load. The try/catch
 * around the include loop cannot see it and Fatal_Guard, being a shutdown
 * handler, can only record it afterwards. The result is a white screen.
 *
 * So the second copy to load must turn back HERE, before a single function is
 * declared. This runs ahead of everything, including the uninstall entry point
 * below, because a duplicate *function* is just as fatal as a duplicate class.
 *
 * The likeliest person to reach this is a free user who has just bought Pro and
 * uploaded it alongside the copy they already had — someone whose money has
 * just turned into a broken site. Activating Pro deactivates the free copy
 * automatically (see greenorb_statistics_resolve_twin_on_activation), so this
 * guard is the net beneath that, not the main mechanism.
 *
 * ⚠️ WHY THE WHOLE PLUGIN SITS INSIDE THE else BRANCH BELOW, AND MUST STAY THERE.
 *
 * An early `return` here does NOT work, and looks like it does. PHP binds
 * unconditional top-level function declarations while COMPILING the file, which
 * happens before a single line of it runs — so a `return` on line 100 cannot
 * stop a function on line 200 being declared, and the fatal lands anyway. This
 * was verified, not assumed: the first version of this guard returned early and
 * still died on "Cannot redeclare greenorb_statistics_run_uninstall()".
 *
 * Declarations inside a conditional block are bound at RUN time instead, so the
 * else branch is what actually protects the site. Do not "tidy" it away by
 * flattening the file back out, and do not move the body into its own include —
 * __FILE__ appears 15 times below, including in register_activation_hook(),
 * where a wrong value means activation silently never runs.
 */
if ( defined( 'GREENORB_STATISTICS_LOADED' ) ) {
    add_action(
        'admin_notices',
        function () {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }

            // Which of the two is running, and which one is this? The licence
            // class ships only in the paid build, so its presence on disk is
            // what distinguishes them — the same test bin/build.php enforces.
            $this_is_pro    = file_exists( __DIR__ . '/includes/class-licence.php' );
            $running_is_pro = file_exists( dirname( GREENORB_STATISTICS_LOADED ) . '/includes/class-licence.php' );

            echo '<div class="notice notice-error"><p>';
            echo '<strong>Two copies of GreenOrb Statistics are active.</strong> ';
            echo 'They cannot run side by side, so only one is loaded and the other is doing nothing.';
            echo '</p><p>';

            if ( $this_is_pro && ! $running_is_pro ) {
                echo 'The <strong>free</strong> version is the one currently running, so your Pro features are unavailable. ';
                echo 'Deactivate the free copy and Pro will take over.';
            } elseif ( ! $this_is_pro && $running_is_pro ) {
                echo 'The <strong>Pro</strong> version is running, which is the one you want. ';
                echo 'You can safely deactivate and delete the free copy.';
            } else {
                echo 'Deactivate whichever copy you do not intend to keep.';
            }

            echo '</p><p>';
            printf(
                'Running: <code>%s</code><br>Not loaded: <code>%s</code>',
                esc_html( str_replace( WP_PLUGIN_DIR . '/', '', GREENORB_STATISTICS_LOADED ) ),
                esc_html( str_replace( WP_PLUGIN_DIR . '/', '', __FILE__ ) )
            );
            echo '</p></div>';
        }
    );
} else {
    define( 'GREENORB_STATISTICS_LOADED', __FILE__ );

/**
 * Entry point for the plugin's uninstall cleanup (formerly uninstall.php).
 *
 * Declared ABOVE the guards below on purpose. WordPress includes this file when
 * the plugin is deleted, and cleanup must still be reachable on a site where one
 * of those guards bails out early — otherwise every table, option, cron hook and
 * GeoIP file would be orphaned permanently.
 *
 * The actual work lives in its own file and is required lazily, so this costs
 * nothing on a normal page load.
 */
function greenorb_statistics_run_uninstall(): void {
    require_once __DIR__ . '/includes/uninstall-cleanup.php';
    greenorb_statistics_uninstall_all();
}

/**
 * Where "Upgrade to Pro" points. Filterable, so the destination can move without
 * touching call sites.
 *
 * DELIBERATELY NOT INSIDE A @premium-block, and that is the whole point of it.
 * It used to be fenced, which meant bin/build.php stripped it and the free build
 * had no upgrade URL at all — and, together with 70e7d15 (the free build stopped
 * registering Pro pages, so nobody could reach the one CTA that used it), the
 * free plugin ended up never mentioning the paid one anywhere. Two reasonable
 * decisions closed the only door between them. Fixed in 1.0.1; keep it unfenced.
 *
 * @return string
 */
function greenorb_statistics_upgrade_url(): string {
    return (string) apply_filters( 'greenorb_statistics_upgrade_url', 'https://greenorbwebdesign.com/greenorb-statistics/pricing/' );
}

/**
 * The name this install shows for the plugin.
 *
 * White-labelling is Pro, and within Pro it is not on the single-site tier, so
 * the class that decides is stripped from the free build entirely. Asking
 * through this function rather than calling the class directly is what lets
 * templates, modules and emails be written once and work in both builds: on a
 * WordPress.org install the class does not exist, the question is never asked,
 * and the plugin's own name comes back.
 *
 * Never returns an empty string — every caller uses it where a name must appear.
 *
 * @return string
 */
function greenorb_statistics_brand_name(): string {
    if ( class_exists( 'GreenOrbStatistics_Branding' ) ) {
        return GreenOrbStatistics_Branding::name();
    }

    return 'GreenOrb Statistics';
}

/**
 * The logo this install shows, or '' for none.
 *
 * Empty is the normal answer, not an error: the free build, every single-site
 * licence, and any customer who has not uploaded one all get it, and every
 * caller falls back to showing the name as text.
 *
 * @return string
 */
function greenorb_statistics_brand_logo(): string {
    if ( class_exists( 'GreenOrbStatistics_Branding' ) ) {
        return GreenOrbStatistics_Branding::logo_url();
    }

    return '';
}

/**
 * Is this install entitled to Pro right now?
 *
 * Asked WITHOUT depending on any symbol the free build strips. The module
 * loader's own Pro-entitlement method is NOT used here: it lives behind a
 * @premium-block and does not exist in the free build, so calling it from
 * unfenced code would be a fatal on every WordPress.org install.
 *
 * This gates a hyperlink and nothing else. No feature, page, option or query
 * depends on it — which is what keeps it the right side of WordPress.org
 * guideline 5, and why bin/wporg-compliance.php still forbids the loader's
 * gating helpers while permitting this.
 *
 * False in the free build (no licence client), false on an unlicensed Pro build
 * (which should still be invited to buy), true only on a licensed Pro install.
 *
 * @return bool
 */
function greenorb_statistics_is_entitled(): bool {
    return class_exists( 'GreenOrbStatistics_Licence' )
        && GreenOrbStatistics_Licence::is_active();
}

/**
 * User-Agent for every outbound request this plugin makes.
 *
 * Set explicitly because WordPress's default is
 * "WordPress/{version}; {site_url}" — so leaving it alone would disclose the
 * site's address and WordPress version to jsDelivr, MaxMind, YouTube and
 * SoundCloud, and would make the readme's "no site data are ever sent" untrue.
 * Plugin name and version only: enough for a CDN to attribute traffic, nothing
 * that identifies the site.
 *
 * @return string
 */
function greenorb_statistics_http_user_agent(): string {
    return 'greenorb-statistics/' . ( defined( 'GREENORB_STATISTICS_VERSION' ) ? GREENORB_STATISTICS_VERSION : '1.0' );
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

define( 'GREENORB_STATISTICS_MIN_PHP', '7.4' );
define( 'GREENORB_STATISTICS_MIN_WP',  '5.8' );

if ( version_compare( PHP_VERSION, GREENORB_STATISTICS_MIN_PHP, '<' ) ) {
    add_action( 'admin_notices', function() {
        echo '<div class="notice notice-error"><p>';
        printf(
            '<strong>GreenOrb Statistics cannot load.</strong> It requires PHP %s or higher. Your server is running PHP %s. Please ask your hosting provider to upgrade.',
            esc_html( GREENORB_STATISTICS_MIN_PHP ),
            esc_html( PHP_VERSION )
        );
        echo '</p></div>';
    } );
    return;
}

if ( isset( $GLOBALS['wp_version'] ) && version_compare( $GLOBALS['wp_version'], GREENORB_STATISTICS_MIN_WP, '<' ) ) {
    add_action( 'admin_notices', function() {
        echo '<div class="notice notice-error"><p>';
        printf(
            '<strong>GreenOrb Statistics cannot load.</strong> It requires WordPress %s or higher. You are running %s. Please update WordPress.',
            esc_html( GREENORB_STATISTICS_MIN_WP ),
            esc_html( $GLOBALS['wp_version'] )
        );
        echo '</p></div>';
    } );
    return;
}

// ── Emergency kill switch ───────────────────────────────────────────────────
// Adding  define( 'GREENORB_STATISTICS_DISABLED', true );  to wp-config.php renders
// the whole plugin inert — no tracking, no admin pages, no cron work — without
// deactivating it. This is the rescue hatch for a site that is down and whose
// wp-admin is unreachable: wp-config.php can still be edited through the host's
// file manager or FTP, and one line brings the site back while keeping the
// plugin (and its data) in place for calm debugging.
if ( defined( 'GREENORB_STATISTICS_DISABLED' ) && GREENORB_STATISTICS_DISABLED ) {
    add_action( 'admin_notices', function() {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        echo '<strong>GreenOrb Statistics is switched off</strong> by the <code>GREENORB_STATISTICS_DISABLED</code> constant (usually set in <code>wp-config.php</code>). ';
        echo 'Tracking, reports and scheduled jobs are all paused. Remove that line to switch the plugin back on.';
        echo '</p></div>';
    } );

    // Deleting the plugin must still clean up, even while it is switched off —
    // and this is the likeliest moment for that to happen, since the kill switch
    // is what an owner reaches for just before removing a plugin that is causing
    // trouble. Nothing else registers an uninstall handler in this branch, so
    // there is no competition for the single handler slot WordPress provides.
    // (Only registered here, not in the PHP/WP version guards
    // above: those bail before this point, so PHP >= GREENORB_STATISTICS_MIN_PHP is
    // guaranteed by the time we get here, and the cleanup file can be parsed
    // safely. Registering on an unsupported PHP version could turn plugin
    // deletion into a fatal error.)
    if ( is_admin() ) {
        register_uninstall_hook( __FILE__, 'greenorb_statistics_run_uninstall' );
    }
    return;
}


// Clean up the plugin's own data when it is deleted. See
// includes/uninstall-cleanup.php — nothing is removed unless the owner opted in.
//
// A hook rather than an uninstall.php: WordPress supports only ONE uninstall
// handler and uninstall_plugin() checks for uninstall.php FIRST, returning
// before it reaches any registered hook. A hook leaves that slot free for
// whatever else a build needs to run on delete.
register_uninstall_hook( __FILE__, 'greenorb_statistics_run_uninstall' );

define( 'GREENORB_STATISTICS_VERSION',    '1.0.8' );
define( 'GREENORB_STATISTICS_DB_VERSION', '31' );
define( 'GREENORB_STATISTICS_FILE',       __FILE__ );
define( 'GREENORB_STATISTICS_DIR',        plugin_dir_path( __FILE__ ) );
define( 'GREENORB_STATISTICS_URL',        plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with the two WooCommerce features that make WooCommerce
 * mark a plugin "incompatible" on its Status -> Plugins screen unless the plugin
 * says otherwise. Silence there is read as a failure, not as an absence of opinion,
 * so a plugin whose paid tier is built around WooCommerce cannot afford to skip it.
 *
 * Both claims are true of this plugin today, and both are worth re-checking if the
 * WooCommerce module ever grows beyond observing:
 *
 * - custom_order_tables (HPOS): every order read goes through the CRUD API
 *   (wc_get_order / wc_get_orders), never a direct query against posts or postmeta,
 *   and register_order_metabox() already registers on the legacy 'shop_order' screen
 *   AND the HPOS screen id from wc_get_page_screen_id(). Nothing here assumes orders
 *   live in wp_posts.
 *
 * - cart_checkout_blocks: the module is a pure observer. It hooks
 *   woocommerce_add_to_cart, woocommerce_checkout_order_processed and
 *   woocommerce_thankyou (all of which fire for the block cart and checkout as well
 *   as the classic shortcodes) and renders nothing into the storefront -- no
 *   enqueues, no woocommerce_* output filters. There is no markup to break.
 *
 * If either of those stops being true -- a direct order query, or anything rendered
 * into cart/checkout -- the matching claim must be re-verified or withdrawn. A false
 * declaration is worse than none, because it turns a visible warning into a silent
 * breakage.
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables',  __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

/**
 * Home of the user guide. Declared once, and read through
 * greenorb_statistics_docs_url() everywhere else, so a domain move is a single edit
 * rather than a hunt through menus, templates and help tabs.
 */
define( 'GREENORB_STATISTICS_DOCS_URL',   'https://greenorbwebdesign.com/greenorb-statistics/docs/' );

/**
 * URL of the user guide, optionally for one chapter.
 *
 * Chapter slugs match the docs/*.md filenames minus their numeric prefix
 * (docs/08-geography.md -> /docs/geography/), which is what makes per-screen
 * deep links cheap to add later.
 *
 * Filterable so a site can point at a mirror, an intranet copy, or a
 * translated guide — and so the whole thing can be switched off by returning
 * an empty string, which every caller treats as "render no link".
 *
 * @param string $chapter Optional chapter slug, e.g. 'geography'.
 * @return string Absolute URL with a trailing slash, or '' if disabled.
 */
function greenorb_statistics_docs_url( string $chapter = '' ): string {
    $url = GREENORB_STATISTICS_DOCS_URL;
    if ( $chapter !== '' ) {
        $url .= trailingslashit( sanitize_title( $chapter ) );
    }
    return (string) apply_filters( 'greenorb_statistics_docs_url', $url, $chapter );
}

/**
 * Add a Documentation link to the plugin's row on the Plugins screen.
 *
 * Worth having in addition to the admin-menu item: this is where someone looks
 * when the plugin is new to them and they have not yet found its menu.
 *
 * @param string[] $links Existing row-meta links.
 * @param string   $file  Plugin file the row belongs to.
 * @return string[]
 */
function greenorb_statistics_plugin_row_meta( array $links, string $file ): array {
    if ( plugin_basename( __FILE__ ) !== $file ) {
        return $links; // Some other plugin's row.
    }
    // Each link stands on its own. This used to `return $links` early when the
    // docs URL was empty, and for a while that guard clause was silently
    // holding a second, unrelated link hostage. Docs is once again the only
    // entry here, but the shape stays: a missing docs URL should cost the docs
    // link and nothing else, whatever gets added below it next.
    $docs = greenorb_statistics_docs_url();
    if ( $docs !== '' ) {
        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( $docs ),
            esc_html__( 'Documentation', 'greenorb-statistics' )
        );
    }

    return $links;
}
add_filter( 'plugin_row_meta', 'greenorb_statistics_plugin_row_meta', 10, 2 );

// White-label the plugin's own row on the Plugins screen, and forget the
// memoised tier when the licence changes.
//
// Registered UNCONDITIONALLY, through wrappers that ask class_exists when they
// RUN rather than when they are hooked. The obvious version — wrapping these two
// add_filter calls in `if ( class_exists( 'GreenOrbStatistics_Branding' ) )` —
// is silently dead code: this runs near the top of the file and the class is not
// loaded until the include list far below, so the condition is always false and
// the filter is never attached at all. It took an HTTP check of a real Plugins
// screen to notice, because every unit test calls the method directly and passes
// either way.
add_filter( 'all_plugins', 'greenorb_statistics_filter_plugins_list' );
add_action( 'greenorb_statistics_licence_changed', 'greenorb_statistics_flush_branding' );

/**
 * Hand the plugins list to the white-label filter, when there is one.
 *
 * @param  mixed $plugins
 * @return mixed
 */
function greenorb_statistics_filter_plugins_list( $plugins ) {
    if ( class_exists( 'GreenOrbStatistics_Branding' ) ) {
        return GreenOrbStatistics_Branding::filter_plugins_list( $plugins );
    }

    return $plugins;
}

/**
 * Drop the memoised entitlement after a licence change.
 *
 * @return void
 */
function greenorb_statistics_flush_branding(): void {
    if ( class_exists( 'GreenOrbStatistics_Branding' ) ) {
        GreenOrbStatistics_Branding::flush();
    }
}

/**
 * Put the free build's one pointer to the paid one in the plugin's ACTION
 * links rather than its row meta.
 *
 * It began in row meta, which is the conventional and explicitly permitted
 * place for it — and where nobody found it. A live client site ran the free
 * build with its owner looking straight at that row and asking where the link
 * to buy was. Row meta is the right-hand column: small, grey, last, after
 * "Version 1.0.2 | By ... | View details | Documentation", and read as
 * metadata about the plugin rather than as something to click.
 *
 * Action links are the left-hand column, first, beside Deactivate — where
 * every other plugin on that screen puts Settings, and where the eye is
 * already going. Same screen, same single link, still no banner and no
 * dismissible nag: only the column changed.
 *
 * Also registered for the network screen, because a network-activated plugin
 * does not appear in the individual sites' plugin lists at all, so without
 * this the link would have nowhere to show on a multisite install.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function greenorb_statistics_plugin_action_links( array $links ): array {
    if ( greenorb_statistics_is_entitled() ) {
        return $links; // Licensed already. Nothing left to sell.
    }

    // Given the admin's own success green, because being seen was the entire
    // point of moving it. Styled inline rather than through an enqueued sheet:
    // one link on one screen does not earn a stylesheet.
    $upgrade = sprintf(
        '<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#00a32a;font-weight:600;">%s</a>',
        esc_url( greenorb_statistics_upgrade_url() ),
        esc_html__( 'Upgrade to Pro', 'greenorb-statistics' )
    );

    // Merged under a named key rather than array_unshift()'d, which puts it
    // first just the same but hands WordPress the integer 0 as the key — and
    // WordPress prints each key as the wrapping span's class, so the link went
    // out as <span class="0">. Legal HTML, unreachable CSS: a selector may not
    // begin with a digit, so neither a site owner nor a later version of this
    // plugin could style or hide it.
    return array_merge( array( 'greenorb-upgrade' => $upgrade ), $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'greenorb_statistics_plugin_action_links' );
add_filter( 'network_admin_plugin_action_links_' . plugin_basename( __FILE__ ), 'greenorb_statistics_plugin_action_links' );
define( 'GREENORB_STATISTICS_COOLDOWN',   1800 );

/**
 * Format a STORED (already site-local) timestamp for display, without re-localizing it.
 *
 * The plugin writes wall-clock time with current_time('mysql'); WordPress forces PHP's
 * timezone to UTC, so strtotime() on that stored string yields the instant of that
 * wall clock interpreted as UTC. Rendering that timestamp back in UTC reproduces the
 * stored wall clock exactly — avoiding the double timezone offset that date_i18n() /
 * wp_date() introduce when they re-apply the site offset (the "+1 hour during BST" bug).
 * wp_date() still applies locale translation for month/day names.
 *
 * @param string   $format    PHP date() format string.
 * @param int|false $timestamp Unix timestamp, typically strtotime( $stored_mysql_datetime ).
 * @return string
 */
function greenorb_statistics_local_time( string $format, $timestamp ): string {
    if ( empty( $timestamp ) ) {
        return '';
    }
    return (string) wp_date( $format, (int) $timestamp, new DateTimeZone( 'UTC' ) );
}

// Load all files, catching any individual file errors
$greenorb_statistics_load_errors = array();
$greenorb_statistics_files = array(
    // Core classes — load order matters
    // Error store loads first so all subsequent classes can call GreenOrbStatistics_Error_Store::log().
    'includes/class-error-store.php',
    // Fatal-error safety net (layer 3) + graceful boundary wrapper (layer 2).
    // Load right after the error store so both can write to it.
    'includes/class-fatal-guard.php',
    'includes/class-safe.php',
    'includes/class-breadcrumbs.php',
    // Database-layer traits — must load before class-database.php composes them.
    'includes/db/trait-db-reports.php',
    'includes/db/trait-db-audience.php',
    'includes/db/trait-db-engagement.php',
    'includes/db/trait-db-misc.php',
    'includes/db/trait-db-woo.php',
    'includes/class-database.php',
    'includes/class-gdpr.php',
    'includes/class-privacy.php',
    'includes/class-capabilities.php',
    // Self-healing periodic jobs (summary/prune/session-close) — cron backup.
    'includes/class-job-runner.php',
    // Matomo bot patterns (LGPL v3) — loaded on demand by class-bot-detector via include
    'includes/class-bot-detector.php',
    // Auto-updater: keeps bot signature list current via weekly WP-Cron
    'includes/class-bot-list-updater.php',
    // Behavioural bot flagging — daily scan via the job runner (flag-only)
    'includes/class-bot-scanner.php',
    'includes/class-device-detector.php',
    'includes/class-module-loader.php',
    'includes/class-conflict-detector.php',
    // Phase 2 helpers
    // Inline-JS router — must load before the chart helper and every template.
    'includes/class-inline-script.php',
    'includes/class-chart-helper.php',
    'includes/class-csv-export.php',
    // Template / view layer — must load after chart helper, before all modules
    'includes/class-view.php',
    // Phase 3: geography (loads before page-views so geo is available in AJAX handler)
    'includes/class-geo-detector.php',
    // Page type detection for non-singular tracking (archives, search, etc.)
    'includes/class-page-type.php',
    // Engagement event helpers (downloads, plays, outbound, scroll)
    'includes/class-events.php',
    // Pretty Links integration — its link slugs count as affiliate clicks
    'includes/class-pretty-links.php',
    // Chart annotations — user-defined events marked on date-based charts
    'includes/class-annotations.php',
    // Shared drag-to-reorder panel customiser (used by all admin pages)
    'includes/class-layout-helper.php',
    // Search engine identification — maps referrer hosts to named engines (used by page-views + database)
    'includes/class-search-engines.php',
    // AI tool identification — maps AI chatbot/assistant hosts to named tools
    'includes/class-ai-tools.php',
    // Social platform identification — maps social media hosts to named platforms
    'includes/class-social-platforms.php',
    // Modules
    'modules/page-views/module.php',
    'modules/popular-posts/module.php',
    'modules/referrers/module.php',
    'modules/devices/module.php',
    'modules/bot-filtering/module.php',
    // Reports render/helper traits — must load before the module composes them.
    'modules/reports/trait-reports-content.php',
    'modules/reports/trait-reports-visitors.php',
    'modules/reports/trait-reports-sessions.php',
    'modules/reports/trait-reports-misc.php',
    'modules/reports/module.php',
    'modules/geography/module.php',
    // Author analytics — multi-author reporting with scoped access
    'modules/authors/module.php',
    'modules/email-reports/module.php',
    'modules/dashboard/module.php',
    'modules/events/module.php',
    // 404 error tracking — Broken Pages report
    'modules/broken-pages/module.php',
    // Admin bar live stats widget — views, visitors online, per-page, quick links
    'modules/admin-bar/module.php',
    // First-run setup wizard (welcome → privacy → affiliates → geography → done)
    'modules/onboarding/module.php',
    // Data-centre networks — flag or exclude visits from cloud/hosting networks (free)
    'modules/data-centre/module.php',
);


foreach ( $greenorb_statistics_files as $greenorb_statistics_file ) {
    $greenorb_statistics_full_path = GREENORB_STATISTICS_DIR . $greenorb_statistics_file;
    if ( ! file_exists( $greenorb_statistics_full_path ) ) {
        $greenorb_statistics_load_errors[] = 'Missing file: ' . $greenorb_statistics_file;
        continue;
    }
    try {
        require_once $greenorb_statistics_full_path;
    } catch ( \Throwable $greenorb_statistics_e ) {
        $greenorb_statistics_load_errors[] = 'Error loading ' . $greenorb_statistics_file . ': ' . $greenorb_statistics_e->getMessage();
    }
}

if ( ! empty( $greenorb_statistics_load_errors ) ) {
    $greenorb_statistics_errors_copy = $greenorb_statistics_load_errors;
    add_action( 'admin_notices', function() use ( $greenorb_statistics_errors_copy ) {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>GreenOrb Statistics failed to load correctly.</strong> The following errors occurred:</p><ul>';
        foreach ( $greenorb_statistics_errors_copy as $err ) {
            echo '<li>' . esc_html( $err ) . '</li>';
        }
        echo '</ul><p>Please deactivate and reactivate GreenOrb Statistics. If the problem persists, contact support.</p></div>';
    } );
    return;
}
unset( $greenorb_statistics_files, $greenorb_statistics_file, $greenorb_statistics_full_path, $greenorb_statistics_load_errors, $greenorb_statistics_e );

// Last-resort: attribute uncatchable fatals (OOM / timeout / compile) that occur
// in our own files to the admin error log. Registered after includes load so the
// error store exists. Harmless on clean requests (returns immediately).
if ( class_exists( 'GreenOrbStatistics_Fatal_Guard' ) ) {
    GreenOrbStatistics_Fatal_Guard::register();
}

// Translations load automatically: since WordPress 4.6 the "greenorb-statistics" text
// domain is loaded just-in-time, and WordPress.org serves community translations
// to wp-content/languages/plugins/. No load_plugin_textdomain() call is needed
// (Plugin Check discourages it, and the plugin bundles no .mo files of its own).

// ── Per-blog installer (runs inside switch_to_blog on multisite) ────────────

/**
 * Pre-flight environment probe, run before the installer touches anything.
 *
 * Activation builds a set of custom tables and expects to be able to write to
 * them. Rather than discover mid-install that the host can't deliver (and die
 * half-installed), prove the hard requirements first with a throwaway probe
 * table. Returns a list of human-readable problems; empty array = all clear.
 *
 * @return string[] Problems that must block activation.
 */
function greenorb_statistics_preflight_check(): array {
    global $wpdb;
    $errors = array();

    // Database server version. Any modern MariaDB is fine (it reports its own
    // versioning scheme, so only apply the MySQL floor to actual MySQL).
    $server_info = (string) $wpdb->db_server_info();
    $is_mariadb  = ( false !== stripos( $server_info, 'mariadb' ) );
    if ( ! $is_mariadb && version_compare( $wpdb->db_version(), '5.6', '<' ) ) {
        $errors[] = sprintf( 'MySQL 5.6 or higher is required (this server reports %s).', $wpdb->db_version() );
    }

    // Prove the DB user can create, write to and drop a table before the real
    // installer builds all of ours. Restricted DB users on some hosts lack
    // CREATE/DROP, which would otherwise fail messily mid-install.
    $probe = $wpdb->prefix . 'greenorb_statistics_preflight_probe';
    $wpdb->query( "DROP TABLE IF EXISTS `{$probe}`" );
    $created = $wpdb->query(
        "CREATE TABLE `{$probe}` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            val VARCHAR(20) NOT NULL DEFAULT '',
            PRIMARY KEY (id)
        ) " . $wpdb->get_charset_collate()
    );
    if ( false === $created ) {
        $errors[] = 'The database user cannot create tables'
            . ( $wpdb->last_error ? ' — the server said: "' . $wpdb->last_error . '"' : '' )
            . '. GreenOrb Statistics stores analytics in its own tables and cannot run without CREATE permission.';
    } else {
        if ( false === $wpdb->insert( $probe, array( 'val' => 'ok' ), array( '%s' ) ) ) {
            $errors[] = 'The database user cannot write to newly created tables'
                . ( $wpdb->last_error ? ' — the server said: "' . $wpdb->last_error . '"' : '' ) . '.';
        }
        $wpdb->query( "DROP TABLE IF EXISTS `{$probe}`" );
    }

    return $errors;
}

/**
 * Is this the paid build?
 *
 * The licence class ships only in the Pro ZIP — bin/build.php deletes it from
 * the free one and then asserts it is gone. Its presence on disk is therefore
 * the same question as "is this Pro", asked of the filesystem rather than of a
 * flag someone could flip.
 */
function greenorb_statistics_is_pro_build(): bool {
    return file_exists( __DIR__ . '/includes/class-licence.php' );
}

/**
 * Active plugins that are the OTHER copy of this plugin.
 *
 * Matched on the main filename rather than on the two folder names we ship,
 * because a folder can be renamed — by a host's installer, by a manual upload,
 * or by someone tidying up — and a guard that only knows "greenorb-statistics"
 * and "greenorb-statistics-pro" would quietly stop guarding the moment that
 * happened. The main file is called greenorb-statistics.php in both builds.
 *
 * @return string[] Plugin basenames, e.g. greenorb-statistics/greenorb-statistics.php
 */
function greenorb_statistics_active_twins(): array {
    $me     = plugin_basename( __FILE__ );
    $needle = '/greenorb-statistics.php';
    $active = (array) get_option( 'active_plugins', array() );

    if ( is_multisite() ) {
        // Network-active plugins are keys, not values, in a separate option.
        $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }

    $twins = array();
    foreach ( $active as $basename ) {
        if ( $basename !== $me && substr( $basename, -strlen( $needle ) ) === $needle ) {
            $twins[ $basename ] = $basename;
        }
    }

    return array_values( $twins );
}

/**
 * Settle which copy runs, at the moment of activation.
 *
 * Pro wins and the free copy is switched off for you, because the person doing
 * this has just paid and expects the thing they paid for to start working. The
 * reverse — activating free while Pro is already running — is refused outright
 * rather than silently disabling somebody's paid plugin.
 *
 * Doing this at activation, rather than leaving it to the load guard, is what
 * makes the upgrade a single click. The load guard exists for the case where
 * both are somehow already on.
 *
 * @return string Error to block activation with, or '' to proceed.
 */
function greenorb_statistics_resolve_twin_on_activation(): string {
    $twins = greenorb_statistics_active_twins();
    if ( ! $twins ) {
        return '';
    }

    if ( ! function_exists( 'deactivate_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if ( ! greenorb_statistics_is_pro_build() ) {
        return 'GreenOrb Statistics Pro is already installed and active on this site. '
            . 'The free version is not needed alongside it — everything in the free plugin is included in Pro.';
    }

    $deactivated = array();
    foreach ( $twins as $twin ) {
        $network = is_multisite() && is_plugin_active_for_network( $twin );
        deactivate_plugins( $twin, true, $network );
        $deactivated[] = $twin;
    }

    // Tell the user what just happened to a plugin they did not ask us to touch.
    // Unconditional: we only get here with a non-empty $twins, and every one of
    // them is deactivated above.
    update_option( 'greenorb_statistics_twin_deactivated', $deactivated );

    return '';
}

/**
 * One-time notice after Pro has switched the free copy off on the owner's behalf.
 */
add_action( 'admin_notices', 'greenorb_statistics_twin_deactivated_notice' );
function greenorb_statistics_twin_deactivated_notice(): void {
    $deactivated = get_option( 'greenorb_statistics_twin_deactivated' );
    if ( ! $deactivated || ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    delete_option( 'greenorb_statistics_twin_deactivated' );

    echo '<div class="notice notice-success is-dismissible"><p>';
    echo '<strong>GreenOrb Statistics Pro is now active.</strong> ';
    echo 'The free version of GreenOrb Statistics has been deactivated automatically — the two cannot run at the same time, ';
    echo 'and everything in the free plugin is included in Pro. ';
    echo 'Your existing statistics are untouched. You can safely delete the free copy.';
    echo '</p></div>';
}

function greenorb_statistics_activate_for_blog(): string {
    // Two copies of this plugin cannot both run, so settle that before doing
    // any work — there is no point installing tables for a copy that is about
    // to be refused, and no point refusing after the fact.
    $twin_error = greenorb_statistics_resolve_twin_on_activation();
    if ( $twin_error ) {
        return $twin_error;
    }

    // Watchdog marker. If activation dies in a way try/catch cannot see
    // (execution timeout, out-of-memory, the host killing the process), this
    // option stays behind and greenorb_statistics_guardian() disarms the plugin on
    // the next request instead of leaving the site to crash repeatedly.
    update_option( 'greenorb_statistics_activating', time() );

    ob_start();
    // No error_reporting() juggling here on purpose. Silencing deprecations was
    // only ever about keeping activation output clean, and the ob_start() above
    // already does that: anything a notice prints lands in the buffer and is
    // discarded by ob_end_clean() below. Changing the level as well was
    // redundant, and Plugin Check flags production-time error_reporting() calls.
    $error = '';
    try {
        $preflight = greenorb_statistics_preflight_check();
        if ( $preflight ) {
            throw new RuntimeException( implode( ' ', $preflight ) );
        }
        // A deliberate (re)activation is a fresh start for the crash fuse.
        GreenOrbStatistics_Fatal_Guard::reset_fuse();
        GreenOrbStatistics_Database::install();
        GreenOrbStatistics_Database::run_migrations();
        GreenOrbStatistics_Database::migrate_from_meta();
        GreenOrbStatistics_Module_Loader::activate_all();
        GreenOrbStatistics_Capabilities::setup_defaults();
        GreenOrbStatistics_Bot_List_Updater::schedule_cron();
        update_option( 'greenorb_statistics_db_version',    GREENORB_STATISTICS_DB_VERSION );
        update_option( 'greenorb_statistics_activated_at',  current_time( 'mysql' ) );
        update_option( 'greenorb_statistics_activated_php', PHP_VERSION );
        update_option( 'greenorb_statistics_activated_wp',  $GLOBALS['wp_version'] );
        delete_option( 'greenorb_statistics_activation_error' );
    } catch ( \Throwable $e ) {
        update_option( 'greenorb_statistics_activation_error', $e->getMessage() );
        $error = $e->getMessage();
    }
    // Activation finished (cleanly or with a caught error) — stand the watchdog down.
    delete_option( 'greenorb_statistics_activating' );
    ob_end_clean();
    return $error;
}

// Drops all GreenOrb Statistics tables and options for the current blog.
// Used by wp_delete_site and includes/uninstall-cleanup.php.
function greenorb_statistics_drop_blog_tables(): void {
    global $wpdb;
    $tables = array(
        $wpdb->prefix . 'greenorb_statistics_visits',
        $wpdb->prefix . 'greenorb_statistics_visitors',
        $wpdb->prefix . 'greenorb_statistics_referrers',
        $wpdb->prefix . 'greenorb_statistics_summary',
        $wpdb->prefix . 'greenorb_statistics_sessions',
        $wpdb->prefix . 'greenorb_statistics_events',
        $wpdb->prefix . 'greenorb_statistics_goals',
        $wpdb->prefix . 'greenorb_statistics_goal_conversions',
        $wpdb->prefix . 'greenorb_statistics_web_vitals',
        $wpdb->prefix . 'greenorb_statistics_annotations',
        $wpdb->prefix . 'greenorb_statistics_woo_events',
        $wpdb->prefix . 'greenorb_statistics_woo_orders',
        $wpdb->prefix . 'greenorb_statistics_woo_order_items',
        $wpdb->prefix . 'greenorb_statistics_woo_order_coupons',
        $wpdb->prefix . 'greenorb_statistics_woo_summary',
        $wpdb->prefix . 'greenorb_statistics_visitor_summary',
        $wpdb->prefix . 'greenorb_statistics_exclusions',
    );
    foreach ( $tables as $table ) {
        $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'greenorb-statistics\\_%%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

// Activation
register_activation_hook( __FILE__, 'greenorb_statistics_activate' );
function greenorb_statistics_activate( $network_wide = false ): void {
    if ( is_multisite() && $network_wide ) {
        $sites  = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
        $errors = array();
        foreach ( $sites as $blog_id ) {
            switch_to_blog( $blog_id );
            $error = greenorb_statistics_activate_for_blog();
            restore_current_blog();
            if ( $error ) {
                $errors[] = "Site {$blog_id}: {$error}";
            }
        }
        if ( $errors ) {
            update_site_option( 'greenorb_statistics_network_activation_errors', $errors );
        }
    } else {
        $error = greenorb_statistics_activate_for_blog();
        if ( $error ) {
            wp_die(
                '<p><strong>GreenOrb Statistics could not be activated.</strong></p><p>Error: ' . esc_html( $error ) . '</p><p>Please check your server meets the plugin requirements and try again.</p>',
                'GreenOrb Statistics — Activation Error',
                array( 'back_link' => true )
            );
        }
    }
}

// Deactivation
register_deactivation_hook( __FILE__, 'greenorb_statistics_deactivate' );
function greenorb_statistics_deactivate( $network_wide = false ): void {
    if ( is_multisite() && $network_wide ) {
        $sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
        foreach ( $sites as $blog_id ) {
            switch_to_blog( $blog_id );
            GreenOrbStatistics_Module_Loader::deactivate_all();
            GreenOrbStatistics_Bot_List_Updater::clear_cron();
            restore_current_blog();
        }
    } else {
        GreenOrbStatistics_Module_Loader::deactivate_all();
        GreenOrbStatistics_Bot_List_Updater::clear_cron();
    }
}

// ── Guardian: self-disarm when the plugin is implicated in killing requests ──
// Two tripwires, checked before anything else the plugin does on a request:
//   1. A stale 'greenorb_statistics_activating' marker — activation started but never
//      finished, meaning the process died in a way try/catch cannot see
//      (execution timeout, out-of-memory, the host killing the worker).
//   2. A streak of uncatchable fatals attributed to this plugin's own files by
//      GreenOrbStatistics_Fatal_Guard (its crash fuse).
// Either one deactivates the plugin and leaves an explanatory admin notice, so
// a broken install takes the *plugin* down — never the site.
add_action( 'plugins_loaded', 'greenorb_statistics_guardian', 1 );
function greenorb_statistics_guardian(): void {
    // Tripwire 1: activation that never finished. The 5-minute grace period
    // comfortably exceeds any host's execution limit, so a marker older than
    // that can only mean the activating process is dead.
    $started = (int) get_option( 'greenorb_statistics_activating', 0 );
    if ( $started && ( time() - $started ) > 5 * MINUTE_IN_SECONDS ) {
        delete_option( 'greenorb_statistics_activating' );
        greenorb_statistics_self_disarm(
            'Activation was interrupted before it could finish — most likely a server timeout or resource limit killed the process. '
            . 'The plugin has deactivated itself to protect the site. Check the server error log for the underlying cause before activating again.'
        );
        return;
    }

    // Tripwire 2: repeated uncatchable fatals inside this plugin's files.
    if ( class_exists( 'GreenOrbStatistics_Fatal_Guard' ) && GreenOrbStatistics_Fatal_Guard::fuse_blown() ) {
        GreenOrbStatistics_Fatal_Guard::reset_fuse();
        greenorb_statistics_self_disarm(
            'Several fatal errors in a row were attributed to GreenOrb Statistics files, so the plugin deactivated itself to protect the site. '
            . 'The GreenOrb Statistics error log (Diagnostics page) and the server error log record the exact errors.'
        );
    }
}

/**
 * Deactivate this plugin and record why, keeping the rest of the current
 * request inert as well (deactivation only takes effect on the NEXT request).
 */
function greenorb_statistics_self_disarm( string $reason ): void {
    update_option( 'greenorb_statistics_activation_error', $reason );
    if ( ! function_exists( 'deactivate_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $basename = plugin_basename( GREENORB_STATISTICS_DIR . 'greenorb-statistics.php' );
    deactivate_plugins( $basename, false, is_multisite() && is_plugin_active_for_network( $basename ) );
    $GLOBALS['greenorb_statistics_disarmed'] = true;
}

// New site created while plugin is network-active — install tables for it.
add_action( 'wp_initialize_site', 'greenorb_statistics_on_new_site', 10, 1 );
function greenorb_statistics_on_new_site( WP_Site $new_site ): void {
    if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
        return;
    }
    switch_to_blog( $new_site->blog_id );
    greenorb_statistics_activate_for_blog();
    restore_current_blog();
}

// Site deleted while plugin is network-active — drop its tables immediately.
add_action( 'wp_delete_site', 'greenorb_statistics_on_delete_site', 10, 1 );
function greenorb_statistics_on_delete_site( WP_Site $old_site ): void {
    if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
        return;
    }
    switch_to_blog( $old_site->blog_id );
    greenorb_statistics_drop_blog_tables();
    restore_current_blog();
}

// Automatic schema upgrades after plugin updates
add_action( 'plugins_loaded', 'greenorb_statistics_maybe_upgrade', 5 );
function greenorb_statistics_maybe_upgrade() {
    if ( ! empty( $GLOBALS['greenorb_statistics_disarmed'] ) ) {
        return; // guardian disarmed the plugin during this request
    }
    $needs_upgrade = (string) get_option( 'greenorb_statistics_db_version' ) !== (string) GREENORB_STATISTICS_DB_VERSION;

    // Belt-and-suspenders: also check whether expected columns / tables
    // actually exist. If someone replaced files without deactivating /
    // reactivating, the DB version option may already be current but the
    // schema lag behind.
    if ( ! $needs_upgrade ) {
        global $wpdb;
        $table = $wpdb->prefix . 'greenorb_statistics_visits';
        $cols  = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
        if ( ! empty( $cols ) && (
            ! in_array( 'country_code',     $cols, true ) ||
            ! in_array( 'city_name',        $cols, true ) ||
            ! in_array( 'duration_seconds', $cols, true ) ||
            ! in_array( 'utm_source',       $cols, true ) ||
            ! in_array( 'utm_campaign',     $cols, true ) ||
            ! in_array( 'search_query',     $cols, true ) ||
            ! in_array( 'requested_url',    $cols, true ) ||
            ! in_array( 'session_id',       $cols, true ) ||
            ! in_array( 'latitude',         $cols, true ) ||
            ! in_array( 'longitude',        $cols, true ) ||
            ! in_array( 'postal_code',      $cols, true )
        ) ) {
            $needs_upgrade = true;
        }

        // Check the events table exists too (added in DB version 5).
        if ( ! $needs_upgrade ) {
            $events_table = $wpdb->prefix . 'greenorb_statistics_events';
            $has_events   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $events_table
            ) );
            if ( ! $has_events ) {
                $needs_upgrade = true;
            }
        }

        // Check the goals table exists (added in DB version 6).
        if ( ! $needs_upgrade ) {
            $goals_table = $wpdb->prefix . 'greenorb_statistics_goals';
            $has_goals   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $goals_table
            ) );
            if ( ! $has_goals ) {
                $needs_upgrade = true;
            }
        }

        // Check the web_vitals table exists (added in DB version 8).
        if ( ! $needs_upgrade ) {
            $wv_table = $wpdb->prefix . 'greenorb_statistics_web_vitals';
            $has_wv   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $wv_table
            ) );
            if ( ! $has_wv ) {
                $needs_upgrade = true;
            }
        }

        // Check the annotations table exists (added in DB version 10).
        if ( ! $needs_upgrade ) {
            $ann_table = $wpdb->prefix . 'greenorb_statistics_annotations';
            $has_ann   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $ann_table
            ) );
            if ( ! $has_ann ) {
                $needs_upgrade = true;
            }
        }

        // Check the sessions table exists (added in DB version 18).
        if ( ! $needs_upgrade ) {
            $sess_table = $wpdb->prefix . 'greenorb_statistics_sessions';
            $has_sess   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $sess_table
            ) );
            if ( ! $has_sess ) {
                $needs_upgrade = true;
            }
        }

        // Check the WooCommerce analytics tables exist (added in DB version 19).
        if ( ! $needs_upgrade ) {
            $woo_events_table = $wpdb->prefix . 'greenorb_statistics_woo_events';
            $has_woo_events   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $woo_events_table
            ) );
            if ( ! $has_woo_events ) {
                $needs_upgrade = true;
            }
        }

        // Check the WooCommerce revenue rollup table exists (added in DB version 20).
        if ( ! $needs_upgrade ) {
            $woo_summary_table = $wpdb->prefix . 'greenorb_statistics_woo_summary';
            $has_woo_summary   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $woo_summary_table
            ) );
            if ( ! $has_woo_summary ) {
                $needs_upgrade = true;
            }
        }

        // Check the monthly unique-visitor rollup table exists (added in DB version 21).
        if ( ! $needs_upgrade ) {
            $visitor_summary_table = $wpdb->prefix . 'greenorb_statistics_visitor_summary';
            $has_visitor_summary   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $visitor_summary_table
            ) );
            if ( ! $has_visitor_summary ) {
                $needs_upgrade = true;
            }
        }

        // Check the sessions last-page columns exist (added in DB version 22 for
        // distinct-page bounce detection).
        if ( ! $needs_upgrade ) {
            $sess_table = $wpdb->prefix . 'greenorb_statistics_sessions';
            $sess_cols  = $wpdb->get_col( "SHOW COLUMNS FROM `{$sess_table}`" );
            if ( ! empty( $sess_cols ) && ! in_array( 'last_post_id', $sess_cols, true ) ) {
                $needs_upgrade = true;
            }
        }

        // Check the filtered-traffic log table exists (added in DB version 23).
        if ( ! $needs_upgrade ) {
            $excl_table = $wpdb->prefix . 'greenorb_statistics_exclusions';
            $has_excl   = $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $excl_table
            ) );
            if ( ! $has_excl ) {
                $needs_upgrade = true;
            }
        }

        // Check search_engine_name / ai_tool_name columns exist in referrers table (v14/v15).
        if ( ! $needs_upgrade ) {
            $ref_table  = $wpdb->prefix . 'greenorb_statistics_referrers';
            $ref_cols   = $wpdb->get_col( "SHOW COLUMNS FROM `{$ref_table}`" );
            if ( ! empty( $ref_cols ) && (
                ! in_array( 'search_engine_name', $ref_cols, true ) ||
                ! in_array( 'ai_tool_name',       $ref_cols, true )
            ) ) {
                $needs_upgrade = true;
            }
        }
    }

    if ( $needs_upgrade ) {
        try {
            GreenOrbStatistics_Database::install();
            GreenOrbStatistics_Database::run_migrations();
            // Backfill search engine names for existing referrer rows (v14+)
            if ( class_exists( 'GreenOrbStatistics_Search_Engines' ) ) {
                GreenOrbStatistics_Database::backfill_search_engine_names();
            }
            // Backfill AI tool names + fix mis-classified referrers (v15+)
            if ( class_exists( 'GreenOrbStatistics_AI_Tools' ) ) {
                GreenOrbStatistics_Database::backfill_ai_tool_names();
            }
            // Backfill social platform names + fix mis-classified referrers (v16+)
            if ( class_exists( 'GreenOrbStatistics_Social_Platforms' ) ) {
                GreenOrbStatistics_Database::backfill_social_platform_names();
            }
            // Backfill sessions table from existing visit data (v18+)
            GreenOrbStatistics_Database::backfill_sessions();
            // v2.21.0+: session closing is opportunistic (GreenOrbStatistics_Job_Runner);
            // no cron event is scheduled for it any more.
            update_option( 'greenorb_statistics_db_version', GREENORB_STATISTICS_DB_VERSION );
            // Mark that the AI + social reclassification ran at this version.
            update_option( 'greenorb_statistics_ai_reclass_version',     GREENORB_STATISTICS_DB_VERSION );
            update_option( 'greenorb_statistics_social_reclass_version', GREENORB_STATISTICS_DB_VERSION );
        } catch ( \Throwable $e ) {
            GreenOrbStatistics_Error_Store::log( 'schema_upgrade', $e->getMessage() );
        }
    }

    // Always run pending migrations — catches any that failed on a previous boot
    // (e.g. due to a DB permissions error) regardless of DB version tracking.
    GreenOrbStatistics_Database::run_migrations();

    // Always-on AI misclassification sweep — runs once per DB version so newly
    // added hosts (e.g. chatgpt.com added to AI list) fix up historical rows.
    if ( class_exists( 'GreenOrbStatistics_AI_Tools' )
        && (string) get_option( 'greenorb_statistics_ai_reclass_version' ) !== (string) GREENORB_STATISTICS_DB_VERSION
    ) {
        try {
            GreenOrbStatistics_Database::backfill_ai_tool_names();
            update_option( 'greenorb_statistics_ai_reclass_version', GREENORB_STATISTICS_DB_VERSION );
        } catch ( \Throwable $e ) {
            GreenOrbStatistics_Error_Store::log( 'ai_reclass', $e->getMessage() );
        }
    }

    // Always-on social misclassification sweep — fixes Pinterest, X.com etc.
    // stored as 'other' before the social platform registry existed.
    if ( class_exists( 'GreenOrbStatistics_Social_Platforms' )
        && (string) get_option( 'greenorb_statistics_social_reclass_version' ) !== (string) GREENORB_STATISTICS_DB_VERSION
    ) {
        try {
            GreenOrbStatistics_Database::backfill_social_platform_names();
            update_option( 'greenorb_statistics_social_reclass_version', GREENORB_STATISTICS_DB_VERSION );
        } catch ( \Throwable $e ) {
            GreenOrbStatistics_Error_Store::log( 'social_reclass', $e->getMessage() );
        }
    }

    // One-time migration: propagate visits.last_active_at into sessions.last_seen_at
    // so the "AND last_seen_at > started_at" bot filter works correctly on historical
    // sessions created by backfill_sessions().  Without this, every backfilled
    // single-page session (a bounce) keeps last_seen_at = started_at and gets
    // incorrectly stripped, producing a 0% bounce rate.
    if ( ! get_option( 'greenorb_statistics_lsa_backfilled' ) ) {
        try {
            GreenOrbStatistics_Database::backfill_session_last_seen();
            update_option( 'greenorb_statistics_lsa_backfilled', '1' );
        } catch ( \Throwable $e ) {
            GreenOrbStatistics_Error_Store::log( 'session_backfill', $e->getMessage() );
        }
    }
}

// Network admin notice for errors that occurred during network-wide activation.
add_action( 'network_admin_notices', 'greenorb_statistics_show_network_activation_errors' );
function greenorb_statistics_show_network_activation_errors(): void {
    $errors = get_site_option( 'greenorb_statistics_network_activation_errors' );
    if ( ! $errors ) {
        return;
    }
    delete_site_option( 'greenorb_statistics_network_activation_errors' );
    echo '<div class="notice notice-error"><p>';
    echo '<strong>GreenOrb Statistics:</strong> Errors occurred during network activation on some sites:</p><ul>';
    foreach ( (array) $errors as $err ) {
        echo '<li>' . esc_html( $err ) . '</li>';
    }
    echo '</ul></div>';
}

// Admin notices: stored activation errors + conflict detector
add_action( 'admin_notices', 'greenorb_statistics_show_stored_activation_error' );
function greenorb_statistics_show_stored_activation_error() {
    $error = get_option( 'greenorb_statistics_activation_error' );
    if ( ! $error ) return;
    delete_option( 'greenorb_statistics_activation_error' );
    echo '<div class="notice notice-error is-dismissible"><p>';
    echo '<strong>GreenOrb Statistics:</strong> ' . esc_html( $error );
    echo ' — Once the cause is fixed you can activate the plugin again; if the problem persists, contact support.</p></div>';
}
add_action( 'admin_notices', array( 'GreenOrbStatistics_Conflict_Detector', 'render_admin_notices' ) );
add_action( 'admin_notices', array( 'GreenOrbStatistics_Conflict_Detector', 'render_comparison_notice' ) );
add_action( 'admin_init',    array( 'GreenOrbStatistics_Conflict_Detector', 'handle_comparison_dismiss' ) );
add_action( 'admin_init',    array( 'GreenOrbStatistics_Conflict_Detector', 'handle_notice_dismiss' ) );
// ── Overdue data clean-up ──────────────────────────────────────────────────
//
// The weekly prune does not depend on WP-Cron: GreenOrbStatistics_Job_Runner
// runs it at the end of any request once it is overdue. So a stale prune means
// one of two things, and only one of them is a fault:
//   • nobody has visited since it fell due (an idle site — a test site that
//     was switched off, say). The very next request runs it. Not a fault, and
//     warning about it, as this notice used to, blamed WP-Cron for nothing.
//   • requests HAVE arrived since it fell due, so the runner has tried, and the
//     prune still hasn't completed. That is a real failure worth showing.
// "Has a request arrived" is read from the close_sessions stamp: that job runs
// on the same shutdown pass, every half hour of activity.
//
// Dismissal remembers WHICH stale prune was dismissed, so a later failure —
// after a successful run in between — is shown again.

/**
 * The stored time of the last successful prune, or the activation time when
 * it has never run. Empty when neither is known.
 */
function greenorb_statistics_prune_reference(): string {
    $last_prune = (string) get_option( 'greenorb_statistics_last_prune', '' );
    return $last_prune !== '' ? $last_prune : (string) get_option( 'greenorb_statistics_activated_at', '' );
}

add_action( 'admin_init', 'greenorb_statistics_maybe_dismiss_prune_notice' );
function greenorb_statistics_maybe_dismiss_prune_notice(): void {
    if ( ! isset( $_GET['greenorb_statistics_dismiss_prune_notice'] ) ) {
        return;
    }
    check_admin_referer( 'greenorb_statistics_dismiss_prune_notice' );
    if ( current_user_can( 'manage_options' ) ) {
        update_option( 'greenorb_statistics_prune_notice_dismissed', greenorb_statistics_prune_reference(), false );
    }
    wp_safe_redirect( remove_query_arg( array( 'greenorb_statistics_dismiss_prune_notice', '_wpnonce' ) ) );
    exit;
}

add_action( 'admin_notices', 'greenorb_statistics_show_prune_overdue_notice' );
function greenorb_statistics_show_prune_overdue_notice(): void {
    if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'GreenOrbStatistics_Job_Runner' ) ) {
        return;
    }
    $reference_str = greenorb_statistics_prune_reference();
    $reference     = $reference_str !== '' ? strtotime( $reference_str ) : false;
    if ( ! $reference ) {
        return;
    }
    $days_since = (int) floor( ( time() - $reference ) / DAY_IN_SECONDS );
    if ( $days_since < 14 ) {
        return;
    }
    // Has the site had a request since the prune fell due? If not, it's idle,
    // and this request's own shutdown will run the prune.
    $last_activity = GreenOrbStatistics_Job_Runner::last_run( 'close_sessions' );
    if ( $last_activity < $reference + GreenOrbStatistics_Job_Runner::overdue_after( 'prune_visits' ) ) {
        return;
    }
    if ( get_option( 'greenorb_statistics_prune_notice_dismissed' ) === $reference_str ) {
        return;
    }

    $settings_url = admin_url( 'admin.php?page=greenorb-settings#greenorb-tab-privacy' );
    $dismiss_url  = wp_nonce_url(
        add_query_arg( 'greenorb_statistics_dismiss_prune_notice', '1' ),
        'greenorb_statistics_dismiss_prune_notice'
    );

    // Kept short on purpose: say what is wrong and who to ask.
    echo '<div class="notice notice-warning"><p>';
    printf(
        '<strong>GreenOrb Statistics:</strong> the weekly clean-up of old statistics has not completed for %d days. '
        . 'Your statistics are still being recorded, but visits older than your data retention setting are not being removed.</p>',
        (int) $days_since
    );
    printf(
        '<p>You can run it now from <a href="%s">Settings → Privacy</a>. If this message keeps coming back, please contact support.</p>',
        esc_url( $settings_url )
    );
    echo '<p><a href="' . esc_url( $dismiss_url ) . '">Dismiss this notice</a></p>';
    echo '</div>';
}

add_action( 'admin_notices', 'greenorb_statistics_show_geo_setup_notice' );
function greenorb_statistics_show_geo_setup_notice(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! class_exists( 'GreenOrbStatistics_Geo_Detector' ) ) return;
    // Only show on GreenOrb Statistics admin pages — no need to nag on every WP screen.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin-screen detection for a notice; no state change.
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page !== 'greenorb-statistics' && strpos( $page, 'greenorb-' ) !== 0 ) return;
    // Already on the settings page where the download UI lives — no banner needed.
    if ( $page === 'greenorb-settings' ) return;
    // Nothing to flag — at least one geo source is ready.
    if ( GreenOrbStatistics_Geo_Detector::is_available() ) return;
    $settings_url = admin_url( 'admin.php?page=greenorb-settings' );
    echo '<div class="notice notice-info is-dismissible"><p>';
    echo '<strong>GreenOrb Statistics:</strong> Visitor countries are not being recorded — no geo database is set up yet. ';
    echo '<a href="' . esc_url( $settings_url ) . '#greenorb-geo-section">Download the free DB-IP database</a> ';
    echo '(no account needed, ~1 min).</p></div>';
}

add_action( 'admin_notices', 'greenorb_statistics_show_migration_errors' );
function greenorb_statistics_show_migration_errors(): void {
    $errors = get_option( 'greenorb_statistics_migration_errors' );
    if ( ! $errors || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    echo '<div class="notice notice-error is-dismissible"><p>';
    echo '<strong>GreenOrb Statistics:</strong> One or more database migrations failed:</p><ul>';
    foreach ( (array) $errors as $msg ) {
        echo '<li>' . esc_html( $msg ) . '</li>';
    }
    echo '</ul><p>Your existing data is safe, but some features may not work correctly until the migrations succeed. ';
    echo 'Try deactivating and reactivating the plugin, or contact support if this persists.</p></div>';
}

// ── DISABLE_WP_CRON detection ──────────────────────────────────────────────
//
// When DISABLE_WP_CRON is set in wp-config.php, WordPress never triggers its
// built-in pseudo-cron. The stat-critical jobs (daily summary, session closing,
// pruning) are self-healing via GreenOrbStatistics_Job_Runner, so this is advisory:
// it only matters for exact-time features (email reports, spike alerts,
// bot-list/geo updates). We show a single, dismissible informational notice.
//
// The constant alone is NOT a reason to show it. Hosts usually set
// DISABLE_WP_CRON because they run a real server cron in its place, and on
// those sites everything runs on time — warning there greeted new customers
// with a wall of wp-config advice about a problem they didn't have, on the
// first admin screen after install. So the notice waits for evidence: a
// scheduled event that is overdue by more than GREENORB_STATISTICS_CRON_STALL.
// WordPress reschedules or unschedules an event BEFORE running it, so an event
// whose callback fails still moves on; one sitting in the past means nothing
// is calling wp-cron.php at all.
//
// Dismiss is stored as a site-wide option so any admin can clear it for the
// whole team. The option is cleaned up automatically on uninstall (covered
// by the "greenorb_statistics_%" LIKE delete that removes all plugin options).

add_action( 'admin_init', 'greenorb_statistics_maybe_dismiss_cron_notice' );
function greenorb_statistics_maybe_dismiss_cron_notice(): void {
    if ( ! isset( $_GET['greenorb_statistics_dismiss_cron_notice'] ) ) {
        return;
    }
    check_admin_referer( 'greenorb_statistics_dismiss_cron_notice' );
    if ( current_user_can( 'manage_options' ) ) {
        update_option( 'greenorb_statistics_cron_notice_dismissed', '1', false );
    }
    wp_safe_redirect( remove_query_arg( array( 'greenorb_statistics_dismiss_cron_notice', '_wpnonce' ) ) );
    exit;
}

// How late an event may run before we call the scheduler stalled. Server crons
// are commonly every 5–15 minutes and occasionally hourly; two hours clears an
// hourly cron plus a slow run with room to spare.
define( 'GREENORB_STATISTICS_CRON_STALL', 2 * HOUR_IN_SECONDS );

/**
 * Unix timestamp of the oldest scheduled event that is due but has not run,
 * or 0 when nothing is due. Covers every event on the site, not just ours:
 * core schedules its own (update checks and so on) on every install, so a
 * stalled scheduler shows up here even before this plugin's first job is due.
 */
function greenorb_statistics_oldest_due_cron(): int {
    $ready = wp_get_ready_cron_jobs();
    return $ready ? (int) min( array_keys( $ready ) ) : 0;
}

add_action( 'admin_notices', 'greenorb_statistics_show_cron_disabled_notice' );
function greenorb_statistics_show_cron_disabled_notice(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    // Re-check the constant live — if the admin removed it from wp-config.php
    // the notice disappears immediately, even if it was never explicitly dismissed.
    if ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
        return;
    }
    if ( get_option( 'greenorb_statistics_cron_notice_dismissed' ) ) {
        return;
    }
    // Only speak up when something is actually late — see the header comment.
    // Checked live, so the notice goes away by itself once a server cron starts.
    $oldest_due = greenorb_statistics_oldest_due_cron();
    if ( ! $oldest_due || ( time() - $oldest_due ) < GREENORB_STATISTICS_CRON_STALL ) {
        return;
    }

    $dismiss_url = wp_nonce_url(
        add_query_arg( 'greenorb_statistics_dismiss_cron_notice', '1' ),
        'greenorb_statistics_dismiss_cron_notice'
    );

    // Kept short on purpose: say what is wrong and who to ask.
    // Anyone who manages their own server cron doesn't need the recipe, and
    // anyone who doesn't is put off by cron lines and wp-config advice.
    echo '<div class="notice notice-info"><p>';
    echo '<strong>GreenOrb Statistics:</strong> scheduled tasks on this site have not run for ';
    echo esc_html( human_time_diff( $oldest_due, time() ) ) . '. ';
    echo 'Your statistics are still being recorded, but email reports, traffic-spike alerts ';
    echo 'and the weekly database updates won\'t happen on time.</p>';
    echo '<p>Please ask your hosting company whether they run a server cron for WordPress, ';
    echo 'or whether WordPress\'s scheduler has been switched off in <code>wp-config.php</code>.</p>';
    echo '<p><a href="' . esc_url( $dismiss_url ) . '">Dismiss this notice</a></p>';
    echo '</div>';
}

// NOTE: GreenOrb Statistics intentionally does NOT remove other plugins' or core's
// admin notices — doing so is discouraged by the WordPress plugin guidelines and
// can hide important update/security messages. Instead, the page-header component
// outputs an <hr class="wp-header-end"> marker; WordPress core (wp-admin/js/common.js)
// relocates all admin notices to just after that marker, so they appear cleanly
// at the top of our pages (above the content) rather than in the middle.
//
// The ONE exception is the first-run onboarding wizard (page=greenorb-onboarding):
// notices are suppressed there so the guided setup isn't buried mid-flow. The
// wizard is seen once, for a minute; every suppressed notice reappears on the
// very next admin screen. See GreenOrbStatistics_Onboarding_Module::suppress_notices().

// ── Review prompt ────────────────────────────────────────────────────────────
//
// One polite ask for a WordPress.org review — the biggest growth lever a new
// plugin has. Deliberately conservative: admins only, GreenOrb screens only (never
// site-wide), and only after the plugin has earned it (14+ days installed AND
// 500+ recorded views). "Maybe later" snoozes for 30 days; "don't ask again"
// dismisses permanently. The onboarding wizard's notice suppression keeps it
// out of the first-run flow automatically.

add_action( 'admin_init', 'greenorb_statistics_review_prompt_actions' );
function greenorb_statistics_review_prompt_actions(): void {
    if ( ! isset( $_GET['greenorb_statistics_review'] ) ) {
        return;
    }
    check_admin_referer( 'greenorb_statistics_review' );
    if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
        return;
    }
    $action = sanitize_key( wp_unslash( $_GET['greenorb_statistics_review'] ) );
    if ( 'later' === $action ) {
        update_option( 'greenorb_statistics_review_snooze_until', time() + 30 * DAY_IN_SECONDS, false );
    } elseif ( 'dismiss' === $action ) {
        update_option( 'greenorb_statistics_review_dismissed', 1, false );
    }
    wp_safe_redirect( remove_query_arg( array( 'greenorb_statistics_review', '_wpnonce' ) ) );
    exit;
}

add_action( 'admin_notices', 'greenorb_statistics_show_review_prompt' );
function greenorb_statistics_show_review_prompt(): void {
    // GreenOrb screens only — a review ask has no business on unrelated admin pages.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check, no state change.
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( strpos( $page, 'greenorb-' ) !== 0 ) {
        return;
    }
    if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
        return;
    }
    if ( get_option( 'greenorb_statistics_review_dismissed' ) ) {
        return;
    }
    if ( (int) get_option( 'greenorb_statistics_review_snooze_until', 0 ) > time() ) {
        return;
    }

    // Earned-it gate 1: installed for at least 14 days.
    $activated = strtotime( (string) get_option( 'greenorb_statistics_activated_at', '' ) );
    if ( ! $activated || ( time() - $activated ) < 14 * DAY_IN_SECONDS ) {
        return;
    }

    // Earned-it gate 2: at least 500 recorded views (cached daily; the summary
    // table is a small per-post-per-day rollup, so the SUM is cheap anyway).
    $views = get_transient( 'greenorb_statistics_review_views' );
    if ( false === $views ) {
        global $wpdb;
        $summary_tbl = $wpdb->prefix . 'greenorb_statistics_summary';
        $views       = 0;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $summary_tbl ) ) ) {
            $views = (int) $wpdb->get_var( "SELECT SUM(total_views) FROM {$summary_tbl}" );
        }
        set_transient( 'greenorb_statistics_review_views', $views, DAY_IN_SECONDS );
    }
    if ( (int) $views < 500 ) {
        return;
    }

    $review_url  = 'https://wordpress.org/support/plugin/greenorb-statistics/reviews/#new-post';
    $later_url   = wp_nonce_url( add_query_arg( 'greenorb_statistics_review', 'later' ), 'greenorb_statistics_review' );
    $dismiss_url = wp_nonce_url( add_query_arg( 'greenorb_statistics_review', 'dismiss' ), 'greenorb_statistics_review' );

    echo '<div class="notice notice-info"><p>';
    echo '📊 <strong>GreenOrb Statistics</strong> ';
    printf(
        /* translators: %s: formatted number of recorded page views. */
        esc_html__( 'has recorded %s views for you so far. If it has earned its keep, a review would mean a lot — reviews are how new plugins get found.', 'greenorb-statistics' ),
        esc_html( number_format_i18n( (int) $views ) )
    );
    echo '</p><p>';
    echo '<a class="button button-primary" href="' . esc_url( $review_url ) . '" target="_blank" rel="noopener noreferrer">★ ' . esc_html__( 'Leave a review', 'greenorb-statistics' ) . '</a> ';
    echo '<a class="button" href="' . esc_url( $later_url ) . '">' . esc_html__( 'Maybe later', 'greenorb-statistics' ) . '</a> ';
    echo '<a href="' . esc_url( $dismiss_url ) . '" style="margin-left:8px;">' . esc_html__( 'I already have — don\'t ask again', 'greenorb-statistics' ) . '</a>';
    echo '</p></div>';
}

// Replace WordPress's bare "Sorry, you are not allowed to access this page." with a
// friendly screen when an admin opens a GreenOrb Statistics feature page that is switched
// off. Only intercepts known GreenOrb feature pages for users
// who would otherwise have access; genuine permission failures fall through to core.
add_action( 'admin_page_access_denied', 'greenorb_statistics_feature_off_notice' );
function greenorb_statistics_feature_off_notice(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu routing, no state change.
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page === '' || ! class_exists( 'GreenOrbStatistics_Module_Loader' ) ) {
        return;
    }
    $features = GreenOrbStatistics_Module_Loader::feature_pages();
    if ( ! isset( $features[ $page ] ) ) {
        return; // Not a GreenOrb feature page — let WordPress handle it.
    }
    if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
        return; // A genuine capability problem, not a switched-off feature.
    }

    $feat         = $features[ $page ];
    $label        = $feat['label'];
    $overview_url = admin_url( 'admin.php?page=greenorb-statistics' );

    $heading = sprintf( '%s is turned off', $label );
    $body    = "This feature is currently switched off, so its page isn't available. You can turn it back on under GreenOrb Statistics \u{2192} Settings.";
    $cta_url = admin_url( 'admin.php?page=greenorb-settings' );
    $cta_txt = 'Enable in Settings';


    $btn   = 'display:inline-block;margin:4px 8px 4px 0;padding:8px 16px;border-radius:4px;text-decoration:none;';
    $html  = '<div style="font-size:14px;line-height:1.6;">';
    $html .= '<h1 style="font-size:20px;margin:0 0 .5em;">' . esc_html( $heading ) . '</h1>';
    $html .= '<p>' . esc_html( $body ) . '</p><p>';
    if ( $cta_url !== '' ) {
        $html .= '<a href="' . esc_url( $cta_url ) . '" style="' . esc_attr( $btn ) . 'background:#2271b1;color:#fff;">' . esc_html( $cta_txt ) . '</a>';
    }
    $html .= '<a href="' . esc_url( $overview_url ) . '" style="' . esc_attr( $btn ) . 'background:#f0f0f1;color:#1d2327;">&larr; Back to Overview</a>';
    $html .= '</p></div>';

    wp_die(
        wp_kses_post( $html ),
        esc_html( $label ),
        array( 'response' => 403, 'back_link' => false )
    );
}

// Boot all modules on init — matches WordPress's own recommended timing
// and avoids the "called too early" notice that affects some other plugins
add_action( 'init', 'greenorb_statistics_boot', 10 );
function greenorb_statistics_boot() {
    if ( ! empty( $GLOBALS['greenorb_statistics_disarmed'] ) ) {
        return; // guardian disarmed the plugin during this request
    }
    try {
        GreenOrbStatistics_Module_Loader::init_all();
        GreenOrbStatistics_Privacy::init();
        GreenOrbStatistics_Layout_Helper::init();
        GreenOrbStatistics_Bot_List_Updater::init();
        GreenOrbStatistics_Bot_Scanner::register();
        GreenOrbStatistics_Job_Runner::init();
        // Scheduled events that have gone missing are put back on the next
        // admin page load.
        add_action( 'admin_init', array( 'GreenOrbStatistics_Module_Loader', 'reschedule_missing' ) );
    } catch ( \Throwable $e ) {
        GreenOrbStatistics_Error_Store::log( 'module_init', $e->getMessage() );
    }
}

// Register admin JS files so modules can enqueue them on demand.
// Registration happens on every admin page load; actual enqueueing is
// deferred to the individual render methods that need each script.
add_action( 'admin_enqueue_scripts', 'greenorb_statistics_register_admin_scripts' );
function greenorb_statistics_register_admin_scripts(): void {
    wp_register_script(
        'greenorb-live-visitors',
        GREENORB_STATISTICS_URL . 'assets/js/admin-live-visitors.js',
        array(),
        GREENORB_STATISTICS_VERSION,
        true // load in footer
    );
    wp_register_script(
        'greenorb-annotations',
        GREENORB_STATISTICS_URL . 'assets/js/admin-annotations.js',
        array(),
        GREENORB_STATISTICS_VERSION,
        true
    );
    wp_register_script(
        'greenorb-dashboard-widget',
        GREENORB_STATISTICS_URL . 'assets/js/admin-dashboard-widget.js',
        array(),
        GREENORB_STATISTICS_VERSION,
        true
    );
}

// Enqueue the consolidated admin stylesheet + table-sort JS on GreenOrb Statistics pages + dashboard
add_action( 'admin_enqueue_scripts', 'greenorb_statistics_enqueue_admin_styles' );
function greenorb_statistics_enqueue_admin_styles( string $hook_suffix ) {
    // Visible sub-menu pages: hook is "greenorb-statistics_page_greenorb-geography" (contains "greenorb-statistics").
    // Hidden pages registered with null parent (e.g. greenorb-post-detail, greenorb-visits):
    // hook is "admin_page_greenorb-post-detail" — doesn't contain "greenorb-statistics", so also
    // check $_GET['page'] for the "greenorb-" prefix used by all GreenOrb Statistics page slugs.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin-screen detection for asset enqueue; no state change.
    $page_slug          = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    $is_greenorb_statistics_page = strpos( $hook_suffix, 'greenorb-statistics' ) !== false
                          || strpos( $page_slug, 'greenorb-' ) === 0;
    // Also load on the main dashboard (for the widget)
    $is_dashboard = ( $hook_suffix === 'index.php' );

    if ( $is_greenorb_statistics_page || $is_dashboard ) {
        wp_enqueue_style(
            'greenorb-admin',
            GREENORB_STATISTICS_URL . 'assets/css/admin.css',
            array( 'dashicons' ), // date-bar "last N days" arrow uses a Dashicon
            GREENORB_STATISTICS_VERSION
        );
    }

    if ( $is_greenorb_statistics_page ) {
        wp_enqueue_script(
            'greenorb-table-sort',
            GREENORB_STATISTICS_URL . 'assets/js/admin-table-sort.js',
            array(),
            GREENORB_STATISTICS_VERSION,
            true
        );

        wp_enqueue_script(
            'greenorb-responsive-tables',
            GREENORB_STATISTICS_URL . 'assets/js/admin-responsive-tables.js',
            array(),
            GREENORB_STATISTICS_VERSION,
            true
        );

        wp_enqueue_script(
            'greenorb-page-header',
            GREENORB_STATISTICS_URL . 'assets/js/admin-page-header.js',
            array(),
            GREENORB_STATISTICS_VERSION,
            true
        );

        wp_enqueue_script(
            'greenorb-nav-history',
            GREENORB_STATISTICS_URL . 'assets/js/admin-nav-history.js',
            array(),
            GREENORB_STATISTICS_VERSION,
            true
        );

        // The white-label logo picker, on the settings screen only and only for
        // a licence entitled to it. wp_enqueue_media() pulls in a substantial
        // amount of script and markup, so it is not loaded for people who
        // cannot use the field — which is most installs.
        if (
            strpos( (string) $hook_suffix, 'greenorb-settings' ) !== false
            && class_exists( 'GreenOrbStatistics_Branding' )
            && GreenOrbStatistics_Branding::is_available()
        ) {
            wp_enqueue_media();
            wp_enqueue_script(
                'greenorb-logo-picker',
                GREENORB_STATISTICS_URL . 'assets/js/admin-logo-picker.js',
                array(),
                GREENORB_STATISTICS_VERSION,
                true
            );
        }
    }
}

// ── end of the twin guard's else branch ─────────────────────────────────────
// Everything above, from `define( 'GREENORB_STATISTICS_LOADED', … )` onward, is
// inside the conditional deliberately. See the long note at the top of the file:
// this brace is what stops a second copy of the plugin redeclaring every
// function in it and taking the site down. It is load-bearing, not decoration.
}
