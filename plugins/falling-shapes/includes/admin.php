<?php
// Admin: settings page, live preview and notices

if (!defined('ABSPATH')) {
    exit;
}

function falling_shapes_add_admin_menu() {
    add_menu_page(
        __('Falling Shapes Settings', 'falling-shapes'),
        __('Falling Shapes', 'falling-shapes'),
        'manage_options',
        'falling-shapes-settings',
        'falling_shapes_render_settings_page',
        'dashicons-art',
        100
    );
}
// Priority 9, so add-on items under this menu (like Pro's Scenes) come after Settings
add_action('admin_menu', 'falling_shapes_add_admin_menu', 9);

function falling_shapes_settings_init() {
    register_setting('falling_shapes_options_group', 'falling_shapes_settings', [
        'type' => 'array',
        'sanitize_callback' => 'falling_shapes_sanitize_settings'
    ]);
}
add_action('admin_init', 'falling_shapes_settings_init');

// Scripts and styles for any screen that edits an effect (Pro's scene editor uses this too)
function falling_shapes_enqueue_admin_assets() {
    wp_enqueue_media();
    wp_enqueue_style('falling-shapes-admin', FALLING_SHAPES_URL . 'falling-shapes-admin.css', [], FALLING_SHAPES_VERSION);
    wp_enqueue_script('falling-shapes-admin', FALLING_SHAPES_URL . 'falling-shapes-admin.js', ['jquery', 'falling-shapes'], FALLING_SHAPES_VERSION, true);
    wp_localize_script('falling-shapes-admin', 'fallingShapesAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('falling_shapes_preview'),
        'title' => __('Select Images', 'falling-shapes'),
        'button' => __('Add Images', 'falling-shapes'),
        'remove' => __('Remove image', 'falling-shapes')
    ]);

    do_action('falling_shapes_admin_assets');
}

function falling_shapes_admin_enqueue_scripts($hook) {
    if ($hook === 'toplevel_page_falling-shapes-settings') {
        falling_shapes_enqueue_admin_assets();
    }
}
add_action('admin_enqueue_scripts', 'falling_shapes_admin_enqueue_scripts');

// Live preview: turn the unsaved form values into animation options with the same code the site uses
function falling_shapes_ajax_preview() {
    check_ajax_referer('falling_shapes_preview', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }

    $prefix = isset($_POST['prefix']) ? sanitize_key(wp_unslash($_POST['prefix'])) : '';
    $input = isset($_POST[$prefix]) && is_array($_POST[$prefix]) ? wp_unslash($_POST[$prefix]) : [];

    wp_send_json_success(falling_shapes_effect_config(falling_shapes_sanitize_effect($input)));
}
add_action('wp_ajax_falling_shapes_preview', 'falling_shapes_ajax_preview');

// Add a Settings link on the Plugins screen
function falling_shapes_action_links($links) {
    $url = admin_url('admin.php?page=falling-shapes-settings');
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'falling-shapes') . '</a>');
    return $links;
}
add_filter('plugin_action_links_' . FALLING_SHAPES_BASENAME, 'falling_shapes_action_links');

// Sites that used the old all-in-one Premium plugin: their extra settings return with Pro
function falling_shapes_legacy_premium_notice() {
    if (defined('FALLING_SHAPES_PRO_VERSION') || get_option('falling_shapes_speed') === false || !current_user_can('manage_options')) {
        return;
    }
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->id, ['plugins', 'toplevel_page_falling-shapes-settings'], true)) {
        return;
    }
    ?>
    <div class="notice notice-info">
        <p><strong><?php esc_html_e('Falling Shapes Premium is now an add-on called Falling Shapes Pro.', 'falling-shapes'); ?></strong>
        <?php esc_html_e('Your speed, direction and frequency settings from Premium are saved, and come back as soon as you install Falling Shapes Pro.', 'falling-shapes'); ?></p>
        <p><a class="button" href="https://sahanranasingha.me/portfolio/falling-shapes-plugin/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('How to get Falling Shapes Pro', 'falling-shapes'); ?></a></p>
    </div>
    <?php
}
add_action('admin_notices', 'falling_shapes_legacy_premium_notice');

