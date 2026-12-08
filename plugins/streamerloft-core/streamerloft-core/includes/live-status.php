<?php
namespace StreamerLoft\Core\LiveStatus;
use StreamerLoft\Core\Connection as C;
use StreamerLoft\Core\Providers as P;
if (!defined('ABSPATH')) { exit; }

function defaults(): array {
    return [
        'title' => 'Live status',
        'channels' => [['provider' => 'twitch', 'channel' => '']],
        'theme' => 'dark',
        'accent' => '#8950ff',
        'position' => 'inline',
        'hide_offline' => false,
    ];
}

function valid_slug(string $slug): bool {
    return strlen($slug) <= 60 && (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug);
}

/** Validated, de-duplicated channel rows, or null when any row is invalid. */
function channels(mixed $rows): ?array {
    if (!is_array($rows) || !array_is_list($rows) || !$rows) {
        return null;
    }
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['provider'] ?? null) || !in_array($row['provider'], ['twitch', 'youtube', 'kick'], true) || !is_string($row['channel'] ?? null)) {
            return null;
        }
        $id = \StreamerLoft\Core\provider_channel($row['provider'], $row['channel']);
        if (!$id) {
            return null;
        }
        $out[$row['provider'] . ':' . $id] = ['provider' => $row['provider'], 'channel' => $id];
    }
    return array_values($out);
}

function clean(array $input): array|\WP_Error {
    $bad = fn() => new \WP_Error('status_input', __('Check the channel, colors and display settings.', 'streamerloft-core'));
    $out = defaults();
    foreach (['theme' => ['dark', 'light'], 'position' => ['inline', 'top', 'bottom']] as $key => $allowed) {
        $value = $input[$key] ?? $out[$key];
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            return $bad();
        }
        $out[$key] = $value;
    }
    $accent = $input['accent'] ?? $out['accent'];
    if (!is_string($accent) || !sanitize_hex_color($accent)) {
        return $bad();
    }
    $out['accent'] = $accent;
    if (!is_string($input['title'] ?? null) || !trim($input['title']) || strlen($input['title']) > 100) {
        return $bad();
    }
    $out['title'] = sanitize_text_field($input['title']);
    $out['hide_offline'] = !empty($input['hide_offline']);
    $channels = channels($input['channels'] ?? null);
    if (!$channels) {
        return $bad();
    }
    $out['channels'] = $channels;
    return $out;
}

/** The single built-in bar. Other slugs in the shared options belong to extensions and are left alone. */
function config(bool $draft = false): ?array {
    $saved = get_option($draft ? 'streamerloft_status_drafts' : 'streamerloft_status_published', []);
    if (!is_array($saved) || !is_array($saved['free'] ?? null)) {
        return null;
    }
    $value = clean($saved['free']);
    return is_wp_error($value) ? null : $value;
}

/** Persists a validated bar under its slug; null with 'unpublish' removes the public copy only. */
function store(string $slug, ?array $value, string $action): true|\WP_Error {
    if (!C\acquire('streamerloft_status_save')) {
        return new \WP_Error('busy', __('Another change is being saved. Please retry.', 'streamerloft-core'));
    }
    try {
        if ($value) {
            $drafts = (array) get_option('streamerloft_status_drafts', []);
            $drafts[$slug] = $value;
            update_option('streamerloft_status_drafts', $drafts, false);
        }
        if ($action !== 'draft') {
            $published = (array) get_option('streamerloft_status_published', []);
            if ($action === 'publish') {
                $published[$slug] = $value;
            } else {
                unset($published[$slug]);
            }
            update_option('streamerloft_status_published', $published, false);
            if ($value && $value['position'] !== 'inline') {
                update_option('streamerloft_status_global', $slug, false);
            } elseif (get_option('streamerloft_status_global') === $slug) {
                delete_option('streamerloft_status_global');
            }
        }
    } finally {
        delete_option('streamerloft_status_save_lock');
    }
    return true;
}

