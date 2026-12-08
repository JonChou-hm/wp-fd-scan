<?php
if (!defined('ABSPATH')) exit;

if (!function_exists('mimamenu_theme_customizer_presets')) {
    function mimamenu_theme_customizer_presets() {
        return [
            'clean' => [
                'name' => __('Clean Light', 'mima-menu-builder'),
                'description' => __('Bright neutral style for most restaurants.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#ffffff',
                    'surface' => '#f8fafc',
                    'card' => '#ffffff',
                    'text' => '#0f172a',
                    'muted' => '#64748b',
                    'border' => '#e8edf4',
                    'accent' => '#2563eb',
                    'accent_soft' => '#eff6ff',
                    'price' => '#0b3b91',
                    'button' => '#ef4444',
                    'button_text' => '#ffffff',
                    'category' => '#ffffff',
                    'category_active' => '#eef6ff',
                    'shadow' => 'soft',
                    'radius' => 'rounded',
                ],
            ],
            'warm' => [
                'name' => __('Warm Restaurant', 'mima-menu-builder'),
                'description' => __('Creamy, inviting colors for casual dining.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#fff7ed',
                    'surface' => '#fffbf5',
                    'card' => '#ffffff',
                    'text' => '#24150d',
                    'muted' => '#7c5f4a',
                    'border' => '#ead8c7',
                    'accent' => '#c2410c',
                    'accent_soft' => '#ffedd5',
                    'price' => '#9a3412',
                    'button' => '#c2410c',
                    'button_text' => '#ffffff',
                    'category' => '#fffaf3',
                    'category_active' => '#ffedd5',
                    'shadow' => 'soft',
                    'radius' => 'rounded',
                ],
            ],
            'cafe' => [
                'name' => __('Cafe Cream', 'mima-menu-builder'),
                'description' => __('Coffee-inspired palette for cafes and bakeries.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#f6eee3',
                    'surface' => '#fbf6ef',
                    'card' => '#fffaf4',
                    'text' => '#2b1d14',
                    'muted' => '#7b6555',
                    'border' => '#dfcdbb',
                    'accent' => '#8b5e34',
                    'accent_soft' => '#ead8c3',
                    'price' => '#6f4518',
                    'button' => '#8b5e34',
                    'button_text' => '#ffffff',
                    'category' => '#fff8ef',
                    'category_active' => '#ead8c3',
                    'shadow' => 'soft',
                    'radius' => 'rounded',
                ],
            ],
            'luxury' => [
                'name' => __('Luxury Gold', 'mima-menu-builder'),
                'description' => __('Elegant palette for premium and fine-dining menus.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#faf7ef',
                    'surface' => '#fffdf8',
                    'card' => '#ffffff',
                    'text' => '#17120a',
                    'muted' => '#746850',
                    'border' => '#e5d7bb',
                    'accent' => '#b8872b',
                    'accent_soft' => '#f7ead0',
                    'price' => '#9a6a12',
                    'button' => '#17120a',
                    'button_text' => '#fff7df',
                    'category' => '#fffdf8',
                    'category_active' => '#f7ead0',
                    'shadow' => 'medium',
                    'radius' => 'soft',
                ],
            ],
            'dark' => [
                'name' => __('Dark Mode', 'mima-menu-builder'),
                'description' => __('High-contrast dark style for modern concepts.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#0f1115',
                    'surface' => '#151923',
                    'card' => '#181d27',
                    'text' => '#f8fafc',
                    'muted' => '#a1a9b8',
                    'border' => '#2b3342',
                    'accent' => '#f59e0b',
                    'accent_soft' => '#2b2112',
                    'price' => '#fbbf24',
                    'button' => '#f59e0b',
                    'button_text' => '#111827',
                    'category' => '#181d27',
                    'category_active' => '#2b2112',
                    'shadow' => 'none',
                    'radius' => 'rounded',
                ],
            ],

            'classic_cards' => [
                'name' => __('Classic Cards', 'mima-menu-builder'),
                'description' => __('Image-focused cards using the unified design engine.', 'mima-menu-builder'),
                'vars' => [
                    'bg' => '#faf7ef',
                    'surface' => '#fffdf8',
                    'card' => '#ffffff',
                    'text' => '#17120a',
                    'muted' => '#746850',
                    'border' => '#e5d7bb',
                    'accent' => '#b8872b',
                    'accent_soft' => '#f7ead0',
                    'price' => '#9a6a12',
                    'button' => '#17120a',
                    'button_text' => '#fff7df',
                    'category' => '#fffdf8',
                    'category_active' => '#f7ead0',
                    'shadow' => 'medium',
                    'radius' => 'rounded',
                ],
                'layout' => [
                    'content_width' => 'wide',
                    'desktop_columns' => '2',
                    'mobile_density' => 'comfortable',
                    'section_spacing' => 'normal',
                    'item_gap' => 'medium',
                ],
                'card' => [
                    'card_layout' => 'auto',
                    'image_size' => 'medium',
                    'card_radius' => 'rounded',
                    'card_shadow' => 'soft',
                    'card_border' => 'subtle',
                    'card_hover' => 'lift',
                ],
                'category' => [
                    'category_layout' => 'pills',
                    'category_size' => 'medium',
                    'category_corners' => 'rounded',
                    'category_images' => 'show',
                    'category_active' => 'filled',
                    'category_shadow' => 'soft',
                ],
            ],
        ];
    }
}

