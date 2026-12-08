<?php
if (!defined('ABSPATH')) exit;

/** Save Currencies (admin-post) */
add_action('admin_post_ezm_save_currencies', function () {
    // Capability + nonce
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('Forbidden', 'Forbidden', ['response' => 403]);
    }
    check_admin_referer('ezm_save_currencies');

    // Read + sanitize
    $curr = isset($_POST['mimamenu_active_currencies']) && is_array($_POST['mimamenu_active_currencies'])
        ? array_map('sanitize_text_field', wp_unslash($_POST['mimamenu_active_currencies']))
        : [];

    // Whitelist 3-letter ISO
    $curr = array_values(array_filter($curr, function ($c) {
        return (bool) preg_match('/^[A-Z]{3}$/', $c);
    }));

    // Unique + fallback
    $curr = array_values(array_unique($curr));
    if (empty($curr)) $curr = ['USD'];

    update_option('mimamenu_active_currencies', $curr, false);

    // Redirect (no output before this)
    $redirect_args = isset($_POST['mimamenu_redirect_to_profile'])
        ? ['page' => 'mimamenu_restaurant_profile', 'tab' => 'currency', 'msg' => 'saved']
        : ['page' => 'mimamenu_settings', 'tab' => 'hours', 'msg' => 'saved'];

    $url = add_query_arg($redirect_args, admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
});

/** Save Languages (admin-post) */
add_action('admin_post_ezm_save_languages', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('Forbidden', 'Forbidden', ['response' => 403]);
    }
    check_admin_referer('ezm_save_languages');

    $langs = isset($_POST['mimamenu_active_languages']) && is_array($_POST['mimamenu_active_languages'])
        ? array_map('sanitize_text_field', wp_unslash($_POST['mimamenu_active_languages']))
        : [];

    // Whitelist: en or fa_IR
    $langs = array_values(array_filter($langs, function ($c) {
        return (bool) preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $c);
    }));

    $langs = array_values(array_unique($langs));
    if (empty($langs)) $langs = ['en'];

    update_option('mimamenu_active_languages', $langs, false);

    $url = add_query_arg(['page' => 'mimamenu_languages', 'msg' => 'saved'], admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
});

/** Save Reception Display (admin-post) */
add_action('admin_post_ezm_ss_save', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('Forbidden', 'Forbidden', ['response' => 403]);
    }
    check_admin_referer('ezm_ss_save');

    // Current (to preserve when disabling)
    $cur = wp_parse_args(get_option('mimamenu_screensaver', []), [
        'enabled'       => 0,
        'idle_seconds'  => 120,
        'slide_seconds' => 6,
        'cta_text'      => 'View menu',
        'cta_target'    => '#menuTop',
        'titles'        => [],
        'subs'          => [],
        'media'         => [],
        'titles_customized' => 0,
        'subs_customized'   => 0,
        'cta_customized'    => 0,
    ]);

    $enabled_in_post = isset($_POST['ezm_ss_enabled']);

    // If disabled → flip only enabled=0
    if (!$enabled_in_post) {
        $cur['enabled'] = 0;
        update_option('mimamenu_screensaver', $cur, false);
        update_option('mimamenu_reception_display_version', str_replace('.', '', (string) microtime(true)), false);

        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'saved'], admin_url('admin.php')));
        exit;
    }

    // Normalize inputs (unslash)
    $raw_titles = isset($_POST['ezm_ss_titles']) ? sanitize_textarea_field(wp_unslash($_POST['ezm_ss_titles'])) : '';
    $raw_subs   = isset($_POST['ezm_ss_subs']) ? sanitize_textarea_field(wp_unslash($_POST['ezm_ss_subs'])) : '';

    // One-per-line lists
    $titles = array_values(array_filter(array_map('sanitize_text_field', array_map('trim', preg_split("/\r\n|\r|\n/", $raw_titles)))));
    $subs   = array_values(array_filter(array_map('sanitize_text_field', array_map('trim', preg_split("/\r\n|\r|\n/", $raw_subs)))));

    // Numbers
    $idle = isset($_POST['ezm_ss_idle_seconds']) ? absint($_POST['ezm_ss_idle_seconds']) : 120;
    if ($idle < 120) {
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'error'], admin_url('admin.php')));
        exit;
    }

    $slide = isset($_POST['ezm_ss_slide_seconds']) ? (float) $_POST['ezm_ss_slide_seconds'] : 6;
    $slide = max(3, $slide);

    // Strings
    $cta_text   = isset($_POST['ezm_ss_cta_text'])   ? sanitize_text_field(wp_unslash($_POST['ezm_ss_cta_text']))   : '';
    $cta_target = isset($_POST['ezm_ss_cta_target']) ? sanitize_text_field(wp_unslash($_POST['ezm_ss_cta_target'])) : '#menuTop';

    // Build option
    $opt = $cur;
    $opt['enabled']       = 1;
    $opt['idle_seconds']  = $idle;
    $opt['slide_seconds'] = $slide;
    $opt['cta_text']      = $cta_text;
    $opt['cta_target']    = $cta_target;
    $opt['titles']        = $titles;
    $opt['subs']          = $subs;
    $opt['titles_customized'] = 1;
    $opt['subs_customized']   = 1;
    $opt['cta_customized']    = 1;

    // Media arrays (aligned)
    $opt['media'] = [];
    $ids   = isset($_POST['ezm_ss_media_id'])   && is_array($_POST['ezm_ss_media_id'])   ? array_map('absint', wp_unslash($_POST['ezm_ss_media_id']))   : [];
    $urls  = isset($_POST['ezm_ss_media_url'])  && is_array($_POST['ezm_ss_media_url'])  ? array_map('esc_url_raw', wp_unslash($_POST['ezm_ss_media_url']))  : [];
    $types = isset($_POST['ezm_ss_media_type']) && is_array($_POST['ezm_ss_media_type']) ? array_map('sanitize_text_field', wp_unslash($_POST['ezm_ss_media_type'])) : [];

    $n = max(count($ids), count($urls), count($types));
    for ($i = 0; $i < $n; $i++) {
        $id   = $ids[$i]  ?? 0;
        $url  = $urls[$i] ?? '';
        $type = (isset($types[$i]) && in_array($types[$i], ['image', 'video'], true)) ? $types[$i] : '';
        if ($url && $type) {
            $opt['media'][] = ['id' => $id, 'url' => $url, 'type' => $type];
        }
    }

    update_option('mimamenu_screensaver', $opt, false);
    update_option('mimamenu_reception_display_version', str_replace('.', '', (string) microtime(true)), false);

    wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'saved'], admin_url('admin.php')));
    exit;
});


