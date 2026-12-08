<?php
if (!defined('ABSPATH')) {
    exit;
}

const KODEALAOLM_CONTROLS_OPTION = 'kodealaolm_layout_controls';
const KODEALAOLM_SETTINGS_OPTION = 'kodealaolm_layout_settings';

function kodealaolm_default_measurement_units()
{
    return array('px', '%', 'in', 'cm', 'mm', 'em', 'ex', 'pt', 'pc', 'rem', 'vw', 'vh', 'vmin', 'vmax');
}

function kodealaolm_all_measurement_units()
{
    return array_merge(kodealaolm_default_measurement_units(), array('ch', 'lh', 'rlh', 'svw', 'svh', 'lvw', 'lvh', 'dvw', 'dvh', 'svmin', 'svmax', 'lvmin', 'lvmax', 'dvmin', 'dvmax'));
}

function kodealaolm_get_layout_settings()
{
    $defaults = array(
        'row_stretch_method' => 'siteorigin',
        'content_width' => '1200px',
        'content_gutter' => '20px',
        'overflow_protection' => true,
        'measurement_units' => kodealaolm_default_measurement_units(),
        'measurement_unit_order' => kodealaolm_all_measurement_units(),
        'theme_colors' => array(),
    );
    $settings = get_option(KODEALAOLM_SETTINGS_OPTION, array());
    return wp_parse_args(is_array($settings) ? $settings : array(), $defaults);
}

function kodealaolm_enqueue_modern_layout_styles()
{
    $settings = kodealaolm_get_layout_settings();
    if ('modern' !== $settings['row_stretch_method']) return;

    $width = !empty($settings['content_width']) ? $settings['content_width'] : '1200px';
    if (!preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|vw|%)$/', $width)) $width = '1200px';
    $gutter = !empty($settings['content_gutter']) ? $settings['content_gutter'] : '20px';
    if (!preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|vw|%)$/', $gutter)) $gutter = '20px';

    wp_enqueue_style(
        'olm-modern-layout',
        plugins_url('css/modern-layout.css', KODEALA_OLM_FILE),
        array(),
        KODEALA_OLM_VERSION
    );
    wp_add_inline_style(
        'olm-modern-layout',
        ':root{--olm-content-width:' . $width . ';--olm-content-gutter:' . $gutter . ';}'
    );
}
add_action('wp_enqueue_scripts', 'kodealaolm_enqueue_modern_layout_styles', 20);

function kodealaolm_control_groups()
{
    return array(
        'attributes'    => __('Attributes', 'origin-layouts-manager'),
        'layout'        => __('Layout', 'origin-layouts-manager'),
        'tablet_layout' => __('Tablet Layout', 'origin-layouts-manager'),
        'mobile_layout' => __('Mobile Layout', 'origin-layouts-manager'),
        'design'        => __('Design', 'origin-layouts-manager'),
        'theme'         => __('Theme', 'origin-layouts-manager'),
    );
}

function kodealaolm_tablet_layout_enabled()
{
    return function_exists('siteorigin_panels_setting') && (bool) siteorigin_panels_setting('tablet-layout');
}

function kodealaolm_group_has_native_fields($fields, $group)
{
    foreach ($fields as $field) {
        $field_group = !empty($field['group']) ? $field['group'] : 'theme';
        if ($field_group === $group) {
            return true;
        }
    }
    return false;
}

function kodealaolm_get_controls()
{
    $controls = get_option(KODEALAOLM_CONTROLS_OPTION, array());
    foreach (array('row', 'cell') as $context) {
        if (empty($controls[$context]) || !is_array($controls[$context])) {
            $controls[$context] = array('native' => array(), 'custom' => array());
        }
        $controls[$context] = wp_parse_args($controls[$context], array('native' => array(), 'custom' => array()));
    }
    return $controls;
}

function kodealaolm_register_controls_menu()
{
    add_submenu_page(
        'edit.php?post_type=kodealaolm-templates',
        __('Layout Controls', 'origin-layouts-manager'),
        __('Layout Controls', 'origin-layouts-manager'),
        'manage_options',
        'kodealaolm-layout-controls',
        'kodealaolm_render_controls_page'
    );
    add_submenu_page(
        'edit.php?post_type=kodealaolm-templates',
        __('Import / Export', 'origin-layouts-manager'),
        __('Import / Export', 'origin-layouts-manager'),
        'manage_options',
        'kodealaolm-import-export',
        'kodealaolm_render_import_export_page'
    );
}
add_action('admin_menu', 'kodealaolm_register_controls_menu', 20);

function kodealaolm_clean_template_submenus()
{
    remove_submenu_page('edit.php?post_type=kodealaolm-templates', 'post-new.php?post_type=kodealaolm-templates');
}
add_action('admin_menu', 'kodealaolm_clean_template_submenus', 99);

function kodealaolm_controls_admin_assets($hook)
{
    // WordPress prefixes submenu hook names with the current parent menu slug.
    // Match the unique page suffix so assets load whether Layout Controls is
    // attached to the templates post type or the plugin's root admin menu.
    $page_suffix = '_page_kodealaolm-layout-controls';
    if ($page_suffix !== substr($hook, -strlen($page_suffix))) {
        return;
    }

    wp_enqueue_style(
        'kodealaolm-controls',
        plugins_url('css/layout-controls.css', KODEALA_OLM_FILE),
        array(),
        KODEALA_OLM_VERSION
    );
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_style(
        'kodealaolm-controls-actions',
        plugins_url('css/layout-controls-actions.css', KODEALA_OLM_FILE),
        array('kodealaolm-controls'),
        KODEALA_OLM_VERSION
    );
    wp_enqueue_script('jquery-ui-sortable');
    wp_enqueue_script(
        'kodealaolm-controls',
        plugins_url('js/layout-controls.js', KODEALA_OLM_FILE),
        array('jquery', 'jquery-ui-sortable', 'wp-color-picker'),
        KODEALA_OLM_VERSION,
        true
    );
    wp_localize_script('kodealaolm-controls', 'kodealaolmControls', array(
        'fieldTypes' => array('text', 'url', 'number', 'textarea', 'code', 'checkbox', 'toggle', 'select', 'multi-select', 'color', 'measurement', 'slider', 'image', 'image_size'),
        'cssProperties' => kodealaolm_allowed_css_properties(),
        'groups' => kodealaolm_control_groups(),
        'confirmDelete' => __('Delete this custom field? Existing saved values will remain in page data but the field will no longer be registered.', 'origin-layouts-manager'),
    ));
}
add_action('admin_enqueue_scripts', 'kodealaolm_controls_admin_assets');

function kodealaolm_siteorigin_color_palette($options)
{
    $settings = kodealaolm_get_layout_settings();
    $colors = array();
    foreach (array_slice($settings['theme_colors'], 0, 16) as $color) {
        $value = isset($color['value']) ? sanitize_hex_color($color['value']) : null;
        if ($value && !in_array($value, $colors, true)) $colors[] = $value;
    }
    if (!empty($colors)) $options['palettes'] = $colors;
    return $options;
}
add_filter('siteorigin_panels_wpcolorpicker_options', 'kodealaolm_siteorigin_color_palette', 100);

