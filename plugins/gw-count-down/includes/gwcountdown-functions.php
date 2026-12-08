<?php
/**
 * Functions
 *
 * @package    GW_Count_Down
 * @subpackage includes
 * @since      1.0.0
 */

defined('ABSPATH') || exit;

// Default style settings.
function gwcountdown_get_default_style_settings() {
    return [
        'font'    => 'Verdana, sans-serif',
        'size'    => '28',
        'weight'  => 'bold',
        'align'   => 'center',
        'color'   => '#2271b1',
        'bgcolor' => '#f5f5f5',
        'labels'  => 'full',
        'preset'  => 'boxed',
    ];
}

function gwcountdown_sanitize_style_settings($input) {
    $defaults = gwcountdown_get_default_style_settings();

    return [
        'font'    => sanitize_text_field($input['font'] ?? $defaults['font']),
        'size'    => preg_replace('/[^0-9]/', '', $input['size'] ?? $defaults['size']),
        'weight'  => sanitize_text_field($input['weight'] ?? $defaults['weight']),
        'align'   => in_array($input['align'], ['left', 'center', 'right'], true) ? $input['align'] : $defaults['align'],
        'color'   => sanitize_hex_color($input['color'] ?? $defaults['color']),
        'bgcolor' => sanitize_hex_color($input['bgcolor'] ?? $defaults['bgcolor']),
        'labels'  => in_array($input['labels'], ['full', 'short'], true) ? $input['labels'] : $defaults['labels'],
        'preset'  => in_array($input['preset'], ['boxed', 'minimal', 'grid'], true) ? $input['preset'] : $defaults['preset'],
    ];
}

// Shortcode callback to render the countdown timer.
function gwcountdown_shortcode($atts) {
    $atts = shortcode_atts([
        'date'           => '2025-12-31 23:59:59',
        'message'        => '',
        'hide_on_expire' => 'false',
    ], $atts);

    $target_time = strtotime($atts['date']);
    if (!$target_time) {
        return '<div>' . esc_html__( 'Invalid countdown date.', 'gw-count-down' ) . '</div>';
    }

    $server_now = current_time('timestamp');
    $id = 'gwcountdown_' . uniqid();

    // Merge saved settings with defaults
    $style = wp_parse_args(
        get_option('gwcountdown_style_settings', []),
        gwcountdown_get_default_style_settings()
    );

    $font    = esc_attr($style['font']);
    $size    = esc_attr($style['size']) . 'px';
    $weight  = esc_attr($style['weight']);
    $align   = esc_attr($style['align']);
    $color   = esc_attr($style['color']);
    $bgcolor = esc_attr($style['bgcolor']);
    $preset  = esc_attr($style['preset']);
    $labels_setting = esc_attr($style['labels']);
    $label_type = $labels_setting === 'full' ? 'full' : 'short';

    // Allow for smart quotes around the attribute value.
    $hide_raw   = $atts['hide_on_expire'];
    $hide_clean = trim($hide_raw, " \t\n\r\0\x0B\"'“”‘’");
    $hide_on_expire = filter_var($hide_clean, FILTER_VALIDATE_BOOLEAN);

    $expired = $target_time <= $server_now;
    $message_trimmed = trim($atts['message']);

    if ($expired && ($hide_on_expire || $message_trimmed === '')) {
        return ''; // Fully hide if expired and message is empty or hide_on_expire is true
    }

    $inline_style = 'font-family:' . $font . '; font-size:' . $size . '; font-weight:' . $weight . '; text-align:' . $align . '; color:' . $color . '; --gwcountdown-bg:' . $bgcolor . ';';

    if ($expired) {
        return '<div class="gwcountdown-wrapper gwcountdown-style-' . $preset . '" style="' . $inline_style . '">' . esc_html($message_trimmed) . '</div>';
    }

    wp_enqueue_script('gwcountdown-script');
    wp_enqueue_style('gwcountdown-style');
     $script_data = 'window["' . esc_js($id) . '"] = ' . wp_json_encode([
        'targetTime'    => $target_time,
        'serverNow'     => $server_now,
        'endMessage'    => $atts['message'],
        'labels'        => $label_type,
        'hideOnExpire'  => $hide_on_expire,
        'strings'       => [
            'space'   => (' '),
            'days'    => __('DAYS', 'gw-count-down'),
            'hours'   => __('HOURS', 'gw-count-down'),
            'minutes' => __('MINUTES', 'gw-count-down'),
            'seconds' => __('SECONDS', 'gw-count-down'),
            'd'       => __('D', 'gw-count-down'),
            'h'       => __('H', 'gw-count-down'),
            'm'       => __('M', 'gw-count-down'),
            's'       => __('S', 'gw-count-down'),
        ],
    ]) . ';';

    ob_start();
    wp_print_inline_script_tag($script_data);
    $inline_script = ob_get_clean();

    return '<div id="' . esc_attr($id) . '" class="gwcountdown-wrapper gwcountdown-style-' . $preset . '" style="' . $inline_style . '">' . esc_html__( 'Loading countdown...', 'gw-count-down' ) . '</div>' . $inline_script;
}
// No closing PHP tag