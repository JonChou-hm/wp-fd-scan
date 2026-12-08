<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * German admin assistant for KI-Console Connect.
 */
class KICC_Admin
{
    /**
     * Registers admin hooks.
     */
    public static function init()
    {
        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', array(__CLASS__, 'add_menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('admin_post_kicc_save_settings', array(__CLASS__, 'save_settings'));
        add_action('admin_post_kicc_optimize_all', array(__CLASS__, 'optimize_all'));
        add_action('admin_post_kicc_reset_optimizer', array(__CLASS__, 'reset_optimizer'));
        add_action('admin_post_kicc_refresh_status', array(__CLASS__, 'refresh_status'));
        add_action('admin_post_kicc_indexnow_submit', array(__CLASS__, 'indexnow_submit'));
        add_filter('plugin_action_links_' . plugin_basename(KICC_PLUGIN_FILE), array(__CLASS__, 'add_action_links'));
    }

    /**
     * Adds a top-level "KI-Console" menu item so non-technical users find it easily.
     */
    public static function add_menu()
    {
        add_menu_page(
            __('KI-Console Connect', 'ki-console-connect'),
            __('KI-Console', 'ki-console-connect'),
            'manage_options',
            'ki-console-connect',
            array(__CLASS__, 'render_page'),
            'dashicons-visibility',
            58
        );
    }

    /**
     * Adds an "Einstellungen" link directly on the plugins list row.
     *
     * @param array<int,string> $links Existing action links.
     * @return array<int,string>
     */
    public static function add_action_links($links)
    {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=ki-console-connect')) . '"><strong>' . esc_html__('Einstellungen', 'ki-console-connect') . '</strong></a>';
        array_unshift($links, $settings_link);

        return $links;
    }

    /**
     * Enqueues the admin stylesheet only on this page.
     *
     * @param string $hook Admin hook.
     */
    public static function enqueue_assets($hook)
    {
        if ('toplevel_page_ki-console-connect' !== $hook) {
            return;
        }

        wp_enqueue_style(
            'kicc-admin',
            KICC_PLUGIN_URL . 'assets/admin.css',
            array(),
            KICC_VERSION
        );
    }

    /**
     * Handles settings save.
     */
    public static function save_settings()
    {
        self::require_permission('kicc_save_settings', 'kicc_nonce');

        KICC_Connect::migrate_legacy_api_token();

        $current = self::get_settings();
        $api_token = $current['api_token'];
        $llms_physical_file_exists = KICC_Connect::physical_llms_exists();

        $posted_api_token = self::posted_value('kicc_api_token');
        $save_feature_flags = self::posted_flag('kicc_save_feature_flags');
        $llms_enabled = $save_feature_flags ? (!$llms_physical_file_exists && self::posted_flag('kicc_llms_enabled')) : !empty($current['llms_enabled']);
        $footer_badge_enabled = $save_feature_flags ? self::posted_flag('kicc_footer_badge_enabled') : !empty($current['footer_badge_enabled']);

        if (self::posted_flag('kicc_clear_api_token')) {
            $api_token = '';
        } elseif (null !== $posted_api_token && '' !== trim($posted_api_token)) {
            $api_token = self::sanitize_secret($posted_api_token, 512);
        }

        $settings = array(
            'tracking_key'         => $current['tracking_key'],
            'llms_enabled'         => $llms_enabled ? 1 : 0,
            'footer_badge_enabled' => $footer_badge_enabled ? 1 : 0,
        );

        if (false === get_option(KICC_OPTION_SETTINGS, false)) {
            add_option(KICC_OPTION_SETTINGS, $settings, '', 'yes');
        } else {
            update_option(KICC_OPTION_SETTINGS, $settings);
        }

        KICC_Connect::store_api_token($api_token);
        update_option(KICC_OPTION_SEEN_CATALOG_VERSION, KICC_Catalog::get_version());

        if (self::posted_flag('kicc_save_modules')) {
            KICC_Optimizer::save_modules(
                array(
                    'robots' => self::posted_flag('kicc_optimizer_robots'),
                    'meta' => self::posted_flag('kicc_optimizer_meta'),
                    'schema' => self::posted_flag('kicc_optimizer_schema'),
                    'indexnow' => self::posted_flag('kicc_optimizer_indexnow'),
                    'robots_write_physical' => self::posted_flag('kicc_optimizer_robots_write_physical'),
                )
            );
        }

        if ('' === $api_token) {
            KICC_Connect::clear_cached_data();
            KICC_Optimizer::enforce_physical_robots_fail_closed();
        } else {
            KICC_Connect::refresh(true);
        }

        self::redirect_with_message('saved');
    }