function kodealaolm_filter_measurement_units($units)
{
    if (!kodealaolm_is_style_form_request()) {
        return array_values(array_unique(array_merge($units, kodealaolm_all_measurement_units())));
    }
    $settings = kodealaolm_get_layout_settings();
    return !empty($settings['measurement_units']) ? $settings['measurement_units'] : array('px');
}
add_filter('siteorigin_panels_style_get_measurements_list', 'kodealaolm_filter_measurement_units', 100);

function kodealaolm_modern_row_attributes($attributes, $style)
{
    $settings = kodealaolm_get_layout_settings();
    if ('modern' !== $settings['row_stretch_method'] || empty($style['row_stretch'])) return $attributes;
    $attributes['class'] = array_values(array_diff($attributes['class'] ?? array(), array('siteorigin-panels-stretch')));
    unset($attributes['data-stretch-type']);
    $attributes['class'][] = 'olm-modern-full-width';
    $attributes['class'][] = 'full' === $style['row_stretch'] ? 'olm-modern-contained' : 'olm-modern-stretched';
    if ('full' === $style['row_stretch'] && !empty($attributes['style']) && preg_match('/(?:^|;)\s*padding\s*:\s*([^;]+)/i', $attributes['style'], $padding_match)) {
        list($top, $right, $bottom, $left) = kodealaolm_expand_padding_shorthand($padding_match[1]);
        $attributes['style'] = trim(preg_replace('/(?:^|;)\s*padding\s*:\s*[^;]+;?/i', ';', $attributes['style']), '; ');
        if ('' !== $attributes['style']) $attributes['style'] .= ';';
        $attributes['style'] .= 'padding-top:' . $top . ';padding-bottom:' . $bottom . ';--olm-row-padding-left:' . $left . ';--olm-row-padding-right:' . $right . ';';
    }
    return $attributes;
}
add_filter('siteorigin_panels_row_style_attributes', 'kodealaolm_modern_row_attributes', 200, 2);

function kodealaolm_expand_padding_shorthand($padding)
{
    $padding = trim(preg_replace('/\s*!important\s*$/i', '', (string) $padding));
    $parts = preg_split('/\s+/', $padding);
    if (1 === count($parts)) return array($parts[0], $parts[0], $parts[0], $parts[0]);
    if (2 === count($parts)) return array($parts[0], $parts[1], $parts[0], $parts[1]);
    if (3 === count($parts)) return array($parts[0], $parts[1], $parts[2], $parts[1]);
    return array_slice(array_pad($parts, 4, '0px'), 0, 4);
}

function kodealaolm_modern_contained_padding_css($css, $style)
{
    $settings = kodealaolm_get_layout_settings();
    if ('modern' !== $settings['row_stretch_method'] || 'full' !== ($style['row_stretch'] ?? '')) return $css;
    if (!isset($css['padding']) && !isset($css['padding-left']) && !isset($css['padding-right'])) return $css;

    $important = false;
    $top = $right = $bottom = $left = '0px';
    if (!empty($css['padding'])) {
        $important = false !== stripos((string) $css['padding'], '!important');
        list($top, $right, $bottom, $left) = kodealaolm_expand_padding_shorthand($css['padding']);
        unset($css['padding']);
        if (!isset($css['padding-top'])) $css['padding-top'] = $top . ($important ? ' !important' : '');
        if (!isset($css['padding-bottom'])) $css['padding-bottom'] = $bottom . ($important ? ' !important' : '');
    }

    if (isset($css['padding-left'])) {
        $left = trim(preg_replace('/\s*!important\s*$/i', '', (string) $css['padding-left']));
        $important = $important || false !== stripos((string) $css['padding-left'], '!important');
        unset($css['padding-left']);
    }
    if (isset($css['padding-right'])) {
        $right = trim(preg_replace('/\s*!important\s*$/i', '', (string) $css['padding-right']));
        $important = $important || false !== stripos((string) $css['padding-right'], '!important');
        unset($css['padding-right']);
    }

    $css['--olm-row-padding-left'] = ($left ?: '0px') . ($important ? ' !important' : '');
    $css['--olm-row-padding-right'] = ($right ?: '0px') . ($important ? ' !important' : '');
    return $css;
}

add_filter('siteorigin_panels_row_style_css', 'kodealaolm_modern_contained_padding_css', 200, 2);
add_filter('siteorigin_panels_row_style_tablet_css', 'kodealaolm_modern_contained_padding_css', 200, 2);
add_filter('siteorigin_panels_row_style_mobile_css', 'kodealaolm_modern_contained_padding_css', 200, 2);

function kodealaolm_modern_body_class($classes)
{
    $settings = kodealaolm_get_layout_settings();
    if ('modern' === $settings['row_stretch_method'] && !empty($settings['overflow_protection'])) $classes[] = 'olm-overflow-protection';
    return $classes;
}
add_filter('body_class', 'kodealaolm_modern_body_class');

function kodealaolm_is_style_form_request()
{
    // This only identifies SiteOrigin's read-only style-form AJAX request. It
    // does not authorize an action or change data, so no plugin nonce applies.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    return wp_doing_ajax() && isset($_REQUEST['action']) && 'so_panels_style_form' === sanitize_key(wp_unslash($_REQUEST['action']));
}

function kodealaolm_apply_control_config($fields, $post_id, $args, $context)
{
    $controls = kodealaolm_get_controls();
    $config = $controls[$context];
    $hide_in_editor = kodealaolm_is_style_form_request();

    foreach ($fields as $key => &$field) {
        if (empty($config['native'][$key])) {
            continue;
        }
        $override = $config['native'][$key];
        if ($hide_in_editor && isset($override['active']) && !$override['active']) {
            unset($fields[$key]);
            continue;
        }
        if (!empty($override['label'])) {
            $field['name'] = $override['label'];
        }
        if (isset($override['description'])) {
            $field['description'] = $override['description'];
        }
        if (!empty($override['group']) && isset(kodealaolm_control_groups()[$override['group']])) {
            $field['group'] = $override['group'];
        }
        if (isset($override['priority'])) {
            $field['priority'] = (int) $override['priority'];
        }
    }
    unset($field);

    foreach ($config['custom'] as $key => $custom) {
        if (empty($custom['type']) || empty($custom['label'])) {
            continue;
        }
        if ($hide_in_editor && empty($custom['active'])) {
            continue;
        }
        $definition = array(
            'name' => $custom['label'],
            'type' => $custom['type'],
            'group' => $custom['group'] ?? 'theme',
            'priority' => isset($custom['priority']) ? (int) $custom['priority'] : 50,
            'description' => $custom['description'] ?? '',
        );
        if (isset($custom['default'])) {
            $definition['default'] = $custom['default'];
        }
        if (in_array($custom['type'], array('select', 'multi-select'), true)) {
            $definition['options'] = !empty($custom['options']) && is_array($custom['options']) ? $custom['options'] : array('' => __('Default', 'origin-layouts-manager'));
        }
        if ('number' === $custom['type'] || 'slider' === $custom['type']) {
            foreach (array('min', 'max', 'step') as $limit) {
                if (isset($custom[$limit]) && '' !== $custom[$limit]) {
                    $definition[$limit] = (float) $custom[$limit];
                }
            }
        }
        if ('measurement' === $custom['type'] && !empty($custom['multiple'])) {
            $definition['multiple'] = true;
        }
        if ('color' === $custom['type'] && !empty($custom['alpha'])) {
            $definition['alpha'] = true;
        }
        $fields[$key] = $definition;
    }
    return $fields;
}

