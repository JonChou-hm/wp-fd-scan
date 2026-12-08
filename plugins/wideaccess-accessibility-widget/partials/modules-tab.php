<?php
/**
 * Admin Modules tab partial for the WideAccess plugin.
 *
 * Renders the settings UI for enabling/disabling accessibility modules, grouped by:
 * - Profiles
 * - Text & Spacing
 * - Visual Adjustments
 * - Navigation & Focus
 *
 * Each module entry defines:
 * - name: Display label shown in the UI
 * - description: Short helper text
 * - icon: Filename under assets/svg/plugin/design/
 * - is_pro: Whether feature requires a premium plan
 * - enabled: Current stored value from wideaccess_get_setting(...)
 *
 * This file outputs form controls only; saving is handled by the parent admin page.
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly


// Base URL for module icons; files live in assets/svg/plugin/design/
$wideaccess_icon_base_url = WIDEACCESS_PLUGIN_URL . 'assets/svg/plugin/modules/';

// Get current module settings
// Profiles modules configuration
$wideaccess_profiles_modules = [
    'profiles_enabled' => [
        'name' => 'Accessibility Profiles',
        'description' => 'Enable accessibility profiles that provide users with pre-configured sets of modules tailored for specific needs.',
        'icon' => 'profiles.svg', // You may need to add this icon
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('wideaccess_profiles_enabled', '0')
    ]
];

// Text & Spacing modules configuration
$wideaccess_text_spacing_modules = [
    'text_size' => [
        'name' => 'Text Size',
        'description' => 'Toggle increase and decrease text size features for better readability.',
        'icon' => 'text-size.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_text_size', '1')
    ],
    'letter_spacing' => [
        'name' => 'Letter Spacing',
        'description' => 'Toggle increase and decrease letter spacing for improved readability.',
        'icon' => 'letter-spacing.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_letter_spacing', '1')
    ],
    'line_height' => [
        'name' => 'Line Height',
        'description' => 'Toggle increase and decrease line height for better text clarity.',
        'icon' => 'line-height.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_line_height', '1')
    ],
    'readable_font' => [
        'name' => 'Readable Font',
        'description' => 'Switch to a clearer, easy-to-read font for improved text accessibility.',
        'icon' => 'readable-font.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_readable_font', '1')
    ],
    'text_magnifier' => [
        'name' => 'Text Magnifier',
        'description' => 'Magnify selected text for enhanced readability and accessibility.',
        'icon' => 'text-magnifier.svg',
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('module_text_magnifier', '0')
    ],
    'aligned_text' => [
        'name' => 'Aligned Text',
        'description' => 'Adjust text alignment for improved structure and readability.',
        'icon' => 'aligned-text.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_aligned_text', '1')
    ],
    'text_to_speech' => [
        'name' => 'Text to Speech',
        'description' => 'Convert text content to speech for audio accessibility.',
        'icon' => 'text-to-speech.svg',
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('module_text_to_speech', '0')
    ],
    'dyslexia_mode' => [
        'name' => 'Dyslexia Mode',
        'description' => 'Use specialized fonts and settings designed for dyslexic users.',
        'icon' => 'dyslexia-font.svg',
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('module_dyslexia_mode', '0')
    ]
];

// Visual Adjustments modules configuration
$wideaccess_visual_adjustments_modules = [
    'high_contrast' => [
        'name' => 'High Contrast',
        'description' => 'Increase contrast between text and background for better visibility.',
        'icon' => 'high-contrast.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_high_contrast', '1')
    ],
    'grayscale_mode' => [
        'name' => 'Grayscale Mode',
        'description' => 'Convert all colors to grayscale for reduced visual stimulation.',
        'icon' => 'grayscale.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_grayscale_mode', '0')
    ],
    'low_saturation' => [
        'name' => 'Low Saturation',
        'description' => 'Reduce color saturation for a more subdued visual experience.',
        'icon' => 'low-saturation.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_low_saturation', '0')
    ],
    'high_saturation' => [
        'name' => 'High Saturation',
        'description' => 'Increase color saturation for more vibrant visual experience.',
        'icon' => 'high-saturation.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_high_saturation', '0')
    ],
    'hide_media' => [
        'name' => 'Hide Media',
        'description' => 'Hide images, videos, and other media elements for distraction-free reading.',
        'icon' => 'hide-media.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_hide_media', '0')
    ]
];

// Navigation & Focus modules configuration
$wideaccess_navigation_focus_modules = [
    'highlight_links' => [
        'name' => 'Highlight Links',
        'description' => 'Easily identify clickable links with visual enhancements for better navigation.',
        'icon' => 'highlight-links.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_highlight_links', '1')
    ],
    'focus_tunnel' => [
        'name' => 'Focus Tunnel',
        'description' => 'Highlight focused elements to improve navigation and attention.',
        'icon' => 'focus-tunnel.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_focus_tunnel', '0')
    ],
    'reading_line' => [
        'name' => 'Reading Line',
        'description' => 'Add black and white reading lines to help track text while reading.',
        'icon' => 'reading-line.svg',
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('module_reading_line', '0')
    ],
    'big_cursor' => [
        'name' => 'Big Cursor',
        'description' => 'Enhance visibility with big black and white cursors for easier navigation.',
        'icon' => 'big-cursor.svg',
        'is_pro' => false,
        'enabled' => wideaccess_get_setting('module_big_cursor', '1')
    ],
    'mute_sounds' => [
        'name' => 'Mute Sounds',
        'description' => 'Disable all audio elements for a quieter browsing experience.',
        'icon' => 'mute-sounds.svg',
        'is_pro' => true,
        'enabled' => wideaccess_get_setting('module_mute_sounds', '0')
    ]
];
?>

<div class="wideaccess-modules-container">
    <!-- Profiles Modules -->
    <div class="wideaccess-card">
        <h3>Profiles</h3>
        <div class="modules-grid">
            <?php foreach ($wideaccess_profiles_modules as $wideaccess_key => $wideaccess_module): ?>
                <div class="module-item">
                    <div class="module-icon">
                        <?php 
                        $wideaccess_icon_path = WIDEACCESS_PLUGIN_DIR . 'assets/svg/plugin/modules/' . $wideaccess_module['icon'];
                        if (file_exists($wideaccess_icon_path)): ?>
                            <img src="<?php echo esc_url($wideaccess_icon_base_url . $wideaccess_module['icon']); ?>" alt="<?php echo esc_attr($wideaccess_module['name']); ?>" />
                        <?php else: ?>
                            <!-- Fallback: use a generic icon or placeholder -->
                            <div style="width: 38px; height: 38px; background: #e0e7ff; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="9" cy="7" r="4"></circle>
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                                </svg>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="module-content">
                        <div class="module-header">
                            <h4><?php echo esc_html($wideaccess_module['name']); ?></h4>
                            <?php if ($wideaccess_module['is_pro'] && !wideaccess_is_premium()): ?>
                                <span class="pro-badge">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p class="module-description"><?php echo esc_html($wideaccess_module['description']); ?></p>
                    </div>
                    <div class="module-toggle">
                        <label class="toggle-switch">
                            <input type="checkbox" name="wideaccess_profiles_enabled" value="1" <?php checked($wideaccess_module['enabled'], '1'); ?> <?php echo esc_attr(($wideaccess_module['is_pro'] && !wideaccess_is_premium()) ? 'disabled' : ''); ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Text & Spacing Modules -->
    <div class="wideaccess-card">
        <h3>Text & Spacing</h3>
        <div class="modules-grid">
            <?php foreach ($wideaccess_text_spacing_modules as $wideaccess_key => $wideaccess_module): ?>
                <div class="module-item">
                    <div class="module-icon">
                        <img src="<?php echo esc_url($wideaccess_icon_base_url . $wideaccess_module['icon']); ?>" alt="<?php echo esc_attr($wideaccess_module['name']); ?>" />
                    </div>
                    <div class="module-content">
                        <div class="module-header">
                            <h4><?php echo esc_html($wideaccess_module['name']); ?></h4>
                            <?php if ($wideaccess_module['is_pro'] && !wideaccess_is_premium()): ?>
                                <span class="pro-badge">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p class="module-description"><?php echo esc_html($wideaccess_module['description']); ?></p>
                    </div>
                    <div class="module-toggle">
                        <label class="toggle-switch">
                            <input type="checkbox" name="module_<?php echo esc_attr($wideaccess_key); ?>" value="1" <?php checked($wideaccess_module['enabled'], '1'); ?> <?php echo esc_attr(($wideaccess_module['is_pro'] && !wideaccess_is_premium()) ? 'disabled' : ''); ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Visual Adjustments Modules -->
    <div class="wideaccess-card">
        <h3>Visual Adjustments</h3>
        <div class="modules-grid">
            <?php foreach ($wideaccess_visual_adjustments_modules as $wideaccess_key => $wideaccess_module): ?>
                <div class="module-item">
                    <div class="module-icon">
                        <img src="<?php echo esc_url($wideaccess_icon_base_url . $wideaccess_module['icon']); ?>" alt="<?php echo esc_attr($wideaccess_module['name']); ?>" />
                    </div>
                    <div class="module-content">
                        <div class="module-header">
                            <h4><?php echo esc_html($wideaccess_module['name']); ?></h4>
                            <?php if ($wideaccess_module['is_pro'] && !wideaccess_is_premium()): ?>
                                <span class="pro-badge">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p class="module-description"><?php echo esc_html($wideaccess_module['description']); ?></p>
                    </div>
                    <div class="module-toggle">
                        <label class="toggle-switch">
                            <input type="checkbox" name="module_<?php echo esc_attr($wideaccess_key); ?>" value="1" <?php checked($wideaccess_module['enabled'], '1'); ?> <?php echo esc_attr(($wideaccess_module['is_pro'] && !wideaccess_is_premium()) ? 'disabled' : ''); ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Navigation & Focus Modules -->
    <div class="wideaccess-card">
        <h3>Navigation & Focus</h3>
        <div class="modules-grid">
            <?php foreach ($wideaccess_navigation_focus_modules as $wideaccess_key => $wideaccess_module): ?>
                <div class="module-item">
                    <div class="module-icon">
                        <img src="<?php echo esc_url($wideaccess_icon_base_url . $wideaccess_module['icon']); ?>" alt="<?php echo esc_attr($wideaccess_module['name']); ?>" />
                    </div>
                    <div class="module-content">
                        <div class="module-header">
                            <h4><?php echo esc_html($wideaccess_module['name']); ?></h4>
                            <?php if ($wideaccess_module['is_pro'] && !wideaccess_is_premium()): ?>
                                <span class="pro-badge">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p class="module-description"><?php echo esc_html($wideaccess_module['description']); ?></p>
                    </div>
                    <div class="module-toggle">
                        <label class="toggle-switch">
                            <!-- Disable toggle in UI if module requires premium and the site is not premium -->
                            <input type="checkbox" name="module_<?php echo esc_attr($wideaccess_key); ?>" value="1" <?php checked($wideaccess_module['enabled'], '1'); ?> <?php echo esc_attr(($wideaccess_module['is_pro'] && !wideaccess_is_premium()) ? 'disabled' : ''); ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
