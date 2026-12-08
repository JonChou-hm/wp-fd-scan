<?php
/**
 * Admin Design tab partial for the WideAccess plugin.
 *
 * Renders the settings UI for configuring the front-end accessibility widget:
 * - Icon selection (built-in icons only)
 * - Icon size presets and custom slider
 * - Widget color selection
 * - Language settings (auto-detect premium) or manual default language
 * - Footer settings (hide "Powered by" badge - premium)
 * - Per-device position, offsets, and hide toggles
 *
 * Values are read using wideaccess_get_setting(...) and written by the parent
 * admin page form handler. This file only outputs the form controls/markup.
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Load current settings with sensible defaults
$wideaccess_current_icon = wideaccess_get_setting('wideaccess_icon', 'accessibility-icon-1');
$wideaccess_current_color = wideaccess_get_setting('wideaccess_icon_color', '#0048ff');
$wideaccess_current_size = wideaccess_get_setting('wideaccess_icon_size', '50');
$wideaccess_current_desktop_pos = wideaccess_get_setting('wideaccess_desktop_position', 'bottom-right');
$wideaccess_current_tablet_pos = wideaccess_get_setting('wideaccess_tablet_position', 'bottom-right');
$wideaccess_current_mobile_pos = wideaccess_get_setting('wideaccess_mobile_position', 'bottom-right');
$wideaccess_current_vertical_offset = wideaccess_get_setting('wideaccess_vertical_offset', '20');
$wideaccess_current_horizontal_offset = wideaccess_get_setting('wideaccess_horizontal_offset', '20');
$wideaccess_hide_desktop = wideaccess_get_setting('wideaccess_hide_desktop', '0');
$wideaccess_hide_tablet = wideaccess_get_setting('wideaccess_hide_tablet', '0');
$wideaccess_hide_mobile = wideaccess_get_setting('wideaccess_hide_mobile', '0');

// Available built-in icons; files expected at assets/svg/plugin/design/{key}.svg
$wideaccess_available_icons = [
    'accessibility-icon-1' => 'Accessibility Icon 1',
    'accessibility-icon-2' => 'Accessibility Icon 2',
    'accessibility-icon-3' => 'Accessibility Icon 3',
    'accessibility-icon-4' => 'Accessibility Icon 4'
];

// Position options
$wideaccess_position_options = [
    'top-left' => 'Top Left',
    'top-center' => 'Top Center',
    'top-right' => 'Top Right',
    'bottom-left' => 'Bottom Left',
    'bottom-center' => 'Bottom Center',
    'bottom-right' => 'Bottom Right',
    'left-center' => 'Left Center',
    'right-center' => 'Right Center'
];
?>

<div class="wideaccess-card">
    <h3>Widget Design</h3>
    
    <!-- Icons Section -->
    <div class="wideaccess-section">
        <h4>Icons</h4>
        <div class="icon-grid">
            <?php 
            foreach ($wideaccess_available_icons as $wideaccess_icon_key => $wideaccess_icon_name): ?>
                <div class="icon-option <?php echo esc_attr($wideaccess_current_icon === $wideaccess_icon_key ? 'selected' : ''); ?>">
                    <input type="radio" name="wideaccess_icon" value="<?php echo esc_attr($wideaccess_icon_key); ?>" id="icon-<?php echo esc_attr($wideaccess_icon_key); ?>" <?php checked($wideaccess_current_icon, $wideaccess_icon_key); ?>>
                    <label for="icon-<?php echo esc_attr($wideaccess_icon_key); ?>" class="icon-preview">
                        <div class="icon-circle" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>">
                            <img src="<?php echo esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/design/' . esc_attr($wideaccess_icon_key) . '.svg'); ?>" alt="<?php echo esc_attr($wideaccess_icon_name); ?>" />
                        </div>
                    </label>
                    <div class="icon-checkmark">✓</div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Icon Size Section -->
    <div class="wideaccess-section">
        <h4>Icon Size</h4>
        <div class="size-options-with-slider">
            <div class="size-presets">
                <div class="size-preset <?php echo esc_attr($wideaccess_current_size === '45' ? 'selected' : ''); ?>">
                    <input type="radio" name="wideaccess_icon_size" value="45" id="size-small" <?php checked($wideaccess_current_size, '45'); ?>>
                    <label for="size-small" class="size-preview">
                        <div class="icon-circle" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: 45px; height: 45px;">
                            <?php $wideaccess_icon_src = WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/design/' . esc_attr($wideaccess_current_icon) . '.svg'; ?>
                            <img src="<?php echo esc_url($wideaccess_icon_src); ?>" alt="Small" style="width: 24px; height: 24px; filter: brightness(0) invert(1);" />
                        </div>
                    </label>
                    <div class="size-checkmark">✓</div>
                </div>
                <div class="size-preset <?php echo esc_attr($wideaccess_current_size === '60' ? 'selected' : ''); ?>">
                    <input type="radio" name="wideaccess_icon_size" value="60" id="size-medium" <?php checked($wideaccess_current_size, '60'); ?>>
                    <label for="size-medium" class="size-preview">
                        <div class="icon-circle" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: 60px; height: 60px;">
                            <img src="<?php echo esc_url($wideaccess_icon_src); ?>" alt="Medium" style="width: 32px; height: 32px; filter: brightness(0) invert(1);" />
                        </div>
                    </label>
                    <div class="size-checkmark">✓</div>
                </div>
                <div class="size-preset <?php echo esc_attr($wideaccess_current_size === '75' ? 'selected' : ''); ?>">
                    <input type="radio" name="wideaccess_icon_size" value="75" id="size-large" <?php checked($wideaccess_current_size, '75'); ?>>
                    <label for="size-large" class="size-preview">
                        <div class="icon-circle" style="background-color: <?php echo esc_attr($wideaccess_current_color); ?>; width: 75px; height: 75px;">
                            <img src="<?php echo esc_url($wideaccess_icon_src); ?>" alt="Large" style="width: 40px; height: 40px; filter: brightness(0) invert(1);" />
                        </div>
                    </label>
                    <div class="size-checkmark">✓</div>
                </div>
</div>

            <!-- Custom Size Slider -->
            <div class="custom-size-controls">
                <label for="wideaccess_custom_size">Custom Size (px)</label>
                <div class="size-controls">
                    <input type="range" id="wideaccess_custom_size" name="wideaccess_custom_size" min="20" max="100" value="<?php echo esc_attr($wideaccess_current_size); ?>" class="size-slider">
                    <input type="number" name="wideaccess_icon_size_input" min="20" max="100" value="<?php echo esc_attr($wideaccess_current_size); ?>" class="size-input">
                </div>
                <div class="size-reset">
                    <button type="button" class="reset-size-btn upload-button">Reset</button>
                </div>
            </div>
        </div>
    </div>


    <!-- Color Settings Section -->
    <div class="wideaccess-section">
        <h4>Color Settings</h4>
        <div class="color-picker-container">
            <!-- Preset Color Swatches -->
            <div class="preset-colors">
                <?php 
                $wideaccess_preset_colors = [
                    '#ef4444', '#f97316', '#22c55e', '#06b6d4',
                    '#3b82f6', '#8b5cf6', '#ec4899', '#6b7280'
                ];
                foreach ($wideaccess_preset_colors as $wideaccess_color): ?>
                    <div class="preset-color <?php echo esc_attr($wideaccess_current_color === $wideaccess_color ? 'selected' : ''); ?>" data-color="<?php echo esc_attr($wideaccess_color); ?>" style="background-color: <?php echo esc_attr($wideaccess_color); ?>"></div>
                <?php endforeach; ?>
            </div>
            
            <!-- Hex Code Display -->
            <div class="color-hex-display">
                <input type="text" id="wideaccess_color_hex" class="color-hex" value="<?php echo esc_attr($wideaccess_current_color); ?>">
            </div>
            
            <!-- Gradient Color Picker -->
            <div class="gradient-picker">
                <div class="gradient-bar" id="gradient-picker">
                    <div class="color-indicator" style="left: 50%;"></div>
                </div>
            </div>
            
            <!-- Hidden color input for form submission -->
            <input type="hidden" name="wideaccess_icon_color" id="wideaccess_icon_color" value="<?php echo esc_attr($wideaccess_current_color); ?>">
        </div>
        
        <!-- Color Reset Button (outside container) -->
        <div class="color-reset">
            <button type="button" class="reset-color-btn upload-button">Reset</button>
        </div>
    </div>

    <!-- Language Settings Section -->
    <div class="wideaccess-section">
        <h4>Language Settings</h4>
        <div class="language-settings-container">
            <div class="language-selector">
                <!-- Auto-detect Premium Option -->
                <div class="module-item">
                    <div class="module-content">
                        <div class="module-header">
                            <h4>Auto-detect Browser Language</h4>
                            <?php if (!wideaccess_is_premium()): ?>
                                <span class="pro-badge">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p class="module-description">Widget will automatically detect and use the visitor's browser language setting</p>
                    </div>
                    <div class="module-toggle">
                        <label class="toggle-switch">
                            <?php $wideaccess_auto_enabled = (wideaccess_is_premium() && wideaccess_get_setting('wideaccess_widget_language', 'en') === 'auto'); ?>
                            <input type="checkbox" name="wideaccess_auto_detect" value="1" <?php echo esc_attr($wideaccess_auto_enabled ? 'checked' : ''); ?> <?php echo esc_attr(wideaccess_is_premium() ? '' : 'disabled'); ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- OR Divider -->
                <div class="language-divider">
                    <span>OR</span>
                </div>
                
                <!-- Manual Language Selection -->
                <div class="language-manual-selection">
                    <div class="language-dropdown">
                        <?php 
                        $wideaccess_all_languages = [
                            'en' => 'English',
                            'de' => 'Deutsch',
                            'es' => 'Español',
                            'fr' => 'Français',
                            'it' => 'Italiano',
                            'pl' => 'Polski',
                            'sv' => 'Svenska',
                            'fi' => 'Suomi',
                            'pt' => 'Português',
                            'ro' => 'Română',
                            'sl' => 'Slovenščina',
                            'sk' => 'Slovenčina',
                            'nl' => 'Nederlands',
                            'da' => 'Dansk',
                            'el' => 'Ελληνικά',
                            'cs' => 'Čeština',
                            'hu' => 'Magyar',
                            'lt' => 'Lietuvių',
                            'lv' => 'Latviešu',
                            'et' => 'Eesti',
                            'hr' => 'Hrvatski',
                            'bg' => 'Български',
                            'no' => 'Norsk',
                            'tr' => 'Türkçe',
                            'id' => 'Indonesia',
                            'pt-br' => 'Português (Brasil)',
                            'ja' => '日本語',
                            'ko' => '한국어',
                            'zh' => '中文',
                            'ar' => 'العربية',
                            'ru' => 'Русский',
                            'hi' => 'हिन्दी',
                            'uk' => 'Українська',
                            'sr' => 'Српски',
                            'az' => 'Azərbaycan',
                            'vi' => 'Tiếng Việt',
                            'mk' => 'Македонски',
                            'hy' => 'Հայերեն',
                            'he' => 'עברית',
                            'ur' => 'اردو',
                            'th' => 'ไทย',                     
                        ];
                        ?>
                        <select name="wideaccess_widget_language_manual" id="wideaccess_widget_language_manual" class="language-select" <?php echo esc_attr(((wideaccess_get_setting('wideaccess_widget_language', 'en') === 'auto') && wideaccess_is_premium()) ? 'disabled' : ''); ?>>
                            <?php foreach ($wideaccess_all_languages as $wideaccess_code => $wideaccess_label): ?>
                                <option value="<?php echo esc_attr($wideaccess_code); ?>" <?php selected(wideaccess_get_setting('wideaccess_widget_language', 'en'), $wideaccess_code); ?>><?php echo esc_html($wideaccess_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="language-info">
                            <span class="language-tag">Default</span>
                        </div>
                    </div>
                </div>
                
                <!-- Hidden input for form submission -->
                <input type="hidden" name="wideaccess_widget_language" id="wideaccess_widget_language" value="<?php echo esc_attr(wideaccess_is_premium() ? wideaccess_get_setting('wideaccess_widget_language', 'en') : (wideaccess_get_setting('wideaccess_widget_language', 'en') === 'auto' ? 'en' : wideaccess_get_setting('wideaccess_widget_language', 'en'))); ?>">
                
                <div class="language-description">
                    <p><strong>Default Language:</strong> The selected language will be used as the default when the widget loads, but users will still be able to change the language using the widget's language selector.</p>
                </div>
            </div>
        </div>
    </div>


    <!-- Footer Settings Section -->
    <div class="wideaccess-section">
        <h4>Footer Settings</h4>
        <div class="module-item">
            <div class="module-content">
                <div class="module-header">
                    <h4>Hide "Powered by WideAccess"</h4>
                    <?php if (!wideaccess_is_premium()): ?>
                        <span class="pro-badge">PRO</span>
                    <?php endif; ?>
                </div>
                <p class="module-description">Remove the "Powered by WideAccess" text from the bottom of your widget menu.</p>
            </div>
            <div class="module-toggle">
                <label class="toggle-switch">
                    <input type="checkbox" name="wideaccess_hide_logo" value="1" <?php checked(wideaccess_get_setting('wideaccess_hide_logo', '0'), '1'); ?> <?php echo esc_attr(wideaccess_is_premium() ? '' : 'disabled'); ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>
        </div>
    </div>

    <!-- Icon Position Section -->
    <div class="wideaccess-section">
        <h4>Icon Position</h4>
        
        <!-- Device Selection -->
        <div class="device-selector">
            <button type="button" class="device-tab active" data-device="desktop">
                <span class="device-icon">🖥️</span>
                Desktop
            </button>
            <button type="button" class="device-tab" data-device="tablet">
                <span class="device-icon">📱</span>
                Tablet
            </button>
            <button type="button" class="device-tab" data-device="mobile">
                <span class="device-icon">📱</span>
                Mobile
            </button>
        </div>

        <!-- Desktop Position -->
        <div class="position-content active" data-device="desktop">
            <div class="position-selector">
                <label>Default Position</label>
                <div class="position-grid">
                    <?php 
                    // Positions grid, includes 'center' for preview; selection is disabled for desktop
                    $wideaccess_positions = [
                        'top-left', 'top-center', 'top-right',
                        'left-center', 'center', 'right-center',
                        'bottom-left', 'bottom-center', 'bottom-right'
                    ];
                    ?>
                    <?php foreach ($wideaccess_positions as $wideaccess_value): ?>
                        <div class="position-option">
                            <input type="radio" 
                                   name="wideaccess_desktop_position" 
                                   value="<?php echo esc_attr($wideaccess_value); ?>" 
                                   id="desktop_<?php echo esc_attr($wideaccess_value); ?>"
                                   <?php checked($wideaccess_current_desktop_pos, $wideaccess_value); ?>
                                   <?php echo esc_attr($wideaccess_value === 'center' ? 'disabled' : ''); ?>>
                            <label for="desktop_<?php echo esc_attr($wideaccess_value); ?>"></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="offset-controls">
                <div class="offset-control">
                    <label for="desktop_vertical_offset">Vertical (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_desktop_vertical_offset" id="desktop_vertical_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_desktop_vertical_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="desktop_vertical_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_desktop_vertical_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-control">
                    <label for="desktop_horizontal_offset">Horizontal (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_desktop_horizontal_offset" id="desktop_horizontal_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_desktop_horizontal_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="desktop_horizontal_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_desktop_horizontal_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-reset">
                    <button type="button" class="reset-offsets-btn upload-button" data-device="desktop">Reset</button>
                </div>
            </div>
            
            <div class="hide-option">
                <label class="toggle-switch">
                    <input type="checkbox" name="wideaccess_hide_desktop" value="1" <?php checked($wideaccess_hide_desktop, '1'); ?>>
                    <span class="toggle-slider"></span>
                </label>
                <span class="hide-label">Hide On Desktop</span>
                <p class="hide-description">When enabled, the icon will not be displayed on desktop devices.</p>
            </div>
        </div>

        <!-- Tablet Position -->
        <div class="position-content" data-device="tablet" style="display: none;">
            <div class="position-selector">
                <label>Default Position</label>
                <div class="position-grid">
                    <?php foreach ($wideaccess_positions as $wideaccess_value): ?>
                        <div class="position-option">
                            <input type="radio" 
                                   name="wideaccess_tablet_position" 
                                   value="<?php echo esc_attr($wideaccess_value); ?>" 
                                   id="tablet_<?php echo esc_attr($wideaccess_value); ?>"
                                   <?php checked($wideaccess_current_tablet_pos, $wideaccess_value); ?>>
                            <label for="tablet_<?php echo esc_attr($wideaccess_value); ?>"></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="offset-controls">
                <div class="offset-control">
                    <label for="tablet_vertical_offset">Vertical (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_tablet_vertical_offset" id="tablet_vertical_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_tablet_vertical_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="tablet_vertical_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_tablet_vertical_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-control">
                    <label for="tablet_horizontal_offset">Horizontal (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_tablet_horizontal_offset" id="tablet_horizontal_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_tablet_horizontal_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="tablet_horizontal_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_tablet_horizontal_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-reset">
                    <button type="button" class="reset-offsets-btn upload-button" data-device="tablet">Reset</button>
                </div>
            </div>
            
            <div class="hide-option">
                <label class="toggle-switch">
                    <input type="checkbox" name="wideaccess_hide_tablet" value="1" <?php checked($wideaccess_hide_tablet, '1'); ?>>
                    <span class="toggle-slider"></span>
                </label>
                <span class="hide-label">Hide On Tablet</span>
                <p class="hide-description">When enabled, the icon will not be displayed on tablet devices.</p>
            </div>
        </div>

        <!-- Mobile Position -->
        <div class="position-content" data-device="mobile" style="display: none;">
            <div class="position-selector">
                <label>Default Position</label>
                <div class="position-grid">
                    <?php foreach ($wideaccess_positions as $wideaccess_value): ?>
                        <div class="position-option">
                            <input type="radio" 
                                   name="wideaccess_mobile_position" 
                                   value="<?php echo esc_attr($wideaccess_value); ?>" 
                                   id="mobile_<?php echo esc_attr($wideaccess_value); ?>"
                                   <?php checked($wideaccess_current_mobile_pos, $wideaccess_value); ?>>
                            <label for="mobile_<?php echo esc_attr($wideaccess_value); ?>"></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="offset-controls">
                <div class="offset-control">
                    <label for="mobile_vertical_offset">Vertical (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_mobile_vertical_offset" id="mobile_vertical_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_mobile_vertical_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="mobile_vertical_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_mobile_vertical_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-control">
                    <label for="mobile_horizontal_offset">Horizontal (Default)</label>
                    <div class="slider-group">
                        <input type="range" name="wideaccess_mobile_horizontal_offset" id="mobile_horizontal_offset" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_mobile_horizontal_offset', '20')); ?>" class="offset-slider">
                        <input type="number" class="offset-input" name="mobile_horizontal_input" min="0" max="100" value="<?php echo esc_attr(wideaccess_get_setting('wideaccess_mobile_horizontal_offset', '20')); ?>"> px
                    </div>
                </div>
                
                <div class="offset-reset">
                    <button type="button" class="reset-offsets-btn upload-button" data-device="mobile">Reset</button>
                </div>
            </div>
            
            <div class="hide-option">
                <label class="toggle-switch">
                    <input type="checkbox" name="wideaccess_hide_mobile" value="1" <?php checked($wideaccess_hide_mobile, '1'); ?>>
                    <span class="toggle-slider"></span>
                </label>
                <span class="hide-label">Hide On Mobile</span>
                <p class="hide-description">When enabled, the icon will not be displayed on mobile devices.</p>
            </div>
        </div>
    </div>
</div>