function kodealaolm_row_style_fields($fields, $post_id = false, $args = false)
{
    return kodealaolm_apply_control_config($fields, $post_id, $args, 'row');
}
function kodealaolm_cell_style_fields($fields, $post_id = false, $args = false)
{
    return kodealaolm_apply_control_config($fields, $post_id, $args, 'cell');
}
add_filter('siteorigin_panels_row_style_fields', 'kodealaolm_row_style_fields', 100, 3);
add_filter('siteorigin_panels_cell_style_fields', 'kodealaolm_cell_style_fields', 100, 3);

function kodealaolm_custom_style_attributes($attributes, $args, $context)
{
    $controls = kodealaolm_get_controls();
    foreach ($controls[$context]['custom'] as $key => $field) {
        if (!array_key_exists($key, $args) || '' === $args[$key] || null === $args[$key] || false === $args[$key] || array() === $args[$key] || empty($field['output_type'])) {
            continue;
        }
        $value = $args[$key];
        $is_toggle = in_array($field['type'] ?? '', array('checkbox', 'toggle'), true);
        $output_value = $is_toggle ? ($field['output_value'] ?? '') : $value;
        if ($is_toggle && '' === $output_value) continue;
        if ('class' === $field['output_type']) {
            $values = is_array($output_value) ? $output_value : preg_split('/\s+/', (string) $output_value);
            foreach ($values as $class) {
                $class = sanitize_html_class($class);
                if ($class !== '') {
                    $attributes['class'][] = $class;
                }
            }
        } elseif ('conditional_class' === $field['output_type'] && !empty($field['output_value'])) {
            $attributes['class'][] = sanitize_html_class($field['output_value']);
        } elseif ('id' === $field['output_type']) {
            $attributes['id'] = sanitize_html_class($output_value);
        } elseif ('data_attribute' === $field['output_type'] && !empty($field['attribute_name'])) {
            $name = sanitize_key($field['attribute_name']);
            if (strpos($name, 'data-') !== 0) {
                $name = 'data-' . $name;
            }
            $attributes[$name] = sanitize_text_field(is_array($output_value) ? implode(' ', $output_value) : $output_value);
        }
    }
    $attributes['class'] = array_values(array_unique($attributes['class'] ?? array()));
    return $attributes;
}

function kodealaolm_allowed_css_properties()
{
    $properties = array(
        'align-content', 'align-items', 'align-self', 'aspect-ratio',
        'backdrop-filter', 'background-blend-mode', 'background-color', 'background-position', 'background-repeat', 'background-size',
        'block-size', 'border', 'border-block', 'border-block-color', 'border-block-end', 'border-block-start',
        'border-bottom', 'border-bottom-color', 'border-bottom-left-radius', 'border-bottom-right-radius', 'border-bottom-width',
        'border-color', 'border-inline', 'border-inline-color', 'border-inline-end', 'border-inline-start', 'border-left',
        'border-left-color', 'border-left-width', 'border-radius', 'border-right', 'border-right-color', 'border-right-width',
        'border-style', 'border-top', 'border-top-color', 'border-top-left-radius', 'border-top-right-radius', 'border-top-width', 'border-width',
        'bottom', 'box-shadow', 'box-sizing', 'break-after', 'break-before', 'break-inside',
        'clear', 'clip-path', 'color', 'column-count', 'column-fill', 'column-gap', 'column-rule', 'column-width', 'columns',
        'contain', 'container-name', 'container-type', 'cursor', 'display',
        'filter', 'flex', 'flex-basis', 'flex-direction', 'flex-flow', 'flex-grow', 'flex-shrink', 'flex-wrap', 'float',
        'gap', 'grid', 'grid-area', 'grid-auto-columns', 'grid-auto-flow', 'grid-auto-rows', 'grid-column', 'grid-column-end',
        'grid-column-start', 'grid-row', 'grid-row-end', 'grid-row-start', 'grid-template', 'grid-template-areas',
        'grid-template-columns', 'grid-template-rows',
        'height', 'inline-size', 'inset', 'inset-block', 'inset-block-end', 'inset-block-start', 'inset-inline',
        'inset-inline-end', 'inset-inline-start', 'isolation', 'justify-content', 'justify-items', 'justify-self', 'left',
        'margin', 'margin-block', 'margin-block-end', 'margin-block-start', 'margin-bottom', 'margin-inline',
        'margin-inline-end', 'margin-inline-start', 'margin-left', 'margin-right', 'margin-top',
        'max-block-size', 'max-height', 'max-inline-size', 'max-width', 'min-block-size', 'min-height', 'min-inline-size', 'min-width',
        'mix-blend-mode', 'object-fit', 'object-position', 'opacity', 'order', 'outline', 'outline-color', 'outline-offset',
        'outline-style', 'outline-width', 'overflow', 'overflow-anchor', 'overflow-block', 'overflow-clip-margin',
        'overflow-inline', 'overflow-wrap', 'overflow-x', 'overflow-y', 'overscroll-behavior',
        'padding', 'padding-block', 'padding-block-end', 'padding-block-start', 'padding-bottom', 'padding-inline',
        'padding-inline-end', 'padding-inline-start', 'padding-left', 'padding-right', 'padding-top', 'perspective',
        'perspective-origin', 'place-content', 'place-items', 'place-self', 'pointer-events', 'position', 'right',
        'rotate', 'row-gap', 'scale', 'scroll-behavior', 'scroll-margin', 'scroll-margin-block', 'scroll-margin-bottom',
        'scroll-margin-inline', 'scroll-margin-left', 'scroll-margin-right', 'scroll-margin-top', 'scroll-padding',
        'scroll-padding-block', 'scroll-padding-bottom', 'scroll-padding-inline', 'scroll-padding-left', 'scroll-padding-right',
        'scroll-padding-top', 'scroll-snap-align', 'scroll-snap-stop', 'scroll-snap-type', 'text-align', 'top',
        'transform', 'transform-origin', 'transform-style', 'transition', 'transition-delay', 'transition-duration',
        'transition-property', 'transition-timing-function', 'translate', 'user-select', 'vertical-align', 'visibility',
        'white-space', 'width', 'will-change', 'word-break', 'writing-mode', 'z-index',
    );
    $labels = array();
    foreach ($properties as $property) {
        $labels[$property] = ucwords(str_replace('-', ' ', $property));
    }
    $labels['color'] = 'Text Color';
    $labels['z-index'] = 'Z-Index';
    return $labels;
}

function kodealaolm_sanitize_css_output_value($value)
{
    $value = sanitize_text_field(is_array($value) ? implode(' ', $value) : $value);
    return preg_match('/[{};]|url\s*\(|expression\s*\(|@import|javascript\s*:/i', $value) ? '' : $value;
}

