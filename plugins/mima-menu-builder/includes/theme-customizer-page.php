<?php
if (!defined('ABSPATH')) exit;

if (!function_exists('mimamenu_render_theme_customizer_page')) {
    function mimamenu_render_theme_customizer_page() {

if (!mimamenu_user_can_manage_plugin()) {
    wp_die(esc_html__('You do not have permission to access this page.', 'mima-menu-builder'));
}

$settings = function_exists('mimamenu_get_theme_customizer_settings') ? mimamenu_get_theme_customizer_settings() : ['preset' => 'clean', 'colors' => [], 'layout' => [], 'card' => [], 'category' => [], 'badge' => []];
$presets = function_exists('mimamenu_theme_customizer_presets') ? mimamenu_theme_customizer_presets() : [];
$color_keys = function_exists('mimamenu_theme_customizer_color_keys') ? mimamenu_theme_customizer_color_keys() : [];
$layout_options = function_exists('mimamenu_theme_customizer_layout_options') ? mimamenu_theme_customizer_layout_options() : [];
$card_options = function_exists('mimamenu_theme_customizer_card_options') ? mimamenu_theme_customizer_card_options() : [];
$category_options = function_exists('mimamenu_theme_customizer_category_options') ? mimamenu_theme_customizer_category_options() : [];
$badge_options = function_exists('mimamenu_theme_customizer_badge_options') ? mimamenu_theme_customizer_badge_options() : [];
$top_controls_options = function_exists('mimamenu_theme_customizer_top_controls_options') ? mimamenu_theme_customizer_top_controls_options() : [];
$current_preset = sanitize_key($settings['preset'] ?? 'clean');
$active_vars = function_exists('mimamenu_theme_customizer_get_active_vars') ? mimamenu_theme_customizer_get_active_vars($settings) : ($presets[$current_preset]['vars'] ?? []);
$saved_colors = [];
foreach ($color_keys as $key => $label) {
    $color = isset($active_vars[$key]) ? sanitize_hex_color($active_vars[$key]) : '';
    if ($color) {
        $saved_colors[$key] = $color;
    }
}
$saved_layout = function_exists('mimamenu_theme_customizer_sanitize_layout') ? mimamenu_theme_customizer_sanitize_layout($settings['layout'] ?? []) : [];
$saved_card = function_exists('mimamenu_theme_customizer_sanitize_card') ? mimamenu_theme_customizer_sanitize_card($settings['card'] ?? []) : [];
$saved_category = function_exists('mimamenu_theme_customizer_sanitize_category') ? mimamenu_theme_customizer_sanitize_category($settings['category'] ?? []) : [];
$saved_badge = function_exists('mimamenu_theme_customizer_sanitize_badge') ? mimamenu_theme_customizer_sanitize_badge($settings['badge'] ?? []) : ['badge_text' => 'BEST SELLER'];
$saved_top_controls = function_exists('mimamenu_theme_customizer_sanitize_top_controls') ? mimamenu_theme_customizer_sanitize_top_controls($settings['top_controls'] ?? []) : ['language_selector' => 'auto', 'currency_selector' => 'auto'];
$preview_url = add_query_arg(
    [
        'action' => 'mimamenu_embed',
        'admin' => 1,
        'v' => function_exists('ezm_get_theme_cache_version') ? ezm_get_theme_cache_version() : time(),
    ],
    admin_url('admin-ajax.php')
);

$to_preview_vars = function($vars) {
    if (function_exists('mimamenu_theme_customizer_preview_vars')) {
        return mimamenu_theme_customizer_preview_vars($vars);
    }

    return [];
};

$color_descriptions = [
    'bg' => __('Full menu page background.', 'mima-menu-builder'),
    'surface' => __('Background behind content sections.', 'mima-menu-builder'),
    'card' => __('Item card surface color.', 'mima-menu-builder'),
    'text' => __('Item names, titles, and main labels.', 'mima-menu-builder'),
    'muted' => __('Descriptions and secondary text.', 'mima-menu-builder'),
    'border' => __('Subtle outlines and dividers.', 'mima-menu-builder'),
    'accent' => __('Main brand highlight color.', 'mima-menu-builder'),
    'accent_soft' => __('Light highlight background.', 'mima-menu-builder'),
    'price' => __('Prices and important values.', 'mima-menu-builder'),
    'button' => __('Action button background.', 'mima-menu-builder'),
    'button_text' => __('Text inside action buttons.', 'mima-menu-builder'),
    'category' => __('Category bar surface color.', 'mima-menu-builder'),
    'category_active' => __('Selected category background.', 'mima-menu-builder'),
];
$color_groups = [
    'base' => [
        'title' => __('Base Colors', 'mima-menu-builder'),
        'description' => __('Main background and text colors.', 'mima-menu-builder'),
        'keys' => ['bg', 'surface', 'card', 'text', 'muted'],
    ],
    'brand' => [
        'title' => __('Brand Colors', 'mima-menu-builder'),
        'description' => __('Highlights, buttons, prices, and active colors.', 'mima-menu-builder'),
        'keys' => ['accent', 'accent_soft', 'price', 'button', 'button_text'],
    ],
    'details' => [
        'title' => __('Details', 'mima-menu-builder'),
        'description' => __('Borders and category bar colors.', 'mima-menu-builder'),
        'keys' => ['border', 'category', 'category_active'],
    ],
];
?>
<div class="wrap mimamenu-theme-customizer-page">
    <div class="mmtc-hero">
        <div>
            <span class="mmtc-eyebrow"><?php echo esc_html__('Theme Customizer', 'mima-menu-builder'); ?></span>
            <h1><?php echo esc_html__('Theme Customizer', 'mima-menu-builder'); ?></h1>
            <p><?php echo esc_html__('Choose a preset, adjust the details, and preview your digital menu before saving.', 'mima-menu-builder'); ?></p>
        </div>
    </div>

    <?php $mimamenu_theme_customizer_msg = sanitize_key((string) filter_input(INPUT_GET, 'msg', FILTER_UNSAFE_RAW)); ?>
    <?php if ('saved' === $mimamenu_theme_customizer_msg) : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Theme customizer settings saved.', 'mima-menu-builder'); ?></p></div>
    <?php elseif ('error' === $mimamenu_theme_customizer_msg) : ?>
        <div class="notice notice-error is-dismissible"><p><?php echo esc_html__('Could not save theme customizer settings.', 'mima-menu-builder'); ?></p></div>
    <?php endif; ?>

    <div class="mmtc-layout">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="mmtc-panel" data-saved-preset="<?php echo esc_attr($current_preset); ?>" data-saved-colors="<?php echo esc_attr(wp_json_encode($saved_colors)); ?>" data-saved-layout="<?php echo esc_attr(wp_json_encode($saved_layout)); ?>" data-saved-card="<?php echo esc_attr(wp_json_encode($saved_card)); ?>" data-saved-category="<?php echo esc_attr(wp_json_encode($saved_category)); ?>" data-saved-badge="<?php echo esc_attr(wp_json_encode($saved_badge)); ?>" data-saved-top-controls="<?php echo esc_attr(wp_json_encode($saved_top_controls)); ?>">
            <?php wp_nonce_field('mimamenu_save_theme_customizer', 'mimamenu_theme_customizer_nonce'); ?>
            <input type="hidden" name="action" value="mimamenu_save_theme_customizer">

            <div class="mmtc-global-savebar">
                <div class="mmtc-global-savebar-text">
                    <strong><?php echo esc_html__('Theme changes', 'mima-menu-builder'); ?></strong>
                    <span><?php echo esc_html__('Preview updates instantly. Save when you are happy with the result.', 'mima-menu-builder'); ?></span>
                </div>
                <div class="mmtc-save-actions">
                    <span class="mmtc-save-state" data-saved-preset="<?php echo esc_attr($current_preset); ?>" data-saved-colors="<?php echo esc_attr(wp_json_encode($saved_colors)); ?>" data-saved-layout="<?php echo esc_attr(wp_json_encode($saved_layout)); ?>" data-saved-card="<?php echo esc_attr(wp_json_encode($saved_card)); ?>" data-saved-category="<?php echo esc_attr(wp_json_encode($saved_category)); ?>" data-saved-badge="<?php echo esc_attr(wp_json_encode($saved_badge)); ?>" data-saved-top-controls="<?php echo esc_attr(wp_json_encode($saved_top_controls)); ?>"><?php echo esc_html__('Saved', 'mima-menu-builder'); ?></span>
                    <button type="button" class="mmtc-btn mmtc-btn-ghost" data-mmtc-reset-default title="<?php echo esc_attr__('Reset all customizer settings to the plugin default.', 'mima-menu-builder'); ?>"><?php echo esc_html__('Reset All', 'mima-menu-builder'); ?></button>
                    <button type="submit" class="mmtc-btn mmtc-btn-primary"><?php echo esc_html__('Save Changes', 'mima-menu-builder'); ?></button>
                </div>
            </div>

            <div class="mmtc-section-head">
                <div>
                    <h2><?php echo esc_html__('1. Presets', 'mima-menu-builder'); ?></h2>
                    <p><?php echo esc_html__('Start with a ready-made style, then fine-tune colors, layout, cards, and categories.', 'mima-menu-builder'); ?></p>
                </div>
            </div>

            <div class="mmtc-presets">
                <?php foreach ($presets as $slug => $preset) :
                    $slug = sanitize_key($slug);
                    $vars = isset($preset['vars']) && is_array($preset['vars']) ? $preset['vars'] : [];
                    $preset_layout = function_exists('mimamenu_theme_customizer_sanitize_layout') ? mimamenu_theme_customizer_sanitize_layout($preset['layout'] ?? []) : [];
                    $preset_card = function_exists('mimamenu_theme_customizer_sanitize_card') ? mimamenu_theme_customizer_sanitize_card($preset['card'] ?? []) : [];
                    $preset_category = function_exists('mimamenu_theme_customizer_sanitize_category') ? mimamenu_theme_customizer_sanitize_category($preset['category'] ?? []) : [];
                    $checked = $current_preset === $slug;
                    $colors = [];
                    foreach (['bg', 'card', 'accent', 'button'] as $key) {
                        $color = isset($vars[$key]) ? sanitize_hex_color($vars[$key]) : '';
                        if ($color) {
                            $colors[] = $color;
                        }
                    }
                    ?>
                    <label class="mmtc-preset-card <?php echo $checked ? 'is-active' : ''; ?>" data-preset="<?php echo esc_attr($slug); ?>" data-vars="<?php echo esc_attr(wp_json_encode($to_preview_vars($vars))); ?>" data-layout="<?php echo esc_attr(wp_json_encode($preset_layout)); ?>" data-card="<?php echo esc_attr(wp_json_encode($preset_card)); ?>" data-category="<?php echo esc_attr(wp_json_encode($preset_category)); ?>">
                        <input type="radio" name="preset" value="<?php echo esc_attr($slug); ?>" <?php checked($checked); ?>>
                        <span class="mmtc-preset-top">
                            <strong><?php echo esc_html($preset['name'] ?? ucfirst($slug)); ?></strong>
                            <span><?php echo $checked ? esc_html__('Active', 'mima-menu-builder') : esc_html__('Select', 'mima-menu-builder'); ?></span>
                        </span>
                        <span class="mmtc-preset-desc"><?php echo esc_html($preset['description'] ?? ''); ?></span>
                        <span class="mmtc-swatches">
                            <?php foreach ($colors as $color) : ?>
                                <i style="background:<?php echo esc_attr($color); ?>"></i>
                            <?php endforeach; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <section class="mmtc-color-section">
                <div class="mmtc-color-head">
                    <div>
                        <h2><?php echo esc_html__('2. Colors', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Set the main menu colors. Use presets first, then adjust only what you need.', 'mima-menu-builder'); ?></p>
                    </div>
                    <button type="button" class="mmtc-btn mmtc-btn-secondary" data-mmtc-reset-colors title="<?php echo esc_attr__('Reset colors to the selected preset only.', 'mima-menu-builder'); ?>"><?php echo esc_html__('Reset Colors', 'mima-menu-builder'); ?></button>
                </div>

                <div class="mmtc-color-groups">
                    <?php foreach ($color_groups as $group) : ?>
                        <div class="mmtc-color-group">
                            <div class="mmtc-color-group-head">
                                <strong><?php echo esc_html($group['title']); ?></strong>
                                <span><?php echo esc_html($group['description']); ?></span>
                            </div>
                            <div class="mmtc-color-grid">
                                <?php foreach ($group['keys'] as $key) :
                                    $key = sanitize_key($key);
                                    if (!isset($color_keys[$key])) {
                                        continue;
                                    }
                                    $label = $color_keys[$key];
                                    $value = isset($active_vars[$key]) ? sanitize_hex_color($active_vars[$key]) : '#ffffff';
                                    if (!$value) {
                                        $value = '#ffffff';
                                    }
                                    ?>
                                    <div class="mmtc-color-field">
                                        <div class="mmtc-color-meta">
                                            <strong class="mmtc-color-label"><?php echo esc_html($label); ?></strong>
                                            <span class="mmtc-color-desc"><?php echo esc_html($color_descriptions[$key] ?? __('Theme color token.', 'mima-menu-builder')); ?></span>
                                            <code data-color-value="<?php echo esc_attr($key); ?>"><?php echo esc_html(strtoupper($value)); ?></code>
                                        </div>
                                        <div class="mmtc-color-control">
                                            <input type="text" class="mmtc-color-picker" name="colors[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-default-color="<?php echo esc_attr($value); ?>" data-color-key="<?php echo esc_attr($key); ?>">
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="mmtc-layout-settings-section">
                <div class="mmtc-layout-head">
                    <div>
                        <h2><?php echo esc_html__('3. Layout', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Control menu width, columns, spacing, and mobile density.', 'mima-menu-builder'); ?></p>
                    </div>
                    <span class="mmtc-mini-note"><?php echo esc_html__('Preview updates instantly', 'mima-menu-builder'); ?></span>
                </div>

                <div class="mmtc-layout-controls">
                    <?php foreach ($layout_options as $key => $option) :
                        $key = sanitize_key($key);
                        $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
                        $current_value = sanitize_key($saved_layout[$key] ?? ($option['default'] ?? ''));
                        ?>
                        <fieldset class="mmtc-layout-group">
                            <legend><?php echo esc_html($option['label'] ?? ucwords(str_replace('_', ' ', $key))); ?></legend>
                            <div class="mmtc-layout-choice-grid">
                                <?php foreach ($choices as $value => $choice) :
                                    $value = sanitize_key($value);
                                    $checked = $current_value === $value;
                                    ?>
                                    <label class="mmtc-layout-choice <?php echo $checked ? 'is-selected' : ''; ?>">
                                        <input type="radio" name="layout[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-layout-key="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span>
                                            <strong><?php echo esc_html($choice['label'] ?? ucfirst($value)); ?></strong>
                                            <em><?php echo esc_html($choice['description'] ?? ''); ?></em>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>


            <section class="mmtc-card-style-section">
                <div class="mmtc-card-head">
                    <div>
                        <h2><?php echo esc_html__('4. Cards', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Adjust item card layout, images, corners, shadows, borders, and hover behavior.', 'mima-menu-builder'); ?></p>
                    </div>
                    <span class="mmtc-mini-note"><?php echo esc_html__('Preview updates instantly', 'mima-menu-builder'); ?></span>
                </div>

                <div class="mmtc-card-controls">
                    <?php foreach ($card_options as $key => $option) :
                        $key = sanitize_key($key);
                        $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
                        $current_value = sanitize_key($saved_card[$key] ?? ($option['default'] ?? ''));
                        ?>
                        <fieldset class="mmtc-card-group">
                            <legend><?php echo esc_html($option['label'] ?? ucwords(str_replace('_', ' ', $key))); ?></legend>
                            <div class="mmtc-card-choice-grid">
                                <?php foreach ($choices as $value => $choice) :
                                    $value = sanitize_key($value);
                                    $checked = $current_value === $value;
                                    ?>
                                    <label class="mmtc-card-choice <?php echo $checked ? 'is-selected' : ''; ?>">
                                        <input type="radio" name="card[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-card-key="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span>
                                            <strong><?php echo esc_html($choice['label'] ?? ucfirst($value)); ?></strong>
                                            <em><?php echo esc_html($choice['description'] ?? ''); ?></em>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="mmtc-category-style-section">
                <div class="mmtc-category-head">
                    <div>
                        <h2><?php echo esc_html__('5. Categories', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Customize the category bar layout, thumbnails, active style, and shadow.', 'mima-menu-builder'); ?></p>
                    </div>
                    <span class="mmtc-mini-note"><?php echo esc_html__('Preview updates instantly', 'mima-menu-builder'); ?></span>
                </div>

                <div class="mmtc-category-controls">
                    <?php foreach ($category_options as $key => $option) :
                        $key = sanitize_key($key);
                        $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
                        $current_value = sanitize_key($saved_category[$key] ?? ($option['default'] ?? ''));
                        ?>
                        <fieldset class="mmtc-category-group">
                            <legend><?php echo esc_html($option['label'] ?? ucwords(str_replace('_', ' ', $key))); ?></legend>
                            <div class="mmtc-category-choice-grid">
                                <?php foreach ($choices as $value => $choice) :
                                    $value = sanitize_key($value);
                                    $checked = $current_value === $value;
                                    ?>
                                    <label class="mmtc-category-choice <?php echo $checked ? 'is-selected' : ''; ?>">
                                        <input type="radio" name="category[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-category-key="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span>
                                            <strong><?php echo esc_html($choice['label'] ?? ucfirst($value)); ?></strong>
                                            <em><?php echo esc_html($choice['description'] ?? ''); ?></em>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="mmtc-top-controls-section">
                <div class="mmtc-top-controls-head">
                    <div>
                        <h2><?php echo esc_html__('6. Top Controls', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Show, hide, or automatically manage language and currency selectors.', 'mima-menu-builder'); ?></p>
                    </div>
                    <span class="mmtc-mini-note"><?php echo esc_html__('Preview updates instantly', 'mima-menu-builder'); ?></span>
                </div>

                <div class="mmtc-top-controls">
                    <?php foreach ($top_controls_options as $key => $option) :
                        $key = sanitize_key($key);
                        $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
                        $current_value = sanitize_key($saved_top_controls[$key] ?? ($option['default'] ?? 'auto'));
                        ?>
                        <fieldset class="mmtc-top-control-group">
                            <legend><?php echo esc_html($option['label'] ?? ucwords(str_replace('_', ' ', $key))); ?></legend>
                            <div class="mmtc-top-control-choice-grid">
                                <?php foreach ($choices as $value => $choice) :
                                    $value = sanitize_key($value);
                                    $checked = $current_value === $value;
                                    ?>
                                    <label class="mmtc-top-control-choice <?php echo $checked ? 'is-selected' : ''; ?>">
                                        <input type="radio" name="top_controls[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-top-control-key="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span>
                                            <strong><?php echo esc_html($choice['label'] ?? ucfirst($value)); ?></strong>
                                            <em><?php echo esc_html($choice['description'] ?? ''); ?></em>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="mmtc-badge-style-section">
                <div class="mmtc-badge-head">
                    <div>
                        <h2><?php echo esc_html__('7. Best Seller Badge', 'mima-menu-builder'); ?></h2>
                        <p><?php echo esc_html__('Customize the badge text, colors, corners, and display style.', 'mima-menu-builder'); ?></p>
                    </div>
                    <span class="mmtc-mini-note"><?php echo esc_html__('Preview updates instantly', 'mima-menu-builder'); ?></span>
                </div>

                <div class="mmtc-badge-text-row">
                    <label class="mmtc-text-field">
                        <span><?php echo esc_html__('Badge Text', 'mima-menu-builder'); ?></span>
                        <input type="text" name="badge[badge_text]" value="<?php echo esc_attr($saved_badge['badge_text'] ?? 'BEST SELLER'); ?>" maxlength="32" data-badge-key="badge_text">
                    </label>
                </div>

                <div class="mmtc-badge-color-grid">
                    <?php
                    $badge_color_fields = [
                        'badge_bg' => __('Badge Background', 'mima-menu-builder'),
                        'badge_text_color' => __('Badge Text Color', 'mima-menu-builder'),
                        'badge_border_color' => __('Badge Border Color', 'mima-menu-builder'),
                    ];
                    foreach ($badge_color_fields as $badge_color_key => $badge_color_label) :
                        $badge_color_value = sanitize_hex_color($saved_badge[$badge_color_key] ?? '') ?: '#ffffff';
                    ?>
                        <div class="mmtc-color-field mmtc-badge-color-field">
                            <div class="mmtc-color-meta">
                                <strong class="mmtc-color-label"><?php echo esc_html($badge_color_label); ?></strong>
                                <span class="mmtc-color-desc"><?php echo esc_html__('Used by the selected badge style.', 'mima-menu-builder'); ?></span>
                                <code data-badge-color-value="<?php echo esc_attr($badge_color_key); ?>"><?php echo esc_html(strtoupper($badge_color_value)); ?></code>
                            </div>
                            <div class="mmtc-color-control">
                                <input type="text" class="mmtc-color-picker mmtc-badge-color-picker" name="badge[<?php echo esc_attr($badge_color_key); ?>]" value="<?php echo esc_attr($badge_color_value); ?>" data-default-color="<?php echo esc_attr($badge_color_value); ?>" data-badge-key="<?php echo esc_attr($badge_color_key); ?>">
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mmtc-badge-controls">
                    <?php foreach ($badge_options as $key => $option) :
                        $key = sanitize_key($key);
                        $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
                        $current_value = sanitize_key($saved_badge[$key] ?? ($option['default'] ?? ''));
                        ?>
                        <fieldset class="mmtc-badge-group">
                            <legend><?php echo esc_html($option['label'] ?? ucwords(str_replace('_', ' ', $key))); ?></legend>
                            <div class="mmtc-badge-choice-grid">
                                <?php foreach ($choices as $value => $choice) :
                                    $value = sanitize_key($value);
                                    $checked = $current_value === $value;
                                    ?>
                                    <label class="mmtc-badge-choice <?php echo $checked ? 'is-selected' : ''; ?>" <?php echo $key === 'badge_style' ? 'data-badge-style-preview="' . esc_attr($value) . '"' : ''; ?>>
                                        <input type="radio" name="badge[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" data-badge-key="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span>
                                            <strong><?php echo esc_html($choice['label'] ?? ucfirst($value)); ?></strong>
                                            <em><?php echo esc_html($choice['description'] ?? ''); ?></em>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

        </form>

        <aside class="mmtc-preview-card" data-mmtc-preview-shell data-device="mobile">
            <div class="mmtc-preview-head">
                <div>
                    <strong><?php echo esc_html__('Quick Mobile Preview', 'mima-menu-builder'); ?></strong>
                    <span><?php echo esc_html__('Quick phone preview. Use Expand for desktop and tablet.', 'mima-menu-builder'); ?></span>
                </div>
                <div class="mmtc-preview-actions">
                    <button type="button" class="mmtc-btn mmtc-btn-secondary mmtc-btn-small" data-mmtc-expand-preview><?php echo esc_html__('Expand', 'mima-menu-builder'); ?></button>
                    <a class="mmtc-btn mmtc-btn-primary mmtc-btn-small" data-mmtc-open-preview href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('View', 'mima-menu-builder'); ?></a>
                </div>
            </div>
            <div class="mmtc-preview-stage mmtc-quick-mobile-stage">
                <iframe class="mmtc-preview-frame" data-preview-base="<?php echo esc_url($preview_url); ?>" src="<?php echo esc_url($preview_url); ?>" loading="eager"></iframe>
            </div>
        </aside>
    </div>

    <div class="mmtc-preview-modal" data-mmtc-preview-modal hidden>
        <div class="mmtc-preview-modal-panel" data-mmtc-preview-shell data-device="desktop" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Expanded live preview', 'mima-menu-builder'); ?>">
            <div class="mmtc-preview-modal-head">
                <div>
                    <strong><?php echo esc_html__('Expanded Preview', 'mima-menu-builder'); ?></strong>
                    <span><?php echo esc_html__('Test the menu at realistic desktop, tablet, and mobile widths.', 'mima-menu-builder'); ?></span>
                </div>
                <div class="mmtc-preview-actions">
                    <button type="button" class="mmtc-btn mmtc-btn-secondary mmtc-btn-small" data-mmtc-close-preview><?php echo esc_html__('Close', 'mima-menu-builder'); ?></button>
                </div>
            </div>
            <div class="mmtc-device-tabs" role="group" aria-label="<?php echo esc_attr__('Expanded preview size', 'mima-menu-builder'); ?>">
                <button type="button" class="is-active" data-mmtc-device="desktop"><?php echo esc_html__('Desktop', 'mima-menu-builder'); ?></button>
                <button type="button" data-mmtc-device="tablet"><?php echo esc_html__('Tablet', 'mima-menu-builder'); ?></button>
                <button type="button" data-mmtc-device="mobile"><?php echo esc_html__('Mobile', 'mima-menu-builder'); ?></button>
            </div>
            <div class="mmtc-preview-stage">
                <iframe class="mmtc-preview-frame mmtc-preview-frame-modal" data-preview-base="<?php echo esc_url($preview_url); ?>" loading="lazy"></iframe>
            </div>
        </div>
    </div>
</div>

<?php
    }
}

mimamenu_render_theme_customizer_page();