function save(array $input, string $action, string $nonce): true|\WP_Error {
    if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'streamerloft_live_status')) {
        return new \WP_Error('forbidden', __('Administrator access and a valid security token are required.', 'streamerloft-core'));
    }
    if (!in_array($action, ['draft', 'publish', 'unpublish'], true)) {
        return new \WP_Error('status_input', __('Choose an available status bar.', 'streamerloft-core'));
    }
    $value = $action === 'unpublish' ? null : clean($input);
    return is_wp_error($value) ? $value : store('free', $value, $action);
}

/** Transient holding a channel's last confirmed live/offline row, including its checked_at. */
function last_key(string $provider, string $id): string {
    return 'streamerloft_status_last_' . substr(hash('sha256', $provider . ':' . $id), 0, 32);
}

/** One provider round trip for every given channel; rows are keyed by the configured channel id. */
function fetch_channels(string $provider, array $ids): array|\WP_Error {
    if ($provider === 'youtube') {
        // YouTube has no multi-channel live lookup; callers pass one channel per group.
        $result = P\youtube_results(['source' => 'youtube_live', 'youtube_channel' => $ids[0], 'page_size' => 1], '');
        if (is_wp_error($result)) {
            return $result;
        }
        $rows = empty($result['items'][0]) ? [] : [$ids[0] => array_replace($result['items'][0], ['checked_at' => $result['checked_at'] ?? null])];
    } else {
        // Twitch users/streams/channels and Kick channels each accept many logins in one call.
        $found = $provider === 'twitch' ? P\twitch_channels($ids) : P\kick_channels($ids);
        if (is_wp_error($found)) {
            return $found;
        }
        $checked = gmdate(DATE_ATOM);
        $rows = [];
        foreach ($found as $row) {
            $rows[$row['id']] = array_replace($row, ['checked_at' => $checked]);
        }
    }
    foreach ($rows as $id => $row) {
        if (in_array($row['state'], ['live', 'offline'], true) && is_string($row['checked_at'])) {
            set_transient(last_key($provider, (string) $id), $row, DAY_IN_SECONDS);
        }
    }
    return ['items' => $rows];
}

/**
 * Status rows for a bar. With $fetch=false nothing reaches a provider: the last confirmed
 * state is served and the bar's REST poll refreshes it, so page rendering never waits on APIs.
 */
function items(array $value, bool $fetch = true): array {
    $groups = [];
    foreach ($value['channels'] as $row) {
        $group = $row['provider'] === 'youtube' ? 'youtube:' . $row['channel'] : $row['provider'];
        $groups[$group]['provider'] = $row['provider'];
        $groups[$group]['ids'][] = $row['channel'];
    }
    $rows = [];
    foreach ($fetch ? $groups : [] as $group) {
        $provider = $group['provider'];
        $ids = $group['ids'];
        sort($ids);
        // Kick accepts 50 slugs per request; Twitch accepts 100 IDs or logins.
        foreach (array_chunk($ids, $provider === 'kick' ? 50 : 100) as $batch) {
            $result = P\cache_value('status-channels:' . $provider . ':' . implode(',', $batch), 60, fn() => fetch_channels($provider, $batch));
            if (!is_wp_error($result)) {
                foreach ($result['items'] as $id => $row) {
                    $rows[$provider . ':' . $id] = $row;
                }
            }
        }
    }

    $items = [];
    foreach ($value['channels'] as $row) {
        $provider = $row['provider'];
        $id = $row['channel'];
        $found = $rows[$provider . ':' . $id] ?? null;
        if (!is_array($found) || !in_array($found['state'] ?? '', ['live', 'offline'], true)) {
            // A failed or inconclusive check keeps the last confirmed state; the freshness check below expires it.
            $last = get_transient(last_key($provider, $id));
            $found = is_array($last) ? $last : $found;
        }
        $item = P\media($provider, $id);
        if (is_array($found)) {
            $item = array_replace($item, $found);
        }
        $state = in_array($item['state'], ['live', 'offline'], true) ? $item['state'] : 'unknown';
        $checked = is_string($item['checked_at']) ? $item['checked_at'] : null;
        if (!$checked || time() - (strtotime($checked) ?: 0) > $item['fresh_for']) {
            $state = 'unknown';
        }
        $public = [
            'key' => $provider . ':' . $id,
            'provider' => $provider,
            'name' => $item['name'] ?: $id,
            'state' => $state,
            'viewers' => $state === 'live' ? P\metric($item['viewers']) : null,
            'url' => $item['url'],
            'checked_at' => $checked,
            'fresh_for' => $item['fresh_for'],
        ];
        // Extensions may add fields from the provider row; the public row stays minimal by default.
        $items[] = apply_filters('streamerloft_status_item', $public, $item, $state);
    }
    usort($items, fn($a, $b) => (int) ($b['state'] === 'live') <=> (int) ($a['state'] === 'live'));
    return $items;
}

