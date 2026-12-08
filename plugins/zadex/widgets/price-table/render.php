<?php
/**
 * Price table widget (T185): header, price (currency before/after, fractional part, struck original price,
 * period beside/below), features with icons / per-item colour / tooltip, button, footer text, ribbon and a
 * featured highlight. Mirrors widgets/price-table/Preview.vue (see price.ts for the price split).
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().

$element_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($element['id'] ?? '')) ?? '';
$str = static fn($v): string => is_scalar($v) ? (string) $v : '';

$classes = [];
if (!empty($settings['featured'])) {
    $classes[] = 'zx-price-table--featured';
}
if (!empty($settings['ribbon'])) {
    $classes[] = 'zx-price-table--has-ribbon';
}
if (!empty($settings['features_divider'])) {
    $classes[] = 'zx-price-table--divider';
}
if ($classes) {
    $attrs = (string) preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1);
}

/* ---- ribbon ---- */
$ribbon = '';
if (!empty($settings['ribbon']) && trim($str($settings['ribbon_title'] ?? '')) !== '') {
    $side = ($settings['ribbon_position'] ?? 'end') === 'start' ? 'start' : 'end';
    $ribbon = '<div class="zx-price-table__ribbon zx-price-table__ribbon--' . esc_attr($side) . '"><span class="zx-price-table__ribbon-inner">' . esc_html($str($settings['ribbon_title'])) . '</span></div>';
}

/* ---- header ---- */
$zx_tag = in_array($settings['title_tag'] ?? 'h3', ['h2', 'h3', 'h4', 'h5', 'h6', 'div'], true) ? $settings['title_tag'] : 'h3';
$zx_title = $str($settings['title'] ?? '');
$subtitle = $str($settings['subtitle'] ?? '');
$header = '';
if ($zx_title !== '' || $subtitle !== '') {
    $header = '<div class="zx-price-table__header">'
        . ($zx_title !== '' ? '<' . $zx_tag . ' class="zx-price-table__title">' . esc_html($zx_title) . '</' . $zx_tag . '>' : '')
        . ($subtitle !== '' ? '<span class="zx-price-table__subtitle">' . esc_html($subtitle) . '</span>' : '')
        . '</div>';
}

/* ---- pricing ---- */
$currency = $str($settings['currency'] ?? '');
$after = ($settings['currency_position'] ?? 'before') === 'after';
$price = trim($str($settings['price'] ?? ''));
$integer = $price;
$fraction = '';
$decimal = '';
if (!empty($settings['fraction']) && preg_match('/^(.*?\d)([.,])(\d+)$/', $price, $zx_m)) {
    $integer = $zx_m[1];
    $decimal = $zx_m[2];
    $fraction = $zx_m[3];
}
$period = $str($settings['period'] ?? '');
$period_below = ($settings['period_position'] ?? 'beside') === 'below';
$currency_html = $currency !== '' ? '<span class="zx-price-table__currency">' . esc_html($currency) . '</span>' : '';
$pricing = '';
if ($price !== '') {
    $original = '';
    $original_price = trim($str($settings['original_price'] ?? ''));
    if (!empty($settings['sale']) && $original_price !== '') {
        $original = '<span class="zx-price-table__original"><span class="zx-price-table__sr">' . esc_html__('Original price:', 'zadex') . ' </span><del>'
            . esc_html($after ? $original_price . $currency : $currency . $original_price) . '</del></span>';
    }
    $after_parts = '';
    if ($fraction !== '' || ($after && $currency_html !== '')) {
        $after_parts .= '<span class="zx-price-table__after-top">'
            . ($fraction !== '' ? '<span class="zx-price-table__sr">' . esc_html($decimal) . '</span><sup class="zx-price-table__fraction">' . esc_html($fraction) . '</sup>' : '')
            . ($after ? $currency_html : '')
            . '</span>';
    }
    if ($period !== '' && !$period_below) {
        $after_parts .= '<span class="zx-price-table__period">' . esc_html($period) . '</span>';
    }
    $pricing = '<div class="zx-price-table__pricing">' . $original
        . '<span class="zx-price-table__price">' . ($after ? '' : $currency_html)
        . '<span class="zx-price-table__integer">' . esc_html($integer) . '</span>'
        . ($after_parts !== '' ? '<span class="zx-price-table__after">' . $after_parts . '</span>' : '')
        . '</span>'
        . ($period !== '' && $period_below ? '<span class="zx-price-table__period zx-price-table__period--below">' . esc_html($period) . '</span>' : '')
        . '</div>';
}