function kodealaolm_custom_style_css($css, $args, $context)
{
    $controls = kodealaolm_get_controls();
    $allowed_properties = kodealaolm_allowed_css_properties();
    foreach ($controls[$context]['custom'] as $key => $field) {
        if (!array_key_exists($key, $args) || '' === $args[$key] || null === $args[$key] || false === $args[$key] || array() === $args[$key] || empty($field['output_type'])) continue;
        $is_toggle = in_array($field['type'] ?? '', array('checkbox', 'toggle'), true);
        $value = $is_toggle ? ($field['output_value'] ?? '') : $args[$key];
        $value = kodealaolm_sanitize_css_output_value($value);
        if ('' === $value) continue;
        if ('css_property' === $field['output_type'] && isset($allowed_properties[$field['css_property'] ?? ''])) {
            $css[$field['css_property']] = $value;
        } elseif ('css_variable' === $field['output_type'] && !empty($field['css_variable'])) {
            $css[$field['css_variable']] = $value;
        }
    }
    return $css;
}

function kodealaolm_row_style_css($css, $args) { return kodealaolm_custom_style_css($css, $args, 'row'); }
function kodealaolm_cell_style_css($css, $args) { return kodealaolm_custom_style_css($css, $args, 'cell'); }
add_filter('siteorigin_panels_row_style_css', 'kodealaolm_row_style_css', 100, 2);
add_filter('siteorigin_panels_cell_style_css', 'kodealaolm_cell_style_css', 100, 2);

function kodealaolm_row_attributes($attributes, $args)
{
    return kodealaolm_custom_style_attributes($attributes, $args, 'row');
}
function kodealaolm_cell_attributes($attributes, $args)
{
    return kodealaolm_custom_style_attributes($attributes, $args, 'cell');
}
add_filter('siteorigin_panels_row_style_attributes', 'kodealaolm_row_attributes', 100, 2);
add_filter('siteorigin_panels_cell_style_attributes', 'kodealaolm_cell_attributes', 100, 2);

function kodealaolm_sanitize_control_payload($payload)
{
    $clean = array('row' => array('native' => array(), 'custom' => array()), 'cell' => array('native' => array(), 'custom' => array()));
    $groups = kodealaolm_control_groups();
    $types = array('text', 'url', 'number', 'textarea', 'code', 'checkbox', 'toggle', 'select', 'multi-select', 'color', 'measurement', 'slider', 'image', 'image_size');
    foreach (array('row', 'cell') as $context) {
        $source = !empty($payload[$context]) && is_array($payload[$context]) ? $payload[$context] : array();
        foreach (($source['native'] ?? array()) as $key => $field) {
            $key = sanitize_key($key);
            if (!$key) continue;
            $clean[$context]['native'][$key] = array(
                'active' => !empty($field['active']),
                'label' => sanitize_text_field($field['label'] ?? ''),
                'description' => sanitize_textarea_field($field['description'] ?? ''),
                'group' => isset($groups[$field['group'] ?? '']) ? $field['group'] : 'theme',
                'priority' => absint($field['priority'] ?? 50),
            );
        }
        foreach (($source['custom'] ?? array()) as $key => $field) {
            $key = preg_replace('/^olm_+/', '', sanitize_key($key));
            $key = 'olm_' . ($key ?: 'field');
            $base_key = $key;
            $suffix = 2;
            while (isset($clean[$context]['custom'][$key]) || isset($clean[$context]['native'][$key])) {
                $key = $base_key . '_' . $suffix++;
            }
            if (!$key || empty($field['label']) || !in_array($field['type'] ?? '', $types, true)) continue;
            $custom_group = isset($groups[$field['group'] ?? '']) ? $field['group'] : 'design';
            if ('theme' === $custom_group) {
                $custom_group = 'design';
            }
            $item = array(
                'active' => !empty($field['active']), 'label' => sanitize_text_field($field['label']),
                'type' => $field['type'], 'description' => sanitize_textarea_field($field['description'] ?? ''),
                'group' => $custom_group,
                'priority' => absint($field['priority'] ?? 50), 'default' => sanitize_text_field($field['default'] ?? ''),
                'output_type' => in_array($field['output_type'] ?? '', array('class', 'conditional_class', 'id', 'data_attribute', 'css_property', 'css_variable'), true) ? $field['output_type'] : 'class',
                'output_value' => sanitize_text_field($field['output_value'] ?? ''),
                'attribute_name' => sanitize_key($field['attribute_name'] ?? ''),
                'css_property' => isset(kodealaolm_allowed_css_properties()[$field['css_property'] ?? '']) ? $field['css_property'] : '',
                'css_variable' => preg_match('/^--[A-Za-z0-9_-]+$/', $field['css_variable'] ?? '') ? $field['css_variable'] : '',
                'multiple' => !empty($field['multiple']), 'alpha' => !empty($field['alpha']),
            );
            foreach (array('min', 'max', 'step') as $limit) $item[$limit] = isset($field[$limit]) ? (float) $field[$limit] : '';
            $item['options'] = array();
            foreach (($field['options'] ?? array()) as $value => $label) {
                $item['options'][sanitize_text_field($value)] = sanitize_text_field($label);
            }
            $clean[$context]['custom'][$key] = $item;
        }
    }
    return $clean;
}

