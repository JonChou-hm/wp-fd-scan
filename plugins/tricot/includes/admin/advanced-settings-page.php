<?php
if (!defined('ABSPATH')) {
    exit;
}

function tricot_render_advanced_settings_page($tricot)
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'tricot'));
    }

    $has_updated = false;
    $succes = "";

    // Action maintenance : nettoyage des placeholders glossaire coincés.
    // Déplacé de la page Glossaire vers Paramètres avancés en 3.6.7 —
    // c'est un outil d'urgence (et rare), pas une opération quotidienne
    // de gestion du glossaire. Fonctionne même sans licence `glossary`
    // active : un ex-client Pro qui passe en Free doit pouvoir nettoyer
    // ses rows contaminées. Formulaire séparé du form principal pour que
    // la soumission ne déclenche pas la sauvegarde des settings.
    $placeholders_notice = null;
    if (isset($_POST['tricot_clean_placeholders_submit']) && check_admin_referer('tricot_clean_placeholders_nonce', 'tricot_clean_placeholders_nonce')) {
        $result = $tricot->glossary->clean_stuck_placeholders(true);
        $local = (int) $result['cleaned_count'];
        $app   = isset($result['app_cache_cleaned']) ? (int) $result['app_cache_cleaned'] : 0;
        $placeholders_notice = array(
            'cleaned' => $local,
            'app'     => $app,
            'api'     => !empty($result['api_triggered']),
            'state'   => ($local + $app) > 0 ? 'cleaned' : 'none',
        );
    }

    if (isset($_POST['tricot_advanced_settings_submit']) && check_admin_referer('tricot_advanced_settings_nonce', 'tricot_advanced_settings_nonce')) {

        update_option('tricot_force_default_lang_prefix', isset($_POST['force_default_lang_prefix']) ? true : false);
        update_option('tricot_debug_level', isset($_POST['debug_level']) ? sanitize_text_field(wp_unslash($_POST['debug_level'])) : 'none');

        $hidden_langs = isset($_POST['hidden_by_default_languages']) ? array_map('sanitize_text_field', (array) $_POST['hidden_by_default_languages']) : array();
        update_option('tricot_hidden_by_default_languages', $hidden_langs);

        update_option('tricot_crawl_delay', isset($_POST['crawl-delay']) ? (int)sanitize_text_field(wp_unslash($_POST['crawl-delay'])) : 1000);

        // Regroupement automatique des phrases formatées (cf. infra).
        // Checkbox : coché = ON (par défaut), absent = OFF.
        update_option('tricot_group_formatted_sentences', isset($_POST['group_formatted_sentences']) ? true : false);

        // Interval du cron de détection. La liste des valeurs acceptées
        // est verrouillée côté serveur — toute autre valeur retombe sur
        // 'disabled' pour ne pas laisser un cron planifié avec un
        // identifiant de schedule inconnu.
        $cron_allowed = array(
            'disabled',
            'tricot_every_30_min',
            'hourly',
            'tricot_every_6_hours',
            'twicedaily',
            'daily',
        );
        $cron_interval = isset($_POST['detection_cron_interval'])
            ? sanitize_text_field(wp_unslash($_POST['detection_cron_interval']))
            : 'disabled';
        if (!in_array($cron_interval, $cron_allowed, true)) {
            $cron_interval = 'disabled';
        }
        update_option('tricot_detection_cron_interval', $cron_interval);

        // Heure d'ancrage (0-23). Clamp hors de la plage valide pour
        // éviter qu'une valeur corrompue (manipulation POST) casse le
        // calcul du prochain tick.
        $cron_hour = isset($_POST['detection_cron_hour'])
            ? (int) sanitize_text_field(wp_unslash($_POST['detection_cron_hour']))
            : 2;
        if ($cron_hour < 0 || $cron_hour > 23) $cron_hour = 2;
        update_option('tricot_detection_cron_hour', $cron_hour);

        // Le hook `init` réapplique automatiquement le schedule au
        // prochain cycle, mais comme on vient de sauvegarder et qu'on
        // veut l'effet immédiat dès cette requête (pour que l'admin
        // voie l'état correct s'il recharge), on force le re-scheduling
        // maintenant via la méthode du URL controller.
        if (isset($tricot->urls) && method_exists($tricot->urls, 'ensure_detection_cron_scheduled')) {
            $tricot->urls->ensure_detection_cron_scheduled();
        }

        if ($tricot->license->can('translation_memory') && isset($_POST['tm_threshold'])) {
            $tm_threshold = (int) sanitize_text_field(wp_unslash($_POST['tm_threshold']));
            $tm_threshold = max(50, min(100, $tm_threshold));
            update_option('tricot_tm_threshold', $tm_threshold);
        }

        // Intégration ACF — mode avancé load_value. Ne s'affiche et ne
        // se sauvegarde que si ACF est actif sur le site. Checkbox :
        // présence = ON, absence = OFF. Lu directement par Tricot_ACF
        // au chargement du plugin.
        if (class_exists('ACF') || function_exists('acf_get_field_groups')) {
            $acf_load_value = !empty($_POST['tricot_acf_load_value_enabled']);
            update_option('tricot_acf_load_value_enabled', $acf_load_value);
        }

        if (version_compare($GLOBALS['wp_version'], '6.9', '>=')) {
            update_option('tricot_transtation_capture', isset($_POST['transtation_capture']) && $_POST['transtation_capture'] ? true : false);
        }

        $has_updated = true;
        $notice = __('Settings saved successfully.', 'tricot');
    }


    $force_default_lang_prefix = get_option('tricot_force_default_lang_prefix', false);
    $crawl_delay = get_option('tricot_crawl_delay', 1000);
    $debug_level = get_option('tricot_debug_level', 'none');
    $transtation_capture = get_option('tricot_transtation_capture', false);
    $tm_threshold = get_option('tricot_tm_threshold', 75);
    $can_tm = $tricot->license->can('translation_memory');
    $detection_cron_interval = get_option('tricot_detection_cron_interval', 'daily');
    $detection_cron_hour = (int) get_option('tricot_detection_cron_hour', 2);
    if ($detection_cron_hour < 0 || $detection_cron_hour > 23) $detection_cron_hour = 2;
    $detection_cron_next = wp_next_scheduled('tricot_cron_indexation');
    $group_formatted_sentences = (bool) get_option('tricot_group_formatted_sentences', true);

    $acf_active = class_exists('ACF') || function_exists('acf_get_field_groups');
    $acf_load_value_enabled = $acf_active ? (bool) get_option('tricot_acf_load_value_enabled') : false;

    if (version_compare($GLOBALS['wp_version'], '6.9', '<')) {
        $transtation_capture = true;
    }

    ?>
    <form method="post" action="">
        <div class="tricot-dashboard tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Advanced settings Tricot', 'tricot'); ?></h1>
                <div class="right">
                    <input type="submit" name="tricot_advanced_settings_submit" class="tricot-button primary"
                           value="<?php esc_html_e('Save settings', 'tricot'); ?>">
                </div>
            </div>
            <?php
            if ($has_updated && isset($notice)) {
                ?>
                <div class="notice notice-<?php echo $has_updated ? "success" : "danger" ?>">
                    <?php echo esc_html($notice); ?>
                </div>
                <?php
            }
            ?>

            <div class="tricot-settings-box">
                <?php wp_nonce_field('tricot_advanced_settings_nonce', 'tricot_advanced_settings_nonce'); ?>

                <h2 class="tricot-section-title"><?php esc_html_e('URLs and Languages', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Language prefix', 'tricot'); ?></th>
                        <td>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox"
                                           name="force_default_lang_prefix"
                                           value="1"
                                            <?php checked(isset($force_default_lang_prefix) ? $force_default_lang_prefix : false); ?> >
                                    <span class="slider round"></span>
                                </label>
                                <div class="text">  <?php esc_html_e('Force language prefix even for default language', 'tricot'); ?>
                                    <p class="description"><?php esc_html_e('Enables automatic redirection to URLs with language prefixes, even for the default language (e.g. /fr/page instead of /page).', 'tricot'); ?></p>

                                </div>
                            </div>

                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Hidden languages by default', 'tricot'); ?></th>
                        <td>
                            <p class="description" style="margin-bottom: 10px;">
                                <?php esc_html_e('Selected languages will be hidden by default on all new pages. You can override this per page in the Tricot meta box.', 'tricot'); ?>
                            </p>
                            <?php
                            $hidden_by_default = get_option('tricot_hidden_by_default_languages', array());
                            if (!is_array($hidden_by_default)) { $hidden_by_default = array(); }
                            $all_langs = $tricot->langues_actives();
                            unset($all_langs[$tricot->default_language]);
                            foreach ($all_langs as $lcode => $ldata) { ?>
                                <label style="display: flex; align-items: center; gap: 6px; margin-bottom: 6px;">
                                    <input type="checkbox"
                                           name="hidden_by_default_languages[]"
                                           value="<?php echo esc_attr($lcode); ?>"
                                           <?php checked(in_array($lcode, $hidden_by_default, true)); ?> />
                                    <?php echo esc_html($ldata['native_name']); ?>
                                </label>
                            <?php } ?>
                        </td>
                    </tr>
                </table>

                <div style="height: 20px"></div>
                <h2 class="tricot-section-title"><?php esc_html_e('Non-Translation', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Untranslatable content', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('To prevent translation of a specific element, use the following shortcode:', 'tricot'); ?>
                                <code>[tricot_notranslate]Votre contenu qui ne doit pas être
                                    traduit[/tricot_notranslate]</code>
                            </p>
                            <p>
                                <?php esc_html_e('You can also add the CSS class "notranslate" to any HTML element:', 'tricot'); ?>
                                <code>&lt;div class="notranslate"&gt;Contenu à ne pas traduire&lt;/div&gt;</code>
                            </p>
                            <p class="description">
                                <?php esc_html_e('The shortcode can be used with the following attributes:', 'tricot'); ?>
                            <ul>
                                <li><code>type</code>
                                    : <?php esc_html_e('HTML element to be used (div, span, p). Default: div', 'tricot'); ?>
                                </li>
                                <li><code>class</code> : <?php esc_html_e('additional CSS classes', 'tricot'); ?></li>
                                <li><code>style</code> : <?php esc_html_e('inline CSS styles', 'tricot'); ?></li>
                            </ul>
                            <?php esc_html_e('Example:', 'tricot'); ?> <code>[tricot_notranslate type="span"
                                class="highlight"
                                style="color:red;"]Texte en rouge non traduisible[/tricot_notranslate]</code>
                            </p>
                        </td>
                    </tr>
                </table>

                <div style="height: 20px"></div>
                <h2 class="tricot-section-title"><?php esc_html_e('Unified HTML translation', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('When to use it', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('Use this mode when a title or content block contains HTML formatting such as <br>, <span>, <strong> or similar tags and must be translated as a single string.', 'tricot'); ?>
                            </p>
                            <p class="description">
                                <?php esc_html_e('Typical case: a heading split visually with several <br> tags should stay as one translation entry in Tricot.', 'tricot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('HTML classes', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('Add one of these classes to the wrapper element to force Tricot to translate the full inner HTML as one string:', 'tricot'); ?>
                            </p>
                            <code>&lt;h2 class="tricot-translate-html"&gt;Line 1&lt;br&gt;Line 2&lt;/h2&gt;</code>
                            <p class="description">
                                <code>tricot-translate-html</code>, <code>tricot-unified-string</code>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PHP helper', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('In templates or custom code, use the helper below to wrap a field or generated content automatically:', 'tricot'); ?>
                            </p>
<pre class="tricot-code-example"><code>&lt;?php echo tricot_wrap_unified_html(get_field('hero_title')); ?&gt;</code></pre>
                            <p class="description">
                                <?php esc_html_e('The helper adds the required classes and the data attribute for unified translation.', 'tricot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Frontend shortcode', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('In the WordPress editor, use this shortcode to keep a formatted block as one translation string:', 'tricot'); ?>
                            </p>
<pre class="tricot-code-example"><code>[tricot_unified_html type="div" class="hero-title"]Line 1&lt;br&gt;Line 2[/tricot_unified_html]</code></pre>
                            <?php
                            // NOTE INTERNE (pas affichée) : le shortcode historique
                            // [tricot_atomic_html] reste supporté dans le code
                            // (cf. `Tricot_DOM::unified_html_shortcode` hooké sur
                            // les deux tags) pour ne pas casser les sites qui
                            // l'utilisent déjà. On n'en parle plus dans la doc
                            // admin pour ne pas brouiller le message — un seul
                            // shortcode recommandé : `tricot_unified_html`.
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('ACF integration', 'tricot'); ?></th>
                        <td>
                            <?php if ($tricot->tierce->acf) { ?>
                                <p>
                                    <?php esc_html_e('If ACF is active, text, textarea and WYSIWYG fields now include a setting named "Tricot: Unified translation". Enable it on the fields that should remain a single translation string.', 'tricot'); ?>
                                </p>
                                <p class="description">
                                    <?php esc_html_e('You can also choose the wrapper tag automatically or force span/div depending on the field output.', 'tricot'); ?>
                                </p>
                            <?php } else { ?>
                                <p>
                                    <?php esc_html_e('ACF is not currently detected. The unified HTML feature still works with CSS classes or the PHP helper.', 'tricot'); ?>
                                </p>
                            <?php } ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Validation table', 'tricot'); ?></th>
                        <td>
                            <p>
                                <?php esc_html_e('Unified HTML strings appear with the type "Unified HTML" in the validation table and keep their HTML when edited manually.', 'tricot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <div style="height: 20px"></div>
                <h2 class="tricot-section-title"><?php esc_html_e('Site indexing', 'tricot'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"> <?php esc_html_e('Delay between pages', 'tricot'); ?></th>
                        <td>

                            <input type="number" id="crawl-delay" name="crawl-delay"
                                   value="<?php echo esc_attr($crawl_delay) ?>"
                                   min="500" max="10000" step="100"> (ms)
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Detection cron frequency', 'tricot'); ?></th>
                        <td>
                            <?php
                            $cron_options = array(
                                'disabled'             => __('Disabled (no scheduled detection)', 'tricot'),
                                'tricot_every_30_min'  => __('Every 30 minutes', 'tricot'),
                                'hourly'               => __('Every hour', 'tricot'),
                                'tricot_every_6_hours' => __('Every 6 hours', 'tricot'),
                                'twicedaily'           => __('Every 12 hours', 'tricot'),
                                'daily'                => __('Once a day', 'tricot'),
                            );
                            ?>
                            <select name="detection_cron_interval">
                                <?php foreach ($cron_options as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"
                                            <?php selected($detection_cron_interval, $value); ?>>
                                        <?php echo esc_html($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <label style="margin-left: 12px;">
                                <?php esc_html_e('Starting at:', 'tricot'); ?>
                                <select name="detection_cron_hour" style="margin-left: 4px;">
                                    <?php for ($h = 0; $h < 24; $h++) : ?>
                                        <option value="<?php echo esc_attr((string) $h); ?>"
                                                <?php selected($detection_cron_hour, $h); ?>>
                                            <?php echo esc_html(sprintf('%02d:00', $h)); ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </label>

                            <p class="description">
                                <?php esc_html_e('Controls how often Tricot automatically scans your site for new content to translate. The "Starting at" hour anchors the schedule to your site timezone — most useful for daily, 12-hour and 6-hour intervals where you want the scan to run during low-traffic hours (e.g. 02:00 overnight). Shorter intervals still align their first tick on that hour.', 'tricot'); ?>
                            </p>
                            <?php if ($detection_cron_interval !== 'disabled' && $detection_cron_next) : ?>
                                <p class="description" style="color: #2563eb;">
                                    <?php
                                    printf(
                                        /* translators: %s: next cron run date/time */
                                        esc_html__('Next scheduled detection: %s', 'tricot'),
                                        esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $detection_cron_next))
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Translation capture', 'tricot'); ?></th>
                        <td>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="radio"
                                           name="transtation_capture"
                                           value="0" <?php disabled(version_compare($GLOBALS['wp_version'], '6.9', '<')); ?>
                                            <?php checked(!$transtation_capture); ?> >
                                    <span class="slider round"></span>
                                </label>
                                <div class="text"><?php esc_html_e('Classic mode', 'tricot'); ?></div>
                            </div>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="radio"
                                           name="transtation_capture"
                                           value="1" <?php disabled(version_compare($GLOBALS['wp_version'], '6.9', '<')); ?>
                                            <?php checked($transtation_capture); ?> >
                                    <span class="slider round"></span>
                                </label>
                                <div class="text"><?php esc_html_e('Modern mode', 'tricot'); ?></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Group formatted sentences', 'tricot'); ?></th>
                        <td>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox"
                                           name="group_formatted_sentences"
                                           value="1"
                                           <?php checked($group_formatted_sentences, true); ?>>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <p class="description">
                                <?php esc_html_e('When a sentence contains words with inline formatting (colored span, bold segment, etc.), Tricot sends the full sentence to the translator as one string to keep its meaning intact. Disable this if your theme produces many structural blocks (price widgets, counters, stat boxes) where grouping causes the translator to reorder tokens or alter numbers.', 'tricot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                <div style="height: 20px"></div>

                <h2 class="tricot-section-title"><?php esc_html_e('Translation memory', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Minimum similarity threshold', 'tricot'); ?></th>
                        <td>
                            <div class="option-group">
                                <input type="number" name="tm_threshold"
                                       value="<?php echo esc_attr($tm_threshold); ?>"
                                       min="50" max="100" step="5"
                                       <?php disabled(!$can_tm); ?>
                                       style="width: 80px;"> %
                                <p class="description">
                                    <?php esc_html_e('When a source string changes, Tricot detects similar previously validated translations above this threshold. Default: 75%.', 'tricot'); ?>
                                </p>
                                <?php if (!$can_tm) { ?>
                                    <p class="description" style="color: #d97706;">
                                        <span class="dashicons dashicons-lock" style="font-size: 14px; vertical-align: text-bottom;"></span>
                                        <?php esc_html_e('Translation memory is available with the Premium plan.', 'tricot'); ?>
                                    </p>
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                </table>

                <?php if ($acf_active) : ?>
                <div style="height: 20px"></div>

                <h2 class="tricot-section-title"><?php esc_html_e('ACF integration', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Translate ACF fields used outside HTML rendering', 'tricot'); ?></th>
                        <td>
                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox"
                                           name="tricot_acf_load_value_enabled"
                                           value="1"
                                           <?php checked($acf_load_value_enabled, true); ?>>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <p class="description">
                                <?php esc_html_e('Enable only if your theme or a client application (REST API, mobile app, JavaScript builder) reads ACF fields outside standard HTML rendering. Includes Options Pages, fields passed to JavaScript via wp_localize_script, and data exposed in the REST API. For classic PHP themes that display fields via the_field() / get_field(), leave this off — Tricot already catches them through the DOM scan, and enabling this mode consumes credits twice on the same strings.', 'tricot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                <?php endif; ?>

                <div style="height: 20px"></div>

                <h2 class="tricot-section-title"><?php esc_html_e('Debugging', 'tricot'); ?></h2>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Debugging level', 'tricot'); ?></th>
                        <td>
                            <select name="debug_level">
                                <option value="none" <?php selected($debug_level, 'none'); ?>><?php esc_html_e('None (recommended for production)', 'tricot'); ?></option>
                                <option value="error" <?php selected($debug_level, 'error'); ?>><?php esc_html_e('Error only', 'tricot'); ?></option>
                                <option value="debug" <?php selected($debug_level, 'debug'); ?>><?php esc_html_e('All (full debug)', 'tricot'); ?></option>
                                <option value="show_debug" <?php selected($debug_level, 'show_debug'); ?>><?php esc_html_e('Show debug on translated pages', 'tricot'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Defines the level of log detail. Logs are stored in the upload directory /tricot/debug.log file.', 'tricot'); ?></p>
                        </td>
                    </tr>
                </table>


            </div>
        </div>
        <p class="submit">
            <input type="submit" name="tricot_advanced_settings_submit" class="tricot-button primary"
                   value="<?php esc_html_e('Save settings', 'tricot'); ?>">
        </p>
    </form>

    <?php
    // ------------------------------------------------------------------
    // Outil de maintenance : nettoyage des placeholders glossaire coincés.
    // Formulaire séparé du form principal des settings.
    // ------------------------------------------------------------------
    if ($placeholders_notice !== null) {
        if ($placeholders_notice['state'] === 'cleaned') {
            echo '<div class="notice notice-success is-dismissible" style="margin:16px 20px 0 2px;border-radius:8px;"><p style="padding:4px 0;">';
            printf(
                esc_html__('Cleaned %1$d translation(s) locally and %2$d in the Tricot app cache. Stuck glossary placeholders are gone on both sides.', 'tricot'),
                (int) $placeholders_notice['cleaned'],
                (int) $placeholders_notice['app']
            );
            echo ' ';
            if ($placeholders_notice['api']) {
                esc_html_e('Rows were re-queued for auto-translation — clear your page cache if the old value still appears on the front-end.', 'tricot');
            } else {
                esc_html_e('Auto-translation is disabled on this license, so rows are now empty. Enable auto-translation or run a manual detection to repopulate them.', 'tricot');
            }
            echo '</p></div>';
        } else {
            echo '<div class="notice notice-warning is-dismissible" style="margin:16px 20px 0 2px;border-radius:8px;"><p style="padding:4px 0;">';
            esc_html_e('No stuck placeholders were found in the translations table. If you still see a token like TRICOTGLOSSARYTOKEN1TRICOT on the front-end, it is almost certainly served from a page cache (WP Rocket, W3 Total Cache, LiteSpeed, Cloudflare…). Clear the cache and reload the page.', 'tricot');
            echo '</p></div>';
        }
    }
    ?>
    <div class="tricot-dashboard tricot-wrap">
        <div class="tricot-settings-box">
            <h2 class="tricot-section-title"><?php esc_html_e('Maintenance', 'tricot'); ?></h2>
            <p class="description" style="margin-top:8px;">
                <?php esc_html_e('Outils d\'urgence. À n\'utiliser que si vous constatez un problème spécifique décrit ci-dessous.', 'tricot'); ?>
            </p>

            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e('Clean stuck glossary placeholders', 'tricot'); ?></th>
                    <td>
                        <form method="post" action="" onsubmit="return confirm('<?php echo esc_js(__('Clear stuck glossary placeholders and queue these translations for re-translation?', 'tricot')); ?>');" style="display:inline-block;">
                            <?php wp_nonce_field('tricot_clean_placeholders_nonce', 'tricot_clean_placeholders_nonce'); ?>
                            <button type="submit" name="tricot_clean_placeholders_submit" class="tricot-button secondary">
                                <?php esc_html_e('Clean stuck placeholders', 'tricot'); ?>
                            </button>
                        </form>
                        <p class="description">
                            <?php esc_html_e('Remove leaked glossary placeholders (e.g. TRICOTGLOSSARYTOKEN1TRICOT, XZQTGM0001QZX) from existing translations both locally and in the Tricot app cache, then queue the cleared rows for re-translation. Safe to run multiple times — no-op if nothing is stuck.', 'tricot'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>
    </div>
    <?php
}
