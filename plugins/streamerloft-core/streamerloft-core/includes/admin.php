<?php
namespace StreamerLoft\Core;
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () { add_menu_page('StreamerLoft', 'StreamerLoft', 'manage_options', 'streamerloft', __NAMESPACE__ . '\admin_page', 'dashicons-video-alt3', 58); });
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_streamerloft') { return; }
    wp_enqueue_media();
    wp_enqueue_style('streamerloft-admin', STREAMERLOFT_CORE_URL . 'assets/admin.css', [], VERSION);
    wp_enqueue_script('streamerloft-admin', STREAMERLOFT_CORE_URL . 'assets/admin.js', ['media-views', 'wp-i18n'], VERSION, true);
    wp_set_script_translations('streamerloft-admin', 'streamerloft-core');
});
function admin_redirect(int $step, string $message = '', bool $error = false): never {
    if ($message) { set_transient('streamerloft_notice_' . get_current_user_id(), ['text' => $message, 'error' => $error], 60); }
    wp_safe_redirect(add_query_arg(['page' => 'streamerloft', 'step' => $step], admin_url('admin.php'))); exit;
}
/** Wizard fields sanitized per type; clean_settings() then validates the merged, step-specific schema. */
function posted_settings(): array {
    // Nonce verified by check_admin_referer() before this is called; every value is sanitized below.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $raw = isset($_POST['config']) && is_array($_POST['config']) ? wp_unslash($_POST['config']) : [];
    $out = [];
    foreach ($raw as $key => $value) {
        $out[$key] = match (true) {
            $key === 'bio' && is_string($value) => sanitize_textarea_field($value),
            // Keep input that esc_url_raw would repair, so clean_settings() rejects it with an error instead of saving a changed link.
            in_array($key, ['community', 'instagram', 'youtube'], true) && is_string($value) => ($url = esc_url_raw(trim($value))) === trim($value) ? $url : sanitize_text_field($value),
            default => map_deep($value, 'sanitize_text_field'),
        };
    }
    return $out;
}
add_action('admin_post_streamerloft_save', function () {
    if (!current_user_can('manage_options')) { wp_die(esc_html__('Administrator access required.', 'streamerloft-core'), '', ['response' => 403]); }
    check_admin_referer('streamerloft_save');
    $step = min(5, max(1, absint($_POST['step'] ?? 1)));
    $draft = (array) get_option('streamerloft_setup_draft', settings());
    $input = posted_settings();
    if ($step === 1) {
        $mode = $input['mode'] ?? '';
        if (!in_array($mode, ['demo', 'real'], true)) { admin_redirect(1, __('Choose a content mode.', 'streamerloft-core'), true); }
        if (($draft['mode'] ?? '') !== $mode) { $draft = $mode === 'demo' ? demo_defaults() : array_replace(defaults(), ['mode' => 'real']); }
    } elseif (in_array($step, [2, 4], true)) {
        $allowed = $step === 2 ? ['platforms','provider', 'name', 'tagline', 'bio', 'accent', 'avatar', 'hero', 'channel', 'community', 'instagram', 'youtube'] : ['collections','schedule_source','schedule_fallback','timezone', 'schedule', 'featured', 'demo_status'];
        if($step===4)$input['schedule_fallback']=!empty($input['schedule_fallback']);
        $candidate = array_replace($draft, array_intersect_key($input, array_flip($allowed)));
        $clean = clean_settings($candidate);
        if (is_wp_error($clean)) {
            // Keep text for correction without ever making invalid data public.
            set_transient('streamerloft_invalid_' . get_current_user_id(), $candidate, 600);
            admin_redirect($step, $clean->get_error_message(), true);
        }
        $draft = $clean;
    } elseif ($step === 5) {
        if (empty($_POST['confirm'])) { admin_redirect(5, __('Confirm that these pages may be published.', 'streamerloft-core'), true); }
        $result = apply_setup($draft, !empty($_POST['homepage']));
        if (is_wp_error($result)) { admin_redirect(5, $result->get_error_message(), true); }
        admin_redirect(5, __('Your creator pages are published. You can continue editing them in Pages.', 'streamerloft-core'));
    }
    update_option('streamerloft_setup_draft', $draft, false);
    if ($step === 4) {
        $result = prepare_pages();
        if (is_wp_error($result)) { admin_redirect(4, $result->get_error_message(), true); }
    }
    admin_redirect(min(5, $step + 1));
});
function input_field(string $key, string $label, array $config, string $type = 'text', string $hint = ''): void {
    $value = is_scalar($config[$key] ?? '') ? (string) ($config[$key] ?? '') : '';
    echo '<label class="sl-field">' . esc_html($label);
    if ($type === 'textarea') { echo '<textarea name="config[' . esc_attr($key) . ']" rows="4">' . esc_textarea($value) . '</textarea>'; }
    else { echo '<input type="' . esc_attr($type) . '" name="config[' . esc_attr($key) . ']" value="' . esc_attr($value) . '">'; }
    if ($hint) { echo '<small>' . esc_html($hint) . '</small>'; }
    echo '</label>';
}
function featured_editor(array $config): void {
    $available = $config['mode'] === 'demo' ? demo_clips() : apply_filters('streamerloft_clips', [], $config);
    $indexed = array_column($available, null, 'id');
    $ordered = [];
    foreach ((array) $config['featured'] as $id) { $ordered[$id] = $indexed[$id] ?? ['id' => $id, 'title' => sprintf(/* translators: %s is a clip id. */__('Saved clip · %s', 'streamerloft-core'), $id)]; }
    foreach ($indexed as $id => $clip) { $ordered[$id] = $clip; }
    ?><div data-sl-featured><input type="hidden" name="config[featured]" value="<?php echo esc_attr(implode(',', (array) $config['featured'])); ?>"><ol class="sl-featured-editor"><?php foreach ($ordered as $clip) { ?><li data-sl-clip-id="<?php echo esc_attr($clip['id']); ?>"><label><input type="checkbox" <?php checked(in_array($clip['id'], $config['featured'], true)); ?>><?php echo esc_html($clip['title']); ?></label><button type="button" class="button" data-sl-up aria-label="<?php echo esc_attr(sprintf(/* translators: %s is a clip title. */__('Move %s up', 'streamerloft-core'), $clip['title'])); ?>">↑</button><button type="button" class="button" data-sl-down aria-label="<?php echo esc_attr(sprintf(/* translators: %s is a clip title. */__('Move %s down', 'streamerloft-core'), $clip['title'])); ?>">↓</button></li><?php } ?></ol><?php if (!$ordered) { ?><p><?php echo esc_html__('No clips available yet. Connect Twitch to choose your clips here.', 'streamerloft-core'); ?></p><?php } ?><p class="description" data-sl-pin-notice><?php echo esc_html__('Choose up to twelve featured clips.', 'streamerloft-core'); ?></p></div><?php
}
function admin_page(): void {
    if (!current_user_can('manage_options')) { return; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation; all writes use nonce-protected admin-post handlers.
    $section = isset($_GET['section']) && is_string($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
    if ($section === 'links' && has_action('streamerloft_links_admin')) { do_action('streamerloft_links_admin'); return; }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard navigation, not a form submission.
    $step = min(5, max(1, absint($_GET['step'] ?? 1)));
    $config = array_replace(defaults(), (array) get_option('streamerloft_setup_draft', settings()));
    $invalid = get_transient('streamerloft_invalid_' . get_current_user_id());
    if ($invalid) { $config = $invalid; delete_transient('streamerloft_invalid_' . get_current_user_id()); }
    $notice = get_transient('streamerloft_notice_' . get_current_user_id());
    delete_transient('streamerloft_notice_' . get_current_user_id());
    ?><div class="wrap sl-admin"><p class="sl-eyebrow"><?php echo esc_html__('STREAMERLOFT · WORDPRESS PILOT', 'streamerloft-core'); ?></p><h1><?php echo esc_html__('Your stream. Your home.', 'streamerloft-core'); ?></h1><p><?php echo esc_html__('Build your creator website, one small step at a time. Changes are applied only when you publish in step 5.', 'streamerloft-core'); ?></p>
    <?php if ($notice) { ?><div class="notice <?php echo $notice['error'] ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html($notice['text']); ?></p></div><?php } ?>
    <nav aria-label="<?php echo esc_attr__('Setup steps', 'streamerloft-core'); ?>" class="sl-steps"><?php foreach ([1 => __('Content mode', 'streamerloft-core'), 2 => __('Your profile', 'streamerloft-core'), 3 => __('Provider connection', 'streamerloft-core'), 4 => __('Clips & schedule', 'streamerloft-core'), 5 => __('Preview & publish', 'streamerloft-core')] as $number => $label) { ?><a <?php if ($step === $number) { echo 'aria-current="step"'; } ?> href="<?php echo esc_url(add_query_arg(['page' => 'streamerloft', 'step' => $number], admin_url('admin.php'))); ?>"><?php echo esc_html($number . '. ' . $label); ?></a><?php } do_action('streamerloft_setup_navigation'); ?></nav>
    <section class="sl-admin-panel">
    <?php if ($step === 3) { ?><h2><?php echo esc_html__('Provider connection', 'streamerloft-core'); ?></h2><?php if ($config['mode'] === 'demo') { ?><p><?php echo esc_html__('Sample mode uses local artwork and fictional data. It makes no Twitch API or player requests.', 'streamerloft-core'); ?></p><?php } else { ?><p><?php echo esc_html__('Channel details are saved separately from API access. Until a successful check, status remains “Status unavailable”.', 'streamerloft-core'); ?></p><?php if (($config['provider'] ?? 'twitch') === 'twitch' && has_action('streamerloft_connection_ui')) { do_action('streamerloft_connection_ui', $config); } else { ?><p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=streamerloft-live-status')); ?>"><?php echo esc_html(sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('Connect the %s API under Live status → Provider connections', 'streamerloft-core'), provider_name($config['provider'] ?? 'twitch'))); ?></a></p><?php } } } ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="streamerloft_save"><input type="hidden" name="step" value="<?php echo esc_attr($step); ?>"><?php wp_nonce_field('streamerloft_save'); ?>
    <?php if ($step === 1) { ?><h2><?php echo esc_html__('Start with a little inspiration. Or make it yours.', 'streamerloft-core'); ?></h2><label class="sl-choice"><input type="radio" name="config[mode]" value="demo" <?php checked($config['mode'] !== 'real'); ?>><strong><?php echo esc_html__('Explore Rynex sample content', 'streamerloft-core'); ?></strong><span><?php echo esc_html__('Local images, four example clips and a fictional schedule. Clearly marked as a demo.', 'streamerloft-core'); ?></span></label><label class="sl-choice"><input type="radio" name="config[mode]" value="real" <?php checked($config['mode'], 'real'); ?>><strong><?php echo esc_html__('Use my own channel', 'streamerloft-core'); ?></strong><span><?php echo esc_html__('Start clean with your profile, your media and your community.', 'streamerloft-core'); ?></span></label><p><?php echo esc_html__('Switching modes resets the setup draft. Your current website changes only after step 5.', 'streamerloft-core'); ?></p>
    <?php } elseif ($step === 2) { ?><h2><?php echo esc_html__('A home that feels like you', 'streamerloft-core'); ?></h2><div class="sl-admin-grid"><?php
        ?><label class="sl-field"><?php echo esc_html__('Main platform', 'streamerloft-core'); ?><select name="config[provider]"><?php foreach(['twitch'=>'Twitch','youtube'=>'YouTube','kick'=>'Kick'] as $provider=>$label){?><option value="<?php echo esc_attr($provider); ?>" <?php selected($config['provider'],$provider); ?>><?php echo esc_html($label); ?></option><?php } ?></select></label><?php input_field('name', __('Creator name', 'streamerloft-core'), $config); input_field('channel', __('Main channel', 'streamerloft-core'), $config, 'text', __('Twitch/Kick: channel name or official URL. YouTube: UC channel ID or youtube.com/channel/UC… URL.', 'streamerloft-core'));
        input_field('tagline', __('Short introduction', 'streamerloft-core'), $config); input_field('accent', __('Accent color', 'streamerloft-core'), $config, 'color');
        input_field('community', __('Community link', 'streamerloft-core'), $config, 'url'); input_field('instagram', __('Instagram link', 'streamerloft-core'), $config, 'url'); input_field('youtube', __('YouTube link', 'streamerloft-core'), $config, 'url');
        foreach(['twitch'=>'Twitch','youtube'=>'YouTube','kick'=>'Kick'] as $provider=>$label){?><label class="sl-field"><?php echo esc_html(sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('Additional %s channel (optional)', 'streamerloft-core'), $label)); ?><input name="config[platforms][<?php echo esc_attr($provider); ?>]" value="<?php echo esc_attr($config['platforms'][$provider]??''); ?>"></label><?php }
        ?></div><?php input_field('bio', __('About you', 'streamerloft-core'), $config, 'textarea');
        foreach (['avatar' => __('Profile photo', 'streamerloft-core'), 'hero' => __('Stream cover', 'streamerloft-core')] as $key => $label) { ?><div class="sl-media"><strong><?php echo esc_html($label); ?></strong><input type="hidden" name="config[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr(absint($config[$key])); ?>"><span><?php echo $config[$key] ? esc_html__('Image selected', 'streamerloft-core') : esc_html__('No uploaded image', 'streamerloft-core'); ?></span><button class="button" type="button" data-sl-media><?php echo esc_html__('Choose image', 'streamerloft-core'); ?></button><button class="button" type="button" data-sl-clear><?php echo esc_html__('Remove', 'streamerloft-core'); ?></button></div><?php }
    } elseif ($step === 4) {
        // Extensions that provide published collections list them here as slug => ['title' => …, 'source' => …].
        $published=(array)apply_filters('streamerloft_collections',[]);
        if($published){ ?><h2><?php echo esc_html__('Website collections', 'streamerloft-core'); ?></h2><?php
        foreach(['home'=>__('Homepage collection', 'streamerloft-core'),'clips'=>__('Clips / video archive', 'streamerloft-core'),'status'=>__('Cross-platform status', 'streamerloft-core'),'schedule'=>__('Twitch schedule collection', 'streamerloft-core')] as $area=>$label){?><label class="sl-field"><?php echo esc_html($label); ?><select name="config[collections][<?php echo esc_attr($area); ?>]"><option value=""><?php echo esc_html__('Use standard website section', 'streamerloft-core'); ?></option><?php foreach($published as $slug=>$collection){if($area==='schedule'&&$collection['source']!=='twitch_schedule')continue;?><option value="<?php echo esc_attr($slug); ?>" <?php selected($config['collections'][$area]??'',$slug); ?>><?php echo esc_html($collection['title']); ?> · <?php echo esc_html__('Published', 'streamerloft-core'); ?></option><?php } ?></select></label><?php } ?>
        <p><?php echo esc_html__('Choose published collections. Withdrawn collections fall back to the standard section. Private setup previews use the same published collection contents.', 'streamerloft-core'); ?></p>
        <label class="sl-field"><?php echo esc_html__('Schedule and Up next source', 'streamerloft-core'); ?><select name="config[schedule_source]"><option value="manual" <?php selected($config['schedule_source'],'manual'); ?>><?php echo esc_html__('Manual weekly plan', 'streamerloft-core'); ?></option><option value="collection" <?php selected($config['schedule_source'],'collection'); ?>><?php echo esc_html__('Selected Twitch schedule', 'streamerloft-core'); ?></option></select></label>
        <label><input type="checkbox" name="config[schedule_fallback]" value="1" <?php checked($config['schedule_fallback']); ?>> <?php echo esc_html__('Use the manual plan if the selected schedule is unavailable (not when it is empty)', 'streamerloft-core'); ?></label><?php } else { ?><input type="hidden" name="config[schedule_source]" value="manual"><?php } ?>
        <h2><?php echo esc_html__('Your weekly rhythm', 'streamerloft-core'); ?></h2><label class="sl-field"><?php echo esc_html__('Timezone', 'streamerloft-core'); ?><select name="config[timezone]"><?php foreach (timezone_identifiers_list() as $zone) { ?><option <?php selected($config['timezone'], $zone); ?>><?php echo esc_html($zone); ?></option><?php } ?></select></label><p><?php echo esc_html__('Times follow daylight saving in your chosen timezone. Leave a title empty to remove a slot.', 'streamerloft-core'); ?></p><div class="sl-schedule-editor"><?php for ($i = 0; $i < 14; $i++) { $row = $config['schedule'][$i] ?? ['day' => 1, 'time' => '19:00', 'title' => '']; ?><div <?php if ($i >= max(4, count($config['schedule']) + 1)) { echo 'hidden'; } ?>><label><?php echo esc_html(sprintf(/* translators: %d is a schedule row number. */__('Day %d', 'streamerloft-core'), $i + 1)); ?><select name="config[schedule][<?php echo esc_attr($i); ?>][day]"><?php for ($day = 1; $day <= 7; $day++) { ?><option value="<?php echo esc_attr($day); ?>" <?php selected($row['day'], $day); ?>><?php echo esc_html(weekday_name($day)); ?></option><?php } ?></select></label><label><?php echo esc_html(sprintf(/* translators: %d is a schedule row number. */__('Time %d', 'streamerloft-core'), $i + 1)); ?><input type="time" name="config[schedule][<?php echo esc_attr($i); ?>][time]" value="<?php echo esc_attr($row['time']); ?>"></label><label><?php echo esc_html(sprintf(/* translators: %d is a schedule row number. */__('Title %d', 'streamerloft-core'), $i + 1)); ?><input name="config[schedule][<?php echo esc_attr($i); ?>][title]" value="<?php echo esc_attr($row['title']); ?>" placeholder="<?php echo esc_attr__('e.g. Community game night', 'streamerloft-core'); ?>"></label></div><?php } ?></div><button type="button" class="button" data-sl-add-slot><?php echo esc_html__('Add another stream', 'streamerloft-core'); ?></button>
    <h2><?php echo esc_html__('Featured clips', 'streamerloft-core'); ?></h2><p><?php echo esc_html__('Choose your favorite moments and move them into display order. Recent clips follow these picks. Your selection stays saved if Twitch is temporarily unavailable.', 'streamerloft-core'); ?></p><?php featured_editor($config); ?>
    <?php if ($config['mode'] === 'demo') { ?><label class="sl-field"><?php echo esc_html__('Initial sample status', 'streamerloft-core'); ?><select name="config[demo_status]"><option value="live" <?php selected($config['demo_status'], 'live'); ?>><?php echo esc_html__('Live example', 'streamerloft-core'); ?></option><option value="offline" <?php selected($config['demo_status'], 'offline'); ?>><?php echo esc_html__('Offline example', 'streamerloft-core'); ?></option></select></label><?php } ?>
    <?php } elseif ($step === 5) { ?><h2><?php echo esc_html__('Take a closer look', 'streamerloft-core'); ?></h2><p><?php echo esc_html__('Preview your saved setup before publishing. Existing page content is preserved. Publishing updates the creator settings and publishes the four managed draft pages.', 'streamerloft-core'); ?></p><ul class="sl-preview-links"><?php $titles = page_definitions(); foreach (managed_pages() as $view => $id) { ?><li><a target="_blank" rel="noopener" href="<?php echo esc_url(add_query_arg(['streamerloft_preview' => 1, '_streamerloft_nonce' => wp_create_nonce('streamerloft_preview')], get_preview_post_link($id))); ?>"><?php echo esc_html(sprintf(/* translators: %s is a page name such as Home or Clips. */__('%s preview', 'streamerloft-core'), $titles[$view] ?? $view)); ?> ↗</a> · <?php echo esc_html(get_post_status_object(get_post_status($id))->label ?? ''); ?></li><?php } ?></ul>
    <?php if (count(managed_pages()) !== 4) { ?><p><?php echo esc_html__('Complete step 4 to prepare the draft pages first.', 'streamerloft-core'); ?></p><?php } ?>
    <label class="sl-choice"><input type="checkbox" name="homepage" value="1"><strong><?php echo esc_html__('Use the creator Home page as the website homepage', 'streamerloft-core'); ?></strong><span><?php echo esc_html__('Optional. Your current homepage stays selected unless you choose this.', 'streamerloft-core'); ?></span></label><label class="sl-choice"><input type="checkbox" name="confirm" value="1" required><strong><?php echo esc_html__('Publish these creator pages and apply the saved settings', 'streamerloft-core'); ?></strong><span><?php echo $config['mode'] === 'demo' ? esc_html__('The website will visibly identify sample content.', 'streamerloft-core') : esc_html__('Only your own profile and configured channel will be shown.', 'streamerloft-core'); ?></span></label>
    <?php } ?>
    <div class="sl-actions"><?php submit_button($step === 5 ? __('Publish creator pages', 'streamerloft-core') : __('Save & continue', 'streamerloft-core'), 'primary', 'submit', false); ?></div></form></section><p class="description"><?php do_action('streamerloft_admin_footer'); ?><?php echo esc_html__('Your content stays in WordPress options, pages and media.', 'streamerloft-core'); ?></p></div><?php
}

/**
 * The first unfinished setup step as [text, link], or null when setup is complete.
 * Order: wizard published → provider connected → whatever extensions add via
 * streamerloft_next_setup_step. Reads stored options only, never the network.
 */
function next_setup_step(): ?array {
    if (!get_option('streamerloft_setup_complete')) {
        return [__('Complete the setup wizard and publish your creator pages.', 'streamerloft-core'), admin_url('admin.php?page=streamerloft')];
    }
    $config = settings();
    if (($config['mode'] ?? '') === 'real') {
        $provider = $config['provider'] ?? 'twitch';
        $library = (array) get_option('streamerloft_library_credentials', []);
        $twitch = (array) get_option('streamerloft_twitch_credentials', []);
        $connected = match ($provider) {
            'youtube' => !empty($library['youtube_key']),
            'kick' => !empty($library['kick_id']) && !empty($library['kick_secret']),
            default => !empty($twitch['client_id']) && !empty($twitch['secret']),
        };
        if (!$connected) {
            $url = admin_url('admin.php?page=streamerloft-live-status');
            return [sprintf(/* translators: %s is a platform name such as Twitch, YouTube or Kick. */__('Connect the %s API so live status can be checked.', 'streamerloft-core'), ucfirst($provider)), $url];
        }
    }
    return apply_filters('streamerloft_next_setup_step', null);
}
add_action('admin_notices', function () {
    $screen = get_current_screen();
    if (!current_user_can('manage_options') || !$screen || !(in_array($screen->id, ['dashboard', 'plugins'], true) || str_contains($screen->id, 'streamerloft-core'))) { return; }
    $step = next_setup_step();
    if (!$step) { return; }
    echo '<div class="notice notice-info"><p><strong>' . esc_html__('Next StreamerLoft setup step:', 'streamerloft-core') . '</strong> <a href="' . esc_url($step[1]) . '">' . esc_html($step[0]) . '</a></p></div>';
});