/** Allow only the status renderer's controls and inert HTML, never embeds/scripts. */
function allowed_html(): array {
    $allowed = wp_kses_allowed_html('post');
    $attributes = ['class' => true, 'role' => true, 'aria-label' => true, 'aria-labelledby' => true, 'aria-describedby' => true, 'aria-live' => true, 'data-*' => true, 'hidden' => true, 'style' => true];
    $allowed['section'] = $attributes;
    $allowed['button'] = $attributes + ['type' => true];
    $allowed['select'] = $attributes;
    $allowed['option'] = ['value' => true, 'selected' => true];
    return $allowed;
}

function item_html(array $item): string {
    $label = match ($item['state']) {
        'live' => __('Live', 'streamerloft-core'),
        'offline' => __('Offline', 'streamerloft-core'),
        default => __('Status unknown', 'streamerloft-core'),
    };
    ob_start();
    ?><div class="sl-status-item" data-status-key="<?php echo esc_attr($item['key']); ?>" data-state="<?php echo esc_attr($item['state']); ?>" data-provider="<?php echo esc_attr($item['provider']); ?>" data-checked="<?php echo esc_attr($item['checked_at'] ?? ''); ?>" data-fresh="<?php echo esc_attr((string) $item['fresh_for']); ?>">
    <span class="sl-status-state"><?php echo esc_html($label); ?></span><strong><?php echo esc_html($item['name']); ?></strong><span><?php echo esc_html(ucfirst($item['provider'])); ?></span>
    <span class="sl-status-viewers"><?php
    if ($item['viewers'] !== null) {
        echo esc_html(sprintf(/* translators: %s is the viewer count. */__('%s viewers', 'streamerloft-core'), number_format_i18n($item['viewers'])));
    }
    ?></span>
    <?php if (isset($item['title'])) { ?><span class="sl-status-detail"><?php echo esc_html(trim($item['title'] . ' · ' . $item['category'], ' ·')); ?></span><?php } ?>
    <a href="<?php echo esc_url($item['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Watch stream', 'streamerloft-core'); ?><span class="screen-reader-text">: <?php echo esc_html($item['name']); ?></span></a>
    <small class="sl-status-checked"><?php
    if ($item['checked_at']) {
        echo esc_html(sprintf(/* translators: %s is a date and time. */__('Last checked: %s', 'streamerloft-core'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($item['checked_at']))));
    }
    ?></small></div><?php
    return ob_get_clean();
}

function render(?array $value = null, bool $global = false): string {
    // An explicit value outside the global bar is a private draft preview, which has no REST poll.
    $draft = $value !== null && !$global;
    $value ??= config();
    if (!$value) {
        return '';
    }
    $endpoint = $draft ? '' : rest_url('streamerloft/v1/status-bars/free');
    $rows = items($value, $draft);
    $allOffline = $rows && !array_filter($rows, fn($item) => $item['state'] !== 'offline');
    $colors = $value['theme'] === 'light' ? ['bg' => '#ffffff', 'text' => '#171923'] : ['bg' => '#11141e', 'text' => '#ffffff'];
    ob_start();
    ?><section class="sl-status sl-status-<?php echo esc_attr($value['theme']); ?> sl-status-compact" aria-label="<?php echo esc_attr($value['title']); ?>" data-sl-status="free" data-endpoint="<?php echo $endpoint === '' ? '' : esc_url($endpoint); ?>" data-hide-offline="<?php echo $value['hide_offline'] ? '1' : '0'; ?>" <?php if ($global) { ?>data-position="<?php echo esc_attr($value['position']); ?>"<?php } ?> style="--sl-status-bg:<?php echo esc_attr($colors['bg']); ?>;--sl-status-text:<?php echo esc_attr($colors['text']); ?>;--sl-status-accent:<?php echo esc_attr($value['accent']); ?>" <?php if ($value['hide_offline'] && $allOffline) { echo 'hidden'; } ?>>
    <div class="sl-status-heading"><span><?php echo esc_html($value['title']); ?></span><?php
    if ($global) {
        ?><button type="button" data-status-close aria-label="<?php echo esc_attr__('Close status bar', 'streamerloft-core'); ?>">×</button><?php
    }
    ?></div>
    <div class="sl-status-items"><?php
    foreach ($rows as $item) {
        echo wp_kses(item_html($item), allowed_html());
    }
    ?></div>
    <?php if (in_array('youtube', array_column($rows, 'provider'), true)) { ?><small><?php echo esc_html__('New YouTube broadcasts are discovered hourly. Known streams are checked each minute.', 'streamerloft-core'); ?></small><?php } ?>
    <span class="screen-reader-text" data-status-announcement role="status" aria-live="polite"></span></section><?php
    return ob_get_clean();
}