    /**
     * Enables the one-click optimizer.
     */
    public static function optimize_all()
    {
        self::require_permission('kicc_optimize_all', 'kicc_nonce');
        KICC_Optimizer::optimize_all();
        self::redirect_with_message('optimized');
    }

    /**
     * Resets all runtime optimizations.
     */
    public static function reset_optimizer()
    {
        self::require_permission('kicc_reset_optimizer', 'kicc_nonce');
        KICC_Optimizer::reset_all();
        self::redirect_with_message('reset');
    }

    /**
     * Refreshes local catalog and token status.
     */
    public static function refresh_status()
    {
        self::require_permission('kicc_refresh_status', 'kicc_nonce');
        KICC_Catalog::refresh_catalog();
        KICC_Connect::refresh(true);
        update_option(KICC_OPTION_SEEN_CATALOG_VERSION, KICC_Catalog::get_version());
        self::redirect_with_message('refreshed');
    }

    /**
     * Manually submits current public URLs to IndexNow.
     */
    public static function indexnow_submit()
    {
        self::require_permission('kicc_indexnow_submit', 'kicc_nonce');

        $optimizer_settings = KICC_Optimizer::get_settings();
        $entitlements = KICC_Connect::get_entitlements();
        if (empty($optimizer_settings['indexnow'])) {
            self::redirect_with_message('indexnow_inactive');
        }

        if (!is_array($entitlements) || 'ok' !== (string) ($entitlements['status'] ?? '')) {
            self::redirect_with_message('indexnow_token_error');
        }

        if ('' === KICC_Optimizer::get_indexnow_key()) {
            self::redirect_with_message('indexnow_missing_key');
        }

        $urls = self::collect_indexnow_urls();
        $result = KICC_Optimizer::submit_urls_now($urls);
        if (!empty($result['ok'])) {
            self::redirect_with_message('indexnow_submitted', array('kicc_count' => (int) $result['count']));
        }

        self::redirect_with_message('indexnow_failed', array('kicc_status' => (int) $result['status']));
    }