function kodealaolm_save_controls()
{
    if (!current_user_can('manage_options')) wp_die(esc_html__('Permission denied.', 'origin-layouts-manager'));
    check_admin_referer('kodealaolm_save_controls');
    // Preserve the JSON until decoding; kodealaolm_sanitize_control_payload()
    // sanitizes every supported key and value before storage.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $raw = isset($_POST['kodealaolm_controls']) ? wp_unslash($_POST['kodealaolm_controls']) : '';
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) wp_die(esc_html__('Invalid Layout Controls data.', 'origin-layouts-manager'));
    $clean = kodealaolm_sanitize_control_payload($decoded);
    if (!kodealaolm_tablet_layout_enabled()) {
        $existing = kodealaolm_get_controls();
        foreach (array('row', 'cell') as $context) {
            foreach (array('native', 'custom') as $source) {
                foreach ($existing[$context][$source] as $key => $field) {
                    if (($field['group'] ?? '') === 'tablet_layout') {
                        $clean[$context][$source][$key] = $field;
                    }
                }
            }
        }
    }
    update_option(KODEALAOLM_CONTROLS_OPTION, $clean, false);
    $method = isset($_POST['kodealaolm_row_stretch_method']) ? sanitize_key(wp_unslash($_POST['kodealaolm_row_stretch_method'])) : 'siteorigin';
    $method = in_array($method, array('siteorigin', 'modern'), true) ? $method : 'siteorigin';
    $content_width = isset($_POST['kodealaolm_content_width']) ? sanitize_text_field(wp_unslash($_POST['kodealaolm_content_width'])) : '1200px';
    if (!preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|vw|%)$/', $content_width)) $content_width = '1200px';
    $content_gutter = isset($_POST['kodealaolm_content_gutter']) ? sanitize_text_field(wp_unslash($_POST['kodealaolm_content_gutter'])) : '20px';
    if (!preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|vw|%)$/', $content_gutter)) $content_gutter = '20px';
    $available_units = kodealaolm_all_measurement_units();
    // Each array value is sanitized immediately by map_deep().
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $posted_units = isset($_POST['kodealaolm_measurement_units']) && is_array($_POST['kodealaolm_measurement_units']) ? map_deep(wp_unslash($_POST['kodealaolm_measurement_units']), 'sanitize_text_field') : array();
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $posted_order = isset($_POST['kodealaolm_measurement_unit_order']) && is_array($_POST['kodealaolm_measurement_unit_order']) ? map_deep(wp_unslash($_POST['kodealaolm_measurement_unit_order']), 'sanitize_text_field') : array();
    $unit_order = array();
    foreach ($posted_order as $unit) {
        $unit = sanitize_text_field($unit);
        if (in_array($unit, $available_units, true) && !in_array($unit, $unit_order, true)) $unit_order[] = $unit;
    }
    $unit_order = array_values(array_unique(array_merge($unit_order, $available_units)));
    $units = array();
    foreach ($unit_order as $unit) if (in_array($unit, $posted_units, true)) $units[] = $unit;
    if (empty($units)) $units = array('px');
    // Each array value is sanitized immediately by map_deep().
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $color_labels = isset($_POST['kodealaolm_theme_color_label']) && is_array($_POST['kodealaolm_theme_color_label']) ? map_deep(wp_unslash($_POST['kodealaolm_theme_color_label']), 'sanitize_text_field') : array();
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $color_values = isset($_POST['kodealaolm_theme_color_value']) && is_array($_POST['kodealaolm_theme_color_value']) ? map_deep(wp_unslash($_POST['kodealaolm_theme_color_value']), 'sanitize_hex_color') : array();
    $theme_colors = array();
    $color_count = min(count($color_labels), count($color_values), 16);
    for ($index = 0; $index < $color_count; $index++) {
        $value = sanitize_hex_color($color_values[$index]);
        if (!$value) continue;
        $label = sanitize_text_field($color_labels[$index]);
        $theme_colors[] = array('label' => $label, 'value' => $value);
    }
    update_option(KODEALAOLM_SETTINGS_OPTION, array(
        'row_stretch_method' => $method,
        'content_width' => $content_width,
        'content_gutter' => $content_gutter,
        'overflow_protection' => !empty($_POST['kodealaolm_overflow_protection']),
        'measurement_units' => $units,
        'measurement_unit_order' => $unit_order,
        'theme_colors' => $theme_colors,
    ), false);
    $active_tab = isset($_POST['kodealaolm_active_tab']) ? sanitize_key(wp_unslash($_POST['kodealaolm_active_tab'])) : 'row';
    if (!in_array($active_tab, array('row', 'cell', 'settings'), true)) $active_tab = 'row';
    wp_safe_redirect(add_query_arg(array('post_type' => 'kodealaolm-templates', 'page' => 'kodealaolm-layout-controls', 'updated' => '1', 'tab' => $active_tab), admin_url('edit.php')) . '#' . $active_tab);
    exit;
}
add_action('admin_post_kodealaolm_save_controls', 'kodealaolm_save_controls');

function kodealaolm_import_controls()
{
    if (!current_user_can('manage_options')) wp_die(esc_html__('Permission denied.', 'origin-layouts-manager'));
    check_admin_referer('kodealaolm_import_controls');
    // Preserve the JSON until decoding; kodealaolm_sanitize_control_payload()
    // sanitizes every supported key and value before storage.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $raw = isset($_POST['kodealaolm_import']) ? wp_unslash($_POST['kodealaolm_import']) : '';
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        wp_safe_redirect(add_query_arg(array('post_type' => 'kodealaolm-templates', 'page' => 'kodealaolm-import-export', 'error' => 'invalid'), admin_url('edit.php')));
        exit;
    }
    update_option(KODEALAOLM_CONTROLS_OPTION, kodealaolm_sanitize_control_payload($decoded), false);
    wp_safe_redirect(add_query_arg(array('post_type' => 'kodealaolm-templates', 'page' => 'kodealaolm-import-export', 'updated' => '1'), admin_url('edit.php')));
    exit;
}
add_action('admin_post_kodealaolm_import_controls', 'kodealaolm_import_controls');