/** Markup for a bar by slug. Slugs other than "free" are resolved by extensions, if any. */
function bar_html(string $slug, bool $draft = false): string {
    if ($slug === 'free') {
        $value = config($draft);
        return $value ? render($draft ? $value : null) : '';
    }
    return valid_slug($slug) ? (string) apply_filters('streamerloft_status_bar_html', '', $slug, $draft) : '';
}

add_action('init', function () {
    wp_register_style('streamerloft-status', STREAMERLOFT_CORE_URL . 'assets/status.css', [], \StreamerLoft\Core\VERSION);
    wp_register_script('streamerloft-status-editor', STREAMERLOFT_CORE_URL . 'assets/status-editor.js', ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch'], \StreamerLoft\Core\VERSION, true);
    wp_set_script_translations('streamerloft-status-editor', 'streamerloft-core');
    register_block_type(dirname(__DIR__) . '/blocks/live-status', [
        'render_callback' => fn($attrs) => wp_kses(bar_html(is_string($attrs['bar'] ?? null) ? $attrs['bar'] : 'free'), allowed_html()),
    ]);
    add_shortcode('streamerloft_status', fn($attrs) => wp_kses(bar_html((string) shortcode_atts(['bar' => 'free'], (array) $attrs)['bar']), allowed_html()));
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('streamerloft-status', STREAMERLOFT_CORE_URL . 'assets/status.css', [], \StreamerLoft\Core\VERSION);
    wp_enqueue_script('streamerloft-status', STREAMERLOFT_CORE_URL . 'assets/status.js', ['wp-i18n'], \StreamerLoft\Core\VERSION, true);
    wp_set_script_translations('streamerloft-status', 'streamerloft-core');
});

add_action('wp_footer', function () {
    $value = config();
    $html = $value && $value['position'] !== 'inline' ? render($value, true) : '';
    $slug = get_option('streamerloft_status_global', 'free');
    // An extension that owns the selected global bar may replace (or suppress) the built-in one.
    $html = (string) apply_filters('streamerloft_status_global_html', $html, is_string($slug) ? $slug : 'free');
    if ($html) {
        echo wp_kses($html, allowed_html());
    }
});

add_action('rest_api_init', function () {
    register_rest_route('streamerloft/v1', '/status-bars/(?P<slug>[a-z0-9-]+)', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => function ($request) {
            $slug = $request['slug'];
            $value = $slug === 'free' ? config() : null;
            $items = $value ? items($value) : apply_filters('streamerloft_status_bar_items', null, $slug);
            if (!is_array($items)) {
                return new \WP_Error('not_found', __('Status bar not found.', 'streamerloft-core'), ['status' => 404]);
            }
            $response = new \WP_REST_Response(['items' => $items]);
            $response->header('Cache-Control', 'no-store');
            return $response;
        },
    ]);
    register_rest_route('streamerloft/v1', '/status-bars', [
        'methods' => 'GET',
        'permission_callback' => fn() => current_user_can('edit_posts'),
        'callback' => function () {
            $value = config();
            return array_values((array) apply_filters('streamerloft_status_bars', $value ? [['slug' => 'free', 'title' => $value['title']]] : []));
        },
    ]);
});