/** Save Timezone + Working Hours (admin-post) */
add_action('admin_post_ezm_save_time_hours', function () {
    if (!mimamenu_user_can_manage_plugin()) {
        wp_die('Forbidden', 'Forbidden', ['response' => 403]);
    }
    check_admin_referer('ezm_save_time_hours');

    $has_tz = isset($_POST['mimamenu_timezone']);
    $tz = $has_tz ? sanitize_text_field(wp_unslash($_POST['mimamenu_timezone'])) : '';
    $auto = isset($_POST['mimamenu_auto_open_close']) ? 1 : 0;

    // Global preparation time (minutes) used for moving scheduled orders into Needs Action.
    $prep_minutes_raw = isset($_POST['mimamenu_prep_time_minutes']) ? sanitize_text_field(wp_unslash($_POST['mimamenu_prep_time_minutes'])) : '';
    $prep_minutes = is_numeric($prep_minutes_raw) ? (int) $prep_minutes_raw : 0;
    if ($prep_minutes < 0) {
        $prep_minutes = 0;
    }
    if ($prep_minutes > 1440) {
        $prep_minutes = 1440;
    }
    update_option('mimamenu_preparation_time_minutes', $prep_minutes, false);

    if ($has_tz && $tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) {
        $tz = '';
    }

    $hours_raw = isset($_POST['hours']) && is_array($_POST['hours']) ? map_deep(wp_unslash($_POST['hours']), 'sanitize_text_field') : [];
    $hours_raw = is_array($hours_raw) ? $hours_raw : [];

    if (class_exists('MimaMenu_Working_Hours')) {
        $hours_norm = MimaMenu_Working_Hours::normalize_hours($hours_raw);
        update_option(MimaMenu_Working_Hours::OPT_HOURS, $hours_norm, false);
        if ($has_tz) {
            update_option(MimaMenu_Working_Hours::OPT_TZ, $tz, false);
        }
        update_option(MimaMenu_Working_Hours::OPT_AUTO, $auto, false);
    } else {
        update_option('mimamenu_working_hours', $hours_raw, false);
        if ($has_tz) {
            update_option('mimamenu_timezone', $tz, false);
        }
        update_option('mimamenu_auto_open_close', $auto, false);
    }

    $url = add_query_arg(
        ['page' => 'mimamenu_settings', 'tab' => 'hours', 'msg' => 'saved'],
        admin_url('admin.php')
    );
    wp_safe_redirect($url);
    exit;
});
