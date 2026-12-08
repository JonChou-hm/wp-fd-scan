<?php
/**
 * GreenOrbStatistics_Conflict_Detector
 *
 * Scans the active WordPress environment for known incompatibilities and
 * surfaces them as friendly, actionable admin notices — on the Plugins page
 * and on the GreenOrb Statistics dashboard.
 *
 * This class is deliberately self-contained. It uses no other GreenOrb Statistics
 * classes so it can load and run even if the rest of the plugin fails.
 *
 * HOW TO ADD A NEW KNOWN CONFLICT:
 *   Add an entry to the relevant array in get_known_plugin_conflicts(),
 *   get_known_theme_conflicts(), or the server checks in get_server_issues().
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Conflict_Detector {

    /**
     * Option set when the owner dismisses the "comparing numbers?" notice.
     */
    const COMPARISON_DISMISS_OPTION = 'greenorb_statistics_comparison_notice_dismissed';

    /**
     * Keys of conflict notices the owner has dismissed.
     *
     * These notices used to be rendered with WordPress's `is-dismissible`
     * class, which adds an ✕ that hides the element IN THE BROWSER and stores
     * nothing. So every one of them came back on the next page load, and the
     * ✕ was a button that looked like it worked and didn't. Found on a live
     * client site where the owner had been closing the same consent warning
     * repeatedly.
     *
     * The "comparing numbers?" notice below already did this properly with a
     * nonced link and an option; this is the same pattern applied to the rest.
     *
     * @var string
     */
    const DISMISSED_NOTICES_OPTION = 'greenorb_statistics_dismissed_notices';

    /**
     * Stable key for one issue, used to remember a dismissal.
     *
     * Derived from the title rather than an explicit id on all thirteen issue
     * definitions, deliberately: a title that CHANGES describes a changed
     * condition and deserves to be seen again. That matters for the entries
     * whose titles carry a version number — "Monarch 1.2.3 Has PHP
     * Deprecations" dismissed at 1.2.3 will reappear at 1.2.4, which is the
     * behaviour you want from a compatibility warning.
     *
     * @param array<string, mixed> $issue
     */
    private static function issue_key( array $issue ): string {
        return substr( md5( (string) ( $issue['title'] ?? '' ) ), 0, 12 );
    }

    /** @return string[] */
    private static function dismissed_keys(): array {
        $stored = get_option( self::DISMISSED_NOTICES_OPTION, array() );
        return is_array( $stored ) ? array_map( 'strval', $stored ) : array();
    }

    /**
     * Run all checks and return an array of issue objects.
     * Each issue has: type ('error'|'warning'|'info'), title, message, action.
     *
     * @return array
     */
    public static function get_all_issues(): array {
        return array_merge(
            self::get_server_issues(),
            self::get_known_plugin_conflicts(),
            self::get_known_theme_conflicts()
        );
    }

    /**
     * Render issues as WordPress admin notices.
     * Call this from an admin_notices hook.
     */
    public static function render_admin_notices(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $screen = get_current_screen();
        if ( ! $screen ) return;

        // Only show on the plugins list and the GreenOrb Statistics dashboard
        $show_on = array( 'plugins', 'toplevel_page_greenorb-statistics' );
        if ( ! in_array( $screen->id, $show_on, true ) ) return;

        $issues = self::get_all_issues();

        // Forget a dismissal once its issue is gone, so a condition that is
        // fixed and later returns is shown again rather than staying silent
        // forever on the strength of one click months earlier.
        //
        // THIS RUNS BEFORE THE EMPTY CHECK, and that ordering is the whole
        // point. The obvious arrangement — bail out when there are no issues,
        // then prune — never prunes in the one case that matters: every issue
        // resolved is exactly when the list is empty. Written that way first,
        // and caught only by testing the full cycle (dismiss → fix → break
        // again) against a real site rather than testing the parts.
        $dismissed = self::dismissed_keys();
        if ( $dismissed ) {
            $live = array_map( array( __CLASS__, 'issue_key' ), $issues );
            $keep = array_values( array_intersect( $dismissed, $live ) );
            if ( count( $keep ) !== count( $dismissed ) ) {
                update_option( self::DISMISSED_NOTICES_OPTION, $keep, false );
                $dismissed = $keep;
            }
        }

        if ( empty( $issues ) ) return;

        foreach ( $issues as $issue ) {
            // 'info' entries are coexistence notes ("X is also active — counts
            // will differ"). Nothing to act on, so they don't earn an admin
            // notice; they appear only in the Settings → Compatibility Report.
            if ( ( $issue['type'] ?? '' ) === 'info' ) {
                continue;
            }

            $key = self::issue_key( $issue );
            if ( in_array( $key, $dismissed, true ) ) {
                continue;
            }

            $class      = 'notice-' . ( $issue['type'] === 'error' ? 'error' : 'warning' );
            $icon       = $issue['type'] === 'error' ? '🔴' : '🟡';
            $border_cls = $issue['type'] === 'error' ? 'greenorb-notice-border--error' : 'greenorb-notice-border--warning';

            // No `is-dismissible`. That class only hides the box client-side and
            // remembers nothing — see DISMISSED_NOTICES_OPTION. The link below
            // actually persists, so there is exactly one dismiss affordance and
            // it does what it says.
            $dismiss_url = wp_nonce_url(
                add_query_arg( 'greenorb_dismiss_notice', $key ),
                'greenorb_dismiss_notice_' . $key
            );

            echo '<div class="notice ' . esc_attr( $class ) . ' ' . esc_attr( $border_cls ) . '">';
            echo '<p><strong>' . esc_html( $icon ) . ' GreenOrb Statistics — ' . esc_html( $issue['title'] ) . '</strong></p>';
            echo '<p>' . wp_kses_post( $issue['message'] ) . '</p>';
            if ( ! empty( $issue['action'] ) ) {
                echo '<p><em>' . wp_kses_post( $issue['action'] ) . '</em></p>';
            }
            echo '<p><a href="' . esc_url( $dismiss_url ) . '">'
                . esc_html__( 'Dismiss this notice', 'greenorb-statistics' )
                . '</a> <span class="description">'
                . esc_html__( '— it will reappear if the problem goes away and comes back.', 'greenorb-statistics' )
                . '</span></p>';
            echo '</div>';
        }
    }

    /**
     * Persist one conflict-notice dismissal. Call from admin_init.
     */
    public static function handle_notice_dismiss(): void {
        if ( ! isset( $_GET['greenorb_dismiss_notice'] ) ) return;
        if ( ! current_user_can( 'manage_options' ) ) return;

        $key = sanitize_key( wp_unslash( $_GET['greenorb_dismiss_notice'] ) );
        if ( $key === '' ) return;
        check_admin_referer( 'greenorb_dismiss_notice_' . $key );

        $dismissed = self::dismissed_keys();
        if ( ! in_array( $key, $dismissed, true ) ) {
            $dismissed[] = $key;
            update_option( self::DISMISSED_NOTICES_OPTION, $dismissed, false );
        }

        wp_safe_redirect( remove_query_arg( array( 'greenorb_dismiss_notice', '_wpnonce' ) ) );
        exit;
    }

    /**
     * One-time "comparing numbers?" notice — shown while another view-counting
     * plugin is active alongside GreenOrb Statistics.
     *
     * The coexistence entries in get_known_plugin_conflicts() stay out of the
     * admin notices on purpose (nothing is broken), but the side-by-side
     * situation has one predictable trap: GreenOrb filters bots before counting, so
     * its totals read LOWER than the other plugin's, and new users interpret
     * the gap as missed visits. This notice preempts that read once, with a
     * link to the Filtered-traffic receipt. Dismissal is persistent (option),
     * not the ephemeral notice X.
     *
     * Call from an admin_notices hook.
     */
    public static function render_comparison_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( get_option( self::COMPARISON_DISMISS_OPTION ) ) return;

        $screen = get_current_screen();
        if ( ! $screen ) return;
        if ( ! in_array( $screen->id, array( 'plugins', 'toplevel_page_greenorb-statistics' ), true ) ) return;

        $trackers = self::get_active_stats_trackers();
        if ( empty( $trackers ) ) return;

        $panel_url = admin_url( 'admin.php?page=greenorb-settings' ) . '#greenorb-tab-bots';
        // Public docs URL for the "Why your numbers may look lower" chapter.
        // Default is empty until the documentation site launches (set it here
        // at release); the link renders only when non-empty.
        $docs_url    = (string) apply_filters( 'greenorb_statistics_comparison_docs_url', '' );
        $dismiss_url = wp_nonce_url(
            add_query_arg( 'greenorb_dismiss_comparison', '1' ),
            'greenorb_dismiss_comparison'
        );

        echo '<div class="notice notice-info greenorb-notice-border--info">';
        echo '<p><strong>🛡 Comparing numbers with another statistics plugin?</strong></p>';
        echo '<p>GreenOrb Statistics filters bots and automated traffic <em>before</em> counting, so its totals often run <strong>lower</strong> — that\'s the honest number, not a missed one. The difference is itemised, hit by hit, in the Filtered-traffic panel.</p>';
        echo '<p><a href="' . esc_url( $panel_url ) . '">See what was filtered</a>';
        if ( $docs_url !== '' ) {
            echo ' &nbsp;·&nbsp; <a href="' . esc_url( $docs_url ) . '" target="_blank" rel="noopener">Why the numbers differ</a>';
        }
        echo ' &nbsp;·&nbsp; <a href="' . esc_url( $dismiss_url ) . '">Got it — don\'t show this again</a></p>';
        echo '</div>';
    }

    /**
     * Persist the comparison-notice dismissal. Call from admin_init.
     */
    public static function handle_comparison_dismiss(): void {
        if ( ! isset( $_GET['greenorb_dismiss_comparison'] ) ) return;
        if ( ! current_user_can( 'manage_options' ) ) return;
        check_admin_referer( 'greenorb_dismiss_comparison' );

        update_option( self::COMPARISON_DISMISS_OPTION, 1, false );
        wp_safe_redirect( remove_query_arg( array( 'greenorb_dismiss_comparison', '_wpnonce' ) ) );
        exit;
    }

    /**
     * Whether Jetpack's Stats module is active. Single call site for the
     * method_exists guard (phpstan's ignore pattern counts occurrences).
     */
    private static function jetpack_stats_active(): bool {
        return defined( 'JETPACK__VERSION' ) && class_exists( 'Jetpack' ) &&
               method_exists( 'Jetpack', 'is_module_active' ) &&
               Jetpack::is_module_active( 'stats' );
    }

    /**
     * Names of active plugins that also count page views.
     *
     * @return string[]
     */
    private static function get_active_stats_trackers(): array {
        $trackers = array();
        if ( defined( 'WPS_VERSION' ) || class_exists( 'WP_Statistics' ) ) {
            $trackers[] = 'WP Statistics';
        }
        if ( function_exists( 'IAWP_FS' ) || class_exists( 'IAWP\Independent_Analytics' ) ) {
            $trackers[] = 'Independent Analytics';
        }
        if ( self::jetpack_stats_active() ) {
            $trackers[] = 'Jetpack Stats';
        }
        if ( class_exists( 'Post_Views_Counter' ) ) {
            $trackers[] = 'Post Views Counter';
        }
        if ( class_exists( 'SlimStat' ) ) {
            $trackers[] = 'Slimstat Analytics';
        }
        if ( defined( 'KOKO_ANALYTICS_VERSION' ) ) {
            $trackers[] = 'Koko Analytics';
        }
        return $trackers;
    }

    /**
     * Render a full conflict report table for the GreenOrb Statistics settings page.
     */
    public static function render_dashboard_report(): void {
        $issues = self::get_all_issues();
        ?>
        <h2>🔍 Compatibility Report</h2>
        <?php if ( empty( $issues ) ) : ?>
            <div class="greenorb-compat-ok">
                <strong>✅ No conflicts detected.</strong> GreenOrb Statistics is compatible with all currently active plugins and themes.
            </div>
        <?php else : ?>
            <p>The following items were detected. <strong>Error</strong> items may prevent GreenOrb Statistics from working correctly; <strong>Warning</strong> items deserve attention; <strong>Info</strong> items are coexistence notes (no action needed) and are shown only here, never as admin notices.</p>
            <table class="widefat striped greenorb-compat-table">
                <thead>
                    <tr>
                        <th class="greenorb-th-severity">Severity</th>
                        <th class="greenorb-th-issue">Issue</th>
                        <th>Details</th>
                        <th>Recommended Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $issues as $issue ) : ?>
                    <tr>
                        <td>
                            <?php if ( $issue['type'] === 'error' ) : ?>
                                <span class="greenorb-compat-error">🔴 Error</span>
                            <?php elseif ( $issue['type'] === 'info' ) : ?>
                                <span class="greenorb-compat-info">ℹ️ Info</span>
                            <?php else : ?>
                                <span class="greenorb-compat-warning">🟡 Warning</span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?php echo esc_html( $issue['title'] ); ?></strong></td>
                        <td><?php echo wp_kses_post( $issue['message'] ); ?></td>
                        <td><?php echo wp_kses_post( $issue['action'] ?? '—' ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h3 class="greenorb-h3-no-top-margin">Environment Summary</h3>
        <table class="widefat greenorb-compat-env-table">
            <tbody>
                <?php
                $env = self::get_environment_summary();
                foreach ( $env as $label => $value ) :
                    $ok = $value['ok'] ?? true;
                ?>
                <tr>
                    <td class="greenorb-compat-env-label"><strong><?php echo esc_html( $label ); ?></strong></td>
                    <td class="greenorb-compat-env-value" style="--greenorb-env-color:<?php echo $ok ? '#1d7917' : '#d63638'; ?>">
                        <?php echo $ok ? '✅' : '❌'; ?> <?php echo esc_html( $value['value'] ); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }


    // ── Private: checks ──────────────────────────────────────────────────────

    /**
     * Check server/PHP environment for issues.
     */
    private static function get_server_issues(): array {
        $issues = array();

        // PHP version
        if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
            $issues[] = array(
                'type'    => 'error',
                'title'   => 'PHP Version Too Old',
                'message' => 'GreenOrb Statistics requires PHP 7.4 or higher. Your server is running PHP ' . PHP_VERSION . '.',
                'action'  => 'Ask your hosting provider to upgrade PHP to 7.4 or higher. PHP 8.1+ is recommended.',
            );
        }

        // MySQL version (need 5.6+ for ON DUPLICATE KEY UPDATE reliability)
        global $wpdb;
        $mysql_version = $wpdb->get_var( 'SELECT VERSION()' );
        if ( $mysql_version && version_compare( $mysql_version, '5.6', '<' ) ) {
            $issues[] = array(
                'type'    => 'error',
                'title'   => 'MySQL Version Too Old',
                'message' => 'GreenOrb Statistics requires MySQL 5.6 or higher. Your server is running MySQL ' . $mysql_version . '.',
                'action'  => 'Ask your hosting provider to upgrade MySQL.',
            );
        }

        // WordPress version
        if ( version_compare( $GLOBALS['wp_version'], '5.8', '<' ) ) {
            $issues[] = array(
                'type'    => 'error',
                'title'   => 'WordPress Version Too Old',
                'message' => 'GreenOrb Statistics requires WordPress 5.8 or higher. You are running ' . $GLOBALS['wp_version'] . '.',
                'action'  => 'Update WordPress via Dashboard → Updates.',
            );
        }

        // WP_MEMORY_LIMIT
        $memory_limit = ini_get( 'memory_limit' );
        $memory_bytes = self::convert_to_bytes( $memory_limit );
        if ( $memory_bytes > 0 && $memory_bytes < 64 * 1024 * 1024 ) {
            $issues[] = array(
                'type'    => 'warning',
                'title'   => 'Low PHP Memory Limit',
                'message' => 'Your PHP memory limit is ' . $memory_limit . '. GreenOrb Statistics recommends at least 64M. ' .
                             'On very busy sites with large datasets, a low memory limit could cause issues.',
                'action'  => 'Add <code>define( \'WP_MEMORY_LIMIT\', \'128M\' );</code> to wp-config.php, or ask your host to increase the PHP memory limit.',
            );
        }

        // Check if our tables exist (post-activation check)
        if ( defined( 'GREENORB_STATISTICS_VERSION' ) ) {
            $tables_missing = array();
            $expected = array(
                $wpdb->prefix . 'greenorb_statistics_visits',
                $wpdb->prefix . 'greenorb_statistics_visitors',
                $wpdb->prefix . 'greenorb_statistics_referrers',
                $wpdb->prefix . 'greenorb_statistics_summary',
            );
            foreach ( $expected as $table ) {
                $exists = $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM information_schema.tables
                     WHERE table_schema = %s AND table_name = %s",
                    DB_NAME, $table
                ) );
                if ( ! $exists ) {
                    $tables_missing[] = $table;
                }
            }
            if ( ! empty( $tables_missing ) ) {
                $issues[] = array(
                    'type'    => 'error',
                    'title'   => 'Database Tables Missing',
                    'message' => 'The following GreenOrb Statistics database tables are missing: <code>' .
                                 implode( '</code>, <code>', array_map( 'esc_html', $tables_missing ) ) . '</code>. ' .
                                 'This usually means the plugin was not activated correctly.',
                    'action'  => 'Deactivate and reactivate GreenOrb Statistics. If the problem persists, check that your database user has CREATE TABLE privileges.',
                );
            }
        }

        return $issues;
    }

    /**
     * Active consent-management plugins (CMPs), by display name.
     *
     * Every major CMP talks to GreenOrb Statistics through the WP Consent API rather
     * than directly, and each announces itself differently — a constant, a
     * class, or a plugin path — so detection can't key on one vendor. Signals
     * below are verified against the plugins' own source (Complianz 7.5.0,
     * CookieYes 3.5.3, Cookiebot). Filterable so other CMPs can be added
     * without patching core.
     *
     * @return string[]
     */
    public static function active_consent_plugins(): array {
        $found = array();
        if ( defined( 'CMPLZ_VERSION' ) || defined( 'CMPLZ_URL' ) ) {
            $found[] = 'Complianz';
        }
        if ( defined( 'CLI_VERSION' ) || defined( 'CLI_PLUGIN_BASENAME' ) ) {
            $found[] = 'CookieYes';
        }
        if ( defined( 'CYBOT_COOKIEBOT_PLUGIN_DIR' ) || class_exists( 'cybot\cookiebot\lib\Cookiebot_WP' ) ) {
            $found[] = 'Cookiebot';
        }
        if ( defined( 'BORLABS_COOKIE_VERSION' ) ) {
            $found[] = 'Borlabs Cookie';
        }
        if ( defined( 'RCB_VERSION' ) ) {
            $found[] = 'Real Cookie Banner';
        }
        /**
         * Filter the detected consent-management plugins.
         *
         * @param string[] $found Display names of active CMPs.
         */
        return (array) apply_filters( 'greenorb_statistics_active_consent_plugins', $found );
    }

    /**
     * True when a consent plugin is active but the WP Consent API bridge is not.
     *
     * In that state no CMP can publish consent decisions, GreenOrb Statistics falls
     * back to assuming consent, and the visitor cookie is set even for people
     * who declined — silent over-tracking, not under-tracking.
     */
    public static function consent_bridge_missing(): bool {
        return ! function_exists( 'wp_has_consent' ) && ! empty( self::active_consent_plugins() );
    }

    /**
     * Check for known incompatible or conflicting plugins.
     * Entries only appear if the conflicting plugin is actually active.
     */
    private static function get_known_plugin_conflicts(): array {
        $issues = array();

        // ── Consent plugin active, WP Consent API bridge missing ────────────
        // The CMP blocks its own scripts but never publishes consent to the
        // API, so GreenOrb Statistics cannot see the visitor's choice and assumes
        // consent. None of the major CMPs bundle the bridge or prompt for it,
        // so this is the DEFAULT state for their users — hence a warning, not
        // an info note.
        if ( self::consent_bridge_missing() ) {
            $cmps = self::active_consent_plugins();
            $issues[] = array(
                'type'    => 'warning',
                'title'   => 'Consent decisions are not being detected',
                'message' => esc_html( implode( ' / ', $cmps ) ) . ' is active, but the free '
                             . '<strong>WP Consent API</strong> plugin — the bridge every consent plugin uses to publish '
                             . 'a visitor\'s choice to other plugins — is not installed. Without it GreenOrb Statistics '
                             . 'cannot see whether a visitor accepted or declined, so it <strong>assumes consent</strong> '
                             . 'and sets its visitor cookie either way. Your banner still blocks its own scripts, but it '
                             . 'is not currently governing this plugin.',
                'action'  => 'Install and activate the free <strong>WP Consent API</strong> plugin '
                             . '(Plugins → Add New → search "WP Consent API"). No configuration is needed: '
                             . esc_html( $cmps[0] ) . ' publishes consent to it automatically, and GreenOrb Statistics reads it. '
                             . '<strong>Or</strong>, if you\'d rather not add a plugin, switch the returning-visitor cookie off under '
                             . 'Settings → Privacy &amp; Data — GreenOrb Statistics then sets no cookies at all, so there is nothing for '
                             . 'the banner to gate (visitors are identified by a monthly-rotating privacy hash instead).',
            );
        }

        // ── Monarch (Elegant Themes) ────────────────────────────────────────
        // Monarch has PHP 8.1+ deprecation warnings that appear on activation screens.
        // Not a true conflict — just noisy. Warn if outdated version detected.
        if ( defined( 'ET_MONARCH_VERSION' ) ) {
            if ( version_compare( ET_MONARCH_VERSION, '1.4.20', '<' ) ) {
                $issues[] = array(
                    'type'    => 'warning',
                    'title'   => 'Monarch ' . ET_MONARCH_VERSION . ' Has PHP Deprecations',
                    'message' => 'The installed version of Monarch generates PHP deprecation warnings on PHP 8.1+. ' .
                                 'These warnings are <strong>not caused by GreenOrb Statistics</strong> but appear on the same screen, which can be confusing.',
                    'action'  => 'Update Monarch to version 1.4.20 or higher via your Elegant Themes account dashboard.',
                );
            }
        }

        // ── FS Poster ───────────────────────────────────────────────────────
        // Loads translations too early — throws a notice in WordPress 6.7+.
        // Again not a true conflict, just noisy.
        if ( defined( 'FS_POSTER_VERSION' ) ) {
            if ( version_compare( FS_POSTER_VERSION, '6.0.0', '<' ) ) {
                $issues[] = array(
                    'type'    => 'warning',
                    'title'   => 'FS Poster ' . FS_POSTER_VERSION . ' WordPress 6.7 Notice',
                    'message' => 'FS Poster loads its translation files before the <code>init</code> action, which triggers a notice in WordPress 6.7+. ' .
                                 'This is <strong>not caused by GreenOrb Statistics</strong>.',
                    'action'  => 'Update FS Poster to the latest version via Plugins → Update.',
                );
            }
        }

        // ── WP Statistics ───────────────────────────────────────────────────
        // WP Statistics also hooks into post meta and uses similar cron schedules.
        // No direct class conflict but worth flagging for expected count differences.
        if ( defined( 'WPS_VERSION' ) || class_exists( 'WP_Statistics' ) ) {
            $issues[] = array(
                'type'    => 'info',
                'title'   => 'WP Statistics Is Active',
                'message' => 'Both GreenOrb Statistics and WP Statistics are tracking views simultaneously. ' .
                             'This is fine — they don\'t conflict technically — but their view counts will differ ' .
                             'because they use different bot filtering, rate limiting, and counting methodologies.',
                'action'  => 'This is informational only. No action required unless you want to consolidate to a single plugin.',
            );
        }

        // ── Independent Analytics ───────────────────────────────────────────
        if ( function_exists( 'IAWP_FS' ) || class_exists( 'IAWP\Independent_Analytics' ) ) {
            $issues[] = array(
                'type'    => 'info',
                'title'   => 'Independent Analytics Is Active',
                'message' => 'Both GreenOrb Statistics and Independent Analytics are tracking views simultaneously. ' .
                             'No technical conflict — but their view counts will differ because the two plugins ' .
                             'apply different bot filtering and counting rules.',
                'action'  => 'Informational only. No action required unless you want to consolidate to a single plugin.',
            );
        }

        // ── Jetpack Stats ───────────────────────────────────────────────────
        if ( self::jetpack_stats_active() ) {
            $issues[] = array(
                'type'    => 'info',
                'title'   => 'Jetpack Stats Is Active',
                'message' => 'Jetpack\'s Stats module and GreenOrb Statistics will both track views. They do not conflict but will show different numbers for the same reasons as WP Statistics above.',
                'action'  => 'Informational only. No action required.',
            );
        }

        // ── Other stats plugins that could cause double meta writes ─────────
        $stats_plugins = array(
            'Post Views Counter' => class_exists( 'Post_Views_Counter' ),
            'Slimstat Analytics' => class_exists( 'SlimStat' ),
            'Analytify'          => defined( 'ANALYTIFY_VERSION' ),
        );
        foreach ( $stats_plugins as $name => $active ) {
            if ( $active ) {
                $issues[] = array(
                    'type'    => 'info',
                    'title'   => $name . ' Is Active',
                    'message' => $name . ' is also active. Both plugins will track views independently. No technical conflict exists, but view counts will differ between them.',
                    'action'  => 'Informational only.',
                );
            }
        }

        return $issues;
    }

    /**
     * Check for known theme-level conflicts.
     */
    private static function get_known_theme_conflicts(): array {
        $issues  = array();
        $theme   = wp_get_theme();
        $theme_name = strtolower( $theme->get( 'Name' ) );

        // No known Divi conflicts with GreenOrb Statistics, but flag if Divi 4 is active
        // since the admin user may expect the Blog Module integration to work differently.
        if ( strpos( $theme_name, 'divi' ) !== false && defined( 'ET_BUILDER_VERSION' ) ) {
            if ( version_compare( ET_BUILDER_VERSION, '5.0', '<' ) ) {
                $issues[] = array(
                    'type'    => 'info',
                    'title'   => 'Divi 4 Detected',
                    'message' => 'You are running Divi 4 (Builder v' . ET_BUILDER_VERSION . '). ' .
                                 'GreenOrb Statistics works fully with Divi 4.',
                    'action'  => 'No action required. Consider upgrading to Divi 5 when available for enhanced Blog Module features.',
                );
            }
        }

        return $issues;
    }

    /**
     * Return a summary of the current environment for display.
     */
    private static function get_environment_summary(): array {
        global $wpdb;
        $mysql = $wpdb->get_var( 'SELECT VERSION()' );
        $memory = ini_get( 'memory_limit' );

        return array(
            'PHP Version'         => array( 'value' => PHP_VERSION, 'ok' => version_compare( PHP_VERSION, '7.4', '>=' ) ),
            'WordPress Version'   => array( 'value' => $GLOBALS['wp_version'], 'ok' => version_compare( $GLOBALS['wp_version'], '5.8', '>=' ) ),
            'MySQL Version'       => array( 'value' => $mysql ?? 'Unknown', 'ok' => $mysql ? version_compare( $mysql, '5.6', '>=' ) : true ),
            'PHP Memory Limit'    => array( 'value' => $memory, 'ok' => self::convert_to_bytes( $memory ) >= 64 * 1024 * 1024 ),
            'GreenOrb Statistics Version' => array( 'value' => defined( 'GREENORB_STATISTICS_VERSION' ) ? GREENORB_STATISTICS_VERSION : 'Unknown', 'ok' => true ),
            'WP Debug Mode'       => array( 'value' => WP_DEBUG ? 'Enabled (disable on production)' : 'Disabled ✓', 'ok' => ! WP_DEBUG ),
            'Active Theme'        => array( 'value' => wp_get_theme()->get( 'Name' ), 'ok' => true ),
        );
    }

    /**
     * Convert PHP ini memory strings like "128M" to bytes.
     */
    private static function convert_to_bytes( string $value ): int {
        $value = trim( $value );
        $unit  = strtoupper( substr( $value, -1 ) );
        $num   = (int) $value;
        switch ( $unit ) {
            case 'G': return $num * 1024 * 1024 * 1024;
            case 'M': return $num * 1024 * 1024;
            case 'K': return $num * 1024;
            default:  return $num;
        }
    }
}
