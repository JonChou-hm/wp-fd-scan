<?php
if (!defined('ABSPATH')) {
    exit;
}

function neuroon_tracking_settings_url()
{
    return add_query_arg(array('page' => 'neuroon-search', 'tab' => 'config'), admin_url('admin.php')) . '#neuroon_tracking_consent_toggle';
}

function neuroon_format_store_amount($amount)
{
    if (!function_exists('get_woocommerce_currency_symbol')) {
        return neuroon_format_amount_with_settings($amount, null);
    }

    return neuroon_format_amount_with_settings($amount, array(
        'symbol'    => get_woocommerce_currency_symbol(),
        'position'  => (string) get_option('woocommerce_currency_pos', 'left'),
        'thousands' => (string) get_option('woocommerce_price_thousand_sep', ','),
        'decimal'   => (string) get_option('woocommerce_price_decimal_sep', '.'),
        'decimals'  => (int) get_option('woocommerce_price_num_decimals', 2),
    ));
}

function neuroon_format_amount_with_settings($amount, $settings)
{
    if (null === $settings) {
        return '$' . number_format_i18n((float) $amount, 2);
    }

    $number       = number_format((float) $amount, $settings['decimals'], $settings['decimal'], $settings['thousands']);
    $symbol_after = in_array($settings['position'], array('right', 'right_space'), true);
    $gap          = in_array($settings['position'], array('left_space', 'right_space'), true) ? "\u{00A0}" : '';

    if ($symbol_after) {
        return $number . $gap . $settings['symbol'];
    }

    return $settings['symbol'] . $gap . $number;
}

function neuroon_lucide_icon($icon, $class = '')
{
    return sprintf('<i data-lucide="%s" class="%s" aria-hidden="true"></i>', esc_attr($icon), esc_attr($class));
}

function neuroon_mask_api_key($api_key)
{
    if (empty($api_key) || strlen($api_key) < 10) {
        return $api_key;
    }

    $start = substr($api_key, 0, 3);
    $end = substr($api_key, -4);
    $masked_length = strlen($api_key) - 7;

    return $start . str_repeat('*', min($masked_length, 20)) . $end;
}

/**
 * Allowed HTML whitelist for Neuroon admin-screen output.
 *
 * Built once and cached. Starts from the core 'post' context and adds the
 * form controls, structural elements, inline SVG tags and the data-/aria-
 * attributes that the plugin's admin renderers emit. Any callback whose return
 * value is echoed on a Neuroon admin page should be wrapped at the echo with
 * wp_kses( $html, neuroon_admin_allowed_html() ) so output is escaped late.
 *
 * @return array<string,array<string,bool>> wp_kses-compatible allowed HTML map.
 */