// Form helpers, shared by the settings page and Pro's scene editor. Controls escape their own output
function falling_shapes_field($label, $control, $help = '', $show = '') {
    ?>
    <div class="fs-field"<?php echo $show ? ' data-fs-show="' . esc_attr($show) . '"' : ''; ?>>
        <div class="fs-field-label"><?php echo esc_html($label); ?></div>
        <div class="fs-field-control">
            <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ($help): ?>
                <p class="description"><?php echo esc_html($help); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function falling_shapes_checkbox($name, $checked, $label) {
    return sprintf(
        '<label class="fs-check"><input type="checkbox" name="%s" value="1"%s> %s</label>',
        esc_attr($name),
        checked(!empty($checked), true, false),
        esc_html($label)
    );
}

// A row of buttons that act like radio buttons
function falling_shapes_choices($name, $value, $choices) {
    $html = '<div class="fs-choices">';
    foreach ($choices as $key => $label) {
        $html .= sprintf(
            '<label class="fs-choice"><input type="radio" name="%s" value="%s"%s><span>%s</span></label>',
            esc_attr($name),
            esc_attr($key),
            checked((string) $value, (string) $key, false),
            esc_html($label)
        );
    }
    return $html . '</div>';
}

function falling_shapes_select($name, $value, $choices) {
    $html = '<select name="' . esc_attr($name) . '">';
    foreach ($choices as $key => $label) {
        $html .= sprintf('<option value="%s"%s>%s</option>', esc_attr($key), selected((string) $value, (string) $key, false), esc_html($label));
    }
    return $html . '</select>';
}

function falling_shapes_number($name, $value, $min, $max, $suffix = '', $step = 1) {
    return sprintf(
        '<span class="fs-number"><input type="number" name="%s" value="%s" min="%s" max="%s" step="%s"> %s</span>',
        esc_attr($name),
        esc_attr($value),
        esc_attr($min),
        esc_attr($max),
        esc_attr($step),
        esc_html($suffix)
    );
}

// Small SVG preview of a shape pack, built from the pack's own path data
function falling_shapes_source_icon($key) {
    $packs = falling_shapes_packs();
    $html = '<span class="dashicons dashicons-format-image" aria-hidden="true"></span>';

    if (isset($packs[$key])) {
        $shapes = $packs[$key]['shapes'];
        $spots = [[2, 8, 0.75, -15], [20, 2, 0.95, 10], [40, 10, 0.7, 25]]; // x, y, scale, rotation
        $html = '<svg viewBox="0 0 60 36" aria-hidden="true" focusable="false">';
        foreach ($spots as $i => $spot) {
            $html .= sprintf('<g transform="translate(%s %s) scale(%s) rotate(%s 12 12)">', $spot[0], $spot[1], $spot[2], $spot[3]);
            foreach ($shapes[$i % count($shapes)] as $layer) {
                $html .= sprintf(
                    '<path d="%s" fill="%s" stroke="%s" stroke-width="%s" stroke-linecap="round" stroke-linejoin="round"/>',
                    esc_attr($layer['d']),
                    esc_attr($layer['fill'] ?? 'none'),
                    esc_attr($layer['stroke'] ?? 'none'),
                    esc_attr($layer['width'] ?? 0)
                );
            }
            $html .= '</g>';
        }
        $html .= '</svg>';
    }

    return apply_filters('falling_shapes_source_icon', $html, $key);
}

function falling_shapes_render_images_field($name, $images) {
    ?>
    <div class="fs-images" data-name="<?php echo esc_attr($name); ?>">
        <ul class="fs-image-list">
            <?php foreach ((array) $images as $image): ?>
                <?php
                $preview = is_numeric($image) ? wp_get_attachment_image_url((int) $image, 'thumbnail') : $image;
                if (!$preview) {
                    continue; // Attachment was deleted; it drops out on the next save
                }
                ?>
                <li class="fs-image">
                    <img src="<?php echo esc_url($preview); ?>" alt="">
                    <button type="button" class="fs-remove-image" aria-label="<?php esc_attr_e('Remove image', 'falling-shapes'); ?>">&times;</button>
                    <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($image); ?>">
                </li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="button fs-add-images"><?php esc_html_e('Add Images', 'falling-shapes'); ?></button>
        <p class="description"><?php esc_html_e('PNG images with a transparent background work best.', 'falling-shapes'); ?></p>
    </div>
    <?php
}

// The Shapes and Motion sections for one effect. $prefix is the form name the values are saved under
function falling_shapes_render_effect_fields($prefix, $values) {
    $values = array_merge(falling_shapes_effect_defaults(), (array) $values);
    ?>
    <section class="fs-card">
        <h2><?php esc_html_e('Shapes', 'falling-shapes'); ?></h2>
        <div class="fs-sources">
            <?php foreach (falling_shapes_sources() as $key => $label): ?>
                <label class="fs-source">
                    <input type="radio" name="<?php echo esc_attr($prefix . '[source]'); ?>" value="<?php echo esc_attr($key); ?>" <?php checked($values['source'], $key); ?>>
                    <span class="fs-source-art"><?php echo falling_shapes_source_icon($key); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span class="fs-source-name"><?php echo esc_html($label); ?></span>
                </label>
            <?php endforeach; ?>
            <?php if (!defined('FALLING_SHAPES_PRO_VERSION')): ?>
                <?php falling_shapes_render_locked_sources(); ?>
            <?php endif; ?>
        </div>
        <div class="fs-field" data-fs-show="<?php echo esc_attr($prefix . '[source]=images'); ?>">
            <div class="fs-field-label"><?php esc_html_e('Your images', 'falling-shapes'); ?></div>
            <div class="fs-field-control"><?php falling_shapes_render_images_field($prefix . '[images][]', $values['images']); ?></div>
        </div>
        <?php
        do_action('falling_shapes_shape_fields', $prefix, $values);
        if (!defined('FALLING_SHAPES_PRO_VERSION')) {
            falling_shapes_render_locked_events();
        }
        ?>
    </section>

    <section class="fs-card">
        <h2><?php esc_html_e('Motion', 'falling-shapes'); ?></h2>
        <?php
        falling_shapes_field(__('Amount', 'falling-shapes'), falling_shapes_choices($prefix . '[density]', $values['density'], falling_shapes_densities()));
        do_action('falling_shapes_motion_fields', $prefix, $values);
        if (!defined('FALLING_SHAPES_PRO_VERSION')) {
            falling_shapes_render_locked_motion();
        }
        ?>
    </section>
    <?php
    do_action('falling_shapes_effect_fields', $prefix, $values);
    if (!defined('FALLING_SHAPES_PRO_VERSION')) {
        falling_shapes_render_locked_sections();
    }
}

function falling_shapes_pro_upgrade_url() {
    return 'https://buymeacoffee.com/rsahan/e/349187';
}

function falling_shapes_pro_badge() {
    return '<a class="fs-pro-badge" href="' . esc_url(falling_shapes_pro_upgrade_url()) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Pro', 'falling-shapes') . '</a>';
}

// UI-only locked previews shown on the free settings screen when Falling Shapes Pro isn't installed
function falling_shapes_render_locked_sources() {
    $url = falling_shapes_pro_upgrade_url();
    ?>
    <a class="fs-source is-locked" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Available in Falling Shapes Pro', 'falling-shapes'); ?>">
        <span class="fs-source-art">
            <span class="fs-pro-lock" aria-hidden="true">🔒 <?php esc_html_e('Pro', 'falling-shapes'); ?></span>
            <svg viewBox="0 0 60 36" aria-hidden="true" focusable="false">
                <g transform="translate(3 6) scale(0.85)">
                    <circle cx="12" cy="14" r="8" fill="#ea580c"/>
                    <path d="M9 12L10.5 9.5L11.5 12ZM12.5 12L13.5 9.5L15 12ZM8.5 15.5Q12 18 15.5 15.5" fill="#fef08a" stroke="#fef08a" stroke-width="0.8"/>
                </g>
                <g transform="translate(22 3) scale(0.9)">
                    <path d="M12 4C8.5 4 6 6.8 6 10.5V19L8 17L10 19L12 17L14 19L16 17L18 19V10.5C18 6.8 15.5 4 12 4Z" fill="#f8fafc"/>
                    <circle cx="10" cy="10" r="1.2" fill="#0f172a"/><circle cx="14" cy="10" r="1.2" fill="#0f172a"/>
                </g>
                <g transform="translate(39 9) scale(0.8)">
                    <path d="M12 8L10 5L9 8C6 7 3 8 1 11C4 11 6 13 7 15C9 13 11 14 12 16C13 14 15 13 17 15C18 13 20 11 23 11C21 8 18 7 15 8L14 5Z" fill="#6366f1"/>
                </g>
            </svg>
        </span>
        <span class="fs-source-name"><?php esc_html_e('Halloween', 'falling-shapes'); ?></span>
    </a>
    <a class="fs-source is-locked" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Available in Falling Shapes Pro', 'falling-shapes'); ?>">
        <span class="fs-source-art">
            <span class="fs-pro-lock" aria-hidden="true">🔒 <?php esc_html_e('Pro', 'falling-shapes'); ?></span>
            <span class="fs-source-emoji" aria-hidden="true">🎃🎄</span>
        </span>
        <span class="fs-source-name"><?php esc_html_e('Emoji or text', 'falling-shapes'); ?></span>
    </a>
    <?php
}

function falling_shapes_render_locked_events() {
    $url = falling_shapes_pro_upgrade_url();
    $locked_events = [
        [
            'label' => __('Christmas', 'falling-shapes'),
            'sub' => __('Santa\'s sleigh, reindeer & snow', 'falling-shapes'),
            'svg' => '<svg viewBox="0 0 84 44" aria-hidden="true" focusable="false">'
                . '<path d="M5 33Q18 33 26 27" fill="none" stroke="#fbbf24" stroke-width="1.5" stroke-linecap="round"/>'
                . '<path d="M7 22C7 28 13 31 23 31L26 24H15L12 19H7Z" fill="#dc2626" stroke="#fbbf24" stroke-width="1.2"/>'
                . '<circle cx="15" cy="15" r="3.5" fill="#fed7aa"/>'
                . '<path d="M12 13Q15 8 20 12" fill="#dc2626"/>'
                . '<circle cx="20.5" cy="12" r="1.5" fill="#fff"/>'
                . '<path d="M25 25Q38 22 54 21" fill="none" stroke="#fde047" stroke-width="1" stroke-dasharray="2 2"/>'
                . '<g transform="translate(38 14)"><ellipse cx="8" cy="10" rx="6" ry="3.2" fill="#b45309"/><path d="M12 8L15 3L18 5L14 10Z" fill="#b45309"/><path d="M14 3L13 0M15 3L17 0" stroke="#fde68a" stroke-width="1.2" stroke-linecap="round"/></g>'
                . '<g transform="translate(58 11)"><ellipse cx="8" cy="10" rx="6" ry="3.2" fill="#d97706"/><path d="M12 8L15 3L18 5L14 10Z" fill="#d97706"/><circle cx="18.5" cy="5" r="2" fill="#ef4444"/></g>'
                . '<circle cx="30" cy="8" r="1.3" fill="#fff"/><circle cx="50" cy="6" r="1.5" fill="#bae6fd"/><circle cx="72" cy="8" r="1.2" fill="#fff"/>'
                . '</svg>',
        ],
        [
            'label' => __('Halloween', 'falling-shapes'),
            'sub' => __('Headless rider, ghosts & pumpkins', 'falling-shapes'),
            'svg' => '<svg viewBox="0 0 84 44" aria-hidden="true" focusable="false">'
                . '<path d="M12 18C9 18 7 20.5 7 24V33L9 31L11 33L13 31L15 33L17 31V24C17 20.5 15 18 12 18Z" fill="#f8fafc" opacity="0.9"/>'
                . '<circle cx="10.5" cy="23" r="1" fill="#0f172a"/><circle cx="13.5" cy="23" r="1" fill="#0f172a"/>'
                . '<g transform="translate(26 8)"><path d="M14 12Q4 10 0 17Q7 18 14 16Z" fill="#7e22ce"/><ellipse cx="19" cy="21" rx="10" ry="4.8" fill="#0f172a" stroke="#6366f1" stroke-width="0.8"/><path d="M26 19L31 11L36 14L30 22Z" fill="#0f172a"/><circle cx="33.5" cy="13.2" r="1" fill="#f97316"/><path d="M15 20L18 11L22 12L20 20Z" fill="#312e81"/><circle cx="28" cy="5.5" r="4" fill="#f97316"/></g>'
                . '<circle cx="72" cy="28" r="6" fill="#ea580c"/>'
                . '<path d="M69.5 27L71 25L71.5 27ZM72.5 27L73 25L74.5 27ZM69.5 30Q72 32 74.5 30" fill="#fef08a" stroke="#fef08a" stroke-width="0.7"/>'
                . '</svg>',
        ],
        [
            'label' => __('New Year', 'falling-shapes'),
            'sub' => __('Fireworks & confetti', 'falling-shapes'),
            'svg' => '<svg viewBox="0 0 84 44" aria-hidden="true" focusable="false">'
                . '<g stroke="#facc15" stroke-width="1.6" stroke-linecap="round"><path d="M26 18V8M26 28V34M16 18H20M32 18H36M19 11L22 14M30 22L33 25M33 11L30 14M22 22L19 25"/></g>'
                . '<g stroke="#f43f5e" stroke-width="1.5" stroke-linecap="round"><path d="M58 14V6M58 22V28M50 14H54M62 14H66M52 8L55 11M61 17L64 20M64 8L61 11M55 17L52 20"/></g>'
                . '<circle cx="26" cy="18" r="2.2" fill="#fef08a"/><circle cx="58" cy="14" r="2" fill="#fda4af"/>'
                . '</svg>',
        ],
        [
            'label' => __('Valentine\'s Day', 'falling-shapes'),
            'sub' => __('Cupid & heart arrows', 'falling-shapes'),
            'svg' => '<svg viewBox="0 0 84 44" aria-hidden="true" focusable="false">'
                . '<path d="M24 18C18 11 11 14 14 21C16 25 24 29 24 29C24 29 32 25 34 21C37 14 30 11 24 18Z" fill="#fb7185"/>'
                . '<path d="M16 14Q10 8 15 6Q20 6 22 13" fill="#f8fafc"/>'
                . '<path d="M32 22L58 16" stroke="#fbbf24" stroke-width="1.8" stroke-linecap="round"/>'
                . '<path d="M62 15C60 12 56 13 57 17C58 19 62 21 62 21C62 21 66 19 67 17C68 13 64 12 62 15Z" fill="#e11d48"/>'
                . '</svg>',
        ],
    ];
    ?>
    <div class="fs-field">
        <div class="fs-field-label"><?php esc_html_e('Special event', 'falling-shapes'); ?> <?php echo falling_shapes_pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
        <div class="fs-field-control">
            <div class="fs-sources fs-events">
                <label class="fs-source">
                    <input type="radio" checked disabled>
                    <span class="fs-source-art">
                        <svg viewBox="0 0 84 44" aria-hidden="true" focusable="false">
                            <circle cx="24" cy="14" r="3" fill="#94a3b8"/>
                            <circle cx="44" cy="24" r="4" fill="#cbd5e1"/>
                            <circle cx="62" cy="16" r="2.5" fill="#94a3b8"/>
                        </svg>
                    </span>
                    <span class="fs-source-name"><?php esc_html_e('None', 'falling-shapes'); ?><small class="fs-event-sub"><?php esc_html_e('Falling shapes only', 'falling-shapes'); ?></small></span>
                </label>
                <?php foreach ($locked_events as $item): ?>
                    <a class="fs-source is-locked" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e('Unlock in Falling Shapes Pro', 'falling-shapes'); ?>">
                        <span class="fs-source-art">
                            <span class="fs-pro-lock" aria-hidden="true">🔒 <?php esc_html_e('Pro', 'falling-shapes'); ?></span>
                            <?php echo $item['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </span>
                        <span class="fs-source-name"><?php echo esc_html($item['label']); ?><small class="fs-event-sub"><?php echo esc_html($item['sub']); ?></small></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <p class="description"><?php esc_html_e('Available in Falling Shapes Pro: premade holiday animations (Santa\'s sleigh with reindeer and snow, Halloween headless rider, horse, ghosts and pumpkins, fireworks, and Cupid) that animate across your website.', 'falling-shapes'); ?></p>
        </div>
    </div>
    <?php
}

function falling_shapes_render_locked_motion() {
    $badge = falling_shapes_pro_badge();
    ?>
    <div class="fs-locked-group" aria-disabled="true">
        <div class="fs-field">
            <div class="fs-field-label"><?php esc_html_e('Fall time', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="fs-field-control"><span class="fs-number"><input type="number" value="4000" disabled> ms</span></div>
        </div>
        <div class="fs-field">
            <div class="fs-field-label"><?php esc_html_e('Direction', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="fs-field-control"><select disabled><option><?php esc_html_e('Falling (plus rising, diagonal & sideways in Pro)', 'falling-shapes'); ?></option></select></div>
        </div>
        <div class="fs-field">
            <div class="fs-field-label"><?php esc_html_e('Size & Spin', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="fs-field-control"><span class="fs-number"><input type="number" value="12" disabled> – <input type="number" value="28" disabled> px</span></div>
        </div>
        <div class="fs-field">
            <div class="fs-field-label"><?php esc_html_e('Sway & Opacity', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <div class="fs-field-control"><span class="fs-number"><input type="number" value="40" disabled> px</span></div>
        </div>
    </div>
    <?php
}

function falling_shapes_render_locked_sections() {
    $badge = falling_shapes_pro_badge();
    ?>
    <section class="fs-card fs-locked-card" aria-disabled="true">
        <h2><?php esc_html_e('Display & Interactive', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h2>
        <div class="fs-locked-group">
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Layer', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <label class="fs-check"><input type="radio" checked disabled> <?php esc_html_e('In front of content or behind content', 'falling-shapes'); ?></label>
                </div>
            </div>
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Interactive', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Shapes move away from the mouse', 'falling-shapes'); ?></label>
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Click or tap shapes to pop them', 'falling-shapes'); ?></label>
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Shapes pile up at the bottom, like snow', 'falling-shapes'); ?></label>
                </div>
            </div>
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Visitor controls', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Show a floating button that lets visitors stop the animation', 'falling-shapes'); ?></label>
                </div>
            </div>
        </div>
    </section>

    <section class="fs-card fs-locked-card" aria-disabled="true">
        <h2><?php esc_html_e('Scenes, Scheduling, Targeting & Confetti Bursts', 'falling-shapes'); ?> <?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h2>
        <div class="fs-locked-group">
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Seasonal scenes', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <p class="description"><?php esc_html_e('Save effects for Christmas, Halloween, New Year, Valentine\'s Day and Autumn that switch on automatically between their dates every year.', 'falling-shapes'); ?></p>
                </div>
            </div>
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Where', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Target homepage only, specific pages, post types, or desktop / tablet / phone', 'falling-shapes'); ?></label>
                </div>
            </div>
            <div class="fs-field">
                <div class="fs-field-label"><?php esc_html_e('Confetti bursts', 'falling-shapes'); ?></div>
                <div class="fs-field-control">
                    <label class="fs-check"><input type="checkbox" disabled> <?php esc_html_e('Fire confetti after WooCommerce orders, form submissions, or button clicks', 'falling-shapes'); ?></label>
                </div>
            </div>
        </div>
    </section>
    <?php
}

// Preview box that runs the real animation with the form's unsaved values
function falling_shapes_render_preview($prefix, $form_id = '', $show_title = true) {
    ?>
    <section class="fs-card fs-preview-card">
        <div class="fs-preview-head">
            <?php if ($show_title): ?>
                <h2><?php esc_html_e('Live preview', 'falling-shapes'); ?></h2>
            <?php endif; ?>
            <div class="fs-preview-bg" role="group" aria-label="<?php esc_attr_e('Preview background', 'falling-shapes'); ?>">
                <button type="button" class="button button-small is-active" data-fs-bg="dark" aria-pressed="true"><?php esc_html_e('Dark', 'falling-shapes'); ?></button>
                <button type="button" class="button button-small" data-fs-bg="light" aria-pressed="false"><?php esc_html_e('Light', 'falling-shapes'); ?></button>
            </div>
        </div>
        <div class="fs-stage is-dark" data-fs-preview="<?php echo esc_attr($prefix); ?>" data-fs-form="<?php echo esc_attr($form_id); ?>">
            <div class="fs-stage-page" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
        </div>
        <p class="description"><?php esc_html_e('Updates as you change settings. Save to put them on your site.', 'falling-shapes'); ?></p>
    </section>
    <?php
}

function falling_shapes_render_pro_card() {
    ?>
    <section class="fs-card fs-pro-card">
        <h2><?php esc_html_e('Falling Shapes Pro', 'falling-shapes'); ?></h2>
        <ul>
            <li><?php esc_html_e('Special event animations: Santa\'s sleigh & reindeer, Halloween headless rider, ghosts & pumpkins, fireworks, and Cupid', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Seasonal scenes that switch on by date, every year', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Choose pages, post types and devices', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Speed, direction, size, spin, sway and opacity', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Halloween pack, emoji and text shapes', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Confetti after purchases, form sends and clicks', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('Shapes that dodge the mouse, pop on click, or pile up like snow', 'falling-shapes'); ?></li>
            <li><?php esc_html_e('A block for effects in one section, a stop button, and more', 'falling-shapes'); ?></li>
        </ul>
        <a href="https://buymeacoffee.com/rsahan/e/349187" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get Falling Shapes Pro', 'falling-shapes'); ?></a>
    </section>
    <?php
}

// Admin page content
function falling_shapes_render_settings_page() {
    $settings = falling_shapes_get_settings();
    ?>
    <div class="wrap fs-admin">
        <h1><?php esc_html_e('Falling Shapes', 'falling-shapes'); ?></h1>
        <?php settings_errors(); ?>

        <div class="fs-layout">
            <form method="post" action="options.php" id="falling-shapes-form" class="fs-main">
                <?php settings_fields('falling_shapes_options_group'); ?>

                <section class="fs-card">
                    <h2><?php esc_html_e('General', 'falling-shapes'); ?></h2>
                    <?php
                    falling_shapes_field(__('Status', 'falling-shapes'), falling_shapes_checkbox('falling_shapes_settings[enabled]', $settings['enabled'], __('Show falling shapes on my site', 'falling-shapes')));
                    if (apply_filters('falling_shapes_show_mobile_option', true)) {
                        falling_shapes_field(__('Phones', 'falling-shapes'), falling_shapes_checkbox('falling_shapes_settings[hide_on_mobile]', $settings['hide_on_mobile'], __('Hide on phones (screens narrower than 768px)', 'falling-shapes')));
                    }
                    ?>
                    <p class="description fs-note"><?php esc_html_e('Visitors who have turned on "reduce motion" in their device settings never see the animation.', 'falling-shapes'); ?></p>
                </section>

                <?php
                falling_shapes_render_effect_fields('falling_shapes_settings', $settings);
                do_action('falling_shapes_settings_fields', $settings);
                submit_button();
                ?>
            </form>

            <aside class="fs-side">
                <?php
                falling_shapes_render_preview('falling_shapes_settings', 'falling-shapes-form');
                if (!defined('FALLING_SHAPES_PRO_VERSION')) {
                    falling_shapes_render_pro_card();
                }
                ?>
                <section class="fs-card">
                    <h2><?php esc_html_e('Support & Documentation', 'falling-shapes'); ?></h2>
                    <p><?php printf(
                        /* translators: %s: link to the plugin documentation */
                        esc_html__('For more information, visit the %s.', 'falling-shapes'),
                        '<a href="https://sahanranasingha.me/portfolio/falling-shapes-plugin/" target="_blank" rel="noopener noreferrer">' . esc_html__('Documentation', 'falling-shapes') . '</a>'
                    ); ?></p>
                    <p><?php printf(
                        /* translators: %s: link to the author's Buy Me a Coffee page */
                        esc_html__('If you\'d like to support me, consider donating through %s.', 'falling-shapes'),
                        '<a href="https://buymeacoffee.com/rsahan" target="_blank" rel="noopener noreferrer">Buy Me a Coffee</a>'
                    ); ?></p>
                </section>
            </aside>
        </div>
    </div>
    <?php
}