if (!function_exists('mimamenu_theme_customizer_color_keys')) {
    function mimamenu_theme_customizer_color_keys() {
        return [
            'bg' => __('Page Background', 'mima-menu-builder'),
            'surface' => __('Section Background', 'mima-menu-builder'),
            'card' => __('Card Background', 'mima-menu-builder'),
            'text' => __('Main Text', 'mima-menu-builder'),
            'muted' => __('Secondary Text', 'mima-menu-builder'),
            'border' => __('Border Color', 'mima-menu-builder'),
            'accent' => __('Accent Color', 'mima-menu-builder'),
            'accent_soft' => __('Soft Accent', 'mima-menu-builder'),
            'price' => __('Price Color', 'mima-menu-builder'),
            'button' => __('Button Background', 'mima-menu-builder'),
            'button_text' => __('Button Text', 'mima-menu-builder'),
            'category' => __('Category Background', 'mima-menu-builder'),
            'category_active' => __('Active Category Background', 'mima-menu-builder'),
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_layout_options')) {
    function mimamenu_theme_customizer_layout_options() {
        return [
            'content_width' => [
                'label' => __('Content Width', 'mima-menu-builder'),
                'default' => 'normal',
                'choices' => [
                    'narrow' => [
                        'label' => __('Narrow', 'mima-menu-builder'),
                        'description' => __('Focused layout for premium menus.', 'mima-menu-builder'),
                    ],
                    'normal' => [
                        'label' => __('Normal', 'mima-menu-builder'),
                        'description' => __('Balanced width for most restaurants.', 'mima-menu-builder'),
                    ],
                    'wide' => [
                        'label' => __('Wide', 'mima-menu-builder'),
                        'description' => __('More room for image-heavy menus.', 'mima-menu-builder'),
                    ],
                    'full' => [
                        'label' => __('Full Width', 'mima-menu-builder'),
                        'description' => __('Use nearly the full screen width.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'desktop_columns' => [
                'label' => __('Desktop Columns', 'mima-menu-builder'),
                'default' => '2',
                'choices' => [
                    '1' => [
                        'label' => __('1 Column', 'mima-menu-builder'),
                        'description' => __('Large editorial cards.', 'mima-menu-builder'),
                    ],
                    '2' => [
                        'label' => __('2 Columns', 'mima-menu-builder'),
                        'description' => __('Default restaurant menu layout.', 'mima-menu-builder'),
                    ],
                    '3' => [
                        'label' => __('3 Columns', 'mima-menu-builder'),
                        'description' => __('Compact grid for large menus.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'mobile_density' => [
                'label' => __('Mobile Layout', 'mima-menu-builder'),
                'default' => 'comfortable',
                'choices' => [
                    'compact' => [
                        'label' => __('Compact', 'mima-menu-builder'),
                        'description' => __('Shows more items per screen.', 'mima-menu-builder'),
                    ],
                    'comfortable' => [
                        'label' => __('Comfortable', 'mima-menu-builder'),
                        'description' => __('More breathing room on phones.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'section_spacing' => [
                'label' => __('Section Spacing', 'mima-menu-builder'),
                'default' => 'normal',
                'choices' => [
                    'tight' => [
                        'label' => __('Tight', 'mima-menu-builder'),
                        'description' => __('Shorter category sections.', 'mima-menu-builder'),
                    ],
                    'normal' => [
                        'label' => __('Normal', 'mima-menu-builder'),
                        'description' => __('Balanced spacing between sections.', 'mima-menu-builder'),
                    ],
                    'spacious' => [
                        'label' => __('Spacious', 'mima-menu-builder'),
                        'description' => __('Premium spacing with more air.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'item_gap' => [
                'label' => __('Item Gap', 'mima-menu-builder'),
                'default' => 'medium',
                'choices' => [
                    'small' => [
                        'label' => __('Small', 'mima-menu-builder'),
                        'description' => __('Compact card spacing.', 'mima-menu-builder'),
                    ],
                    'medium' => [
                        'label' => __('Medium', 'mima-menu-builder'),
                        'description' => __('Default space between items.', 'mima-menu-builder'),
                    ],
                    'large' => [
                        'label' => __('Large', 'mima-menu-builder'),
                        'description' => __('More visual separation.', 'mima-menu-builder'),
                    ],
                ],
            ],
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_card_options')) {
    function mimamenu_theme_customizer_card_options() {
        return [
            'card_layout' => [
                'label' => __('Card Layout', 'mima-menu-builder'),
                'default' => 'auto',
                'choices' => [
                    'auto' => [
                        'label' => __('Auto', 'mima-menu-builder'),
                        'description' => __('Adapts cards to the selected column layout.', 'mima-menu-builder'),
                    ],
                    'image_side' => [
                        'label' => __('Image Side', 'mima-menu-builder'),
                        'description' => __('Classic side image card for detailed menus.', 'mima-menu-builder'),
                    ],
                    'image_top' => [
                        'label' => __('Image Top', 'mima-menu-builder'),
                        'description' => __('Editorial card with a large image on top.', 'mima-menu-builder'),
                    ],
                    'compact' => [
                        'label' => __('Compact', 'mima-menu-builder'),
                        'description' => __('Smaller thumbnail style for long menus.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'image_size' => [
                'label' => __('Image Size', 'mima-menu-builder'),
                'default' => 'medium',
                'choices' => [
                    'small' => [
                        'label' => __('Small', 'mima-menu-builder'),
                        'description' => __('Smaller photos without changing text size.', 'mima-menu-builder'),
                    ],
                    'medium' => [
                        'label' => __('Medium', 'mima-menu-builder'),
                        'description' => __('Balanced photo size for most menus.', 'mima-menu-builder'),
                    ],
                    'large' => [
                        'label' => __('Large', 'mima-menu-builder'),
                        'description' => __('Larger photos without changing text size.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'card_radius' => [
                'label' => __('Card Corners', 'mima-menu-builder'),
                'default' => 'rounded',
                'choices' => [
                    'sharp' => [
                        'label' => __('Sharp', 'mima-menu-builder'),
                        'description' => __('Minimal square card edges.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Subtle modern rounding.', 'mima-menu-builder'),
                    ],
                    'rounded' => [
                        'label' => __('Rounded', 'mima-menu-builder'),
                        'description' => __('Friendly rounded card style.', 'mima-menu-builder'),
                    ],
                    'extra' => [
                        'label' => __('Extra Rounded', 'mima-menu-builder'),
                        'description' => __('Bolder rounded visual style.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'card_shadow' => [
                'label' => __('Card Shadow', 'mima-menu-builder'),
                'default' => 'soft',
                'choices' => [
                    'none' => [
                        'label' => __('None', 'mima-menu-builder'),
                        'description' => __('Flat card without shadow.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Light depth for clean menus.', 'mima-menu-builder'),
                    ],
                    'medium' => [
                        'label' => __('Medium', 'mima-menu-builder'),
                        'description' => __('More visible card depth.', 'mima-menu-builder'),
                    ],
                    'strong' => [
                        'label' => __('Strong', 'mima-menu-builder'),
                        'description' => __('Premium elevated cards.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'card_border' => [
                'label' => __('Card Border', 'mima-menu-builder'),
                'default' => 'subtle',
                'choices' => [
                    'none' => [
                        'label' => __('None', 'mima-menu-builder'),
                        'description' => __('No visible card outline.', 'mima-menu-builder'),
                    ],
                    'subtle' => [
                        'label' => __('Subtle', 'mima-menu-builder'),
                        'description' => __('A light clean border.', 'mima-menu-builder'),
                    ],
                    'visible' => [
                        'label' => __('Visible', 'mima-menu-builder'),
                        'description' => __('A stronger card outline.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'card_hover' => [
                'label' => __('Card Hover', 'mima-menu-builder'),
                'default' => 'lift',
                'choices' => [
                    'none' => [
                        'label' => __('None', 'mima-menu-builder'),
                        'description' => __('No hover movement.', 'mima-menu-builder'),
                    ],
                    'lift' => [
                        'label' => __('Lift', 'mima-menu-builder'),
                        'description' => __('A subtle premium lift on hover.', 'mima-menu-builder'),
                    ],
                    'glow' => [
                        'label' => __('Glow', 'mima-menu-builder'),
                        'description' => __('Accent border feedback on hover.', 'mima-menu-builder'),
                    ],
                ],
            ],
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_category_options')) {
    function mimamenu_theme_customizer_category_options() {
        return [
            'category_layout' => [
                'label' => __('Category Bar Layout', 'mima-menu-builder'),
                'default' => 'pills',
                'choices' => [
                    'pills' => [
                        'label' => __('Pills', 'mima-menu-builder'),
                        'description' => __('Rounded category chips with a clean surface.', 'mima-menu-builder'),
                    ],
                    'underline' => [
                        'label' => __('Underline', 'mima-menu-builder'),
                        'description' => __('Minimal text tabs with an active underline.', 'mima-menu-builder'),
                    ],
                    'buttons' => [
                        'label' => __('Buttons', 'mima-menu-builder'),
                        'description' => __('Bolder button-style categories.', 'mima-menu-builder'),
                    ],
                    'minimal' => [
                        'label' => __('Minimal', 'mima-menu-builder'),
                        'description' => __('Simple categories with very light styling.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'category_size' => [
                'label' => __('Category Size', 'mima-menu-builder'),
                'default' => 'medium',
                'choices' => [
                    'small' => [
                        'label' => __('Small', 'mima-menu-builder'),
                        'description' => __('Compact category chips.', 'mima-menu-builder'),
                    ],
                    'medium' => [
                        'label' => __('Medium', 'mima-menu-builder'),
                        'description' => __('Balanced default size.', 'mima-menu-builder'),
                    ],
                    'large' => [
                        'label' => __('Large', 'mima-menu-builder'),
                        'description' => __('More premium and touch-friendly.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'category_corners' => [
                'label' => __('Category Corners', 'mima-menu-builder'),
                'default' => 'rounded',
                'choices' => [
                    'rounded' => [
                        'label' => __('Rounded', 'mima-menu-builder'),
                        'description' => __('Soft rounded category chips.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Balanced corners without a full pill shape.', 'mima-menu-builder'),
                    ],
                    'sharp' => [
                        'label' => __('Sharp', 'mima-menu-builder'),
                        'description' => __('Less curved category chips.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'category_images' => [
                'label' => __('Category Images', 'mima-menu-builder'),
                'default' => 'show',
                'choices' => [
                    'show' => [
                        'label' => __('Show', 'mima-menu-builder'),
                        'description' => __('Show category thumbnails when available.', 'mima-menu-builder'),
                    ],
                    'hide' => [
                        'label' => __('Hide', 'mima-menu-builder'),
                        'description' => __('Use text-only category chips.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'category_active' => [
                'label' => __('Active Category Style', 'mima-menu-builder'),
                'default' => 'filled',
                'choices' => [
                    'filled' => [
                        'label' => __('Filled', 'mima-menu-builder'),
                        'description' => __('Use the active category background.', 'mima-menu-builder'),
                    ],
                    'outline' => [
                        'label' => __('Outline', 'mima-menu-builder'),
                        'description' => __('Highlight with an accent border.', 'mima-menu-builder'),
                    ],
                    'underline' => [
                        'label' => __('Underline', 'mima-menu-builder'),
                        'description' => __('Highlight with a clean underline.', 'mima-menu-builder'),
                    ],
                    'glow' => [
                        'label' => __('Glow', 'mima-menu-builder'),
                        'description' => __('Accent glow for dark or premium menus.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'category_shadow' => [
                'label' => __('Category Bar Shadow', 'mima-menu-builder'),
                'default' => 'soft',
                'choices' => [
                    'none' => [
                        'label' => __('None', 'mima-menu-builder'),
                        'description' => __('Flat category bar.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Light depth for clean menus.', 'mima-menu-builder'),
                    ],
                    'strong' => [
                        'label' => __('Strong', 'mima-menu-builder'),
                        'description' => __('More prominent category bar depth.', 'mima-menu-builder'),
                    ],
                ],
            ],
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_badge_options')) {
    function mimamenu_theme_customizer_badge_options() {
        return [
            'badge_style' => [
                'label' => __('Badge Style', 'mima-menu-builder'),
                'default' => 'solid',
                'choices' => [
                    'solid' => [
                        'label' => __('Solid', 'mima-menu-builder'),
                        'description' => __('Bold filled badge for strong visibility.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Light badge with a softer background.', 'mima-menu-builder'),
                    ],
                    'outline' => [
                        'label' => __('Outline', 'mima-menu-builder'),
                        'description' => __('Clean bordered badge with no heavy fill.', 'mima-menu-builder'),
                    ],
                ],
            ],
            'badge_corners' => [
                'label' => __('Badge Corners', 'mima-menu-builder'),
                'default' => 'rounded',
                'choices' => [
                    'rounded' => [
                        'label' => __('Rounded', 'mima-menu-builder'),
                        'description' => __('Soft rounded badge corners.', 'mima-menu-builder'),
                    ],
                    'soft' => [
                        'label' => __('Soft', 'mima-menu-builder'),
                        'description' => __('Balanced corners for smaller badges.', 'mima-menu-builder'),
                    ],
                    'sharp' => [
                        'label' => __('Sharp', 'mima-menu-builder'),
                        'description' => __('Minimal low-radius badge corners.', 'mima-menu-builder'),
                    ],
                ],
            ],
        ];
    }
}

if (!function_exists('mimamenu_theme_customizer_default_card')) {
    function mimamenu_theme_customizer_default_card() {
        $defaults = [];
        foreach (mimamenu_theme_customizer_card_options() as $key => $option) {
            $defaults[$key] = sanitize_key($option['default'] ?? '');
        }
        return $defaults;
    }
}


if (!function_exists('mimamenu_theme_customizer_default_category')) {
    function mimamenu_theme_customizer_default_category() {
        $defaults = [];
        foreach (mimamenu_theme_customizer_category_options() as $key => $option) {
            $defaults[$key] = sanitize_key($option['default'] ?? '');
        }
        return $defaults;
    }
}


if (!function_exists('mimamenu_theme_customizer_default_badge')) {
    function mimamenu_theme_customizer_default_badge() {
        $defaults = [
            'badge_text' => 'BEST SELLER',
            'badge_bg' => '#d9a400',
            'badge_text_color' => '#ffffff',
            'badge_border_color' => '#d9a400',
        ];
        foreach (mimamenu_theme_customizer_badge_options() as $key => $option) {
            $defaults[$key] = sanitize_key($option['default'] ?? '');
        }
        return $defaults;
    }
}

if (!function_exists('mimamenu_theme_customizer_default_layout')) {
    function mimamenu_theme_customizer_default_layout() {
        $defaults = [];
        foreach (mimamenu_theme_customizer_layout_options() as $key => $option) {
            $defaults[$key] = sanitize_key($option['default'] ?? '');
        }
        return $defaults;
    }
}



if (!function_exists('mimamenu_theme_customizer_top_controls_options')) {
    function mimamenu_theme_customizer_top_controls_options() {
        $choices = [
            'auto' => [
                'label' => __('Auto', 'mima-menu-builder'),
                'description' => __('Show only when more than one option is available.', 'mima-menu-builder'),
            ],
            'show' => [
                'label' => __('Show', 'mima-menu-builder'),
                'description' => __('Always show this selector.', 'mima-menu-builder'),
            ],
            'hide' => [
                'label' => __('Hide', 'mima-menu-builder'),
                'description' => __('Always hide this selector.', 'mima-menu-builder'),
            ],
        ];

        return [
            'language_selector' => [
                'label' => __('Language Selector', 'mima-menu-builder'),
                'default' => 'auto',
                'choices' => $choices,
            ],
            'currency_selector' => [
                'label' => __('Currency Selector', 'mima-menu-builder'),
                'default' => 'auto',
                'choices' => $choices,
            ],
        ];
    }
}

if (!function_exists('mimamenu_theme_customizer_default_top_controls')) {
    function mimamenu_theme_customizer_default_top_controls() {
        $defaults = [];
        foreach (mimamenu_theme_customizer_top_controls_options() as $key => $option) {
            $defaults[$key] = sanitize_key($option['default'] ?? 'auto');
        }
        return $defaults;
    }
}

if (!function_exists('mimamenu_theme_customizer_defaults')) {
    function mimamenu_theme_customizer_defaults() {
        return [
            'preset' => 'clean',
            'colors' => [],
            'layout' => mimamenu_theme_customizer_default_layout(),
            'card' => mimamenu_theme_customizer_default_card(),
            'category' => mimamenu_theme_customizer_default_category(),
            'badge' => mimamenu_theme_customizer_default_badge(),
            'top_controls' => mimamenu_theme_customizer_default_top_controls(),
        ];
    }
}

if (!function_exists('mimamenu_theme_customizer_sanitize_colors')) {
    function mimamenu_theme_customizer_sanitize_colors($colors) {
        $colors = is_array($colors) ? $colors : [];
        $allowed = array_keys(mimamenu_theme_customizer_color_keys());
        $clean = [];

        foreach ($allowed as $key) {
            if (!isset($colors[$key])) {
                continue;
            }

            $raw = $colors[$key];
            if (is_array($raw)) {
                continue;
            }

            $value = sanitize_hex_color(wp_unslash($raw));
            if ($value) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}


if (!function_exists('mimamenu_theme_customizer_sanitize_layout')) {
    function mimamenu_theme_customizer_sanitize_layout($layout) {
        $layout = is_array($layout) ? $layout : [];
        $options = mimamenu_theme_customizer_layout_options();
        $defaults = mimamenu_theme_customizer_default_layout();
        $clean = [];

        foreach ($options as $key => $option) {
            $key = sanitize_key($key);
            $value = isset($layout[$key]) && !is_array($layout[$key]) ? sanitize_key(wp_unslash($layout[$key])) : ($defaults[$key] ?? '');
            $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
            if (!isset($choices[$value])) {
                $value = $defaults[$key] ?? '';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}


if (!function_exists('mimamenu_theme_customizer_sanitize_card')) {
    function mimamenu_theme_customizer_sanitize_card($card) {
        $card = is_array($card) ? $card : [];
        $options = mimamenu_theme_customizer_card_options();
        $defaults = mimamenu_theme_customizer_default_card();
        $clean = [];

        foreach ($options as $key => $option) {
            $key = sanitize_key($key);
            $value = isset($card[$key]) && !is_array($card[$key]) ? sanitize_key(wp_unslash($card[$key])) : ($defaults[$key] ?? '');
            $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
            if (!isset($choices[$value])) {
                $value = $defaults[$key] ?? '';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}


if (!function_exists('mimamenu_theme_customizer_sanitize_category')) {
    function mimamenu_theme_customizer_sanitize_category($category) {
        $category = is_array($category) ? $category : [];
        $options = mimamenu_theme_customizer_category_options();
        $defaults = mimamenu_theme_customizer_default_category();
        $clean = [];

        foreach ($options as $key => $option) {
            $key = sanitize_key($key);
            $value = isset($category[$key]) && !is_array($category[$key]) ? sanitize_key(wp_unslash($category[$key])) : ($defaults[$key] ?? '');
            $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
            if (!isset($choices[$value])) {
                $value = $defaults[$key] ?? '';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}


if (!function_exists('mimamenu_theme_customizer_sanitize_badge')) {
    function mimamenu_theme_customizer_sanitize_badge($badge) {
        $badge = is_array($badge) ? $badge : [];
        $options = mimamenu_theme_customizer_badge_options();
        $defaults = mimamenu_theme_customizer_default_badge();
        $clean = [];

        $text = isset($badge['badge_text']) && !is_array($badge['badge_text']) ? sanitize_text_field(wp_unslash($badge['badge_text'])) : ($defaults['badge_text'] ?? 'BEST SELLER');
        $text = trim($text);
        if ($text === '') {
            $text = 'BEST SELLER';
        }
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 32);
        } else {
            $text = substr($text, 0, 32);
        }
        $clean['badge_text'] = $text;

        foreach (['badge_bg', 'badge_text_color', 'badge_border_color'] as $color_key) {
            $value = isset($badge[$color_key]) && !is_array($badge[$color_key]) ? sanitize_hex_color(wp_unslash($badge[$color_key])) : '';
            $clean[$color_key] = $value ?: ($defaults[$color_key] ?? '#ffffff');
        }

        foreach ($options as $key => $option) {
            $key = sanitize_key($key);
            $value = isset($badge[$key]) && !is_array($badge[$key]) ? sanitize_key(wp_unslash($badge[$key])) : ($defaults[$key] ?? '');
            $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
            if (!isset($choices[$value])) {
                $value = $defaults[$key] ?? '';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}



if (!function_exists('mimamenu_theme_customizer_sanitize_top_controls')) {
    function mimamenu_theme_customizer_sanitize_top_controls($top_controls) {
        $top_controls = is_array($top_controls) ? $top_controls : [];
        $options = mimamenu_theme_customizer_top_controls_options();
        $defaults = mimamenu_theme_customizer_default_top_controls();
        $clean = [];

        foreach ($options as $key => $option) {
            $key = sanitize_key($key);
            $value = isset($top_controls[$key]) && !is_array($top_controls[$key]) ? sanitize_key(wp_unslash($top_controls[$key])) : ($defaults[$key] ?? 'auto');
            $choices = isset($option['choices']) && is_array($option['choices']) ? $option['choices'] : [];
            if (!isset($choices[$value])) {
                $value = $defaults[$key] ?? 'auto';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}

if (!function_exists('mimamenu_get_theme_customizer_settings')) {
    function mimamenu_get_theme_customizer_settings() {
        $presets = mimamenu_theme_customizer_presets();
        $defaults = mimamenu_theme_customizer_defaults();
        $saved = get_option('mimamenu_theme_customizer', []);
        if (!is_array($saved)) {
            $saved = [];
        }

        $settings = wp_parse_args($saved, $defaults);
        $settings['preset'] = sanitize_key($settings['preset'] ?? $defaults['preset']);
        if (!isset($presets[$settings['preset']])) {
            $settings['preset'] = $defaults['preset'];
        }
        $settings['colors'] = mimamenu_theme_customizer_sanitize_colors($settings['colors'] ?? []);
        $settings['layout'] = mimamenu_theme_customizer_sanitize_layout($settings['layout'] ?? []);
        $settings['card'] = mimamenu_theme_customizer_sanitize_card($settings['card'] ?? []);
        $settings['category'] = mimamenu_theme_customizer_sanitize_category($settings['category'] ?? []);
        $settings['badge'] = mimamenu_theme_customizer_sanitize_badge($settings['badge'] ?? []);
        $settings['top_controls'] = mimamenu_theme_customizer_sanitize_top_controls($settings['top_controls'] ?? []);

        return $settings;
    }
}


if (!function_exists('mimamenu_theme_customizer_get_query_value')) {
    function mimamenu_theme_customizer_get_query_value($key) {
        $key = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $key);
        if ('' === $key) {
            return null;
        }

        $value = filter_input(INPUT_GET, $key, FILTER_UNSAFE_RAW);
        if (null === $value || false === $value || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}

if (!function_exists('mimamenu_theme_customizer_get_post_value')) {
    function mimamenu_theme_customizer_get_post_value($key) {
        $key = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $key);
        if ('' === $key) {
            return null;
        }

        $value = filter_input(INPUT_POST, $key, FILTER_UNSAFE_RAW);
        if (null === $value || false === $value || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}

if (!function_exists('mimamenu_theme_customizer_get_post_array')) {
    function mimamenu_theme_customizer_get_post_array($key) {
        $key = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $key);
        if ('' === $key) {
            return [];
        }

        $value = filter_input(INPUT_POST, $key, FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY);
        if (!is_array($value)) {
            return [];
        }

        return $value;
    }
}

if (!function_exists('mimamenu_get_theme_customizer_request_settings')) {
    function mimamenu_get_theme_customizer_request_settings($settings = null) {
        $settings = is_array($settings) ? $settings : mimamenu_get_theme_customizer_settings();
        $can_preview = is_user_logged_in() && function_exists('mimamenu_user_can_manage_plugin') && mimamenu_user_can_manage_plugin();

        if ($can_preview) {
            $preview_preset_raw = mimamenu_theme_customizer_get_query_value('mimamenu_preview_preset');
            if (null !== $preview_preset_raw) {
                $presets = mimamenu_theme_customizer_presets();
                $preview_preset = sanitize_key($preview_preset_raw);
                if (isset($presets[$preview_preset])) {
                    $settings['preset'] = $preview_preset;
                }
            }

            $preview_colors = [];
            foreach (array_keys(mimamenu_theme_customizer_color_keys()) as $key) {
                $param = 'mimamenu_preview_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }

                $color = sanitize_hex_color($raw);
                if ($color) {
                    $preview_colors[$key] = $color;
                }
            }

            if (!empty($preview_colors)) {
                $settings['colors'] = $preview_colors;
            }

            $preview_layout = [];
            foreach (array_keys(mimamenu_theme_customizer_layout_options()) as $key) {
                $param = 'mimamenu_preview_layout_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_layout[$key] = sanitize_key($raw);
            }

            if (!empty($preview_layout)) {
                $settings['layout'] = mimamenu_theme_customizer_sanitize_layout(array_merge($settings['layout'] ?? [], $preview_layout));
            }

            $preview_card = [];
            foreach (array_keys(mimamenu_theme_customizer_card_options()) as $key) {
                $param = 'mimamenu_preview_card_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_card[$key] = sanitize_key($raw);
            }

            if (!empty($preview_card)) {
                $settings['card'] = mimamenu_theme_customizer_sanitize_card(array_merge($settings['card'] ?? [], $preview_card));
            }

            $preview_category = [];
            foreach (array_keys(mimamenu_theme_customizer_category_options()) as $key) {
                $param = 'mimamenu_preview_category_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_category[$key] = sanitize_key($raw);
            }

            if (!empty($preview_category)) {
                $settings['category'] = mimamenu_theme_customizer_sanitize_category(array_merge($settings['category'] ?? [], $preview_category));
            }

            $preview_badge = [];
            $preview_badge_text = mimamenu_theme_customizer_get_query_value('mimamenu_preview_badge_text');
            if (null !== $preview_badge_text) {
                $preview_badge['badge_text'] = sanitize_text_field($preview_badge_text);
            }
            foreach (['badge_bg', 'badge_text_color', 'badge_border_color'] as $key) {
                $param = 'mimamenu_preview_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_badge[$key] = sanitize_hex_color($raw);
            }
            foreach (array_keys(mimamenu_theme_customizer_badge_options()) as $key) {
                $param = 'mimamenu_preview_badge_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_badge[$key] = sanitize_key($raw);
            }

            if (!empty($preview_badge)) {
                $settings['badge'] = mimamenu_theme_customizer_sanitize_badge(array_merge($settings['badge'] ?? [], $preview_badge));
            }

            $preview_top_controls = [];
            foreach (array_keys(mimamenu_theme_customizer_top_controls_options()) as $key) {
                $param = 'mimamenu_preview_top_' . $key;
                $raw = mimamenu_theme_customizer_get_query_value($param);
                if (null === $raw) {
                    continue;
                }
                $preview_top_controls[$key] = sanitize_key($raw);
            }

            if (!empty($preview_top_controls)) {
                $settings['top_controls'] = mimamenu_theme_customizer_sanitize_top_controls(array_merge($settings['top_controls'] ?? [], $preview_top_controls));
            }
        }

        return $settings;
    }
}

if (!function_exists('mimamenu_theme_customizer_get_active_vars')) {
    function mimamenu_theme_customizer_get_active_vars($settings = null) {
        $presets = mimamenu_theme_customizer_presets();
        $settings = is_array($settings) ? $settings : mimamenu_get_theme_customizer_settings();
        $preset = sanitize_key($settings['preset'] ?? 'clean');
        if (!isset($presets[$preset])) {
            $preset = 'clean';
        }

        $vars = $presets[$preset]['vars'];
        $colors = mimamenu_theme_customizer_sanitize_colors($settings['colors'] ?? []);
        foreach ($colors as $key => $value) {
            $vars[$key] = $value;
        }

        return $vars;
    }
}

if (!function_exists('mimamenu_theme_customizer_shadow_value')) {
    function mimamenu_theme_customizer_shadow_value($shadow_key) {
        $map = [
            'none' => 'none',
            'soft' => '0 10px 30px rgba(2,6,23,.06)',
            'medium' => '0 18px 44px rgba(2,6,23,.12)',
        ];
        $shadow_key = sanitize_key($shadow_key);
        return $map[$shadow_key] ?? $map['soft'];
    }
}

if (!function_exists('mimamenu_theme_customizer_radius_value')) {
    function mimamenu_theme_customizer_radius_value($radius_key) {
        $map = [
            'sharp' => '8px',
            'soft' => '14px',
            'rounded' => '18px',
            'pill' => '28px',
        ];
        $radius_key = sanitize_key($radius_key);
        return $map[$radius_key] ?? $map['rounded'];
    }
}


if (!function_exists('mimamenu_theme_customizer_layout_tokens')) {
    function mimamenu_theme_customizer_layout_tokens($layout) {
        $layout = mimamenu_theme_customizer_sanitize_layout($layout);

        $content_width_map = [
            'narrow' => '960px',
            'normal' => '1120px',
            'wide' => '1320px',
            'full' => '100%',
        ];
        $item_gap_map = [
            'small' => '12px',
            'medium' => '18px',
            'large' => '26px',
        ];
        $section_spacing_map = [
            'tight' => ['top' => '0px', 'bottom' => '18px'],
            'normal' => ['top' => '12px', 'bottom' => '26px'],
            'spacious' => ['top' => '24px', 'bottom' => '44px'],
        ];
        $mobile_density_map = [
            'compact' => [
                'wrap_padding' => '8px 8px 22px',
                'card_padding' => '8px',
                'card_gap' => '10px',
                'media_height' => '170px',
                'cat_padding' => '7px 9px',
            ],
            'comfortable' => [
                'wrap_padding' => '10px 10px 28px',
                'card_padding' => '10px',
                'card_gap' => '12px',
                'media_height' => '200px',
                'cat_padding' => '8px 10px',
            ],
        ];

        $spacing = $section_spacing_map[$layout['section_spacing']] ?? $section_spacing_map['normal'];
        $mobile = $mobile_density_map[$layout['mobile_density']] ?? $mobile_density_map['comfortable'];
        $cols = in_array($layout['desktop_columns'], ['1', '2', '3'], true) ? $layout['desktop_columns'] : '2';

        return [
            'content-width' => $content_width_map[$layout['content_width']] ?? $content_width_map['normal'],
            'desktop-cols' => $cols,
            'item-gap' => $item_gap_map[$layout['item_gap']] ?? $item_gap_map['medium'],
            'section-top' => $spacing['top'],
            'section-bottom' => $spacing['bottom'],
            'mobile-wrap-padding' => $mobile['wrap_padding'],
            'mobile-card-padding' => $mobile['card_padding'],
            'mobile-card-gap' => $mobile['card_gap'],
            'mobile-media-height' => $mobile['media_height'],
            'mobile-cat-padding' => $mobile['cat_padding'],
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_card_tokens')) {
    function mimamenu_theme_customizer_card_tokens($card) {
        $card = mimamenu_theme_customizer_sanitize_card($card);

        $image_size_map = [
            'small' => [
                'image_width' => '250px',
                'media_height' => '170px',
                'top_media_height' => '180px',
                'thumb_width' => '92px',
                'thumb_height' => '92px',
                'padding' => '12px',
                'body_gap' => '10px',
                'title_size' => '18px',
                'desc_size' => '14px',
            ],
            'medium' => [
                'image_width' => '340px',
                'media_height' => '220px',
                'top_media_height' => '220px',
                'thumb_width' => '110px',
                'thumb_height' => '110px',
                'padding' => '12px',
                'body_gap' => '10px',
                'title_size' => '18px',
                'desc_size' => '14px',
            ],
            'large' => [
                'image_width' => '420px',
                'media_height' => '280px',
                'top_media_height' => '280px',
                'thumb_width' => '132px',
                'thumb_height' => '132px',
                'padding' => '12px',
                'body_gap' => '10px',
                'title_size' => '18px',
                'desc_size' => '14px',
            ],
        ];

        $radius_map = [
            'sharp' => ['card' => '8px', 'media' => '6px'],
            'soft' => ['card' => '14px', 'media' => '10px'],
            'rounded' => ['card' => '20px', 'media' => '16px'],
            'extra' => ['card' => '28px', 'media' => '22px'],
        ];

        $shadow_map = [
            'none' => ['base' => 'none', 'hover' => 'none'],
            'soft' => ['base' => '0 10px 30px rgba(2,6,23,.06)', 'hover' => '0 18px 44px rgba(2,6,23,.12)'],
            'medium' => ['base' => '0 18px 44px rgba(2,6,23,.12)', 'hover' => '0 24px 58px rgba(2,6,23,.16)'],
            'strong' => ['base' => '0 24px 70px rgba(2,6,23,.18)', 'hover' => '0 30px 82px rgba(2,6,23,.22)'],
        ];

        $border_map = [
            'none' => 'none',
            'subtle' => '1px solid var(--mimamenu-border)',
            'visible' => '2px solid var(--mimamenu-border)',
        ];

        $image = $image_size_map[$card['image_size']] ?? $image_size_map['medium'];
        $radius = $radius_map[$card['card_radius']] ?? $radius_map['rounded'];
        $shadow = $shadow_map[$card['card_shadow']] ?? $shadow_map['soft'];

        return [
            'card-image-width' => $image['image_width'],
            'card-media-height' => $image['media_height'],
            'card-top-media-height' => $image['top_media_height'],
            'card-thumb-width' => $image['thumb_width'],
            'card-thumb-height' => $image['thumb_height'],
            'card-padding' => $image['padding'],
            'card-body-gap' => $image['body_gap'],
            'card-title-size' => $image['title_size'],
            'card-desc-size' => $image['desc_size'],
            'card-radius' => $radius['card'],
            'card-media-radius' => $radius['media'],
            'card-shadow' => $shadow['base'],
            'card-shadow-hover' => $shadow['hover'],
            'card-border-rule' => $border_map[$card['card_border']] ?? $border_map['subtle'],
        ];
    }
}


if (!function_exists('mimamenu_theme_customizer_category_tokens')) {
    function mimamenu_theme_customizer_category_tokens($category) {
        $category = mimamenu_theme_customizer_sanitize_category($category);

        $size_map = [
            'small' => [
                'padding' => '8px 11px',
                'rail_padding' => '6px 10px',
                'font_size' => '13px',
                'gap' => '8px',
                'pill_gap' => '8px',
                'thumb_width' => '46px',
                'thumb_height' => '32px',
                'radius' => '24px',
                'bar_radius' => '16px',
                'thumb_radius' => '10px',
                'top' => '0px',
            ],
            'medium' => [
                'padding' => '10px 14px',
                'rail_padding' => '6px 16px',
                'font_size' => '15px',
                'gap' => '12px',
                'pill_gap' => '10px',
                'thumb_width' => '64px',
                'thumb_height' => '44px',
                'radius' => '32px',
                'bar_radius' => '18px',
                'thumb_radius' => '12px',
                'top' => '0px',
            ],
            'large' => [
                'padding' => '12px 18px',
                'rail_padding' => '8px 18px',
                'font_size' => '16px',
                'gap' => '14px',
                'pill_gap' => '12px',
                'thumb_width' => '76px',
                'thumb_height' => '52px',
                'radius' => '36px',
                'bar_radius' => '22px',
                'thumb_radius' => '14px',
                'top' => '0px',
            ],
        ];

        $shadow_map = [
            'none' => ['bar' => 'none', 'item' => 'none'],
            'soft' => ['bar' => '0 10px 30px rgba(2,6,23,.08)', 'item' => '0 2px 12px rgba(2,6,23,.04)'],
            'strong' => ['bar' => '0 18px 48px rgba(2,6,23,.16)', 'item' => '0 8px 24px rgba(2,6,23,.10)'],
        ];

        $corner_map = [
            'rounded' => null,
            'soft' => ['radius' => '14px', 'bar_radius' => '16px', 'thumb_radius' => '10px'],
            'sharp' => ['radius' => '6px', 'bar_radius' => '10px', 'thumb_radius' => '6px'],
        ];

        $size = $size_map[$category['category_size']] ?? $size_map['medium'];
        $shadow = $shadow_map[$category['category_shadow']] ?? $shadow_map['soft'];
        $corners = $corner_map[$category['category_corners'] ?? 'rounded'] ?? null;
        if (is_array($corners)) {
            $size['radius'] = $corners['radius'];
            $size['bar_radius'] = $corners['bar_radius'];
            $size['thumb_radius'] = $corners['thumb_radius'];
        }

        return [
            'category-padding' => $size['padding'],
            'category-rail-padding' => $size['rail_padding'],
            'category-font-size' => $size['font_size'],
            'category-gap' => $size['gap'],
            'category-pill-gap' => $size['pill_gap'],
            'category-thumb-width' => $size['thumb_width'],
            'category-thumb-height' => $size['thumb_height'],
            'category-radius' => $size['radius'],
            'category-bar-radius' => $size['bar_radius'],
            'category-thumb-radius' => $size['thumb_radius'],
            'category-top' => $size['top'],
            'category-bar-shadow' => $shadow['bar'],
            'category-item-shadow' => $shadow['item'],
            'category-border-rule' => '1px solid var(--mimamenu-border)',
        ];
    }
}




if (!function_exists('mimamenu_theme_customizer_hex_to_rgba')) {
    function mimamenu_theme_customizer_hex_to_rgba($hex, $alpha = 1) {
        $hex = sanitize_hex_color($hex);
        if (!$hex) {
            return '';
        }
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return '';
        }
        $alpha = max(0, min(1, (float) $alpha));
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . $alpha . ')';
    }
}

if (!function_exists('mimamenu_theme_customizer_badge_tokens')) {
    function mimamenu_theme_customizer_badge_tokens($badge) {
        $badge = mimamenu_theme_customizer_sanitize_badge($badge);

        $bg = sanitize_hex_color($badge['badge_bg'] ?? '') ?: '#d9a400';
        $text = sanitize_hex_color($badge['badge_text_color'] ?? '') ?: '#ffffff';
        $border_color = sanitize_hex_color($badge['badge_border_color'] ?? '') ?: $bg;
        $style = sanitize_key($badge['badge_style'] ?? 'solid');

        $corner_map = [
            'rounded' => '999px',
            'soft' => '8px',
            'sharp' => '3px',
        ];

        $tokens = [
            'badge-bg' => $bg,
            'badge-text' => $text,
            'badge-border-rule' => '1px solid ' . $border_color,
            'badge-radius' => $corner_map[$badge['badge_corners']] ?? $corner_map['rounded'],
            'badge-shadow' => '0 6px 14px rgba(0,0,0,.18)',
        ];

        if ($style === 'soft') {
            $soft_bg = mimamenu_theme_customizer_hex_to_rgba($bg, 0.16);
            $soft_border = mimamenu_theme_customizer_hex_to_rgba($border_color, 0.28);
            $tokens['badge-bg'] = $soft_bg ?: $bg;
            $tokens['badge-text'] = $bg;
            $tokens['badge-border-rule'] = '1px solid ' . ($soft_border ?: $border_color);
            $tokens['badge-shadow'] = 'none';
        } elseif ($style === 'outline') {
            $tokens['badge-bg'] = 'transparent';
            $tokens['badge-text'] = $bg;
            $tokens['badge-border-rule'] = '1px solid ' . $bg;
            $tokens['badge-shadow'] = 'none';
        }

        return $tokens;
    }
}

if (!function_exists('mimamenu_theme_customizer_app_classes')) {
    function mimamenu_theme_customizer_app_classes($settings = null) {
        $settings = is_array($settings) ? $settings : mimamenu_get_theme_customizer_settings();
        $layout = mimamenu_theme_customizer_sanitize_layout($settings['layout'] ?? []);
        $card = mimamenu_theme_customizer_sanitize_card($settings['card'] ?? []);
        $category = mimamenu_theme_customizer_sanitize_category($settings['category'] ?? []);
        $badge = mimamenu_theme_customizer_sanitize_badge($settings['badge'] ?? []);
        $top_controls = mimamenu_theme_customizer_sanitize_top_controls($settings['top_controls'] ?? []);
        $classes = [];

        foreach ($layout as $key => $value) {
            $classes[] = 'mimamenu-layout-' . sanitize_html_class(str_replace('_', '-', $key)) . '-' . sanitize_html_class($value);
        }

        foreach ($card as $key => $value) {
            $class_key = preg_replace('/^card_/', '', (string) $key);
            $classes[] = 'mimamenu-card-' . sanitize_html_class(str_replace('_', '-', $class_key)) . '-' . sanitize_html_class($value);
        }

        foreach ($category as $key => $value) {
            $class_key = preg_replace('/^category_/', '', (string) $key);
            $classes[] = 'mimamenu-category-' . sanitize_html_class(str_replace('_', '-', $class_key)) . '-' . sanitize_html_class($value);
        }

        foreach ($badge as $key => $value) {
            if (in_array($key, ['badge_text', 'badge_bg', 'badge_text_color', 'badge_border_color'], true)) {
                continue;
            }
            $class_key = preg_replace('/^badge_/', '', (string) $key);
            $classes[] = 'mimamenu-badge-' . sanitize_html_class(str_replace('_', '-', $class_key)) . '-' . sanitize_html_class($value);
        }

        foreach ($top_controls as $key => $value) {
            $class_key = str_replace('_selector', '', (string) $key);
            $classes[] = 'mimamenu-top-controls-' . sanitize_html_class(str_replace('_', '-', $class_key)) . '-' . sanitize_html_class($value);
        }

        return $classes;
    }
}

if (!function_exists('mimamenu_theme_customizer_css_var')) {
    function mimamenu_theme_customizer_css_var($name, $value) {
        $name = str_replace('_', '-', strtolower((string) $name));
        $name = preg_replace('/[^a-z0-9\-]/', '', $name);
        $value = trim((string) $value);
        return $name && $value !== '' ? '--mimamenu-' . $name . ':' . $value . ';' : '';
    }
}

if (!function_exists('mimamenu_theme_customizer_preview_vars')) {
    function mimamenu_theme_customizer_preview_vars($vars) {
        $vars = is_array($vars) ? $vars : [];
        $preview_vars = [];

        foreach (array_keys(mimamenu_theme_customizer_color_keys()) as $key) {
            $color = isset($vars[$key]) ? sanitize_hex_color($vars[$key]) : '';
            if ($color) {
                $preview_vars[str_replace('_', '-', $key)] = $color;
            }
        }

        $preview_vars['shadow'] = mimamenu_theme_customizer_shadow_value($vars['shadow'] ?? 'soft');
        $preview_vars['radius'] = mimamenu_theme_customizer_radius_value($vars['radius'] ?? 'rounded');
        $preview_vars['border-rule'] = '1px solid var(--mimamenu-border)';

        return $preview_vars;
    }
}

if (!function_exists('mimamenu_get_theme_customizer_inline_css')) {
    function mimamenu_get_theme_customizer_inline_css($settings = null) {
        $vars = mimamenu_theme_customizer_get_active_vars($settings);
        $css_vars = '';

        foreach (array_keys(mimamenu_theme_customizer_color_keys()) as $key) {
            $value = isset($vars[$key]) ? sanitize_hex_color($vars[$key]) : '';
            if ($value) {
                $css_vars .= mimamenu_theme_customizer_css_var($key, $value);
            }
        }

        $css_vars .= mimamenu_theme_customizer_css_var('shadow', mimamenu_theme_customizer_shadow_value($vars['shadow'] ?? 'soft'));
        $css_vars .= mimamenu_theme_customizer_css_var('radius', mimamenu_theme_customizer_radius_value($vars['radius'] ?? 'rounded'));
        $css_vars .= mimamenu_theme_customizer_css_var('border-rule', '1px solid var(--mimamenu-border)');

        $settings = is_array($settings) ? $settings : mimamenu_get_theme_customizer_settings();
        $layout = mimamenu_theme_customizer_sanitize_layout($settings['layout'] ?? []);
        $layout_tokens = mimamenu_theme_customizer_layout_tokens($layout);
        foreach ($layout_tokens as $key => $value) {
            $css_vars .= mimamenu_theme_customizer_css_var($key, $value);
        }
        $card = mimamenu_theme_customizer_sanitize_card($settings['card'] ?? []);
        $card_tokens = mimamenu_theme_customizer_card_tokens($card);
        foreach ($card_tokens as $key => $value) {
            $css_vars .= mimamenu_theme_customizer_css_var($key, $value);
        }
        $category = mimamenu_theme_customizer_sanitize_category($settings['category'] ?? []);
        $category_tokens = mimamenu_theme_customizer_category_tokens($category);
        foreach ($category_tokens as $key => $value) {
            $css_vars .= mimamenu_theme_customizer_css_var($key, $value);
        }
        $badge = mimamenu_theme_customizer_sanitize_badge($settings['badge'] ?? []);
        $badge_tokens = mimamenu_theme_customizer_badge_tokens($badge);
        foreach ($badge_tokens as $key => $value) {
            $css_vars .= mimamenu_theme_customizer_css_var($key, $value);
        }
        $desktop_cols = in_array($layout['desktop_columns'], ['1', '2', '3'], true) ? (int) $layout['desktop_columns'] : 2;

        if ($css_vars === '') {
            return '';
        }

        return ':root,html,body,#ezm-app{' . $css_vars . '}' .
            'html,body{margin:0!important;background:var(--mimamenu-bg)!important;color:var(--mimamenu-text)!important;}' .
            '#ezm-app{background:var(--mimamenu-bg)!important;color:var(--mimamenu-text)!important;min-height:0!important;}' .
            '#ezm-app .tm1-wrap{background:var(--mimamenu-bg)!important;color:var(--mimamenu-text)!important;max-width:var(--mimamenu-content-width)!important;--tm1-ink:var(--mimamenu-text);--tm1-muted:var(--mimamenu-muted);--tm1-border:var(--mimamenu-border-rule);--tm1-shadow:var(--mimamenu-shadow);}' .
            '#ezm-app .tm1-grid{gap:var(--mimamenu-item-gap)!important;}' .
            '#ezm-app .tm1-section{margin-top:var(--mimamenu-section-top)!important;margin-bottom:var(--mimamenu-section-bottom)!important;}' .
            '#ezm-app .tm1-sel{background:transparent!important;box-shadow:none!important;}#ezm-app .tm1-toolbar{direction:ltr!important;justify-content:flex-end!important;}#ezm-app .tm1-pref-trigger{background:var(--mimamenu-category)!important;border-color:var(--mimamenu-border)!important;color:var(--mimamenu-text)!important;box-shadow:var(--mimamenu-shadow)!important;line-height:1.35!important;min-height:42px!important;}#ezm-app .tm1-pref-text{overflow:visible!important;text-overflow:clip!important;line-height:1.35!important;}#ezm-app .tm1-pref-menu{background:var(--mimamenu-card)!important;border-color:var(--mimamenu-border)!important;color:var(--mimamenu-text)!important;box-shadow:var(--mimamenu-shadow)!important;right:0!important;left:auto!important;}#ezm-app .tm1-pref-option{color:var(--mimamenu-text)!important;line-height:1.35!important;}#ezm-app .tm1-pref-option:hover,#ezm-app .tm1-pref-option:focus,#ezm-app .tm1-pref-option[aria-selected=\"true\"]{background:var(--mimamenu-accent-soft)!important;color:var(--mimamenu-accent)!important;}' .
            '#ezm-app .tm1-toolbar.is-hidden,#ezm-app .tm1-toolbar.mimamenu-top-controls-all-hidden{display:none!important;}' .
            '#ezm-app .tm1-sel.is-control-hidden,#ezm-app.mimamenu-top-controls-language-hide .tm1-lang-control,#ezm-app.mimamenu-top-controls-currency-hide .tm1-currency-control,#ezm-app.mimamenu-top-controls-language-auto.mimamenu-single-language .tm1-lang-control,#ezm-app.mimamenu-top-controls-currency-auto.mimamenu-single-currency .tm1-currency-control{display:none!important;}' .
            '#ezm-app .tm1-cats{margin-top:0!important;margin-bottom:20px!important;overflow-anchor:none!important;}' .
            '#ezm-app .tm1-cats-inner{background:var(--mimamenu-category)!important;border:var(--mimamenu-category-border-rule)!important;color:var(--mimamenu-text)!important;box-shadow:var(--mimamenu-category-bar-shadow)!important;padding:var(--mimamenu-category-rail-padding)!important;gap:var(--mimamenu-category-gap)!important;border-radius:var(--mimamenu-category-bar-radius)!important;}' .
            '#ezm-app .tm1-cat-pill{background:var(--mimamenu-card)!important;border:var(--mimamenu-category-border-rule)!important;color:var(--mimamenu-text)!important;box-shadow:var(--mimamenu-category-item-shadow)!important;padding:var(--mimamenu-category-padding)!important;border-radius:var(--mimamenu-category-radius)!important;gap:var(--mimamenu-category-pill-gap)!important;}' .
            '#ezm-app .tm1-cat-name{font-size:var(--mimamenu-category-font-size)!important;}' .
            '#ezm-app .tm1-cat-thumb{width:var(--mimamenu-category-thumb-width)!important;height:var(--mimamenu-category-thumb-height)!important;border-radius:var(--mimamenu-category-thumb-radius)!important;border-color:var(--mimamenu-border)!important;}' .
            '#ezm-app .tm1-cat-btn{background:var(--mimamenu-category)!important;border-color:var(--mimamenu-border)!important;color:var(--mimamenu-text)!important;box-shadow:var(--mimamenu-category-bar-shadow)!important;}' .
            '#ezm-app .tm1-cats-inner{justify-content:flex-start!important;overflow-x:auto!important;}' .
            '#ezm-app.mimamenu-category-layout-underline .tm1-cats-inner,#ezm-app.mimamenu-category-layout-minimal .tm1-cats-inner{background:var(--mimamenu-category)!important;border:var(--mimamenu-category-border-rule)!important;box-shadow:var(--mimamenu-category-bar-shadow)!important;border-radius:var(--mimamenu-category-bar-radius)!important;padding:var(--mimamenu-category-rail-padding)!important;}' .
            '#ezm-app.mimamenu-category-layout-underline .tm1-cat-pill{background:transparent!important;border:0!important;border-bottom:2px solid transparent!important;border-radius:0!important;box-shadow:none!important;padding-inline:6px!important;}' .
            '#ezm-app.mimamenu-category-layout-buttons .tm1-cat-pill{border-radius:var(--mimamenu-category-radius)!important;background:var(--mimamenu-category)!important;}' .
            '#ezm-app.mimamenu-category-layout-minimal .tm1-cat-pill{background:transparent!important;border-color:transparent!important;box-shadow:none!important;}' .
            '#ezm-app.mimamenu-category-images-hide .tm1-cat-thumb{display:none!important;}' .
            '#ezm-app.mimamenu-category-active-filled .tm1-cat-pill.is-active,#ezm-app.mimamenu-category-active-filled .tm1-pill-all.is-active{background:var(--mimamenu-category-active)!important;border-color:var(--mimamenu-accent)!important;color:var(--mimamenu-text)!important;}' .
            '#ezm-app.mimamenu-category-active-outline .tm1-cat-pill.is-active,#ezm-app.mimamenu-category-active-outline .tm1-pill-all.is-active{background:transparent!important;border-color:var(--mimamenu-accent)!important;color:var(--mimamenu-accent)!important;}' .
            '#ezm-app.mimamenu-category-active-underline .tm1-cat-pill.is-active,#ezm-app.mimamenu-category-active-underline .tm1-pill-all.is-active{background:transparent!important;border-color:transparent!important;border-bottom:2px solid var(--mimamenu-accent)!important;color:var(--mimamenu-accent)!important;box-shadow:none!important;}' .
            '#ezm-app.mimamenu-category-active-glow .tm1-cat-pill.is-active,#ezm-app.mimamenu-category-active-glow .tm1-pill-all.is-active{background:var(--mimamenu-category-active)!important;border-color:var(--mimamenu-accent)!important;box-shadow:var(--mimamenu-category-bar-shadow),0 0 0 3px var(--mimamenu-accent-soft)!important;}' .
            '#ezm-app .tm1-pill-all{background:var(--mimamenu-category)!important;border-color:var(--mimamenu-border)!important;}' .
            '#ezm-app .tm1-badge-bestseller{background:var(--mimamenu-badge-bg)!important;color:var(--mimamenu-badge-text)!important;border:var(--mimamenu-badge-border-rule)!important;border-radius:var(--mimamenu-badge-radius)!important;box-shadow:var(--mimamenu-badge-shadow)!important;max-width:calc(100% - 14px)!important;white-space:nowrap!important;text-align:center!important;}' .
            '#ezm-app.mimamenu-card-layout-compact .tm1-badge-bestseller{font-size:8px!important;line-height:1!important;padding:3px 6px!important;max-width:calc(100% - 8px)!important;letter-spacing:.01em!important;}' .
            '#ezm-app .tm1-card{background:var(--mimamenu-card)!important;border:var(--mimamenu-card-border-rule)!important;border-radius:var(--mimamenu-card-radius)!important;box-shadow:var(--mimamenu-card-shadow)!important;color:var(--mimamenu-text)!important;padding:var(--mimamenu-card-padding)!important;overflow:hidden!important;transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease!important;}' .
            '#ezm-app .tm1-card-media{border-color:var(--mimamenu-border)!important;background:var(--mimamenu-surface)!important;border-radius:var(--mimamenu-card-media-radius)!important;height:var(--mimamenu-card-media-height)!important;}' .
            '#ezm-app .tm1-card-body{gap:var(--mimamenu-card-body-gap)!important;}#ezm-app .tm1-card-title{font-size:var(--mimamenu-card-title-size)!important;}#ezm-app .tm1-card-desc{font-size:var(--mimamenu-card-desc-size)!important;line-height:1.55!important;}#ezm-app .tm1-card-desc,#ezm-app .tm1-count,#ezm-app .tm1-sel .tm1-ico,#ezm-app .tm1-caret{color:var(--mimamenu-muted)!important;}' .
            '#ezm-app .tm1-price{color:var(--mimamenu-price)!important;}' .
            '#ezm-app .tm1-add-to-cart{background:var(--mimamenu-button)!important;border-color:var(--mimamenu-button)!important;color:var(--mimamenu-button-text)!important;}' .
            '#ezm-app .tm1-add-to-cart:hover{background:var(--mimamenu-button)!important;color:var(--mimamenu-button-text)!important;}' .
            '#ezm-app .tm1-select{color:var(--mimamenu-text)!important;}' .
            '#ezm-app .mimamebu-powered-by{color:var(--mimamenu-muted)!important;}' .
            '#ezm-app .mimamebu-powered-by a{color:var(--mimamenu-accent)!important;}' .
            '@media (min-width:980px){#ezm-app .tm1-grid{grid-template-columns:repeat(' . $desktop_cols . ',minmax(0,1fr))!important;}#ezm-app .tm1-card{grid-template-columns:var(--mimamenu-card-image-width) minmax(0,1fr)!important;}#ezm-app.mimamenu-card-layout-auto.mimamenu-layout-desktop-columns-3 .tm1-card,#ezm-app.mimamenu-card-layout-image-top .tm1-card{grid-template-columns:1fr!important;}#ezm-app.mimamenu-card-layout-auto.mimamenu-layout-desktop-columns-3 .tm1-card-media,#ezm-app.mimamenu-card-layout-image-top .tm1-card-media{height:var(--mimamenu-card-top-media-height)!important;}#ezm-app.mimamenu-card-layout-compact .tm1-card{grid-template-columns:var(--mimamenu-card-thumb-width) minmax(0,1fr)!important;padding:10px!important;}#ezm-app.mimamenu-card-layout-compact .tm1-card-media{width:var(--mimamenu-card-thumb-width)!important;min-width:var(--mimamenu-card-thumb-width)!important;height:var(--mimamenu-card-thumb-height)!important;}}' .
            '#ezm-app.mimamenu-card-hover-none .tm1-card:hover{transform:none!important;box-shadow:var(--mimamenu-card-shadow)!important;}#ezm-app.mimamenu-card-hover-lift .tm1-card:hover{transform:translateY(-3px)!important;box-shadow:var(--mimamenu-card-shadow-hover)!important;}#ezm-app.mimamenu-card-hover-glow .tm1-card:hover{transform:translateY(-2px)!important;box-shadow:var(--mimamenu-card-shadow-hover)!important;border-color:var(--mimamenu-accent)!important;}@media (max-width:768px){#ezm-app .tm1-wrap{padding:var(--mimamenu-mobile-wrap-padding)!important;}#ezm-app .tm1-card{padding:var(--mimamenu-mobile-card-padding)!important;gap:var(--mimamenu-mobile-card-gap)!important;}#ezm-app .tm1-card-media{height:var(--mimamenu-card-media-height)!important;}#ezm-app.mimamenu-card-layout-compact .tm1-card{grid-template-columns:var(--mimamenu-card-thumb-width) minmax(0,1fr)!important;}#ezm-app.mimamenu-card-layout-compact .tm1-card-media{width:var(--mimamenu-card-thumb-width)!important;min-width:var(--mimamenu-card-thumb-width)!important;height:var(--mimamenu-card-thumb-height)!important;}#ezm-app .tm1-cat-pill{padding:var(--mimamenu-mobile-cat-padding)!important;}}';
    }
}

if (!function_exists('mimamenu_handle_save_theme_customizer')) {
    function mimamenu_handle_save_theme_customizer() {
        $fallback = add_query_arg(['page' => 'mimamenu_theme_customizer'], admin_url('admin.php'));

        if (!mimamenu_user_can_manage_plugin()) {
            wp_safe_redirect(add_query_arg('msg', 'error', $fallback));
            exit;
        }

        check_admin_referer('mimamenu_save_theme_customizer', 'mimamenu_theme_customizer_nonce');

        $presets = mimamenu_theme_customizer_presets();
        $preset_raw = mimamenu_theme_customizer_get_post_value('preset');
        $preset = null !== $preset_raw ? sanitize_key($preset_raw) : 'clean';
        if (!isset($presets[$preset])) {
            $preset = 'clean';
        }

        $raw_colors = mimamenu_theme_customizer_get_post_array('colors');
        $raw_layout = mimamenu_theme_customizer_get_post_array('layout');
        $raw_card = mimamenu_theme_customizer_get_post_array('card');
        $raw_category = mimamenu_theme_customizer_get_post_array('category');
        $raw_badge = mimamenu_theme_customizer_get_post_array('badge');
        $raw_top_controls = mimamenu_theme_customizer_get_post_array('top_controls');

        $colors = mimamenu_theme_customizer_sanitize_colors($raw_colors);
        $layout = mimamenu_theme_customizer_sanitize_layout($raw_layout);
        $card = mimamenu_theme_customizer_sanitize_card($raw_card);
        $category = mimamenu_theme_customizer_sanitize_category($raw_category);
        $badge = mimamenu_theme_customizer_sanitize_badge($raw_badge);
        $top_controls = mimamenu_theme_customizer_sanitize_top_controls($raw_top_controls);

        update_option('mimamenu_theme_customizer', ['preset' => $preset, 'colors' => $colors, 'layout' => $layout, 'card' => $card, 'category' => $category, 'badge' => $badge, 'top_controls' => $top_controls], false);
        if (function_exists('ezm_bump_theme_cache_version')) {
            ezm_bump_theme_cache_version();
        }

        wp_safe_redirect(add_query_arg('msg', 'saved', $fallback));
        exit;
    }
}
add_action('admin_post_mimamenu_save_theme_customizer', 'mimamenu_handle_save_theme_customizer');