function neuroon_admin_allowed_html()
{
    static $allowed = null;

    if (null !== $allowed) {
        return $allowed;
    }

    $allowed = wp_kses_allowed_html('post');

    // Tags used by Neuroon admin renderers but missing from the 'post' context.
    $extra_tags = array(
        'form', 'input', 'select', 'option', 'optgroup', 'textarea',
        'button', 'label', 'fieldset', 'legend', 'datalist', 'output',
        'progress', 'meter', 'details', 'summary', 'nav', 'section',
        'article', 'aside', 'header', 'footer', 'figure', 'figcaption',
        'time', 'iframe',
        'svg', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'rect', 'g', 'use', 'defs', 'title', 'desc', 'text', 'tspan', 'canvas',
    );
    foreach ($extra_tags as $tag) {
        if (!isset($allowed[$tag])) {
            $allowed[$tag] = array();
        }
    }

    // Attributes allowed on every permitted tag. wp_kses strips on* event
    // handlers and javascript: URIs regardless, so this stays safe against XSS.
    $global_attr = array(
        'class' => true, 'id' => true, 'style' => true, 'title' => true,
        'role' => true, 'tabindex' => true, 'hidden' => true, 'lang' => true, 'dir' => true,
        // ARIA
        'aria-hidden' => true, 'aria-label' => true, 'aria-labelledby' => true,
        'aria-describedby' => true, 'aria-expanded' => true, 'aria-controls' => true,
        'aria-checked' => true, 'aria-selected' => true, 'aria-current' => true,
        'aria-live' => true, 'aria-atomic' => true, 'aria-required' => true,
        'aria-invalid' => true, 'aria-disabled' => true, 'aria-pressed' => true,
        'aria-haspopup' => true, 'aria-modal' => true, 'aria-valuenow' => true,
        'aria-valuemin' => true, 'aria-valuemax' => true, 'aria-valuetext' => true,
        // Form controls
        'name' => true, 'value' => true, 'type' => true, 'placeholder' => true,
        'checked' => true, 'selected' => true, 'disabled' => true, 'readonly' => true,
        'required' => true, 'min' => true, 'max' => true, 'step' => true,
        'maxlength' => true, 'minlength' => true, 'pattern' => true, 'for' => true,
        'rows' => true, 'cols' => true, 'multiple' => true, 'autocomplete' => true,
        'accept' => true, 'list' => true, 'form' => true, 'spellcheck' => true,
        // Links / media / table
        'href' => true, 'target' => true, 'rel' => true, 'src' => true, 'srcset' => true,
        'alt' => true, 'width' => true, 'height' => true, 'loading' => true,
        'colspan' => true, 'rowspan' => true, 'scope' => true, 'headers' => true,
        'action' => true, 'method' => true, 'enctype' => true, 'open' => true,
        'datetime' => true, 'download' => true,
        // iframe (admin widget preview)
        'sandbox' => true, 'allow' => true, 'allowfullscreen' => true, 'referrerpolicy' => true,
        // data-* used across renderers
        'data-id' => true, 'data-target' => true, 'data-section' => true,
        'data-theme' => true, 'data-feature' => true, 'data-preset' => true,
        'data-default' => true, 'data-query' => true, 'data-stat' => true,
        'data-offset' => true, 'data-total' => true, 'data-total-pages' => true,
        'data-total-rows' => true, 'data-filter-status' => true,
        'data-color-key' => true, 'data-colors' => true,
        'data-dim-key' => true, 'data-dimension-key' => true,
        'data-product-id' => true, 'data-parent-id' => true, 'data-variation-id' => true,
        'data-ghost-id' => true, 'data-ghost-page' => true, 'data-ghost-per-page' => true,
        'data-ghost-count' => true, 'data-unpublished-id' => true,
        'data-unpublished-page' => true, 'data-unpublished-per-page' => true,
        'data-unpublished-count' => true, 'data-config' => true,
        'data-neuroon-config' => true, 'data-neuroon-id' => true,
        // SVG geometry / presentation
        'xmlns' => true, 'viewbox' => true, 'viewBox' => true, 'fill' => true,
        'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true,
        'stroke-linejoin' => true, 'stroke-dasharray' => true, 'd' => true,
        'points' => true, 'cx' => true, 'cy' => true, 'r' => true, 'rx' => true,
        'ry' => true, 'x' => true, 'y' => true, 'x1' => true, 'y1' => true,
        'x2' => true, 'y2' => true, 'transform' => true, 'offset' => true,
        'stop-color' => true, 'gradientunits' => true, 'preserveaspectratio' => true,
    );

    foreach ($allowed as $tag => $attrs) {
        if (!is_array($attrs)) {
            $attrs = array();
        }
        $allowed[$tag] = array_merge($attrs, $global_attr);
    }

    return $allowed;
}

function neuroon_full_date_format()
{
    return neuroon_localized_date_format(get_option('date_format')) . ' ' . neuroon_localized_time_format(get_option('time_format'));
}

function neuroon_date_only_format()
{
    return neuroon_localized_date_format(get_option('date_format'));
}

function neuroon_localized_date_format($format)
{
    return 'F j, Y' === $format ? _x('F j, Y', 'date format', 'neuroon-search') : $format;
}

function neuroon_localized_time_format($format)
{
    return 'g:i a' === $format ? _x('g:i a', 'time format', 'neuroon-search') : $format;
}

function neuroon_time_only_format()
{
    return get_option('time_format');
}

function neuroon_fecha_absoluta_desde_utc($fecha_mysql_utc)
{
    $marca = strtotime($fecha_mysql_utc . ' UTC');
    if (!$marca) {
        return '';
    }
    return wp_date(neuroon_full_date_format(), $marca);
}

function neuroon_fecha_relativa($marca_de_tiempo)
{
    if (!$marca_de_tiempo) {
        return '';
    }
    $absoluta = wp_date(neuroon_full_date_format(), $marca_de_tiempo);
    $relativa = sprintf(
        /* translators: %s: human-readable time span, e.g. "5 minutes" */
        esc_html__('%s ago', 'neuroon-search'),
        human_time_diff($marca_de_tiempo, time())
    );

    return sprintf(
        '<time datetime="%1$s" title="%2$s">%3$s</time>',
        esc_attr(gmdate('c', $marca_de_tiempo)),
        esc_attr($absoluta),
        esc_html($relativa)
    );
}
