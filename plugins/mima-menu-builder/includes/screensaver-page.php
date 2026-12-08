<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/**
 * MimaMenu – Reception Display admin page
 * - No WP admin_notices; uses redirect with ?msg=saved / ?msg=error
 * - Safe sanitize & defaults; preserves data when disabled
 */

/* ============== SAVE (no output before this) ============== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action']) && $_POST['action'] === 'ezm_ss_save')) {
    if ( ! mimamenu_user_can_manage_plugin() ) wp_die( esc_html__( 'You are not allowed to do this.', 'mima-menu-builder' ) );
    check_admin_referer('ezm_ss_save');

    // current option (preserve when disabling)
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

    if (!$enabled_in_post) {
        // Only flip enabled=0; keep everything else as-is
        $cur['enabled'] = 0;
        update_option('mimamenu_screensaver', $cur, false);
        update_option('mimamenu_reception_display_version', str_replace('.', '', (string) microtime(true)), false);

        // redirect -> Snackbar "Saved."
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'saved'], admin_url('admin.php')));
        exit;
    }

    // Validate & collect inputs when enabled
    $raw_titles = (string) ($_POST['ezm_ss_titles'] ?? '');
    $raw_subs   = (string) ($_POST['ezm_ss_subs'] ?? '');

    // one-per-line → trim → sanitize → remove empties
    $titles = array_values(array_filter(array_map('sanitize_text_field', array_map('trim', preg_split("/\r\n|\r|\n/", $raw_titles)))));
    $subs   = array_values(array_filter(array_map('sanitize_text_field', array_map('trim', preg_split("/\r\n|\r|\n/", $raw_subs)))));

    $idle = absint($_POST['ezm_ss_idle_seconds'] ?? 120);
    if ($idle < 120) {
        // invalid → redirect with error (Snackbar will show)
        wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'error'], admin_url('admin.php')));
        exit;
    }

    $opt = $cur; // start from current
    $opt['enabled']       = 1;
    $opt['idle_seconds']  = $idle;
    $opt['slide_seconds'] = max(3, (float) ($_POST['ezm_ss_slide_seconds'] ?? 6));
    $opt['cta_text']      = sanitize_text_field($_POST['ezm_ss_cta_text'] ?? '');
    $opt['cta_target']    = sanitize_text_field($_POST['ezm_ss_cta_target'] ?? '#menuTop');
    $opt['titles']        = $titles;
    $opt['subs']          = $subs;
    $opt['titles_customized'] = 1;
    $opt['subs_customized']   = 1;
    $opt['cta_customized']    = 1;

    // Media list (id/url/type arrays aligned)
    $opt['media'] = [];
    $ids   = (array) ($_POST['ezm_ss_media_id'] ?? []);
    $urls  = (array) ($_POST['ezm_ss_media_url'] ?? []);
    $types = (array) ($_POST['ezm_ss_media_type'] ?? []);
    $count = max(count($ids), count($urls), count($types));

    for ($i = 0; $i < $count; $i++) {
        $id = isset($ids[$i]) ? absint($ids[$i]) : 0;
        $url = isset($urls[$i]) ? esc_url_raw($urls[$i]) : '';
        $type = isset($types[$i]) && in_array($types[$i], ['image', 'video'], true) ? $types[$i] : '';
        if ($url && $type) {
            $opt['media'][] = ['id' => $id, 'url' => $url, 'type' => $type];
        }
    }

    update_option('mimamenu_screensaver', $opt, false);
    update_option('mimamenu_reception_display_version', str_replace('.', '', (string) microtime(true)), false);

    // redirect -> Snackbar "Saved."
    wp_safe_redirect(add_query_arg(['page' => 'mimamenu_screensaver', 'msg' => 'saved'], admin_url('admin.php')));
    exit;
}

/* ============== LOAD ============== */
$raw_screensaver_option = get_option('mimamenu_screensaver', false);
$has_screensaver_option = is_array($raw_screensaver_option);
$o = wp_parse_args($has_screensaver_option ? $raw_screensaver_option : [], [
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

// Use neutral defaults only for a brand-new setup or for old plugin-specific text
// that was never customized. If the user types Persian Taste or clears the text
// and saves, keep exactly what they saved.
$ezm_titles_were_customized = !empty($o['titles_customized']);
if (!$has_screensaver_option || (!$ezm_titles_were_customized && (((array) $o['titles'] === ['Persian Taste']) || ((array) $o['titles'] === ['Authentic Persian Taste'])))) {
    $o['titles'] = ['Freshly Made Favorites'];
}
if (!$has_screensaver_option) {
    $o['subs'] = ['Made fresh • Served warm'];
}

$ezm_rd_cache_version = (string) get_option('mimamenu_reception_display_version', '1');

$is_enabled = !empty($o['enabled']);
$dim_class  = $is_enabled ? '' : 'ss-dim';
$fieldset_disabled_attr = $is_enabled ? '' : 'disabled';

?>
<div class="wrap ezm-admin ezm-ss-admin">
  <div class="ezm-ss-page-head">
    <div class="ezm-ss-title-block">
      <h1 class="mimamenu-page-title"><?php esc_html_e('Reception Display', 'mima-menu-builder'); ?></h1>
      <p class="description"><?php esc_html_e('Create a beautiful tablet display for your reception area with food slides, titles, and call-to-action text.', 'mima-menu-builder'); ?></p>
    </div>
    <div class="ezm-ss-head-actions">
      <label class="ezm-ss-toggle-card" for="ezm-ss-enabled">
        <span class="em-switch">
          <input type="checkbox" id="ezm-ss-enabled" name="ezm_ss_enabled" form="ezm-ss-form" <?php checked($is_enabled, 1); ?> />
          <span class="em-slider"></span>
        </span>
        <span>
          <strong><?php esc_html_e('Active on menu pages', 'mima-menu-builder'); ?></strong>
          <small><?php esc_html_e('Tablet display stays off when disabled.', 'mima-menu-builder'); ?></small>
        </span>
      </label>
    </div>
  </div>

  <form id="ezm-ss-form" method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
  <?php wp_nonce_field('ezm_ss_save'); ?>
  <input type="hidden" name="action" value="ezm_ss_save">

    <div class="em-grid ezm-ss-main-grid">
      <!-- Left column -->
      <div class="em-col">
        <div class="em-card ezm-ss-media-card <?php echo esc_attr($dim_class); ?>">
          <div class="em-card-title em-space-between">
            <span><?php esc_html_e('Media', 'mima-menu-builder'); ?></span>
            <div class="ezm-ss-media-actions">
              <button type="button" class="button ezm-ss-clear-all" id="ezm-ss-clear-all" <?php echo $is_enabled ? '' : 'disabled'; ?>><?php esc_html_e('Clear all', 'mima-menu-builder'); ?></button>
              <button type="button" class="button button-primary" id="ezm-ss-add" <?php echo $is_enabled ? '' : 'disabled'; ?>><?php esc_html_e('Add media', 'mima-menu-builder'); ?></button>
            </div>
          </div>
          <fieldset <?php echo esc_attr($fieldset_disabled_attr); ?>>
            <div class="em-desc ezm-ss-card-desc"><?php esc_html_e('Add images or videos for the tablet slideshow. Drag media cards to reorder them.', 'mima-menu-builder'); ?></div>
            <div class="ezm-ss-media-shell <?php echo empty($o['media']) ? 'is-empty' : ''; ?>" id="ezm-ss-media-shell">
              <div class="ezm-ss-empty-state" id="ezm-ss-empty-state">
                <div class="ezm-ss-empty-icon" aria-hidden="true">▧</div>
                <strong><?php esc_html_e('No media added yet', 'mima-menu-builder'); ?></strong>
                <span><?php esc_html_e('Add your own photos or videos. These samples are only here to show how the display will look.', 'mima-menu-builder'); ?></span>
                <div class="ezm-ss-sample-strip" aria-hidden="true">
                  <div class="ezm-ss-sample-card sample-one"><em><?php esc_html_e('Sample', 'mima-menu-builder'); ?></em></div>
                  <div class="ezm-ss-sample-card sample-two"><em><?php esc_html_e('Sample', 'mima-menu-builder'); ?></em></div>
                  <div class="ezm-ss-sample-card sample-three"><em><?php esc_html_e('Sample', 'mima-menu-builder'); ?></em></div>
                </div>
                <button type="button" class="button button-primary ezm-ss-empty-add" <?php echo $is_enabled ? '' : 'disabled'; ?>><?php esc_html_e('Add media', 'mima-menu-builder'); ?></button>
              </div>
              <div id="ezm-ss-media-list">
                <?php foreach ((array) $o['media'] as $m): ?>
                  <div class="ezm-ss-item">
                    <input type="hidden" name="ezm_ss_media_id[]" value="<?php echo esc_attr($m['id']); ?>">
                    <input type="hidden" name="ezm_ss_media_url[]" value="<?php echo esc_url($m['url']); ?>">
                    <input type="hidden" name="ezm_ss_media_type[]" value="<?php echo esc_attr($m['type']); ?>">
                    <button type="button" class="ezm-ss-remove" aria-label="<?php esc_attr_e('Remove media', 'mima-menu-builder'); ?>">×</button>
                    <div class="thumb">
                      <?php if ($m['type'] === 'image'): ?>
                        <img src="<?php echo esc_url(function_exists('mimamenu_versioned_media_url') ? mimamenu_versioned_media_url($m['url'], $ezm_rd_cache_version) : add_query_arg('ezm_v', rawurlencode($ezm_rd_cache_version), $m['url'])); ?>" alt="">
                      <?php else: ?>
                        <video src="<?php echo esc_url(function_exists('mimamenu_versioned_media_url') ? mimamenu_versioned_media_url($m['url'], $ezm_rd_cache_version) : add_query_arg('ezm_v', rawurlencode($ezm_rd_cache_version), $m['url'])); ?>" muted playsinline></video>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </fieldset>
        </div>

        <div class="em-card ezm-ss-general-card <?php echo esc_attr($dim_class); ?>">
          <div class="em-card-title"><?php esc_html_e('General', 'mima-menu-builder'); ?></div>
          <fieldset id="ezm-ss-fieldset"<?php echo !empty($fieldset_disabled_attr) ? ' disabled="disabled"' : ''; ?>>
            <div class="em-grid two">
              <div class="em-field">
                <label for="ezm-ss-idle"><?php esc_html_e('Idle delay (seconds)', 'mima-menu-builder'); ?></label>
                <input id="ezm-ss-idle" type="number" name="ezm_ss_idle_seconds" min="120" step="1" value="<?php echo esc_attr($o['idle_seconds']); ?>" />
                <div class="em-desc"><?php esc_html_e('Minimum 120 seconds (2 minutes).', 'mima-menu-builder'); ?></div>
              </div>
              <div class="em-field">
                <label for="ezm-ss-slide"><?php esc_html_e('Slide duration (seconds)', 'mima-menu-builder'); ?></label>
                <input id="ezm-ss-slide" type="number" name="ezm_ss_slide_seconds" min="3" step="0.5" value="<?php echo esc_attr($o['slide_seconds']); ?>" />
              </div>
            </div>

            <div class="em-field">
              <label for="ezm-ss-titles"><?php esc_html_e('Titles (one per line)', 'mima-menu-builder'); ?></label>
              <textarea id="ezm-ss-titles" name="ezm_ss_titles" rows="4"><?php echo esc_textarea(implode("\n", (array) $o['titles'])); ?></textarea>
              <div class="em-desc"><?php esc_html_e('Each line can rotate in the display.', 'mima-menu-builder'); ?></div>
            </div>

            <div class="em-field">
              <label for="ezm-ss-subs"><?php esc_html_e('Subtitles (one per line)', 'mima-menu-builder'); ?></label>
              <textarea id="ezm-ss-subs" name="ezm_ss_subs" rows="4"><?php echo esc_textarea(implode("\n", (array) $o['subs'])); ?></textarea>
            </div>

            <div class="em-grid two">
              <div class="em-field">
                <label for="ezm-ss-cta-text"><?php esc_html_e('CTA text', 'mima-menu-builder'); ?></label>
                <input id="ezm-ss-cta-text" type="text" name="ezm_ss_cta_text" value="<?php echo esc_attr($o['cta_text']); ?>" />
              </div>
              <div class="em-field">
                <label for="ezm-ss-cta-target"><?php esc_html_e('CTA target (selector)', 'mima-menu-builder'); ?></label>
                <input id="ezm-ss-cta-target" type="text" name="ezm_ss_cta_target" value="<?php echo esc_attr($o['cta_target']); ?>" />
                <div class="em-desc">e.g. <code>#menuTop</code></div>
              </div>
            </div>
          </fieldset>
        </div>
      </div>

      <!-- Right column -->
      <div class="em-col ezm-ss-preview-col">
        <div class="em-card ezm-ss-preview-card <?php echo esc_attr($dim_class); ?>">
          <div class="em-card-title em-space-between ezm-preview-card-head">
            <span><?php esc_html_e('Live Tablet Preview', 'mima-menu-builder'); ?></span>
            <button type="submit" form="ezm-ss-form" class="button button-primary ezm-ss-save-preview"><?php esc_html_e('Save Changes', 'mima-menu-builder'); ?></button>
          </div>
          <fieldset <?php echo !empty($fieldset_disabled_attr) ? 'disabled="disabled"' : ''; ?>>
            <p class="em-desc ezm-preview-intro"><?php esc_html_e('Preview updates instantly and plays with the selected slide duration.', 'mima-menu-builder'); ?></p>
            <div class="ezm-tablet-preview" aria-live="polite">
              <div class="ezm-tablet-bezel">
                <div class="ezm-tablet-camera"></div>
                <div class="ezm-tablet-screen">
                  <div class="ezm-tablet-media" id="ezm-preview-media"></div>
                  <div class="ezm-tablet-shade"></div>
                  <div class="ezm-tablet-content">
                    <div class="ezm-tablet-kicker"><?php esc_html_e('Reception Display', 'mima-menu-builder'); ?></div>
                    <div class="ezm-tablet-title" id="ezm-preview-title"></div>
                    <div class="ezm-tablet-sub" id="ezm-preview-sub"></div>
                    <div class="ezm-tablet-cta" id="ezm-preview-cta"></div>
                  </div>
                  <div class="ezm-tablet-dots" id="ezm-preview-dots"></div>
                </div>
              </div>
            </div>
            <div class="ezm-preview-status">
              <span class="ezm-preview-live-dot"></span>
              <span><?php esc_html_e('Live preview', 'mima-menu-builder'); ?></span>
              <span class="ezm-preview-separator">•</span>
              <span><?php esc_html_e('Slide changes every', 'mima-menu-builder'); ?> <strong id="ezm-preview-duration"><?php echo esc_html($o['slide_seconds']); ?></strong>s</span>
            </div>
          </fieldset>
        </div>
      </div>
    </div>
  </form>
</div>