function kodealaolm_render_import_export_page()
{
    if (!current_user_can('manage_options')) return;
    $json = wp_json_encode(kodealaolm_get_controls(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Import / Export', 'origin-layouts-manager'); ?></h1>
        <p><?php esc_html_e('Copy the configuration below to move your row and column fields to another site. Importing replaces the current Layout Controls configuration.', 'origin-layouts-manager'); ?></p>
        <?php // These query flags only select a notice after a nonce-protected redirect; they do not process an action. ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Layout Controls imported.', 'origin-layouts-manager'); ?></p></div><?php endif; ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <?php if (!empty($_GET['error'])) : ?><div class="notice notice-error is-dismissible"><p><?php esc_html_e('The supplied JSON is invalid.', 'origin-layouts-manager'); ?></p></div><?php endif; ?>
        <h2><?php esc_html_e('Export', 'origin-layouts-manager'); ?></h2>
        <textarea class="large-text code" rows="14" readonly><?php echo esc_textarea($json); ?></textarea>
        <h2><?php esc_html_e('Import', 'origin-layouts-manager'); ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="kodealaolm_import_controls">
            <?php wp_nonce_field('kodealaolm_import_controls'); ?>
            <textarea name="kodealaolm_import" class="large-text code" rows="14" required></textarea>
            <?php submit_button(__('Import Configuration', 'origin-layouts-manager')); ?>
        </form>
    </div>
    <?php
}

function kodealaolm_get_registered_fields($context)
{
    if ('row' === $context) {
        return apply_filters('siteorigin_panels_row_style_fields', array(), false, false);
    }

    if ('cell' === $context) {
        return apply_filters('siteorigin_panels_cell_style_fields', array(), false, false);
    }

    return array();
}

function kodealaolm_render_controls_page()
{
    if (!current_user_can('manage_options')) return;
    $controls = kodealaolm_get_controls();
    $registered = array('row' => kodealaolm_get_registered_fields('row'), 'cell' => kodealaolm_get_registered_fields('cell'));
    $layout_settings = kodealaolm_get_layout_settings();
    ?>
    <div class="wrap kodealaolm-controls-wrap">
        <h1><?php esc_html_e('Layout Controls', 'origin-layouts-manager'); ?></h1>
        <p class="description"><?php esc_html_e('Manage the fields that appear in SiteOrigin row and column panels. Reorder fields or move them between fixed sections. Inactive fields remain registered so previously saved values are preserved.', 'origin-layouts-manager'); ?></p>
        <?php // This query flag only selects a notice after a nonce-protected redirect; it does not process an action. ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
        <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Layout controls saved.', 'origin-layouts-manager'); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="kodealaolm-controls-form">
            <input type="hidden" name="action" value="kodealaolm_save_controls">
            <?php
            // The tab query parameter only controls presentation and does not process an action.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'row';
            if (!in_array($active_tab, array('row', 'cell', 'settings'), true)) $active_tab = 'row';
            ?>
            <input type="hidden" name="kodealaolm_active_tab" id="kodealaolm-active-tab" value="<?php echo esc_attr($active_tab); ?>">
            <?php wp_nonce_field('kodealaolm_save_controls'); ?>
            <input type="hidden" name="kodealaolm_controls" id="kodealaolm-controls-json" value="">
            <div class="kodealaolm-toolbar"><button type="button" class="button kodealaolm-reset"><?php esc_html_e('Reset', 'origin-layouts-manager'); ?></button><button type="submit" class="button button-primary"><?php esc_html_e('Save Changes', 'origin-layouts-manager'); ?></button></div>
            <nav class="nav-tab-wrapper">
                <a href="#row" class="nav-tab nav-tab-active"><?php esc_html_e('Row Fields', 'origin-layouts-manager'); ?></a>
                <a href="#cell" class="nav-tab"><?php esc_html_e('Column Fields', 'origin-layouts-manager'); ?></a>
                <a href="#settings" class="nav-tab"><?php esc_html_e('Settings', 'origin-layouts-manager'); ?></a>
            </nav>
            <?php foreach (array('row' => __('Row Fields', 'origin-layouts-manager'), 'cell' => __('Column Fields', 'origin-layouts-manager')) as $context => $tab_label) : ?>
                <div class="kodealaolm-context" data-context="<?php echo esc_attr($context); ?>" <?php echo 'row' !== $context ? 'hidden' : ''; ?>>
                    <?php foreach (kodealaolm_control_groups() as $group_key => $group_label) : ?>
                        <?php
                        if ('tablet_layout' === $group_key && !kodealaolm_tablet_layout_enabled()) continue;
                        if ('theme' === $group_key && !kodealaolm_group_has_native_fields($registered[$context], 'theme')) continue;
                        $accepts_custom = 'theme' !== $group_key;
                        ?>
                        <details class="kodealaolm-group" data-group="<?php echo esc_attr($group_key); ?>" data-accepts-custom="<?php echo $accepts_custom ? '1' : '0'; ?>">
                            <summary><strong><?php echo esc_html($group_label); ?></strong><span class="kodealaolm-count"></span><?php if ($accepts_custom) : ?><button type="button" class="button kodealaolm-add-field"><span aria-hidden="true">+</span> <?php esc_html_e('Add Field', 'origin-layouts-manager'); ?></button><?php endif; ?><span class="kodealaolm-chevron" aria-hidden="true"></span></summary>
                            <div class="kodealaolm-field-list">
                            <?php
                            $items = array();
                            foreach ($registered[$context] as $key => $field) {
                                $is_custom = isset($controls[$context]['custom'][$key]);
                                $saved = $is_custom ? $controls[$context]['custom'][$key] : ($controls[$context]['native'][$key] ?? array());
                                $field_group = $saved['group'] ?? ($field['group'] ?? 'theme');
                                if ($field_group !== $group_key) continue;
                                $items[] = array('key' => $key, 'definition' => $field, 'saved' => $saved, 'custom' => $is_custom, 'priority' => $saved['priority'] ?? ($field['priority'] ?? 50));
                            }
                            usort($items, function($a, $b) { return $a['priority'] <=> $b['priority']; });
                            foreach ($items as $item) kodealaolm_render_field_card($item['key'], $item['definition'], $item['saved'], $item['custom']);
                            ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <div class="kodealaolm-context kodealaolm-settings" data-context="settings" hidden>
                <section class="kodealaolm-settings-panel kodealaolm-full-width-panel">
                    <h2><?php esc_html_e('Full-Width Controls', 'origin-layouts-manager'); ?></h2>
                    <p class="kodealaolm-panel-intro"><?php esc_html_e('Configure how rows behave when expanding to the full width of the browser window.', 'origin-layouts-manager'); ?></p>
                    <p><?php esc_html_e('Choose how SiteOrigin full-width rows are stretched on the frontend.', 'origin-layouts-manager'); ?></p>
                    <fieldset class="kodealaolm-stretch-method"><legend><?php esc_html_e('Row Stretching Method', 'origin-layouts-manager'); ?></legend>
                        <label><input type="radio" name="kodealaolm_row_stretch_method" value="siteorigin" <?php checked($layout_settings['row_stretch_method'], 'siteorigin'); ?>><span><strong><?php esc_html_e('JavaScript', 'origin-layouts-manager'); ?></strong><small><?php esc_html_e('Legacy Engine', 'origin-layouts-manager'); ?></small></span></label>
                        <label><input type="radio" name="kodealaolm_row_stretch_method" value="modern" <?php checked($layout_settings['row_stretch_method'], 'modern'); ?>><span><strong><?php esc_html_e('Modern CSS', 'origin-layouts-manager'); ?></strong><small><?php esc_html_e('Native Browser', 'origin-layouts-manager'); ?></small></span></label>
                    </fieldset>
                    <div class="kodealaolm-settings-control kodealaolm-modern-options" <?php echo 'modern' !== $layout_settings['row_stretch_method'] ? 'hidden' : ''; ?>>
                        <label><strong><?php esc_html_e('Contained Content Width', 'origin-layouts-manager'); ?></strong><input type="text" name="kodealaolm_content_width" value="<?php echo esc_attr($layout_settings['content_width']); ?>" class="regular-text"><span class="description"><?php esc_html_e('Used by Full Width rows to keep their content contained, for example 1200px.', 'origin-layouts-manager'); ?></span></label>
                        <label><strong><?php esc_html_e('Contained Content Gutter', 'origin-layouts-manager'); ?></strong><input type="text" name="kodealaolm_content_gutter" value="<?php echo esc_attr($layout_settings['content_gutter']); ?>" class="regular-text"><span class="description"><?php esc_html_e('Minimum side spacing for contained rows, for example 20px or 1.5rem.', 'origin-layouts-manager'); ?></span></label>
                    </div>
                    <div class="kodealaolm-settings-control kodealaolm-overflow-control">
                        <span><strong><?php esc_html_e('Overflow Protection', 'origin-layouts-manager'); ?></strong><span class="description"><?php esc_html_e('Prevent horizontal page scrolling.', 'origin-layouts-manager'); ?></span></span>
                        <label class="kodealaolm-switch"><input type="checkbox" name="kodealaolm_overflow_protection" value="1" <?php checked(!empty($layout_settings['overflow_protection'])); ?>><span></span></label>
                    </div>
                </section>
                <section class="kodealaolm-settings-panel kodealaolm-measurements-panel">
                    <h2><?php esc_html_e('Measurement Units', 'origin-layouts-manager'); ?></h2>
                    <p class="kodealaolm-panel-intro"><?php esc_html_e('Enable or disable specific units for user input fields across the layout manager.', 'origin-layouts-manager'); ?></p>
                    <?php
                    $ordered_units = array_values(array_unique(array_merge($layout_settings['measurement_unit_order'], kodealaolm_all_measurement_units())));
                    $unit_labels = array('px' => 'Pixels', '%' => 'Percent', 'rem' => 'Root Em', 'em' => 'Element Em', 'vw' => 'Viewport Width', 'vh' => 'Viewport Height', 'ch' => 'Character Width', 'lh' => 'Line Height', 'rlh' => 'Root Line Height');
                    ?>
                    <h3 class="kodealaolm-unit-heading"><?php esc_html_e('Active Units', 'origin-layouts-manager'); ?></h3>
                    <div class="kodealaolm-unit-zone is-active"><div class="kodealaolm-unit-list" data-enabled="1">
                        <?php foreach ($ordered_units as $unit) : if (!in_array($unit, $layout_settings['measurement_units'], true)) continue; ?>
                            <div class="kodealaolm-unit"><span class="kodealaolm-grip kodealaolm-unit-handle" aria-hidden="true"></span><strong><?php echo esc_html(($unit_labels[$unit] ?? strtoupper($unit)) . ' (' . $unit . ')'); ?></strong><input type="hidden" name="kodealaolm_measurement_unit_order[]" value="<?php echo esc_attr($unit); ?>"><label class="kodealaolm-switch"><input type="checkbox" class="kodealaolm-unit-active" name="kodealaolm_measurement_units[]" value="<?php echo esc_attr($unit); ?>" checked><span></span></label></div>
                        <?php endforeach; ?>
                    </div></div>
                    <h3 class="kodealaolm-unit-heading"><?php esc_html_e('Available Units', 'origin-layouts-manager'); ?></h3>
                    <div class="kodealaolm-unit-zone"><div class="kodealaolm-unit-list" data-enabled="0">
                        <?php foreach ($ordered_units as $unit) : if (in_array($unit, $layout_settings['measurement_units'], true)) continue; ?>
                            <div class="kodealaolm-unit is-inactive"><span class="kodealaolm-grip kodealaolm-unit-handle" aria-hidden="true"></span><strong><?php echo esc_html(($unit_labels[$unit] ?? strtoupper($unit)) . ' (' . $unit . ')'); ?></strong><input type="hidden" name="kodealaolm_measurement_unit_order[]" value="<?php echo esc_attr($unit); ?>"><label class="kodealaolm-switch"><input type="checkbox" class="kodealaolm-unit-active" name="kodealaolm_measurement_units[]" value="<?php echo esc_attr($unit); ?>"><span></span></label></div>
                        <?php endforeach; ?>
                    </div></div>
                    <aside class="kodealaolm-unit-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><div><strong><?php esc_html_e('Why disable units?', 'origin-layouts-manager'); ?></strong><p><?php esc_html_e('Disabling unused units simplifies the editor for end users and helps keep layout spacing consistent with your design system.', 'origin-layouts-manager'); ?></p></div></aside>
                </section>
                <section class="kodealaolm-settings-panel kodealaolm-colors-panel">
                    <div class="kodealaolm-colors-heading"><div><h2><?php esc_html_e('Theme Color Palette', 'origin-layouts-manager'); ?></h2><p class="kodealaolm-panel-intro"><?php esc_html_e('Add and order the colors shown as quick-select swatches in SiteOrigin color fields.', 'origin-layouts-manager'); ?></p></div><span class="kodealaolm-color-count"><strong><?php echo esc_html(count($layout_settings['theme_colors'])); ?></strong>/16</span></div>
                    <div class="kodealaolm-color-list">
                        <?php foreach (array_slice($layout_settings['theme_colors'], 0, 16) as $color) : ?>
                            <div class="kodealaolm-color-row"><span class="kodealaolm-grip kodealaolm-color-handle" aria-hidden="true"></span><label><span class="screen-reader-text"><?php esc_html_e('Color Label', 'origin-layouts-manager'); ?></span><input type="text" name="kodealaolm_theme_color_label[]" value="<?php echo esc_attr($color['label'] ?? ''); ?>" placeholder="<?php esc_attr_e('Color Label', 'origin-layouts-manager'); ?>"></label><label><span class="screen-reader-text"><?php esc_html_e('Color Value', 'origin-layouts-manager'); ?></span><input type="text" class="kodealaolm-color-value" name="kodealaolm_theme_color_value[]" value="<?php echo esc_attr($color['value'] ?? '#000000'); ?>"></label><button type="button" class="kodealaolm-remove-color" title="<?php esc_attr_e('Remove color', 'origin-layouts-manager'); ?>"><span class="dashicons dashicons-trash"></span></button></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="kodealaolm-empty-colors" <?php echo !empty($layout_settings['theme_colors']) ? 'hidden' : ''; ?>><?php esc_html_e('No theme colors have been added yet.', 'origin-layouts-manager'); ?></div>
                    <button type="button" class="button kodealaolm-add-color" <?php disabled(count($layout_settings['theme_colors']) >= 16); ?>><span aria-hidden="true">+</span> <?php esc_html_e('Add Color', 'origin-layouts-manager'); ?></button>
                    <p class="description"><?php esc_html_e('You can add up to 16 colors. Drag colors to control their order in the SiteOrigin picker.', 'origin-layouts-manager'); ?></p>
                </section>
            </div>
            <div class="kodealaolm-bottom-actions"><button type="submit" class="button button-primary"><?php esc_html_e('Save Changes', 'origin-layouts-manager'); ?></button></div>
        </form>
    </div>
    <?php
}

function kodealaolm_render_output_controls($saved = array())
{
    $output_type = $saved['output_type'] ?? 'class';
    if ('conditional_class' === $output_type) $output_type = 'class';
    if (!in_array($output_type, array('class', 'id', 'data_attribute', 'css_property', 'css_variable'), true)) $output_type = 'class';
    $properties = kodealaolm_allowed_css_properties();
    ?>
    <label><?php esc_html_e('Output Method', 'origin-layouts-manager'); ?>
        <select class="widefat kodealaolm-output-type">
            <option value="class" <?php selected($output_type, 'class'); ?>><?php esc_html_e('CSS Class', 'origin-layouts-manager'); ?></option>
            <option value="id" <?php selected($output_type, 'id'); ?>><?php esc_html_e('HTML ID', 'origin-layouts-manager'); ?></option>
            <option value="data_attribute" <?php selected($output_type, 'data_attribute'); ?>><?php esc_html_e('Data Attribute', 'origin-layouts-manager'); ?></option>
            <option value="css_property" <?php selected($output_type, 'css_property'); ?>><?php esc_html_e('CSS Property', 'origin-layouts-manager'); ?></option>
            <option value="css_variable" <?php selected($output_type, 'css_variable'); ?>><?php esc_html_e('CSS Custom Property', 'origin-layouts-manager'); ?></option>
        </select>
        <span class="description"><?php esc_html_e('Choose how the saved value is applied to the row or column.', 'origin-layouts-manager'); ?></span>
    </label>
    <label class="kodealaolm-enabled-value-setting"><?php esc_html_e('Enabled Value', 'origin-layouts-manager'); ?><input class="widefat kodealaolm-output-value" value="<?php echo esc_attr($saved['output_value'] ?? ''); ?>"><span class="description"><?php esc_html_e('For a toggle or checkbox, this value is output when the control is enabled.', 'origin-layouts-manager'); ?></span></label>
    <label class="kodealaolm-data-attribute-setting"><?php esc_html_e('Data Attribute Name', 'origin-layouts-manager'); ?><input class="widefat kodealaolm-attribute-name" value="<?php echo esc_attr($saved['attribute_name'] ?? ''); ?>" placeholder="data-example"><span class="description"><?php esc_html_e('The field value becomes the value of this data attribute.', 'origin-layouts-manager'); ?></span></label>
    <label class="kodealaolm-css-property-setting"><?php esc_html_e('CSS Property', 'origin-layouts-manager'); ?><select class="widefat kodealaolm-css-property"><option value=""><?php esc_html_e('Select a property', 'origin-layouts-manager'); ?></option><?php foreach ($properties as $property => $property_label) : ?><option value="<?php echo esc_attr($property); ?>" <?php selected($saved['css_property'] ?? '', $property); ?>><?php echo esc_html($property_label . ' (' . $property . ')'); ?></option><?php endforeach; ?></select><span class="description"><?php esc_html_e('Select the property that receives the field value.', 'origin-layouts-manager'); ?></span></label>
    <label class="kodealaolm-css-variable-setting"><?php esc_html_e('CSS Custom Property Name', 'origin-layouts-manager'); ?><input class="widefat kodealaolm-css-variable" value="<?php echo esc_attr($saved['css_variable'] ?? ''); ?>" placeholder="--olm-accent-color"><span class="description"><?php esc_html_e('Must begin with --. The field value is assigned to this reusable CSS variable.', 'origin-layouts-manager'); ?></span></label>
    <?php
}

function kodealaolm_render_field_card($key, $definition, $saved, $custom)
{
    $label = $saved['label'] ?? ($definition['name'] ?? $key);
    $active = !array_key_exists('active', $saved) || !empty($saved['active']);
    $type = $saved['type'] ?? ($definition['type'] ?? 'text');
    $options = $saved['options'] ?? ($definition['options'] ?? array());
    $key_suffix = $custom ? preg_replace('/^olm_/', '', $key) : $key;
    ?>
    <details class="kodealaolm-field <?php echo $custom ? 'is-custom' : 'is-native'; ?> <?php echo $active ? '' : 'is-inactive'; ?>" data-key="<?php echo esc_attr($key); ?>" data-source="<?php echo $custom ? 'custom' : 'native'; ?>">
        <summary class="kodealaolm-field-summary"><span class="kodealaolm-grip kodealaolm-handle" aria-hidden="true"></span><strong class="kodealaolm-card-label"><?php echo esc_html($label); ?></strong><span class="kodealaolm-badge"><?php echo $custom ? esc_html__('Custom', 'origin-layouts-manager') : esc_html__('SiteOrigin', 'origin-layouts-manager'); ?></span><span class="kodealaolm-type"><?php echo esc_html($type); ?></span><label class="kodealaolm-switch"><input type="checkbox" class="kodealaolm-active" <?php checked($active); ?>><span></span></label><?php if ($custom) : ?><button type="button" class="kodealaolm-clone" title="<?php esc_attr_e('Clone field', 'origin-layouts-manager'); ?>"><span class="dashicons dashicons-admin-page"></span></button><button type="button" class="kodealaolm-delete" title="<?php esc_attr_e('Delete field', 'origin-layouts-manager'); ?>"><span class="dashicons dashicons-trash"></span></button><?php endif; ?><span class="kodealaolm-chevron" aria-hidden="true"></span></summary>
        <div class="kodealaolm-field-editor">
            <div class="kodealaolm-grid"><label><?php esc_html_e('Field Label', 'origin-layouts-manager'); ?><input class="widefat kodealaolm-label" value="<?php echo esc_attr($label); ?>"></label><label><?php esc_html_e('Field Key (Internal ID)', 'origin-layouts-manager'); ?><?php if ($custom) : ?><span class="kodealaolm-key-control"><span class="kodealaolm-key-prefix">olm_</span><input class="widefat kodealaolm-key" value="<?php echo esc_attr($key_suffix); ?>" disabled><button type="button" class="button kodealaolm-key-lock" aria-pressed="true" title="<?php esc_attr_e('Unlock field key', 'origin-layouts-manager'); ?>"><span class="dashicons dashicons-lock"></span></button></span><span class="description kodealaolm-key-warning" hidden><?php esc_html_e('Changing this key will disconnect any values already saved under the previous key.', 'origin-layouts-manager'); ?></span><?php else : ?><input class="widefat kodealaolm-key" value="<?php echo esc_attr($key); ?>" disabled><?php endif; ?></label>
            <label><?php esc_html_e('Field Type', 'origin-layouts-manager'); ?><select class="widefat kodealaolm-field-type" <?php disabled(!$custom); ?>><?php foreach (array('text','url','number','textarea','code','checkbox','toggle','select','multi-select','color','measurement','slider','image','image_size') as $choice) : ?><option value="<?php echo esc_attr($choice); ?>" <?php selected($type, $choice); ?>><?php echo esc_html($choice); ?></option><?php endforeach; ?></select></label></div>
            <label><?php esc_html_e('Description', 'origin-layouts-manager'); ?><textarea class="widefat kodealaolm-description" rows="3"><?php echo esc_textarea($saved['description'] ?? ($definition['description'] ?? '')); ?></textarea></label>
            <?php if ($custom) : ?><div class="kodealaolm-custom-settings"><div class="kodealaolm-grid"><label><?php esc_html_e('Default Value', 'origin-layouts-manager'); ?><input class="widefat kodealaolm-default" value="<?php echo esc_attr($saved['default'] ?? ''); ?>"></label><?php kodealaolm_render_output_controls($saved); ?></div>
            <div class="kodealaolm-options" <?php echo !in_array($type, array('select','multi-select'), true) ? 'hidden' : ''; ?>><h3><?php esc_html_e('Options Builder', 'origin-layouts-manager'); ?></h3><div class="kodealaolm-option-head"><span></span><span><?php esc_html_e('Option Label', 'origin-layouts-manager'); ?></span><span><?php esc_html_e('Saved Value', 'origin-layouts-manager'); ?></span><span></span></div><div class="kodealaolm-option-list"><?php foreach ($options as $value => $option_label) : ?><div class="kodealaolm-option"><span class="kodealaolm-grip kodealaolm-option-handle" aria-hidden="true"></span><input class="kodealaolm-option-label" value="<?php echo esc_attr($option_label); ?>" placeholder="Option label"><input class="kodealaolm-option-value" value="<?php echo esc_attr($value); ?>" placeholder="Saved value"><button type="button" class="kodealaolm-remove-option" title="<?php esc_attr_e('Remove option', 'origin-layouts-manager'); ?>"><span class="dashicons dashicons-trash"></span></button></div><?php endforeach; ?></div><button type="button" class="button-link kodealaolm-add-option"><span aria-hidden="true">+</span> <?php esc_html_e('Add Option', 'origin-layouts-manager'); ?></button></div></div><?php endif; ?>
        </div>
    </details>
    <?php
}