/* ---- features ---- */
$safe_color = static function ($value): string {
    $value = is_scalar($value) ? trim((string) $value) : '';
    return $value !== '' && preg_match('/^[#\w\s%.,()\/-]+$/', $value) && !preg_match('/(expression|url)\s*\(/i', $value) ? $value : '';
};
$features = is_array($settings['features'] ?? null) ? array_values(array_filter($settings['features'], 'is_array')) : [];
$features_html = '';
foreach ($features as $i => $feature) {
    $text = $str($feature['text'] ?? '');
    $icon = is_array($feature['icon'] ?? null) ? $feature['icon'] : [];
    $icon_html = '';
    if (!empty($icon['svg'])) {
        $icon_html = \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']);
    } elseif (!empty($icon['value']) && is_string($icon['value'])) {
        $icon_html = '<i class="' . esc_attr(trim(((string) ($icon['library'] ?? '')) . ' ' . $icon['value'])) . '"></i>';
    }
    $color = $safe_color($feature['icon_color'] ?? '');
    $excluded = !empty($feature['excluded']);
    $tooltip = trim($str($feature['tooltip'] ?? ''));
    $tip_id = 'zx-' . $element_id . '-tip-' . $i;
    $features_html .= '<li class="zx-price-table__feature' . ($excluded ? ' is-excluded' : '') . ($tooltip !== '' ? ' has-tooltip' : '') . '"'
        . ($color !== '' ? ' style="--zx-feature-icon:' . esc_attr($color) . '"' : '')
        . ($tooltip !== '' ? ' tabindex="0" aria-describedby="' . esc_attr($tip_id) . '"' : '') . '>'
        . ($icon_html !== '' ? '<span class="zx-price-table__feature-icon" aria-hidden="true">' . $icon_html . '</span>' : '')
        . '<span class="zx-price-table__feature-text">' . esc_html($text) . '</span>'
        . ($excluded ? '<span class="zx-price-table__sr"> ' . esc_html__('(not included)', 'zadex') . '</span>' : '')
        . ($tooltip !== '' ? '<span class="zx-price-table__tooltip" role="tooltip" id="' . esc_attr($tip_id) . '">' . esc_html($tooltip) . '</span>' : '')
        . '</li>';
}
$features_block = $features_html !== '' ? '<ul class="zx-price-table__features">' . $features_html . '</ul>' : '';

/* ---- footer ---- */
$button_text = $str($settings['button_text'] ?? '');
$footer_text = wp_kses_post($str($settings['footer_text'] ?? ''));
$footer = '';
if ($button_text !== '' || $footer_text !== '') {
    $button = '';
    if ($button_text !== '') {
        $zx_link = is_array($settings['button_link'] ?? null) ? $settings['button_link'] : [];
        $href = isset($zx_link['url']) && is_string($zx_link['url']) ? esc_url($zx_link['url']) : '';
        $class = 'zx-price-table__button' . (!empty($settings['button_full']) ? ' zx-price-table__button--full' : '');
        if ($href !== '') {
            $blank = ($zx_link['target'] ?? '') === '_blank';
            $rel = array_filter([!empty($zx_link['nofollow']) ? 'nofollow' : '', $blank ? 'noopener' : '']);
            $button = '<a class="' . $class . '" href="' . $href . '"' . ($blank ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . '><span class="zx-price-table__button-text">' . esc_html($button_text) . '</span></a>';
        } else {
            $button = '<span class="' . $class . '"><span class="zx-price-table__button-text">' . esc_html($button_text) . '</span></span>';
        }
    }
    $footer = '<div class="zx-price-table__footer">' . $button . ($footer_text !== '' ? '<p class="zx-price-table__footer-text">' . $footer_text . '</p>' : '') . '</div>';
}
$zx_html = '<div ' . $attrs . '>' . $ribbon . $header . $pricing . $features_block . $footer . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