    /**
     * Renders the settings page.
     */
    public static function render_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sie haben keine Berechtigung, die KI-Console Einstellungen zu verwalten.', 'ki-console-connect'));
        }

        KICC_Catalog::schedule_refresh();
        KICC_Connect::schedule_refresh();
        KICC_Connect::maybe_refresh_entitlements();
        KICC_Optimizer::enforce_physical_robots_fail_closed();

        $settings = self::get_settings();
        $optimizer_settings = KICC_Optimizer::get_settings();
        $module_status = KICC_Optimizer::module_status();
        $entitlements = KICC_Connect::get_entitlements();
        $token_ok = 'ok' === (string) ($entitlements['status'] ?? '');
        $catalog_version = KICC_Catalog::get_version();
        $catalog_updated = KICC_Catalog::get_updated();
        $bot_count = KICC_Catalog::get_bot_count();
        $seen_version = get_option(KICC_OPTION_SEEN_CATALOG_VERSION, false);

        if (false === $seen_version) {
            add_option(KICC_OPTION_SEEN_CATALOG_VERSION, $catalog_version, '', 'no');
            $seen_version = $catalog_version;
        }

        $local_7 = KICC_Tracker::get_local_total(7);
        $local_30 = KICC_Tracker::get_local_total(30);
        ?>
        <div class="wrap kicc-wrap">
            <h1><?php echo esc_html__('KI-Console Connect', 'ki-console-connect'); ?></h1>
            <p class="kicc-lead"><?php echo esc_html__('Der Ein-Klick-KI-Optimizer macht Ihre Website für KI-Suchsysteme besser lesbar. Kein Code nötig, jederzeit zurücksetzbar und DSGVO-freundlich.', 'ki-console-connect'); ?></p>

            <?php self::render_notice(); ?>

            <?php if ((int) $catalog_version > (int) $seen_version) : ?>
                <div class="notice notice-info">
                    <p>
                        <?php
                        printf(
                            // translators: %1$d: previous catalog version, %2$d: current catalog version.
                            esc_html__('Der KI-Crawler-Katalog wurde von Version %1$d auf %2$d aktualisiert. Neue KI-Crawler werden automatisch erkannt.', 'ki-console-connect'),
                            (int) $seen_version,
                            (int) $catalog_version
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php self::render_status_card($entitlements, $token_ok); ?>

            <div class="kicc-assistant">
                <section class="kicc-panel kicc-step">
                    <div class="kicc-step-number">1</div>
                    <div>
                        <h2><?php echo esc_html__('Website erfassen & Token holen', 'ki-console-connect'); ?></h2>
                        <p><?php echo esc_html__('Öffnen Sie die KI-Console, legen Sie Ihre Website an und erstellen Sie danach den API-Token. Wichtig: Der Token wird nur einmal angezeigt, bitte sofort kopieren.', 'ki-console-connect'); ?></p>
                        <p class="kicc-actions">
                            <a class="button button-primary" href="<?php echo esc_url('https://ki-console.com/api-zugang.php'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Token erstellen', 'ki-console-connect'); ?></a>
                            <a class="button button-secondary" href="<?php echo esc_url('https://ki-console.com/dashboard.php'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Dashboard öffnen', 'ki-console-connect'); ?></a>
                        </p>
                    </div>
                </section>

                <section class="kicc-panel kicc-step">
                    <div class="kicc-step-number">2</div>
                    <div>
                        <h2><?php echo esc_html__('Token einfügen', 'ki-console-connect'); ?></h2>
                        <p><?php echo esc_html__('Sie tragen nur den Token ein. Alles Weitere holt das Plugin automatisch.', 'ki-console-connect'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="kicc_save_settings" />
                            <?php wp_nonce_field('kicc_save_settings', 'kicc_nonce'); ?>

                            <?php self::render_token_fields($settings); ?>

                            <?php submit_button(__('Speichern und Token prüfen', 'ki-console-connect'), 'secondary'); ?>
                        </form>
                    </div>
                </section>

                <section class="kicc-panel kicc-step kicc-step-highlight">
                    <div class="kicc-step-number">3</div>
                    <div>
                        <h2><?php echo esc_html__('Mit einem Klick optimieren', 'ki-console-connect'); ?></h2>
                        <p><?php echo esc_html__('Der Hauptbutton schaltet alle sicheren Optimierungen ein. Wenn ein Token ungültig wird, bei Deaktivierung oder bei Deinstallation werden alle Optimierungen automatisch entfernt - es bleibt nichts auf Ihrer Seite zurück.', 'ki-console-connect'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kicc-inline-form">
                            <input type="hidden" name="action" value="kicc_optimize_all" />
                            <?php wp_nonce_field('kicc_optimize_all', 'kicc_nonce'); ?>
                            <button type="submit" class="button button-primary button-hero"><?php echo esc_html__('Jetzt für KI optimieren', 'ki-console-connect'); ?></button>
                        </form>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kicc-module-form">
                            <input type="hidden" name="action" value="kicc_save_settings" />
                            <input type="hidden" name="kicc_save_feature_flags" value="1" />
                            <input type="hidden" name="kicc_save_modules" value="1" />
                            <?php wp_nonce_field('kicc_save_settings', 'kicc_nonce'); ?>
                            <h3><?php echo esc_html__('Einzelne Schalter', 'ki-console-connect'); ?></h3>
                            <p class="description"><?php echo esc_html__('Sie können alles einzeln ein- oder ausschalten. Aktiv wird etwas erst, wenn der Token gültig ist.', 'ki-console-connect'); ?></p>
                            <div class="kicc-toggle-list">
                                <?php
                                self::render_toggle('kicc_optimizer_robots', __('robots.txt & Sitemap', 'ki-console-connect'), __('Erlaubt KI-Crawlern den Besuch und zeigt ihnen die Sitemap. Bei einer physischen robots.txt kann das Plugin optional einen markierten Block ergänzen.', 'ki-console-connect'), !empty($optimizer_settings['robots']), $module_status['robots']);
                                self::render_physical_robots_toggle($optimizer_settings, $module_status['robots']);
                                self::render_toggle('kicc_optimizer_meta', __('Meta & Vorschaubild', 'ki-console-connect'), __('Ergänzt Beschreibung, Vorschautitel und Bild, damit geteilte Links und KI-Ergebnisse sauberer aussehen.', 'ki-console-connect'), !empty($optimizer_settings['meta']), $module_status['meta']);
                                self::render_toggle('kicc_optimizer_schema', __('Schema für Firma & Website', 'ki-console-connect'), __('Erklärt Suchsystemen Name, Website und Logo in strukturierter Form. Bei bekannten SEO-Plugins lassen wir das aus.', 'ki-console-connect'), !empty($optimizer_settings['schema']), $module_status['schema']);
                                self::render_toggle('kicc_llms_enabled', __('llms.txt', 'ki-console-connect'), __('Stellt die von KI-Console vorbereitete llms.txt unter Ihrer Domain bereit, ohne eine Datei zu schreiben.', 'ki-console-connect'), !empty($settings['llms_enabled']), $module_status['llms']);
                                self::render_toggle('kicc_optimizer_indexnow', __('IndexNow', 'ki-console-connect'), __('Meldet neue oder aktualisierte Inhalte automatisch an Bing/IndexNow. Gesendet werden nur URL und Schlüssel.', 'ki-console-connect'), !empty($optimizer_settings['indexnow']), $module_status['indexnow']);
                                self::render_toggle('kicc_footer_badge_enabled', __('Footer-Badge', 'ki-console-connect'), __('Zeigt Ihren KI-Console Status unten auf der Website. Das Badge wird lokal gerendert und lädt keine externen Bilder.', 'ki-console-connect'), !empty($settings['footer_badge_enabled']), $module_status['badge']);
                                ?>
                            </div>
                            <?php submit_button(__('Auswahl speichern', 'ki-console-connect'), 'secondary', 'submit', false); ?>
                        </form>
                        <ul class="kicc-reassurance">
                            <li><?php echo esc_html__('Kein Code nötig', 'ki-console-connect'); ?></li>
                            <li><?php echo esc_html__('Jederzeit zurücksetzbar', 'ki-console-connect'); ?></li>
                            <li><?php echo esc_html__('Bei Deinstallation wird alles automatisch entfernt', 'ki-console-connect'); ?></li>
                            <li><?php echo esc_html__('DSGVO-freundlich', 'ki-console-connect'); ?></li>
                        </ul>
                    </div>
                </section>

                <section class="kicc-panel kicc-step">
                    <div class="kicc-step-number">4</div>
                    <div>
                        <h2><?php echo esc_html__('Fertig', 'ki-console-connect'); ?></h2>
                        <p><?php echo esc_html__('Wenn der Token gültig ist, sieht Ihre Website jetzt den KI-Console Score im Footer, liefert llms.txt über WordPress aus und meldet neue Inhalte per IndexNow an Bing.', 'ki-console-connect'); ?></p>
                        <dl class="kicc-status-list">
                            <div>
                                <dt><?php echo esc_html__('llms.txt', 'ki-console-connect'); ?></dt>
                                <dd><code><?php echo esc_html((string) ($module_status['llms']['route_url'] ?? home_url('/llms.txt'))); ?></code></dd>
                            </div>
                            <div>
                                <dt><?php echo esc_html__('IndexNow', 'ki-console-connect'); ?></dt>
                                <dd>
                                    <?php if (!empty($module_status['indexnow']['key_url'])) : ?>
                                        <code><?php echo esc_html((string) $module_status['indexnow']['key_url']); ?></code>
                                    <?php else : ?>
                                        <?php echo esc_html__('wird nach Verbindung automatisch erstellt', 'ki-console-connect'); ?>
                                    <?php endif; ?>
                                    <p class="description"><?php echo esc_html__('IndexNow meldet neue oder aktualisierte Inhalte an Bing und andere IndexNow-Dienste. Der Schlüssel wird virtuell unter der oben gezeigten URL bereitgestellt.', 'ki-console-connect'); ?></p>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kicc-action-form">
                                        <input type="hidden" name="action" value="kicc_indexnow_submit" />
                                        <?php wp_nonce_field('kicc_indexnow_submit', 'kicc_nonce'); ?>
                                        <button type="submit" class="button button-secondary"><?php echo esc_html__('IndexNow: Inhalte jetzt anmelden', 'ki-console-connect'); ?></button>
                                    </form>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
            </div>

            <?php self::render_manual_robots_warning($module_status); ?>
            <?php self::render_theme_note(); ?>

            <div class="kicc-grid">
                <div class="kicc-panel">
                    <h2><?php echo esc_html__('Tracker & Katalog', 'ki-console-connect'); ?></h2>
                    <dl class="kicc-status-list">
                        <div>
                            <dt><?php echo esc_html__('Tracking', 'ki-console-connect'); ?></dt>
                            <dd>
                                <span class="<?php echo esc_attr('' !== $settings['tracking_key'] ? 'kicc-badge kicc-badge-ok' : 'kicc-badge kicc-badge-muted'); ?>">
                                    <?php echo esc_html('' !== $settings['tracking_key'] ? __('Aktiv', 'ki-console-connect') : __('Inaktiv', 'ki-console-connect')); ?>
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt><?php echo esc_html__('Katalog', 'ki-console-connect'); ?></dt>
                            <dd>
                                <?php
                                printf(
                                    // translators: %1$d: catalog version, %2$s: catalog update date, %3$d: crawler count.
                                    esc_html__('Version %1$d, aktualisiert %2$s. Es werden %3$d KI-Crawler erkannt.', 'ki-console-connect'),
                                    (int) $catalog_version,
                                    esc_html($catalog_updated),
                                    (int) $bot_count
                                );
                                ?>
                            </dd>
                        </div>
                        <div>
                            <dt><?php echo esc_html__('Lokale Treffer', 'ki-console-connect'); ?></dt>
                            <dd>
                                <?php
                                printf(
                                    // translators: %1$d: hits in the last 7 days, %2$d: hits in the last 30 days.
                                    esc_html__('%1$d in den letzten 7 Tagen, %2$d in den letzten 30 Tagen.', 'ki-console-connect'),
                                    (int) $local_7,
                                    (int) $local_30
                                );
                                ?>
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="kicc-panel">
                    <h2><?php echo esc_html__('Aktionen', 'ki-console-connect'); ?></h2>
                    <p class="description">
                        <?php
                        printf(
                            // translators: %s: installed plugin version.
                            esc_html__('Installierte Version: %s', 'ki-console-connect'),
                            esc_html(KICC_VERSION)
                        );
                        ?>
                    </p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kicc-action-form">
                        <input type="hidden" name="action" value="kicc_refresh_status" />
                        <?php wp_nonce_field('kicc_refresh_status', 'kicc_nonce'); ?>
                        <button type="submit" class="button button-secondary"><?php echo esc_html__('Tracker & Status aktualisieren', 'ki-console-connect'); ?></button>
                    </form>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kicc-action-form">
                        <input type="hidden" name="action" value="kicc_reset_optimizer" />
                        <?php wp_nonce_field('kicc_reset_optimizer', 'kicc_nonce'); ?>
                        <button type="submit" class="button button-link-delete" onclick="return confirm('<?php echo esc_attr__('Alle Optimierungen ausschalten?', 'ki-console-connect'); ?>');"><?php echo esc_html__('Alle Optimierungen zurücksetzen', 'ki-console-connect'); ?></button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * @return array{tracking_key:string,api_token:string,llms_enabled:bool,footer_badge_enabled:bool}
     */
    public static function get_settings()
    {
        KICC_Connect::migrate_legacy_api_token();

        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings)) {
            $settings = array();
        }
        $llms_enabled = !empty($settings['llms_enabled']) && !KICC_Connect::physical_llms_exists();

        return array(
            'tracking_key'         => isset($settings['tracking_key']) ? (string) $settings['tracking_key'] : '',
            'api_token'            => KICC_Connect::get_api_token(),
            'llms_enabled'         => $llms_enabled,
            'footer_badge_enabled' => !empty($settings['footer_badge_enabled']),
        );
    }

    /**
     * @param array<string,mixed> $entitlements Entitlements.
     * @param bool                $token_ok Token status.
     */
    private static function render_status_card($entitlements, $token_ok)
    {
        ?>
        <section class="kicc-panel kicc-status-card <?php echo esc_attr($token_ok ? 'kicc-status-card-ok' : 'kicc-status-card-error'); ?>">
            <h2><?php echo esc_html__('Status', 'ki-console-connect'); ?></h2>
            <?php if ($token_ok) : ?>
                <div class="kicc-api-summary">
                    <div>
                        <span><?php echo esc_html__('Token', 'ki-console-connect'); ?></span>
                        <strong><?php echo esc_html__('gültig ✓', 'ki-console-connect'); ?></strong>
                    </div>
                    <div>
                        <span><?php echo esc_html__('Verbundene Website', 'ki-console-connect'); ?></span>
                        <strong><?php echo esc_html(isset($entitlements['website_domain']) ? (string) $entitlements['website_domain'] : ''); ?></strong>
                    </div>
                    <div>
                        <span><?php echo esc_html__('Aktueller KI-Score', 'ki-console-connect'); ?></span>
                        <strong>
                            <?php
                            echo esc_html(
                                isset($entitlements['score']) && null !== $entitlements['score']
                                    ? (string) (int) $entitlements['score']
                                    : __('Noch nicht gescannt', 'ki-console-connect')
                            );
                            ?>
                        </strong>
                    </div>
                    <div>
                        <span><?php echo esc_html__('Badge', 'ki-console-connect'); ?></span>
                        <strong><?php echo esc_html(isset($entitlements['badge_label']) && '' !== (string) $entitlements['badge_label'] ? (string) $entitlements['badge_label'] : __('Inaktiv', 'ki-console-connect')); ?></strong>
                    </div>
                </div>
                <?php if (!empty($entitlements['last_error_message'])) : ?>
                    <p class="description">
                        <?php
                        printf(
                            // translators: %s: last synchronization notice message.
                            esc_html__('Letzter Hinweis beim Abgleich: %s', 'ki-console-connect'),
                            esc_html((string) $entitlements['last_error_message'])
                        );
                        ?>
                    </p>
                <?php endif; ?>
                <?php if (!empty($entitlements['report_url'])) : ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url((string) $entitlements['report_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Bericht öffnen', 'ki-console-connect'); ?></a></p>
                <?php endif; ?>
            <?php else : ?>
                <div class="notice notice-error inline">
                    <p>
                        <strong><?php echo esc_html__('Token nicht gültig oder Website nicht verbunden.', 'ki-console-connect'); ?></strong>
                        <?php echo esc_html(isset($entitlements['error_message']) ? (string) $entitlements['error_message'] : __('Bitte fügen Sie einen API-Token ein und speichern Sie die Einstellungen.', 'ki-console-connect')); ?>
                    </p>
                </div>
                <p><?php echo esc_html__('Solange der Token nicht gültig ist, gibt der Optimizer nichts auf Ihrer Website aus. Das ist absichtlich so.', 'ki-console-connect'); ?></p>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param array<string,mixed> $settings Settings.
     */
    private static function render_token_fields($settings)
    {
        ?>
        <table class="form-table kicc-token-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="kicc_api_token"><?php echo esc_html__('API-Token', 'ki-console-connect'); ?></label>
                    </th>
                    <td>
                        <input
                            type="password"
                            class="regular-text"
                            id="kicc_api_token"
                            name="kicc_api_token"
                            value=""
                            autocomplete="off"
                            placeholder="<?php echo esc_attr__('Neuen API-Token einfügen oder leer lassen', 'ki-console-connect'); ?>"
                        />
                        <p class="description"><?php echo esc_html__('Der API-Token verbindet genau diese WordPress-Website mit KI-Console und schaltet die Optimierungen frei.', 'ki-console-connect'); ?></p>
                        <p class="description"><?php echo esc_html__('Tracking und IndexNow werden nach dem Token-Eintrag automatisch eingerichtet - Sie müssen nichts weiter konfigurieren.', 'ki-console-connect'); ?></p>
                        <?php if ('' !== $settings['api_token']) : ?>
                            <p class="kicc-secret">
                                <?php echo esc_html__('Gespeicherter API-Token:', 'ki-console-connect'); ?>
                                <code><?php echo esc_html(self::mask_secret($settings['api_token'])); ?></code>
                            </p>
                            <label class="kicc-checkbox">
                                <input type="checkbox" name="kicc_clear_api_token" value="1" />
                                <?php echo esc_html__('API-Token löschen', 'ki-console-connect'); ?>
                            </label>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php
    }

    /**
     * @param string              $name Input name.
     * @param string              $label Label.
     * @param string              $description Description.
     * @param bool                $checked Checked state.
     * @param array<string,mixed> $status Module status.
     */
    private static function render_toggle($name, $label, $description, $checked, $status)
    {
        $applicable = !empty($status['applicable']);
        ?>
        <label class="kicc-toggle <?php echo esc_attr($applicable ? '' : 'kicc-toggle-disabled'); ?>">
            <input type="checkbox" name="<?php echo esc_attr($name); ?>" value="1" <?php checked($checked && $applicable); ?> <?php disabled(!$applicable); ?> />
            <span class="kicc-switch" aria-hidden="true"></span>
            <span class="kicc-toggle-copy">
                <strong><?php echo esc_html($label); ?></strong>
                <span><?php echo esc_html($description); ?></span>
                <?php if (!empty($status['warning'])) : ?>
                    <em><?php echo esc_html((string) $status['warning']); ?></em>
                <?php elseif (!empty($status['active'])) : ?>
                    <em class="kicc-ok-text"><?php echo esc_html__('Aktiv', 'ki-console-connect'); ?></em>
                <?php elseif (!empty($status['enabled'])) : ?>
                    <em><?php echo esc_html__('Eingeschaltet, wartet auf gültigen Token.', 'ki-console-connect'); ?></em>
                <?php endif; ?>
            </span>
        </label>
        <?php
    }

    /**
     * @param array<string,mixed> $optimizer_settings Optimizer settings.
     * @param array<string,mixed> $status Robots status.
     */
    private static function render_physical_robots_toggle($optimizer_settings, $status)
    {
        if (empty($status['physical_exists'])) {
            return;
        }

        $checked = !empty($optimizer_settings['robots_write_physical']);
        ?>
        <label class="kicc-toggle">
            <input type="checkbox" name="kicc_optimizer_robots_write_physical" value="1" <?php checked($checked); ?> />
            <span class="kicc-switch" aria-hidden="true"></span>
            <span class="kicc-toggle-copy">
                <strong><?php echo esc_html__('robots.txt-Datei automatisch ergänzen lassen', 'ki-console-connect'); ?></strong>
                <span><?php echo esc_html__('Wir fügen einen klar markierten Block hinzu und entfernen ihn bei Reset, ungültigem Token oder Deinstallation wieder - Ihre bestehenden Regeln bleiben erhalten.', 'ki-console-connect'); ?></span>
                <?php if (!empty($status['write_physical_active'])) : ?>
                    <em class="kicc-ok-text"><?php echo esc_html__('Aktiv, markierter Block ist geschrieben.', 'ki-console-connect'); ?></em>
                <?php elseif ($checked && empty($status['write_physical_writable'])) : ?>
                    <em><?php echo esc_html__('Die Datei ist aktuell nicht beschreibbar. Bitte nutzen Sie die manuellen Zeilen unten.', 'ki-console-connect'); ?></em>
                <?php elseif ($checked) : ?>
                    <em><?php echo esc_html__('Eingeschaltet, schreibt erst mit gültigem Token.', 'ki-console-connect'); ?></em>
                <?php endif; ?>
            </span>
        </label>
        <?php
    }

    /**
     * @param array<string,array<string,mixed>> $module_status Module status.
     */
    private static function render_manual_robots_warning($module_status)
    {
        if (empty($module_status['robots']['warning'])) {
            return;
        }
        ?>
        <section class="kicc-panel kicc-warning-panel">
            <h2><?php echo esc_html__('Physische robots.txt gefunden', 'ki-console-connect'); ?></h2>
            <p><?php echo esc_html__('Als Fallback können Sie diese Zeilen manuell in die vorhandene robots.txt im Hauptverzeichnis kopieren:', 'ki-console-connect'); ?></p>
            <textarea class="large-text code" rows="12" readonly><?php echo esc_textarea(implode("\n", KICC_Optimizer::robots_manual_lines())); ?></textarea>
        </section>
        <?php
    }

    /**
     * Renders honest theme guidance.
     */
    private static function render_theme_note()
    {
        ?>
        <section class="kicc-panel">
            <h2><?php echo esc_html__('Was Ihr Theme noch für 100% braucht', 'ki-console-connect'); ?></h2>
            <p><?php echo esc_html__('Viele Baukasten-Themes zeigen Text erst per JavaScript. KI-Crawler lesen JavaScript oft nicht zuverlässig, deshalb sollte der wichtigste sichtbare Text direkt im HTML der Seite stehen.', 'ki-console-connect'); ?></p>
            <p><?php echo esc_html__('Gut ist: ein echter Einleitungstext statt nur Bilder oder Slider, klare Überschriften und genau eine H1 pro Seite. Wir empfehlen kein Cloaking und keine versteckten Sondertexte nur für Bots.', 'ki-console-connect'); ?></p>
        </section>
        <?php
    }

    /**
     * Renders admin notices.
     */
    private static function render_notice()
    {
        // Herkunft pruefen, bevor irgendein Wert aus der Adresse gelesen wird:
        // Nonce aus unserer eigenen Weiterleitung plus Berechtigung. Ohne beides
        // wird gar nichts angezeigt.
        if (!current_user_can('manage_options')) {
            return;
        }

        $nonce = isset($_GET['kicc_notice_nonce']) ? sanitize_text_field(wp_unslash($_GET['kicc_notice_nonce'])) : '';
        if ('' === $nonce || !wp_verify_nonce($nonce, 'kicc_notice')) {
            return;
        }

        $message = self::query_value('kicc_message');
        if ('' === $message) {
            return;
        }

        $messages = array(
            'saved' => __('Einstellungen gespeichert und Token geprüft.', 'ki-console-connect'),
            'optimized' => __('Alle anwendbaren Optimierungen wurden eingeschaltet.', 'ki-console-connect'),
            'reset' => __('Alle Optimierungen wurden zurückgesetzt.', 'ki-console-connect'),
            'refreshed' => __('Tracker, Katalog und Status wurden aktualisiert.', 'ki-console-connect'),
            'indexnow_submitted' => sprintf(
                /* translators: %d: submitted URL count. */
                __('IndexNow hat %d URLs zur Anmeldung erhalten.', 'ki-console-connect'),
                max(0, (int) self::query_value('kicc_count'))
            ),
            'indexnow_inactive' => __('IndexNow ist nicht eingeschaltet.', 'ki-console-connect'),
            'indexnow_token_error' => __('IndexNow wurde nicht ausgeführt, weil der Token nicht gültig ist.', 'ki-console-connect'),
            'indexnow_missing_key' => __('IndexNow wurde nicht ausgeführt, weil kein Schlüssel vorhanden ist.', 'ki-console-connect'),
            'indexnow_failed' => sprintf(
                /* translators: %d: HTTP status code. */
                __('IndexNow konnte die URLs nicht anmelden. HTTP-Status: %d.', 'ki-console-connect'),
                max(0, (int) self::query_value('kicc_status'))
            ),
        );

        if (!isset($messages[$message])) {
            return;
        }
        ?>
        <div class="notice <?php echo esc_attr(0 === strpos($message, 'indexnow_') && 'indexnow_submitted' !== $message ? 'notice-error' : 'notice-success'); ?> is-dismissible">
            <p><?php echo esc_html($messages[$message]); ?></p>
        </div>
        <?php
    }

    /**
     * @param string $message Message key.
     * @param array<string,int|string> $args Extra query args.
     */
    private static function redirect_with_message($message, $args = array())
    {
        $query_args = array(
            'page' => 'ki-console-connect',
            'kicc_message' => sanitize_key($message),
            // Nonce fuer die anschliessende Rueckmeldung: render_notice() zeigt die
            // Werte nur an, wenn sie nachweislich aus dieser Weiterleitung stammen.
            'kicc_notice_nonce' => wp_create_nonce('kicc_notice'),
            '_wp_http_referer' => false,
        );

        foreach ($args as $key => $value) {
            $query_args[sanitize_key($key)] = is_numeric($value) ? (int) $value : sanitize_text_field((string) $value);
        }

        wp_safe_redirect(
            add_query_arg(
                $query_args,
                admin_url('admin.php')
            )
        );
        exit;
    }

    /**
     * @return array<int,string>
     */
    private static function collect_indexnow_urls()
    {
        $urls = array(home_url('/'));
        $post_types = get_post_types(array('public' => true), 'names');
        if (!is_array($post_types) || array() === $post_types) {
            $post_types = array('post', 'page');
        }

        $posts = get_posts(
            array(
                'post_status' => 'publish',
                'post_type' => array_values($post_types),
                'numberposts' => 50,
                'orderby' => 'date',
                'order' => 'DESC',
                'suppress_filters' => false,
            )
        );

        foreach ($posts as $post) {
            $permalink = get_permalink($post);
            if (is_string($permalink) && '' !== $permalink) {
                $urls[] = $permalink;
            }
        }

        $deduped = array();
        foreach ($urls as $url) {
            $url = esc_url_raw($url);
            if ('' !== $url) {
                $deduped[$url] = $url;
            }
        }

        return array_values($deduped);
    }

    /**
     * @param string $action Nonce action.
     * @param string $field Nonce field.
     */
    private static function require_permission($action, $field)
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sie haben keine Berechtigung, die KI-Console Einstellungen zu verwalten.', 'ki-console-connect'));
        }

        check_admin_referer($action, $field);
    }

    /**
     * @param string $key POST key.
     * @return string|null
     */
    private static function posted_value($key)
    {
        if (!isset($_POST[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the calling admin-post handler via check_admin_referer().
            return null;
        }

        $value = sanitize_text_field(wp_unslash($_POST[$key] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the calling admin-post handler via check_admin_referer().
        if (is_array($value)) {
            return '';
        }

        return sanitize_text_field((string) $value);
    }

    /**
     * @param string $key POST key.
     * @return bool
     */
    private static function posted_flag($key)
    {
        $value = self::posted_value($key);

        return null !== $value && '' !== $value;
    }

    /**
     * @param string $key Query key.
     * @return string
     */
    private static function query_value($key)
    {
        // Wird ausschliesslich aus render_notice() heraus benutzt. Dort sind
        // Nonce (kicc_notice) und Berechtigung bereits geprueft; ohne beides
        // kommt der Aufruf gar nicht bis hierher.
        // Bereinigung direkt beim Zugriff, damit der Wert nie ungeprueft in einer
        // Variablen landet. Felder, die als Feld ankommen, werden verworfen.
        if (!isset($_GET[$key]) || is_array($_GET[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce and capability are verified in render_notice() before this runs.
            return '';
        }

        return sanitize_text_field(wp_unslash($_GET[$key])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce and capability are verified in render_notice() before this runs.
    }

    /**
     * @param string $value Secret.
     * @param int    $max_length Maximum length.
     * @return string
     */
    private static function sanitize_secret($value, $max_length)
    {
        $value = sanitize_text_field((string) $value);
        $value = trim($value);

        if ($max_length > 0 && strlen($value) > $max_length) {
            $value = substr($value, 0, $max_length);
        }

        return $value;
    }

    /**
     * @param string $secret Secret.
     * @return string
     */
    private static function mask_secret($secret)
    {
        $secret = (string) $secret;
        $length = strlen($secret);

        if ($length <= 8) {
            return str_repeat('*', max(4, $length));
        }

        return substr($secret, 0, 4) . str_repeat('*', min(12, max(4, $length - 8))) . substr($secret, -4);
    }
}
