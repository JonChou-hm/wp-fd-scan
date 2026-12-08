<?php
/**
 * Template: Settings & Privacy
 *
 * Expected $data keys:
 *   retention               (int)
 *   last_prune              (string)  MySQL datetime of last prune run, or '' if never
 *   run_prune_nonce         (string)  nonce for the greenorb_statistics_run_prune_now form
 *   prune_notice            (string)  HTML notice shown after a manual prune, or ''
 *   respect_dnt             (bool)
 *   anonymous_mode          (bool)
 *   enable_cookies          (bool)
 *   enable_local_storage    (bool)
 *   consent_mode            (string) 'anonymous' | 'strict'
 *   remove_on_uninstall     (bool)
 *   excluded_ips            (string)
 *   bot_sensitivity         (string)
 *   affiliate_paths         (string)
 *   download_exts           (string)
 *   download_exts_default   (string)
 *   internal_hosts          (string)
 *   auto_host               (string)
 *   auto_root               (string)
 *   current_ip              (string)
 *   already_excluded        (bool)
 *   all_roles               (array)  slug => label
 *   view_roles              (array)
 *   excluded_roles          (array)  role slugs excluded from tracking
 *   optional_modules        (array)  class => label of toggleable feature modules
 *   disabled_modules        (array)  class names of modules switched off
 *   manage_roles            (array)
 *   sensitivity_options     (array)  value => label
 *   exclusion_summary       (array)  reason => ['today' => int, 'window' => int] — filtered-traffic counts (7-day window)
 *   bot_list_status         (array)  date, count, next_run — from GreenOrbStatistics_Bot_List_Updater::get_status()
 *   bot_list_nonce          (string) nonce for greenorb_statistics_refresh_bots AJAX action
 *   block_referrer_spam     (bool)   skip hits from known referrer-spam sites (default on)
 *   referrer_spam_count     (int)    domains in the bundled referrer-spam list
 *   bot_keywords            (string) the owner's own bot keywords, one per line
 *   show_debug_reset        (bool)
 *   home_url_recommends     (string)
 *   error_log_entries       (array)  recent critical errors from GreenOrbStatistics_Error_Store::get_recent()
 *   geo_country_only        (bool)   record visitors' country only (no town, region, postcode, map position)
 *   city_detail_count       (int)    stored visits that still hold finer-than-country location detail
 *
 * Override: copy to {theme}/greenorb-statistics/popular-posts/settings.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-admin-wrap">
    <h1>⚙️ Settings & Privacy</h1>

    <?php echo $data['prune_notice'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>

    <?php /* ── TAB NAVIGATION ──
       Panels are shown one at a time by the small script at the end of this
       template. Without JavaScript all panels render stacked (current
       behaviour), so nothing is ever unreachable. The four settings panels
       live INSIDE the single main <form> so one Save submits them all. */ ?>
    <nav class="nav-tab-wrapper greenorb-settings-tabs">
        <a href="#greenorb-tab-general"     class="nav-tab">⚙️ General</a>
        <a href="#greenorb-tab-privacy"     class="nav-tab">🛡 Privacy &amp; Data</a>
        <a href="#greenorb-tab-bots"        class="nav-tab">🤖 Bot Filtering</a>
        <a href="#greenorb-tab-tracking"    class="nav-tab">📈 Tracking</a>
        <a href="#greenorb-tab-data"        class="nav-tab">🔐 Data &amp; Access</a>
        <a href="#greenorb-tab-geography"   class="nav-tab">🌍 Geography</a>
        <a href="#greenorb-tab-diagnostics" class="nav-tab">🩺 Diagnostics</a>
        <?php if ( class_exists( 'GreenOrbStatistics_AI_Assistant_Module' ) && GreenOrbStatistics_AI_Assistant_Module::is_settings_available() ) : ?>
        <a href="#greenorb-tab-ai" class="nav-tab">🤖 AI Assistant</a>
        <?php endif; ?>
        <?php /* Shown only when something actually renders into the tab: WooCommerce
                 being active is not enough, because the store settings are registered
                 by a module this build may not include, which would leave an empty
                 tab behind a WooCommerce label. */ ?>
        <?php if ( class_exists( 'WooCommerce' ) && has_action( 'greenorb_statistics_settings_extra' ) ) : ?>
        <a href="#greenorb-tab-woocommerce" class="nav-tab">🛒 WooCommerce</a>
        <?php endif; ?>
    </nav>

                <form method="post">
                    <?php wp_nonce_field( 'greenorb_statistics_settings' ); ?>

            <div class="greenorb-settings-box greenorb-tab-panel" id="greenorb-tab-general">
                <h2>⚙️ General</h2>
                    <table class="form-table greenorb-form-table">
                        <?php
                        // White-label. Pro, and not on the single-site tier, so the
                        // class is simply absent on every build and licence that
                        // does not have it — no notice, no teaser, no disabled
                        // fields. Somebody who cannot use a feature is better served
                        // by not being shown it than by being shown it greyed out.
                        if ( class_exists( 'GreenOrbStatistics_Branding' ) && GreenOrbStatistics_Branding::is_available() ) :
                        ?>
                        <tr>
                            <th scope="row" colspan="2"><strong><?php esc_html_e( 'Branding', 'greenorb-statistics' ); ?></strong></th>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenorb_statistics_brand_name"><?php esc_html_e( 'Plugin name', 'greenorb-statistics' ); ?></label></th>
                            <td>
                                <input type="text" class="regular-text" id="greenorb_statistics_brand_name"
                                       name="greenorb_statistics_brand_name"
                                       value="<?php echo esc_attr( $data['brand_name'] ); ?>"
                                       placeholder="<?php echo esc_attr( GreenOrbStatistics_Branding::DEFAULT_NAME ); ?>">
                                <p class="description">
                                    <?php esc_html_e( 'Replaces the plugin\'s name everywhere your client can see it: the admin menu and screens, the admin bar, the Dashboard widget, emailed reports, exports, and the Plugins list. Leave empty to use the real name.', 'greenorb-statistics' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenorb_statistics_logo_url"><?php esc_html_e( 'Logo', 'greenorb-statistics' ); ?></label></th>
                            <td>
                                <div class="greenorb-logo-field">
                                    <input type="url" class="regular-text" id="greenorb_statistics_logo_url"
                                           name="greenorb_statistics_logo_url"
                                           value="<?php echo esc_attr( $data['logo_url'] ); ?>"
                                           placeholder="https://">
                                    <button type="button" class="button" id="greenorb-logo-choose"><?php esc_html_e( 'Choose image', 'greenorb-statistics' ); ?></button>
                                    <button type="button" class="button-link greenorb-logo-clear" id="greenorb-logo-clear"<?php echo $data['logo_url'] === '' ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove', 'greenorb-statistics' ); ?></button>
                                </div>
                                <div id="greenorb-logo-preview" class="greenorb-logo-preview"<?php echo $data['logo_url'] === '' ? ' hidden' : ''; ?>>
                                    <img src="<?php echo esc_url( $data['logo_url'] ); ?>" alt="">
                                </div>
                                <p class="description">
                                    <?php esc_html_e( 'Shown instead of the name on report screens, printed and PDF exports, and at the top of emailed reports. A wide image around 320×80 works best; it is scaled down, never up.', 'greenorb-statistics' ); ?>
                                </p>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th scope="row" colspan="2"><strong>Admin Bar</strong></th>
                        </tr>
                        <tr>
                            <th scope="row"><label for="greenorb_statistics_adminbar_enabled">Show stats in admin bar</label></th>
                            <td>
                                <label>
                                    <input type="checkbox" id="greenorb_statistics_adminbar_enabled" name="greenorb_statistics_adminbar_enabled" value="1" <?php checked( $data['adminbar_enabled'] ); ?>>
                                    Display live traffic stats in the WordPress admin bar
                                </label>
                                <p class="description">Shows today's views, visitors online, avg time on page, goal conversions, top post, and quick links to every report — visible on both the front-end and wp-admin for users with analytics access.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">Features</th>
                            <td>
                                <p class="description greenorb-desc--mb">
                                    Switch off any feature you don't need — its admin pages, tracking, and background tasks stop loading entirely, keeping the plugin lean. Core analytics (page views, reports, visitors, referrers, devices, geography) are always on.
                                </p>
                                <?php foreach ( $data['optional_modules'] as $mod_class => $mod_label ) : ?>
                                    <label class="greenorb-checkbox-row">
                                        <input type="checkbox" name="greenorb_statistics_enabled_modules[]"
                                               value="<?php echo esc_attr( $mod_class ); ?>"
                                               <?php checked( ! in_array( (string) $mod_class, $data['disabled_modules'], true ) ); ?>>
                                        <?php echo esc_html( $mod_label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                                <?php
                                // One quiet line, deliberately: this list is where
                                // someone is already thinking about which features
                                // they have, so it is the honest place to mention
                                // the ones they don't. No banner, no dismissible
                                // nag, nothing in the setup wizard. Hidden once a
                                // licence is active.
                                if ( function_exists( 'greenorb_statistics_is_entitled' ) && ! greenorb_statistics_is_entitled() ) :
                                    ?>
                                    <p class="description greenorb-desc--mt">
                                        <?php
                                        printf(
                                            /* translators: %s: link to the Pro pricing page, text "GreenOrb Statistics Pro". */
                                            esc_html__( 'WooCommerce revenue and funnels, Goals, the AI assistant, media, forms, traffic-spike alerts, Web Vitals and SPA tracking are part of %s.', 'greenorb-statistics' ),
                                            sprintf(
                                                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                                                esc_url( greenorb_statistics_upgrade_url() ),
                                                esc_html__( 'GreenOrb Statistics Pro', 'greenorb-statistics' )
                                            )
                                        );
                                        ?>
                                    </p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ( class_exists( 'GreenOrbStatistics_Onboarding_Module' ) ) : ?>
                        <tr>
                            <th scope="row" colspan="2"><strong><?php esc_html_e( 'Setup', 'greenorb-statistics' ); ?></strong></th>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top"><?php esc_html_e( 'Setup wizard', 'greenorb-statistics' ); ?></th>
                            <td>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . GreenOrbStatistics_Onboarding_Module::PAGE_SLUG ) ); ?>" class="button button-secondary">🧭 <?php esc_html_e( 'Re-run setup wizard', 'greenorb-statistics' ); ?></a>
                                <p class="description"><?php esc_html_e( 'Step through the privacy, affiliate, and geography setup questions again. Your existing settings are pre-filled — nothing changes unless you save a step.', 'greenorb-statistics' ); ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </table>
                    <p class="greenorb-form-submit">
                        <input type="submit" name="greenorb_statistics_save_settings" class="button button-primary" value="💾 Save Settings">
                    </p>
            </div><?php /* /#greenorb-tab-general */ ?>

            <div class="greenorb-settings-box greenorb-tab-panel" id="greenorb-tab-privacy">
                <h2>🛡 Privacy &amp; Data</h2>
                    <table class="form-table greenorb-form-table">
                        <tr>
                            <th scope="row"><label for="greenorb_statistics_retention_days">Data retention (days)</label></th>
                            <td>
                                <input type="number" id="greenorb_statistics_retention_days" name="greenorb_statistics_retention_days"
                                       value="<?php echo esc_attr( $data['retention'] ); ?>" min="7" max="1095" class="small-text">
                                <p class="description">
                                    Raw visit records older than this many days are deleted automatically (7–1095 days).
                                    GDPR guidance recommends a maximum of 13&nbsp;months&nbsp;(~396&nbsp;days); CCPA and other regulations vary.
                                    Aggregated daily totals are kept indefinitely for long-term trend analysis.
                                </p>
                                <p class="description" style="margin-top:6px;">
                                    <?php if ( ! empty( $data['last_prune'] ) ) : ?>
                                        Last pruned: <strong><?php echo esc_html( $data['last_prune'] ); ?></strong>.
                                    <?php else : ?>
                                        <strong>Not yet pruned</strong> — will run automatically on your weekly schedule.
                                    <?php endif; ?>
                                </p>
                                <form method="post" style="margin-top:6px;">
                                    <?php wp_nonce_field( 'greenorb_statistics_settings' ); ?>
                                    <input type="hidden" name="greenorb_statistics_run_prune_now" value="1">
                                    <button type="submit" class="button button-secondary button-small">Run prune now</button>
                                </form>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Browser privacy signals</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_respect_dnt" value="1" <?php checked( $data['respect_dnt'] ); ?>>
                                    Don't track visitors whose browser sends a Do Not Track or Global Privacy Control signal (recommended)
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Referrer page paths</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_track_referrer_url" value="1" <?php checked( $data['track_referrer_url'] ); ?>>
                                    Record the page path of external referrers (adds a "Top Referring Pages" report)
                                </label>
                                <p class="description">
                                    Off by default. When enabled, GreenOrb Statistics stores the <strong>path only</strong> of the page that linked to you (e.g. <code>/blog/best-royalty-free-music</code>) — the <strong>query string is always stripped</strong>, so search terms, tokens and any personal data in the URL are never saved. Paths are kept on the prunable visits table (subject to your retention setting). Note: most browsers only send the referring site's domain for cross-site visits, so this fills in gradually.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Anonymous tracking mode</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_anonymous_mode" value="1" <?php checked( $data['anonymous_mode'] ); ?>>
                                    Enable anonymous mode — count views without any visitor fingerprint
                                </label>
                                <p class="description">
                                    When enabled, each page view is counted but no hash is made from the visitor's IP address or browser string. Use this if you want the least data possible: visits are counted, but none of them can be linked to the same visitor, so unique visitor counts are not available.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" class="greenorb-storage-cell">
                            <div class="greenorb-storage-group">
                            <h3 class="greenorb-storage-group__title">🗄 Storage in your visitors' browsers</h3>
                            <p class="description">These two settings are the only things GreenOrb Statistics ever stores in a visitor's browser. Switch both off and it stores nothing there.</p>
                            <table class="form-table greenorb-form-table">
                        <tr>
                            <th scope="row">Visitor cookie</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_enable_cookies" value="1" <?php checked( $data['enable_cookies'] ); ?>>
                                    Enable the returning-visitor cookie (<code>greenorb_statistics_visitor</code>)
                                </label>
                                <p class="description">
                                    <strong>ON:</strong> A first-party UUID cookie identifies returning visitors across months and IP changes, giving you accurate unique visitor counts and returning-vs-new breakdowns. The cookie is only set when the visitor grants consent via a WP Consent API plugin (Complianz, CookieYes, etc.). If no consent plugin is active, consent is assumed.<br>
                                    <strong>OFF:</strong> No cookie is ever set. Visitors are identified by a monthly-rotating privacy hash instead. Cross-month returning visitors cannot be detected, and unique counts are less accurate.<br>
                                    <em>What OFF costs you:</em> totals (views, sessions, revenue) are unchanged, but anything that relies on recognising the same person over time weakens — new-vs-returning <em>visitors</em>, loyalty, and time-to-purchase. WooCommerce <strong>New vs Returning customers</strong> and lifetime value keep working, as orders are matched on the account or billing email rather than the browser.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Browser storage</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_enable_local_storage" value="1" <?php checked( $data['enable_local_storage'] ); ?>>
                                    Remember recent page views in the browser's local storage (<code>greenorb_statistics_viewed_…</code>)
                                </label>
                                <p class="description">
                                    <strong>ON:</strong> The browser keeps a small note of when it last viewed each page, so a quick reload or a double-click isn't counted as a second view. Nothing is sent anywhere; it stays in the visitor's browser.<br>
                                    <strong>OFF:</strong> Nothing is kept in local storage, and any notes already there are cleared on the next visit. Every page load counts, so page views can read slightly higher. <strong>Count once per page per visit</strong> (Page-view counting, under Tracking) needs this on and won't work without it.
                                </p>
                            </td>
                        </tr>
                            </table>
                            </div>
                            </td>
                        </tr>
                        <?php
                        // Live warning: a consent plugin is active but the WP Consent
                        // API bridge isn't, so no consent decision ever reaches us and
                        // both settings below are silently inoperative. The static copy
                        // states this dependency; this says it when it's actually true.
                        $greenorb_bridge_missing = class_exists( 'GreenOrbStatistics_Conflict_Detector' )
                            && GreenOrbStatistics_Conflict_Detector::consent_bridge_missing();
                        if ( $greenorb_bridge_missing ) :
                            $greenorb_cmp_names = implode( ' / ', array_map( 'esc_html', GreenOrbStatistics_Conflict_Detector::active_consent_plugins() ) );
                        ?>
                        <tr>
                            <td colspan="2">
                                <div class="notice notice-warning inline greenorb-consent-warning">
                                    <p>
                                        🍪 <strong><?php echo $greenorb_cmp_names; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped per item ?> is active, but the WP Consent API plugin is not.</strong>
                                        Consent plugins publish the visitor's choice through that free bridge plugin. Without it GreenOrb Statistics never learns who accepted or declined, so it
                                        <strong>assumes consent</strong> — the visitor cookie is set either way, and <strong>Consent mode has no effect</strong>.
                                    </p>
                                    <p>
                                        Install and activate <strong>WP Consent API</strong> (Plugins → Add New → search “WP Consent API”). No configuration is needed.
                                        Alternatively, switch the visitor cookie off above for a zero-cookie setup.
                                    </p>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th scope="row">Consent mode</th>
                            <td>
                                <select name="greenorb_statistics_consent_mode">
                                    <option value="anonymous" <?php selected( $data['consent_mode'], 'anonymous' ); ?>>Count visitors without cookies until they consent (recommended)</option>
                                    <option value="strict" <?php selected( $data['consent_mode'], 'strict' ); ?>>Strict — record nothing until consent is given</option>
                                </select>
                                <p class="description">
                                    Controls what happens <em>before</em> a visitor grants <strong>statistics</strong> consent through a WP Consent API plugin (Complianz, CookieYes, etc.).<br>
                                    <strong>Without cookies until they consent (recommended):</strong> visitors are still counted using the cookieless, monthly-rotating privacy hash — no cookie and no stored IP address — and the returning-visitor cookie is added only once consent is granted. Your stats keep working with a consent banner active.<br>
                                    <strong>Strict:</strong> nothing is recorded until the visitor accepts statistics cookies. Most conservative, but visitors who don't accept are invisible.<br>
                                    Only takes effect when a WP Consent API plugin is active; without one, tracking is always on.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">Excluded IPs</th>
                            <td>
                                <textarea name="greenorb_statistics_excluded_ips" rows="5" class="greenorb-textarea-mono"><?php echo esc_textarea( $data['excluded_ips'] ); ?></textarea>
                                <p class="description">
                                    Enter IP addresses to exclude from tracking, one per line. Supports CIDR notation for ranges (e.g. <code>103.252.200.0/24</code>).<br>
                                    Visits from these IPs will be silently ignored — no data is recorded.
                                </p>
                                <p class="description">
                                    Your current IP: <code><?php echo esc_html( $data['current_ip'] ); ?></code>
                                    <?php if ( $data['already_excluded'] ) : ?>
                                        <span class="greenorb-ip-excluded">&#10003; already excluded</span>
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <?php
                        /**
                         * More rows for the Privacy tab, after Excluded IPs. Inside the
                         * main settings form, so fields posted here arrive with the
                         * greenorb_statistics_settings_saved action below. Used by the
                         * Pro country-exclusion module; nothing in the free plugin hooks it.
                         */
                        do_action( 'greenorb_statistics_settings_privacy_rows' );
                        ?>
                        <tr>
                            <th scope="row" class="greenorb-th-top">Exclude logged-in roles</th>
                            <td>
                                <p class="description greenorb-desc--mb">
                                    Don't record page views or events from logged-in users in these roles — it keeps your own team's browsing out of the stats. Logged-out visitors, and any role left unticked, are always tracked.
                                </p>
                                <?php foreach ( $data['all_roles'] as $erole_slug => $erole_label ) : ?>
                                    <label class="greenorb-checkbox-row">
                                        <input type="checkbox" name="greenorb_statistics_excluded_roles[]"
                                               value="<?php echo esc_attr( $erole_slug ); ?>"
                                               <?php checked( in_array( (string) $erole_slug, $data['excluded_roles'], true ) ); ?>>
                                        <?php echo esc_html( translate_user_role( $erole_label ) ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Exclude-me cookie</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_exclude_cookie" value="1" <?php checked( $data['exclude_cookie'] ); ?>>
                                    Also exclude those users' browsers when logged <em>out</em> (sets a 1-year cookie)
                                </label>
                                <p class="description">
                                    While someone in an excluded role above is logged in, their browser receives a
                                    <code>greenorb_statistics_exclude_me</code> cookie. Visits from that browser are then skipped even after
                                    they log out — useful for you and your team checking the site as visitors, especially on
                                    dynamic IPs where the IP exclusion list can't keep up. Unticking this immediately
                                    re-includes those browsers (the cookie is ignored when the setting is off).
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Remove data on uninstall</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_uninstall_remove_data" value="1" <?php checked( $data['remove_on_uninstall'] ); ?>>
                                    Delete all tracking data when the plugin is uninstalled
                                </label>
                                <p class="description<?php echo $data['remove_on_uninstall'] ? ' greenorb-warning-text' : ''; ?>">
                                    <?php if ( $data['remove_on_uninstall'] ) : ?>
                                        ⚠️ <strong>Enabled.</strong> All visit records, summary data, referrers, and plugin settings will be permanently deleted if you uninstall this plugin. This cannot be undone.
                                    <?php else : ?>
                                        When unticked (default), uninstalling the plugin leaves your data intact so it can be recovered if you reinstall. Tick this box only if you want a clean removal.
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                    <p class="greenorb-form-submit">
                        <input type="submit" name="greenorb_statistics_save_settings" class="button button-primary" value="💾 Save Settings">
                    </p>
            </div><?php /* /#greenorb-tab-privacy */ ?>

            <div class="greenorb-settings-box greenorb-tab-panel" id="greenorb-tab-bots">
                <h2>🤖 Bot Filtering</h2>
                    <table class="form-table greenorb-form-table">
                        <tr>
                            <th scope="row" class="greenorb-th-top">Bot detection</th>
                            <td>
                                <select name="greenorb_statistics_bot_sensitivity" id="greenorb_statistics_bot_sensitivity">
                                    <?php foreach ( $data['sensitivity_options'] as $value => $label ) : ?>
                                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $data['bot_sensitivity'], $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    Controls how aggressively automated traffic is excluded from your statistics.
                                    <strong>Lower</strong> settings count more traffic (including likely bots), giving higher view numbers.
                                    <strong>Higher</strong> settings filter more aggressively, giving more accurate human-only figures.<br>
                                    <em>Note:</em> changing this setting affects <strong>future</strong> hits only — historical data is not recalculated.
                                </p>
                                <table class="greenorb-bot-table">
                                    <thead>
                                        <tr>
                                            <th>Preset</th>
                                            <th>UA signatures</th>
                                            <th>Headless detection</th>
                                            <th>Rate limit (hits/min)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>Off</td><td>&#10005;</td><td>&#10005;</td><td>None</td></tr>
                                        <tr><td>Lenient</td><td>&#10005;</td><td>&#10005;</td><td>100</td></tr>
                                        <tr><td>Standard</td><td>&#10003;</td><td>&#10003;</td><td>30</td></tr>
                                        <tr><td>Strict</td><td>&#10003;</td><td>&#10003;</td><td>10</td></tr>
                                    </tbody>
                                </table>
                                <p style="margin-top:10px;">
                                    <label for="greenorb_statistics_daily_hits_threshold"><strong>Daily hit cap per visitor</strong></label><br>
                                    <input type="number" id="greenorb_statistics_daily_hits_threshold" name="greenorb_statistics_daily_hits_threshold"
                                           value="<?php echo esc_attr( $data['daily_hits_threshold'] ?? 0 ); ?>" min="0" max="100000" class="small-text">
                                    <span class="description">page views per IP per day; <strong>0&nbsp;=&nbsp;off</strong></span>
                                </p>
                                <p class="description">
                                    Catches slow crawlers that stay under the per-minute rate limit but pile up views all day.
                                    No real reader views hundreds of pages daily — if the "Filtered traffic" numbers below look low
                                    while view counts still seem inflated, try a cap of <strong>200</strong>. Counted per IP per
                                    calendar day (privacy-preserving hash, raw IP never stored); applies at every sensitivity level once set.
                                </p>
                                <p style="margin-top:10px;">
                                    <label for="greenorb_statistics_block_referrer_spam">
                                        <input type="checkbox" id="greenorb_statistics_block_referrer_spam"
                                               name="greenorb_statistics_block_referrer_spam" value="1"
                                               <?php checked( ! empty( $data['block_referrer_spam'] ) ); ?>>
                                        <strong>Filter referrer spam</strong> (recommended)
                                    </label>
                                    <span class="description" style="display:block;margin-left:1.8em;">
                                        Skips visits that claim to come from one of
                                        <?php echo esc_html( number_format_i18n( (int) ( $data['referrer_spam_count'] ?? 0 ) ) ); ?> known spam sites,
                                        which send fake visits so their address appears in your Referrers report. The list is
                                        Matomo's public referrer-spam list, bundled with the plugin and updated with each release.
                                    </span>
                                </p>
                                <p style="margin-top:10px;">
                                    <label for="greenorb_statistics_bot_keywords"><strong>Your own bot keywords</strong></label><br>
                                    <textarea id="greenorb_statistics_bot_keywords" name="greenorb_statistics_bot_keywords" rows="3"
                                              class="greenorb-textarea-mono" placeholder="ExampleScraper"><?php echo esc_textarea( $data['bot_keywords'] ?? '' ); ?></textarea>
                                    <span class="description" style="display:block;">
                                        One per line, at least 4 characters. A visit is skipped when its browser identification
                                        contains one of them (not case-sensitive) — for example the name of a scraper you keep
                                        seeing. Applies at every sensitivity level.
                                    </span>
                                </p>
                                <?php
                                $bl        = $data['bot_list_status'];
                                $bl_date   = $bl['date']  ?: 'not yet fetched';
                                $bl_count  = $bl['count'] ?: '—';
                                $bl_next   = $bl['next_run'] ?? null;
                                ?>
                                <p style="margin-top:10px;">
                                    <label for="greenorb_statistics_bot_list_auto_update">
                                        <input type="checkbox" id="greenorb_statistics_bot_list_auto_update"
                                               name="greenorb_statistics_bot_list_auto_update" value="1"
                                               <?php checked( ! empty( $data['bot_list_auto_update'] ) ); ?>>
                                        <strong>Keep the bot signature list up to date automatically</strong>
                                    </label>
                                    <span class="description" style="display:block;margin-left:1.8em;">
                                        Off by default. When ticked, this site contacts
                                        <a href="https://www.jsdelivr.com/" target="_blank" rel="noopener noreferrer">jsDelivr</a>
                                        once a week to check for a newer copy of the
                                        <a href="https://github.com/matomo-org/device-detector" target="_blank" rel="noopener noreferrer">Matomo device-detector</a>
                                        bot list. Your server's IP address is visible to that CDN, as with any outbound
                                        request. Leave it unticked and bot detection still works — it uses the copy
                                        bundled with the plugin, and you can press "Refresh now" whenever you like.
                                    </span>
                                </p>
                                <p class="description" id="greenorb-bot-list-status">
                                    Bot signature database:
                                    <strong id="greenorb-bot-list-count"><?php echo esc_html( $bl_count ); ?></strong> patterns &middot;
                                    Last updated: <strong id="greenorb-bot-list-date"><?php echo esc_html( $bl_date ); ?></strong>
                                    <?php if ( $bl_next ) : ?>
                                        &middot; Next auto-update: <?php echo esc_html( $bl_next ); ?>
                                    <?php endif; ?>
                                    &middot;
                                    <a href="#" id="greenorb-refresh-bots"
                                       data-nonce="<?php echo esc_attr( $data['bot_list_nonce'] ); ?>"
                                       data-ajaxurl="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
                                        Refresh now
                                    </a>
                                    <span id="greenorb-refresh-bots-msg" style="margin-left:6px;"></span>
                                </p>
                                <?php
                                // ── Filtered traffic — what the checks above actually caught ──
                                $greenorb_excl        = $data['exclusion_summary'] ?? array();
                                $greenorb_excl_labels = GreenOrbStatistics_Database::exclusion_reason_labels();
                                $greenorb_excl_today = 0; $greenorb_excl_week = 0;
                                foreach ( $greenorb_excl as $greenorb_excl_row ) {
                                    $greenorb_excl_today += $greenorb_excl_row['today'];
                                    $greenorb_excl_week  += $greenorb_excl_row['window'];
                                }
                                ?>
                                <div class="greenorb-filtered-traffic">
                                    <p class="description" style="margin-bottom:4px;">
                                        <strong>Filtered traffic</strong> — hits rejected before counting:
                                        <strong><?php echo number_format( $greenorb_excl_today ); ?></strong> today &middot;
                                        <strong><?php echo number_format( $greenorb_excl_week ); ?></strong> last 7 days
                                    </p>
                                    <?php if ( empty( $greenorb_excl ) ) : ?>
                                        <p class="description">Nothing filtered yet — counts appear here as soon as a hit is rejected.</p>
                                    <?php else : ?>
                                        <table class="greenorb-bot-table">
                                            <thead>
                                                <tr><th>Reason</th><th>Today</th><th>Last 7 days</th></tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ( $greenorb_excl as $greenorb_excl_reason => $greenorb_excl_row ) : ?>
                                                <tr>
                                                    <td><?php echo esc_html( $greenorb_excl_labels[ $greenorb_excl_reason ] ?? ucfirst( str_replace( '_', ' ', $greenorb_excl_reason ) ) ); ?></td>
                                                    <td><?php echo number_format( $greenorb_excl_row['today'] ); ?></td>
                                                    <td><?php echo number_format( $greenorb_excl_row['window'] ); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <p class="description">
                                            High "known bots" / "headless" counts mean the filter is working. If real visitors report
                                            missing visits, try a lower sensitivity; if view counts still look inflated, try strict.
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <?php
                                GreenOrbStatistics_Inline_Script::add( <<<'JS'
var refreshLink = document.getElementById('greenorb-refresh-bots');
if ( ! refreshLink ) return;
refreshLink.addEventListener('click', function(e) {
    e.preventDefault();
    var link = this;
    var msg  = document.getElementById('greenorb-refresh-bots-msg');
    link.textContent = 'Refreshing…';
    msg.textContent  = '';
    var fd = new FormData();
    fd.append('action', 'greenorb_statistics_refresh_bots');
    fd.append('nonce',  link.dataset.nonce);
    fetch(link.dataset.ajaxurl, { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(r) {
            link.textContent = 'Refresh now';
            if (r.success) {
                document.getElementById('greenorb-bot-list-count').textContent = r.data.count;
                document.getElementById('greenorb-bot-list-date').textContent  = r.data.date;
                msg.style.color   = 'green';
                msg.textContent   = '&#10003; Updated to ' + r.data.count + ' patterns.';
            } else {
                msg.style.color = 'red';
                msg.textContent = r.data && r.data.message ? r.data.message : 'Update failed.';
            }
        })
        .catch(function() {
            link.textContent = 'Refresh now';
            msg.style.color  = 'red';
            msg.textContent  = 'Network error — please try again.';
        });
});
JS );
                                ?>
                            </td>
                        </tr>
                        <?php
                        /**
                         * More rows for the Bot Filtering tab. Inside the main settings
                         * form, so fields posted here arrive with the
                         * greenorb_statistics_settings_saved action. Used by the
                         * data-centre module.
                         */
                        do_action( 'greenorb_statistics_settings_bot_rows' );
                        ?>
                    </table>
                    <p class="greenorb-form-submit">
                        <input type="submit" name="greenorb_statistics_save_settings" class="button button-primary" value="💾 Save Settings">
                    </p>
            </div><?php /* /#greenorb-tab-bots */ ?>

            <div class="greenorb-settings-box greenorb-tab-panel" id="greenorb-tab-tracking">
                <h2>📈 Tracking</h2>
                    <table class="form-table greenorb-form-table">
                        <tr>
                            <th scope="row"><label for="greenorb_statistics_view_cooldown">Page-view counting</label></th>
                            <td>
                                <?php
                                $greenorb_vc          = (int) ( $data['view_cooldown'] ?? 2 );
                                $greenorb_vc_presets  = array(
                                    2    => 'Count every page load (recommended)',
                                    1800 => 'Count once per page per visit (30 minutes)',
                                );
                                ?>
                                <select id="greenorb_statistics_view_cooldown" name="greenorb_statistics_view_cooldown">
                                    <?php if ( ! isset( $greenorb_vc_presets[ $greenorb_vc ] ) ) : ?>
                                        <option value="<?php echo esc_attr( $greenorb_vc ); ?>" selected>
                                            Custom — <?php echo esc_html( $greenorb_vc ); ?> seconds
                                        </option>
                                    <?php endif; ?>
                                    <?php foreach ( $greenorb_vc_presets as $greenorb_vc_val => $greenorb_vc_label ) : ?>
                                        <option value="<?php echo esc_attr( $greenorb_vc_val ); ?>" <?php selected( $greenorb_vc, $greenorb_vc_val ); ?>>
                                            <?php echo esc_html( $greenorb_vc_label ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    <strong>Every page load</strong> counts raw page views the way most analytics tools do — returning to a page you already
                                    visited counts again (a 2-second guard still filters double-fires and prefetches).
                                    <strong>Once per visit</strong> counts each page a maximum of once per 30 minutes per browser, giving
                                    "unique views per visit" but hiding return visits from view counts and session paths. The 2-second guard and Once per visit both rely on
                                    <strong>Browser storage</strong> (Privacy &amp; Data); with it off, every page load counts.
                                    Sessions, the live-visitor count, and WooCommerce attribution use their own 30-minute window and are not affected.
                                    Developers can override with the <code>greenorb_statistics_view_cooldown</code> filter (seconds).
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">SPA / AJAX navigation</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="greenorb_statistics_enable_spa" value="1" <?php checked( $data['enable_spa'] ); ?>>
                                    Enable SPA / pushState tracking
                                </label>
                                <p class="description">
                                    When enabled, a small JavaScript snippet intercepts <code>history.pushState</code>,
                                    <code>history.replaceState</code>, and <code>popstate</code> events. Each client-side
                                    route change sends a lightweight ping to your own server — no external services — and is
                                    recorded as a separate page view using the same pipeline as regular server-side tracking
                                    (bot detection, consent, geo, and session stitching all apply).<br>
                                    <strong>Leave OFF</strong> for standard WordPress sites — all page loads are already
                                    tracked server-side. <strong>Turn ON</strong> only if your theme uses AJAX navigation
                                    (Barba.js, Swup, Inertia, Vue/React Router, Elementor AJAX filters, etc.).
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">
                                <label for="greenorb_statistics_download_extensions">Download extensions</label>
                            </th>
                            <td>
                                <input type="text" id="greenorb_statistics_download_extensions"
                                       name="greenorb_statistics_download_extensions"
                                       value="<?php echo esc_attr( $data['download_exts'] ); ?>"
                                       class="greenorb-input-mono greenorb-input-wide">
                                <p class="description">
                                    Comma-separated list of file extensions that should be recorded as
                                    <strong>download</strong> events rather than outbound clicks.
                                    Extensions are matched case-insensitively against the filename in the URL path.<br>
                                    <?php if ( $data['download_exts_default'] ) : ?>
                                    <em>Default:</em> <code><?php echo esc_html( $data['download_exts_default'] ); ?></code>
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">
                                <label for="greenorb_statistics_affiliate_paths">Affiliate link paths</label>
                            </th>
                            <td>
                                <textarea id="greenorb_statistics_affiliate_paths"
                                          name="greenorb_statistics_affiliate_paths"
                                          rows="4"
                                          class="greenorb-textarea-mono"><?php echo esc_textarea( $data['affiliate_paths'] ); ?></textarea>
                                <p class="description">
                                    One path prefix per line for your cloaked affiliate links — for example:
                                    <code>/recommends/</code><br>
                                    Clicks on same-domain URLs whose path begins with one of these prefixes
                                    will be recorded as <strong>affiliate</strong> events instead of being
                                    treated as ordinary internal navigation.<br>
                                    You can paste full URLs here (e.g.
                                    <code><?php echo esc_html( $data['home_url_recommends'] ); ?></code>)
                                    — the plugin will extract just the path.<br>
                                    Each prefix must end with <code>/</code> to avoid partial-slug matches
                                    (e.g. <code>/recommends/</code> will not accidentally match
                                    <code>/recommended-plugins/</code>).
                                </p>
                            </td>
                        </tr>
                        <?php if ( ! empty( $data['prli_active'] ) ) : ?>
                        <tr>
                            <th scope="row" class="greenorb-th-top">Pretty Links</th>
                            <td>
                                <input type="hidden" name="greenorb_statistics_track_pretty_links_shown" value="1">
                                <label class="greenorb-checkbox-row">
                                    <input type="checkbox" name="greenorb_statistics_track_pretty_links" value="1"
                                           <?php checked( ! empty( $data['prli_enabled'] ) ); ?>>
                                    Count clicks on my Pretty Links as affiliate clicks
                                </label>
                                <p class="description">
                                    Pretty Links is active on this site with
                                    <strong><?php echo esc_html( number_format_i18n( (int) $data['prli_count'] ) ); ?></strong>
                                    <?php echo 1 === (int) $data['prli_count'] ? 'link' : 'links'; ?>.
                                    With this ticked, a click on any of them is recorded as an <strong>affiliate</strong>
                                    click, so you don't need to add a path above. Untick it if you also use Pretty Links
                                    for redirects that aren't affiliate links.<br>
                                    New links are picked up when you save them in Pretty Links. If your site uses a page
                                    cache, pages already in the cache pick them up when the cache next refreshes.
                                    <?php if ( (int) $data['prli_count'] > (int) $data['prli_max'] ) : ?>
                                        <br><em>Only your <?php echo esc_html( number_format_i18n( (int) $data['prli_max'] ) ); ?>
                                        newest links are tracked this way.</em> For older ones, give them a shared folder
                                        such as <code>go/</code> in Pretty Links and add <code>/go/</code> above.
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th scope="row" class="greenorb-th-top">
                                <label for="greenorb_statistics_internal_hosts">Additional internal hosts</label>
                            </th>
                            <td>
                                <textarea id="greenorb_statistics_internal_hosts"
                                          name="greenorb_statistics_internal_hosts"
                                          rows="4"
                                          class="greenorb-textarea-mono"><?php echo esc_textarea( $data['internal_hosts'] ); ?></textarea>
                                <p class="description">
                                    One hostname per line (or comma-separated). Links to these hosts will be
                                    treated as <strong>internal</strong> — not recorded as outbound clicks.<br>
                                    You can paste full URLs here; the plugin will extract just the hostname.<br>
                                    <em>Already internal automatically:</em>
                                    <code><?php echo esc_html( $data['auto_host'] ); ?></code>
                                    and any subdomain of <code><?php echo esc_html( $data['auto_root'] ); ?></code>
                                    (e.g. <code>cdn.<?php echo esc_html( $data['auto_root'] ); ?></code>).<br>
                                    Add extra hosts here only if you serve assets from a completely separate
                                    domain (e.g. a CloudFront distribution on a different root domain).
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">
                                <label for="greenorb_statistics_click_selectors">Click tracking (selectors)</label>
                            </th>
                            <td>
                                <textarea id="greenorb_statistics_click_selectors"
                                          name="greenorb_statistics_click_selectors"
                                          rows="4"
                                          class="greenorb-textarea-mono"
                                          placeholder=".cta-button&#10;#newsletter-signup&#10;a.download-pack"><?php echo esc_textarea( $data['click_selectors'] ); ?></textarea>
                                <p class="description">
                                    Off by default. One <strong>CSS selector</strong> per line — clicks on matching
                                    elements (buttons, links, anything) are recorded as <strong>click</strong> events
                                    and appear in the <em>Top Tracked Clicks</em> panel on the Reports page.<br>
                                    No selectors needed for one-off elements: just add a
                                    <code>data-greenorb-track="My label"</code> attribute to any element and it's tracked
                                    automatically (the attribute value becomes the label; otherwise the element's text is used).<br>
                                    <em>Privacy:</em> only the element label is stored — never form-field values.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="greenorb-th-top">Media title lookup</th>
                            <td>
                                <label class="greenorb-checkbox-row">
                                    <input type="checkbox" name="greenorb_statistics_media_title_lookup" value="1"
                                           <?php checked( ! empty( $data['media_title_lookup'] ) ); ?>>
                                    Look up missing track and video titles from YouTube and SoundCloud
                                </label>
                                <p class="description">
                                    Off by default. When a YouTube or SoundCloud embed is played, the player normally
                                    hands its title straight to the tracker in the visitor's browser and no request
                                    leaves your server. Occasionally a play starts before the player is ready and no
                                    title arrives &mdash; with this ticked, <strong>your server</strong> then makes one
                                    request to that provider's public oEmbed endpoint to look the title up, and caches
                                    the result permanently.<br>
                                    Only the public video ID or track URL is sent; no visitor data is ever included.
                                    Left off, those rare rows simply show the URL instead of a title.<br>
                                    See <em>External services</em> in the plugin's readme for each provider's terms and
                                    privacy policy.
                                </p>
                            </td>
                        </tr>
                    </table>
                    <p class="greenorb-form-submit">
                        <input type="submit" name="greenorb_statistics_save_settings" class="button button-primary" value="💾 Save Settings">
                    </p>
            </div><?php /* /#greenorb-tab-tracking */ ?>
                </form>

    <?php /* ── DATA & ACCESS TAB — independent forms ── */ ?>
    <div class="greenorb-tab-panel" id="greenorb-tab-data">
        <div class="greenorb-settings-grid">
            <div class="greenorb-settings-box">
                <h2>🔐 Access Control</h2>
                <p class="description">
                    Control which user roles can access GreenOrb Statistics pages.
                    <strong>View Stats</strong> grants read-only access to all analytics pages.
                    <strong>Manage Settings</strong> additionally allows modifying plugin settings, managing data, and performing erasures — and automatically grants View Stats.
                    Administrators always have full access.
                </p>
                <form method="post">
                    <?php wp_nonce_field( 'greenorb_statistics_access_control' ); ?>
                    <table class="widefat striped greenorb-table">
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th class="greenorb-col-center">View Stats</th>
                                <th class="greenorb-col-center">Manage Settings</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $data['all_roles'] as $slug => $label ) :
                                $is_admin   = ( $slug === 'administrator' );
                                $has_view   = $is_admin || in_array( $slug, $data['view_roles'], true );
                                $has_manage = $is_admin || in_array( $slug, $data['manage_roles'], true );
                            ?>
                            <tr>
                                <td><?php echo esc_html( translate_user_role( $label ) ); ?></td>
                                <td class="greenorb-col-center">
                                    <?php if ( $is_admin ) : ?>
                                        <input type="checkbox" checked disabled title="Administrators always have full access">
                                    <?php else : ?>
                                        <input type="checkbox" name="greenorb_statistics_view_roles[]"
                                               value="<?php echo esc_attr( $slug ); ?>"
                                               <?php checked( $has_view ); ?>>
                                    <?php endif; ?>
                                </td>
                                <td class="greenorb-col-center">
                                    <?php if ( $is_admin ) : ?>
                                        <input type="checkbox" checked disabled title="Administrators always have full access">
                                    <?php else : ?>
                                        <input type="checkbox" name="greenorb_statistics_manage_roles[]"
                                               value="<?php echo esc_attr( $slug ); ?>"
                                               <?php checked( $has_manage ); ?>>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="greenorb-form-submit">
                        <input type="submit" name="greenorb_statistics_save_access" class="button button-primary" value="💾 Save Access Control">
                    </p>
                </form>
            </div>

            <?php if ( $data['show_debug_reset'] ) : ?>
            <div class="greenorb-danger-box">
                <h2>Reset All Tracking Data</h2>
                <form method="post"
                      onsubmit="return confirm('⚠️ This will permanently delete ALL visit records, visitor data, referrers, summaries, and post view counts.\n\nThis cannot be undone.\n\nAre you sure?');">
                    <?php wp_nonce_field( 'greenorb_statistics_reset_all_data' ); ?>
                    <p>Truncates all GreenOrb Statistics database tables and clears post meta view counts. <strong>This cannot be undone.</strong></p>
                    <p class="description">This button is only visible when <code>WP_DEBUG</code> is enabled.</p>
                    <input type="submit" name="greenorb_statistics_reset_all_data" class="button greenorb-btn-danger" value="Reset All Data">
                </form>
            </div>
            <?php endif; ?>
        </div><?php /* /.greenorb-settings-grid */ ?>

    <?php /* ── SESSION BACKFILL ── */ ?>
    <div class="greenorb-settings-box greenorb-settings-box--wide" style="margin-bottom: 2em;">
        <h2>🔁 Session Data Maintenance</h2>
        <p class="description">
            Session metrics (bounce rate, session count, avg duration) are powered by the
            <code>greenorb_statistics_sessions</code> table. When the sessions feature was first enabled,
            a backfill ran to reconstruct historical sessions from your existing visit data.
            If session counts look unexpectedly low or identical across all time periods,
            re-running the backfill will rebuild historical sessions from all your stored visits.
        </p>

        <?php if ( $data['sess_tbl_exists'] ) : ?>
        <table class="form-table greenorb-form-table" style="max-width: 420px; margin-bottom: 1em;">
            <tr>
                <th scope="row">Sessions in table</th>
                <td><strong><?php echo number_format( (int) $data['sess_count'] ); ?></strong></td>
            </tr>
            <?php if ( $data['sess_date_min'] && $data['sess_date_max'] ) : ?>
            <tr>
                <th scope="row">Date range</th>
                <td><?php echo esc_html( $data['sess_date_min'] ); ?> &rarr; <?php echo esc_html( $data['sess_date_max'] ); ?></td>
            </tr>
            <?php endif; ?>
            <tr>
                <th scope="row">Backfill status</th>
                <td>
                    <?php if ( $data['sess_backfilled'] ) : ?>
                        <span style="color:#1d7917;">✅ Completed (DB v<?php echo esc_html( $data['sess_backfilled'] ); ?>)</span>
                    <?php else : ?>
                        <span style="color:#d63638;">⚠️ Not yet run</span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php endif; ?>

        <form method="post" onsubmit="return confirm('This will rebuild all historical sessions from your existing visit data.\n\nExisting sessions will not be duplicated (INSERT IGNORE). It may take a few seconds on large sites.\n\nContinue?');">
            <?php wp_nonce_field( 'greenorb_statistics_rerun_session_backfill' ); ?>
            <p class="description" style="margin-bottom: 0.75em;">
                Safe to run at any time — existing session rows are preserved, only missing ones are added.
            </p>
            <input type="submit" name="greenorb_statistics_rerun_session_backfill" class="button button-secondary" value="🔁 Re-run Session Backfill">
        </form>
    </div>

    <?php /* ── GDPR ERASURE (2-column grid) ── */ ?>
    <div class="greenorb-settings-grid">
        <div class="greenorb-settings-box">
            <h2>🗑 Erase by IP Address</h2>
            <p class="description">
                GreenOrb Statistics never stores raw IP addresses. Instead it stores a monthly-rotating privacy hash
                (SHA-256 of your site salt + IP + user agent + year-month). To fulfil a GDPR Article 17
                erasure request, enter the visitor's IP address so the plugin can reconstruct and delete
                their hashes across the retention window. Both the current monthly-hash scheme and the
                legacy daily-hash records are erased.
            </p>
            <p class="description">
                Erasing removes this visitor's own records. Report totals for the last week are recalculated
                overnight; totals from before that are anonymous counts and may still include this visitor's visits.
            </p>
            <form method="post">
                <?php wp_nonce_field( 'greenorb_statistics_erase_ip' ); ?>
                <table class="form-table greenorb-form-table">
                    <tr>
                        <th scope="row"><label for="greenorb_statistics_ip_address">IP Address</label></th>
                        <td>
                            <input type="text" id="greenorb_statistics_ip_address" name="greenorb_statistics_ip_address"
                                   placeholder="e.g. 203.0.113.42" class="regular-text" pattern="^[\d.:a-fA-F]+$">
                            <p class="description">IPv4 or IPv6 address provided by the visitor in their erasure request.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="greenorb_statistics_user_agent">User Agent <em>(optional)</em></label></th>
                        <td>
                            <input type="text" id="greenorb_statistics_user_agent" name="greenorb_statistics_user_agent"
                                   placeholder="Optional — e.g. Mozilla/5.0 (Windows NT 10.0; Win64; x64)…" class="large-text">
                            <p class="description">Optional for visits recorded after the ip_hash upgrade — leave blank and the IP alone is enough. For older records created before the upgrade, the User Agent is still needed to reconstruct the original hash; you can find it in your server access logs alongside the visitor's IP address.</p>
                        </td>
                    </tr>
                </table>
                <p class="greenorb-form-submit">
                    <input type="submit" name="greenorb_statistics_erase_ip" class="button button-secondary" value="🗑 Erase Visitor Data by IP">
                </p>
            </form>
        </div>

        <div class="greenorb-settings-box">
            <h2>🗑 Erase by UUID Cookie</h2>
            <p class="description">
                Visitors who gave consent are tracked via a first-party UUID cookie
                (<code>greenorb_statistics_visitor</code>) rather than an IP hash. Their UUID is the exact value
                stored as <code>visitor_hash</code> in the database, so a single lookup erases all their
                records instantly — no day or month iteration required.
                <br><br>
                The visitor can find their UUID by opening browser DevTools → Application → Cookies →
                selecting your domain, then copying the value of <code>greenorb_statistics_visitor</code>. They
                can also delete the cookie themselves to opt out of future tracking.
            </p>
            <p class="description">
                Erasing removes this visitor's own records. Report totals for the last week are recalculated
                overnight; totals from before that are anonymous counts and may still include this visitor's visits.
            </p>
            <form method="post">
                <?php wp_nonce_field( 'greenorb_statistics_erase_uuid' ); ?>
                <table class="form-table greenorb-form-table">
                    <tr>
                        <th scope="row"><label for="greenorb_statistics_visitor_uuid">Visitor UUID</label></th>
                        <td>
                            <input type="text" id="greenorb_statistics_visitor_uuid" name="greenorb_statistics_visitor_uuid"
                                   placeholder="xxxxxxxx-xxxx-4xxx-xxxx-xxxxxxxxxxxx"
                                   class="greenorb-input-mono large-text"
                                   pattern="^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-4[0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$">
                            <p class="description">The 36-character UUID from the visitor's <code>greenorb_statistics_visitor</code> cookie.</p>
                        </td>
                    </tr>
                </table>
                <p class="greenorb-form-submit">
                    <input type="submit" name="greenorb_statistics_erase_uuid" class="button button-secondary" value="🗑 Erase Visitor Data by UUID">
                </p>
            </form>
        </div>
    </div>
    </div><?php /* /#greenorb-tab-data */ ?>

    <?php /* ── GEOGRAPHY TAB ── */ ?>
    <div class="greenorb-tab-panel" id="greenorb-tab-geography">
    <h2 class="greenorb-geo-settings-h2">🌍 Geography Settings</h2>


    <?php /* ── Geolocation Source panel ── */ ?>
    <div class="greenorb-settings-box greenorb-panel--mb">
        <h2 class="greenorb-geo-panel-h2">Geolocation Source</h2>
        <p class="greenorb-geo-panel-intro">
            GreenOrb Statistics supports three geolocation methods. Choose the one that suits your setup —
            <strong>DB-IP Lite is recommended for most users</strong> as it requires no account.
        </p>

        <div class="greenorb-geo-sources">

            <?php /* DB-IP Lite */ ?>
            <?php $dbip_active = ( $data['geo_source'] === 'dbip' || ( $data['geo_source'] === 'auto' && $data['dbip_available'] && ! $data['cf_available'] ) ); ?>
            <div class="greenorb-geo-source <?php echo $dbip_active ? 'active' : ''; ?>">
                <h3>
                    🗄 DB-IP Lite
                    <span class="greenorb-geo-src-badge <?php echo $data['dbip_available'] ? 'greenorb-geo-src-ok' : 'greenorb-geo-src-na'; ?>">
                        <?php echo $data['dbip_available'] ? '✓ Installed' : 'Not installed'; ?>
                    </span>
                    <span class="greenorb-geo-src-badge greenorb-geo-src-auto greenorb-geo-src-badge--right">Recommended</span>
                </h3>
                <p class="greenorb-geo-src-detail">
                    Free city-level database — <strong>no account required</strong>. Provides country, region, city, and coordinates. Published monthly by DB-IP under CC BY 4.0.
                    Covers 99% of IPv4 addresses. Auto-updates each month.
                </p>
                <?php if ( $data['dbip_available'] ) : ?>
                    <p class="greenorb-geo-src-ok-msg">
                        ✅ Installed <?php echo esc_html( $data['dbip_updated'] ); ?>
                        <?php if ( $data['dbip_age'] !== null ) echo '(' . (int) $data['dbip_age'] . ' day' . ( (int) $data['dbip_age'] === 1 ? '' : 's' ) . ' ago)'; ?>
                        <?php if ( $data['dbip_age'] !== null && $data['dbip_age'] > 35 ) : ?>
                            — <span class="greenorb-text-danger">update available</span>
                        <?php endif; ?>
                    </p>
                <?php else : ?>
                    <p class="greenorb-geo-src-err-msg">❌ Not yet downloaded</p>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="greenorb-geo-download-form">
                    <?php wp_nonce_field( 'greenorb_statistics_download_dbip' ); ?>
                    <input type="hidden" name="action" value="greenorb_statistics_download_dbip_db">
                    <button type="submit" class="button <?php echo $data['dbip_available'] ? 'button-secondary' : 'button-primary'; ?>">
                        ⬇ <?php echo $data['dbip_available'] ? 'Re-download DB-IP Lite' : 'Download DB-IP Lite (Free)'; ?>
                    </button>
                    <span class="greenorb-geo-download-note">~30 MB · no signup needed</span>
                </form>
                <p class="greenorb-geo-attrib">
                    This product includes IP geolocation data created by DB-IP
                    (<a href="https://db-ip.com" target="_blank" rel="noopener">db-ip.com</a>),
                    available under <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>.
                </p>
            </div>

            <?php /* Cloudflare */ ?>
            <?php $cf_active = ( $data['geo_source'] === 'cloudflare' || ( $data['geo_source'] === 'auto' && $data['cf_available'] ) ); ?>
            <div class="greenorb-geo-source <?php echo $cf_active ? 'active' : ''; ?>">
                <h3>
                    ☁️ Cloudflare
                    <span class="greenorb-geo-src-badge <?php echo $data['cf_available'] ? 'greenorb-geo-src-ok' : 'greenorb-geo-src-na'; ?>">
                        <?php echo $data['cf_available'] ? '✓ Detected' : 'Not detected'; ?>
                    </span>
                </h3>
                <p class="greenorb-geo-src-detail">
                    If your site is proxied through Cloudflare (any plan, including free), Cloudflare automatically
                    adds a country header to every request — <strong>no database download required</strong>.
                    Country-level only; no city data.
                </p>
                <?php if ( $data['cf_available'] ) : ?>
                    <p class="greenorb-geo-src-ok-msg">
                        ✅ Cloudflare <code>CF-IPCountry</code> header detected — ready to use automatically.
                    </p>
                <?php else : ?>
                    <p class="greenorb-geo-src-info-msg">
                        ℹ️ Cloudflare proxy not detected on this request. This source is only available when
                        your site is proxied through Cloudflare (orange cloud enabled in your DNS settings).
                    </p>
                <?php endif; ?>
            </div>

            <?php /* MaxMind GeoLite2 */ ?>
            <div class="greenorb-geo-source <?php echo $data['geo_source'] === 'maxmind' ? 'active' : ''; ?>">
                <h3>
                    🔬 MaxMind GeoLite2
                    <span class="greenorb-geo-src-badge <?php echo ( $data['geo_available'] && $data['db_updated'] ) ? 'greenorb-geo-src-ok' : 'greenorb-geo-src-na'; ?>">
                        <?php echo ( $data['geo_available'] && $data['db_updated'] ) ? '✓ Installed' : 'Not installed'; ?>
                    </span>
                    <span class="greenorb-geo-src-badge greenorb-geo-src-badge--right greenorb-geo-src-badge--best">Best accuracy</span>
                </h3>
                <p class="greenorb-geo-src-detail">
                    MaxMind's GeoLite2-City database provides country, region, city, and coordinates.
                    Since MaxMind
                    <a href="https://blog.maxmind.com/2019/12/18/significant-changes-to-accessing-and-using-geolite2-databases/" target="_blank" rel="noopener">stopped allowing redistribution in 2019</a>,
                    a free MaxMind licence key is <strong>required</strong> — the database is downloaded directly from MaxMind using your key.
                    <strong>For most sites, DB-IP Lite (below) is the easier choice</strong> — it is free,
                    requires no account, and is updated every month.
                </p>
                <?php if ( $data['geo_available'] && $data['db_updated'] ) : ?>
                    <p class="greenorb-geo-src-ok-msg">
                        ✅ <?php echo $data['has_city_db'] ? 'GeoLite2-City' : 'GeoLite2-Country'; ?> installed
                        — <?php echo esc_html( $data['db_updated'] ); ?>
                        <?php if ( $data['db_age'] !== null ) echo '(' . (int) $data['db_age'] . ' day' . ( (int) $data['db_age'] === 1 ? '' : 's' ) . ' ago)'; ?>
                    </p>
                    <?php if ( $data['db_age'] !== null && $data['db_age'] > 35 ) : ?>
                    <p class="greenorb-geo-db-age-warn">
                        ⚠️ Database is <?php echo (int) $data['db_age']; ?> days old — consider refreshing.
                    </p>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="greenorb-geo-src-err-msg">❌ Database not installed</p>
                <?php endif; ?>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="greenorb-geo-download-form">
                    <?php wp_nonce_field( 'greenorb_statistics_download_geo' ); ?>
                    <input type="hidden" name="action" value="greenorb_statistics_download_geo_db">
                    <button type="submit" class="button button-secondary">
                        ⬇ <?php echo ( $data['geo_available'] && $data['db_updated'] ) ? 'Re-download GeoLite2' : 'Download GeoLite2'; ?>
                    </button>
                    <span class="greenorb-geo-download-note">
                        ~60 MB
                        <?php if ( ! empty( $data['licence_key'] ) ) : ?>
                            · using your MaxMind licence key
                        <?php else : ?>
                            · <strong>MaxMind licence key required</strong> (or use DB-IP Lite below)
                        <?php endif; ?>
                    </span>
                </form>

                <div class="greenorb-geo-key-wrap">
                    <label for="greenorb_statistics_maxmind_key_inline" class="greenorb-geo-key-label">
                        Licence Key <span class="greenorb-geo-key-hint">(required for MaxMind downloads)</span>
                    </label>
                    <input type="text"
                           id="greenorb_statistics_maxmind_key_inline"
                           form="greenorb-geo-settings-form"
                           name="greenorb_statistics_maxmind_key"
                           value="<?php echo esc_attr( $data['licence_key'] ); ?>"
                           placeholder="AbCd1234EfGh5678 — required for MaxMind"
                           class="greenorb-geo-key-input">
                </div>
                <p class="greenorb-geo-attrib">
                    Optional:
                    <a href="https://www.maxmind.com/en/geolite2/signup" target="_blank" rel="noopener">
                        Create a free MaxMind account →
                    </a>
                    then generate a key under <em>Account → Manage Licence Keys</em>.
                </p>
            </div>

        </div>

        <?php /* Source selector + save */ ?>
        <form id="greenorb-geo-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              class="greenorb-geo-form-row">
            <?php wp_nonce_field( 'greenorb_statistics_geo_settings' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_save_geo_settings">
            <div>
                <label for="greenorb_statistics_geo_source" class="greenorb-geo-source-label">Active source:</label>
                <select id="greenorb_statistics_geo_source" name="greenorb_statistics_geo_source">
                    <option value="auto"       <?php selected( $data['geo_source'], 'auto' ); ?>>Auto-detect (recommended)</option>
                    <option value="dbip"       <?php selected( $data['geo_source'], 'dbip' ); ?>>DB-IP Lite only</option>
                    <option value="cloudflare" <?php selected( $data['geo_source'], 'cloudflare' ); ?>>Cloudflare only</option>
                    <option value="maxmind"    <?php selected( $data['geo_source'], 'maxmind' ); ?>>MaxMind GeoLite2 only</option>
                </select>
                <?php if ( $data['geo_source'] === 'auto' ) : ?>
                <span class="greenorb-geo-auto-note">Auto priority: Cloudflare (when it provides city data) → local database (MaxMind, DB-IP) → Cloudflare country-only. Each visit's location always comes from a single source.</span>
                <?php endif; ?>
                <p style="margin:.75em 0 0;">
                    <label for="greenorb_statistics_geo_auto_update">
                        <input type="checkbox" id="greenorb_statistics_geo_auto_update" name="greenorb_statistics_geo_auto_update"
                               value="1" <?php checked( ! empty( $data['geo_auto_update'] ) ); ?>>
                        <strong>Keep the geolocation database up to date automatically</strong>
                    </label>
                    <span class="description" style="display:block;margin-left:1.8em;">
                        Off by default. When ticked, this site contacts
                        <a href="https://www.jsdelivr.com/" target="_blank" rel="noopener noreferrer">jsDelivr</a>
                        once a week to check for a newer
                        <a href="https://db-ip.com/db/lite.php" target="_blank" rel="noopener noreferrer">DB-IP Lite</a>
                        database (or MaxMind, if you have configured a licence key above). Your server's IP address is
                        visible to that CDN, as with any outbound request. Leave it unticked to download updates only
                        when you press the button yourself.
                    </span>
                </p>
                <p style="margin:.75em 0 0;">
                    <label for="greenorb_statistics_geo_country_only">
                        <input type="checkbox" id="greenorb_statistics_geo_country_only" name="greenorb_statistics_geo_country_only"
                               value="1" <?php checked( ! empty( $data['geo_country_only'] ) ); ?>>
                        <strong>Record country only</strong>
                    </label>
                    <span class="description" style="display:block;margin-left:1.8em;">
                        Off by default. When ticked, each new visit keeps its country but not its town, region, postcode
                        or map position. Town-level data makes your reports more detailed, but on a small site it can be
                        enough to work out who a visitor was. Visits already recorded are not changed — use
                        <strong>Clear stored city data</strong> below for those.
                    </span>
                </p>
            </div>
            <button type="submit" class="button button-primary">💾 Save Settings</button>
        </form>

        <?php if ( $data['next_update_str'] ) : ?>
        <p class="greenorb-geo-update-note">
            Next auto-update check: <strong><?php echo esc_html( $data['next_update_str'] ); ?></strong>
        </p>
        <?php endif; ?>

        <hr style="margin:1.25em 0;">
        <h3 style="margin:0 0 .5em;">⬆ Manual Upload <span style="font-weight:400;color:#646970;font-size:.85em;">(for servers that block outbound connections)</span></h3>
        <p style="margin:0 0 .75em;color:#646970;">
            If this server can't reach the download servers, download the database on another machine and upload it here.
            Accepts a <code>.mmdb</code> file, or a <code>.mmdb.gz</code> / <code>.tar.gz</code> that contains one.
            <strong>Tip:</strong> upload the compressed <code>.gz</code> / <code>.tar.gz</code> — it is much smaller and less likely to hit your server's upload-size limit.
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="greenorb-geo-upload-form" style="display:flex;gap:.5em;flex-wrap:wrap;align-items:center;">
            <?php wp_nonce_field( 'greenorb_statistics_upload_geo_db' ); ?>
            <input type="hidden" name="action" value="greenorb_statistics_upload_geo_db">
            <select name="geo_db_target" aria-label="Which database the uploaded file is for">
                <option value="dbip">DB-IP Lite (city)</option>
                <option value="maxmind-city">MaxMind GeoLite2-City</option>
                <option value="maxmind-country">MaxMind GeoLite2-Country</option>
            </select>
            <input type="file" name="geo_db_file" accept=".mmdb,.gz,.tgz,application/gzip,application/octet-stream" required>
            <button type="submit" class="button button-secondary">⬆ Upload &amp; install</button>
        </form>

        <hr style="margin:1.25em 0;">
        <h3 style="margin:0 0 .5em;">Geo Lookup Test</h3>
        <p style="margin:0 0 .75em;color:#646970;">
            Tests geolocation for your current IP from this browser session. Useful for verifying the setup is working correctly.
        </p>
        <button type="button" id="greenorb-test-geo-btn" class="button button-secondary">Run geo test</button>
        <pre id="greenorb-test-geo-result" style="display:none;margin-top:.75em;padding:.75em 1em;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;font-size:.8em;line-height:1.5;white-space:pre-wrap;word-break:break-all;"></pre>
        <?php
        GreenOrbStatistics_Inline_Script::data( 'geoTest', array(
            'nonce' => $data['test_geo_nonce'],
        ) );
        GreenOrbStatistics_Inline_Script::add( <<<'JS'
var cfg = ( window.greenorbStatisticsInline || {} ).geoTest || {};
document.getElementById('greenorb-test-geo-btn').addEventListener('click', function(){
    var btn = this;
    var out = document.getElementById('greenorb-test-geo-result');
    btn.disabled = true;
    btn.textContent = 'Testing…';
    out.style.display = 'none';
    var fd = new FormData();
    fd.append('action', 'greenorb_statistics_test_geo');
    fd.append('_ajax_nonce', cfg.nonce);
    fetch(ajaxurl, { method:'POST', credentials:'same-origin', body:fd })
        .then(function(r){ return r.json(); })
        .then(function(r){
            btn.disabled = false;
            btn.textContent = 'Run geo test';
            out.style.display = 'block';
            if ( r.success ) {
                var d = r.data;
                function fmtMmdb(info, mb) {
                if (!info) return '✓ exists (' + mb + ' MB) — metadata unreadable';
                if (info.error) return '✓ exists (' + mb + ' MB) — ERROR: ' + info.error;
                var s = '✓ exists (' + mb + ' MB) · record_size=' + info.record_size + ' · ip_version=' + info.ip_version + ' · nodes=' + info.node_count;
                s += '\n  8.8.8.8 test   : ' + (info.test_8888 ? JSON.stringify(info.test_8888) : 'null — lookup returned nothing');
                return s;
            }
            var lines = [
                    'Detected IP    : ' + d.detected_ip,
                    'REMOTE_ADDR    : ' + d.remote_addr,
                    'CF-Connecting  : ' + (d.cf_connecting_ip || '(none)'),
                    'X-Forwarded-For: ' + (d.x_forwarded_for || '(none)'),
                    'CF-IPCountry   : ' + (d.cf_ipcountry || '(none)'),
                    'Sec-CH-UA      : ' + (d.sec_ch_ua !== null ? d.sec_ch_ua || '(empty)' : '(not sent)'),
                    '',
                    'Geo source     : ' + d.geo_source,
                    'MaxMind DB     : ' + (d.mmdb_exists ? fmtMmdb(d.mmdb_info, Math.round(d.mmdb_size/1048576)) : '✗ not found'),
                    'DB-IP DB       : ' + (d.dbip_exists ? fmtMmdb(d.dbip_info, Math.round(d.dbip_size/1048576)) : '✗ not found'),
                    '',
                    'Geo result     : ' + (d.geo_result ? JSON.stringify(d.geo_result, null, 2) : '(null — lookup returned nothing)'),
                ];
                out.textContent = lines.join('\n');
                out.style.borderLeftColor = d.geo_result ? '#1d7917' : '#d63638';
                out.style.borderLeftWidth = '4px';
            } else {
                out.textContent = 'Error: ' + (r.data || 'unknown');
                out.style.borderLeftColor = '#d63638';
                out.style.borderLeftWidth = '4px';
            }
        })
        .catch(function(err){
            btn.disabled = false;
            btn.textContent = 'Run geo test';
            out.style.display = 'block';
            out.textContent = 'Request failed: ' + err.message;
        });
});
JS );
        ?>
    </div>

    <?php /* ── Clear stored city data ── */ ?>
    <div class="greenorb-settings-box">
        <h2>🏙 Clear stored city data</h2>
        <p class="description">
            Removes the town, region, postcode and map position from visits already recorded. The country is kept.
            Use this after switching to country-only, so your older visits match. On a small site, a town and a visit
            time can be enough to work out who a visitor was. This removes that detail from your history. It can't be undone.
        </p>
        <?php if ( (int) $data['city_detail_count'] > 0 ) : ?>
            <p><strong><?php echo esc_html( number_format_i18n( (int) $data['city_detail_count'] ) ); ?></strong> stored visits have town-level detail.</p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                  onsubmit="return confirm('Remove the town, region, postcode and map position from all stored visits? The countries are kept. This cannot be undone.');">
                <?php wp_nonce_field( 'greenorb_statistics_clear_city_data' ); ?>
                <input type="hidden" name="action" value="greenorb_statistics_clear_city_data">
                <button type="submit" class="button button-secondary">🏙 Clear stored city data</button>
            </form>
        <?php else : ?>
            <p>✅ No stored visits have town-level detail.</p>
        <?php endif; ?>
    </div>

    <?php /* ── Geo Backfill panel ── */ ?>
    <div class="greenorb-settings-box">
        <h2 class="greenorb-backfill-h2">📍 Geo Backfill</h2>
        <p class="greenorb-backfill-intro">
            Fill in missing location data for visits recorded <em>before</em> a geo database was installed.
            <br>
            <strong>How it works:</strong> When a returning visitor has some visits with known location data
            and some without, the backfill copies the known data to the blank rows. Because no raw IP addresses
            are stored (GDPR by design), only returning visitors can be backfilled — one-time visitors who
            never returned after the database was installed will remain blank.
        </p>

        <div class="greenorb-backfill-stats">
            <div>
                <div class="greenorb-backfill-stat__label">Visits without location</div>
                <div class="greenorb-backfill-stat__value"><?php echo number_format( $data['visits_no_geo'] ); ?></div>
            </div>
            <div>
                <div class="greenorb-backfill-stat__label">Can be backfilled</div>
                <div class="greenorb-backfill-stat__value--dynamic" style="--greenorb-backfill-val-color:<?php echo $data['visits_backfillable'] > 0 ? '#1d7917' : '#646970'; ?>">
                    <?php echo number_format( $data['visits_backfillable'] ); ?>
                </div>
            </div>
            <?php if ( $data['backfill_total'] > 0 ) : ?>
            <div>
                <div class="greenorb-backfill-stat__label">Filled in (this run)</div>
                <div class="greenorb-backfill-stat__value--blue"><?php echo number_format( $data['backfill_total'] ); ?></div>
            </div>
            <?php endif; ?>
        </div>

        <?php if ( $data['backfill_status'] === 'running' || $data['backfill_status'] === 'scheduled' ) : ?>
            <p class="greenorb-backfill-status--warn">
                ⏳ Backfill <?php echo $data['backfill_status'] === 'scheduled' ? 'scheduled — will start shortly' : 'in progress'; ?>.
                <?php if ( $data['backfill_next_ts'] ) : ?>
                    Next batch in ~<?php echo esc_html( $data['backfill_next_mins'] ); ?> min.
                <?php endif; ?>
                This page auto-refreshes when you check back.
            </p>
        <?php elseif ( $data['backfill_status'] === 'complete' ) : ?>
            <p class="greenorb-backfill-status--ok">
                ✅ Last backfill completed<?php echo $data['backfill_last_run'] ? ' on ' . esc_html( $data['backfill_last_run'] ) : ''; ?>.
                <?php if ( $data['visits_backfillable'] > 0 ) : ?>
                    There are still <?php echo number_format( $data['visits_backfillable'] ); ?> visits that can be filled in — these are from visitors who have returned since the last run.
                <?php endif; ?>
            </p>
        <?php elseif ( $data['backfill_last_run'] ) : ?>
            <p class="greenorb-backfill-status--muted">
                Last run:<?php echo esc_html( $data['backfill_last_run'] ); ?>.
            </p>
        <?php endif; ?>

        <?php if ( $data['visits_backfillable'] > 0 && $data['backfill_status'] !== 'running' && $data['backfill_status'] !== 'scheduled' ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="greenorb-backfill-form">
                <?php wp_nonce_field( 'greenorb_statistics_run_geo_backfill' ); ?>
                <input type="hidden" name="action" value="greenorb_statistics_run_geo_backfill">
                <button type="submit" class="button button-primary">
                    📍 Run Geo Backfill (<?php echo number_format( $data['visits_backfillable'] ); ?> visits)
                </button>
                <span class="greenorb-backfill-note">Runs quietly in the background · won't slow down your site</span>
            </form>
        <?php elseif ( $data['visits_no_geo'] === 0 ) : ?>
            <p class="greenorb-backfill-all-ok">✅ All visits have location data — nothing to backfill.</p>
        <?php elseif ( $data['visits_backfillable'] === 0 && $data['visits_no_geo'] > 0 ) : ?>
            <p class="greenorb-backfill-no-fill">
                ℹ️ <?php echo number_format( $data['visits_no_geo'] ); ?> visits are missing location data, but none can be automatically filled in.
                These are from one-time visitors who visited before the geo database was installed and haven't returned since.
                New visits will be tracked with full location data going forward.
            </p>
        <?php endif; ?>
    </div>

    </div><?php /* /#greenorb-tab-geography */ ?>

    <?php /* ── DIAGNOSTICS TAB ── */ ?>
    <div class="greenorb-tab-panel" id="greenorb-tab-diagnostics">

    <?php /* ── RECENT ERRORS ── */ ?>
    <?php if ( ! empty( $data['error_log_entries'] ) ) : ?>
    <div class="greenorb-settings-box greenorb-error-log-box" style="margin-bottom: 2em;">
        <h2>⚠️ Recent Plugin Errors</h2>
        <p class="description">
            The last <?php echo count( $data['error_log_entries'] ); ?> critical error(s) recorded by GreenOrb Statistics.
            These are stored here so you can diagnose issues without needing access to your server error logs.
            Entries expire automatically after 30 days.
            If you see persistent errors, try deactivating and reactivating the plugin, or contact support.
        </p>
        <table class="widefat striped" style="margin-bottom: 1em; font-size: 13px;">
            <thead>
                <tr>
                    <th style="width: 170px;">Time (site timezone)</th>
                    <th style="width: 150px;">Source</th>
                    <th>Error</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $data['error_log_entries'] as $entry ) : ?>
                <tr>
                    <td style="white-space: nowrap;"><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $entry['time'] ) ); ?></td>
                    <td><code><?php echo esc_html( $entry['ctx'] ); ?></code></td>
                    <td style="word-break: break-word;"><?php echo esc_html( $entry['msg'] ); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <form method="post">
            <?php wp_nonce_field( 'greenorb_statistics_clear_errors' ); ?>
            <input type="submit" name="greenorb_statistics_clear_errors"
                   class="button button-secondary"
                   value="Clear Error Log"
                   onclick="return confirm('Clear all stored error entries?');">
        </form>
    </div>
    <?php endif; ?>

    <?php /* ── COMPATIBILITY REPORT ── */ ?>
    <div class="greenorb-settings-box greenorb-compat-box">
        <?php GreenOrbStatistics_Conflict_Detector::render_dashboard_report(); ?>
    </div>

    <?php /* ── AI INTEGRATION (MCP) STATUS ── */ ?>
    <?php if ( class_exists( 'GreenOrbStatistics_AI_Abilities_Module' ) ) : ?>
    <div class="greenorb-settings-box" style="margin-top:2em;">
        <?php GreenOrbStatistics_AI_Abilities_Module::render_status_box(); ?>
    </div>
    <?php endif; ?>

    </div><?php /* /#greenorb-tab-diagnostics */ ?>

    <?php /* ── AI ASSISTANT TAB ── */ ?>
    <?php if ( class_exists( 'GreenOrbStatistics_AI_Assistant_Module' ) && GreenOrbStatistics_AI_Assistant_Module::is_settings_available() ) : ?>
    <div class="greenorb-tab-panel" id="greenorb-tab-ai">
        <div class="greenorb-settings-box">
            <?php GreenOrbStatistics_AI_Assistant_Module::render_settings_panel(); ?>
        </div>
    </div>
    <?php endif; ?>

    <?php /* ── EXTENSIONS TAB (WooCommerce settings section et al.) ── */ ?>
    <?php if ( class_exists( 'WooCommerce' ) && has_action( 'greenorb_statistics_settings_extra' ) ) : ?>
    <div class="greenorb-tab-panel" id="greenorb-tab-woocommerce">
        <?php do_action( 'greenorb_statistics_settings_extra' ); ?>
    </div>
    <?php else : ?>
        <?php do_action( 'greenorb_statistics_settings_extra' ); ?>
    <?php endif; ?>

    <?php
    GreenOrbStatistics_Inline_Script::add( <<<'JS'
var wrap   = document.querySelector('.greenorb-admin-wrap');
var nav    = document.querySelector('.greenorb-settings-tabs');
if (!wrap || !nav) return;
var links  = nav.querySelectorAll('.nav-tab');
var panels = wrap.querySelectorAll('.greenorb-tab-panel');
if (!links.length || !panels.length) return;

// JS available — switch from stacked (no-JS fallback) to tabbed mode.
wrap.classList.add('greenorb-tabs-js');

function activate(id, updateHash) {
    var found = false;
    panels.forEach(function (p) {
        var on = ('#' + p.id) === id;
        p.classList.toggle('is-active', on);
        if (on) found = true;
    });
    links.forEach(function (a) {
        a.classList.toggle('nav-tab-active', a.getAttribute('href') === id);
    });
    if (!found) { // unknown hash — fall back to the first tab
        panels[0].classList.add('is-active');
        links[0].classList.add('nav-tab-active');
    }
    if (updateHash && history.replaceState) {
        history.replaceState(null, '', id);
    }
}

links.forEach(function (a) {
    a.addEventListener('click', function (e) {
        e.preventDefault();
        activate(a.getAttribute('href'), true);
    });
});

// Keep the active tab across form saves: posting to a URL with the
// fragment makes the browser land back on the same tab afterwards.
wrap.querySelectorAll('form').forEach(function (f) {
    f.addEventListener('submit', function () {
        if (!f.getAttribute('action') && window.location.hash) {
            f.setAttribute('action', window.location.pathname + window.location.search + window.location.hash);
        }
    });
});

activate(window.location.hash || links[0].getAttribute('href'), false);
JS );
    ?>

</div>
