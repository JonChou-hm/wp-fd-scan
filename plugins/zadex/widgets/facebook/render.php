<?php
/**
 * Facebook widget (T191): page plugin, comments, embedded post / video, like and share buttons as XFBML elements.
 * The SDK is loaded by frontend.ts only when the widget becomes visible or after a click (privacy notice).
 * Mirrors widgets/facebook/fb.ts (pluginAttrs, fbLocale).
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

use Zadex\ProContent\ProContent;

if (!function_exists('zadex_facebook_locale')) {
    function zadex_facebook_locale(string $wp): string
    {
        if (!preg_match('/^([a-z]{2,3})(?:[_-]([A-Za-z]{2}))?/i', trim($wp), $zx_m)) {
            return 'en_US';
        }
        $lang = strtolower($zx_m[1]);
        if (!empty($zx_m[2])) {
            return $lang . '_' . strtoupper($zx_m[2]);
        }
        $defaults = ['ar' => 'ar_AR', 'en' => 'en_US', 'fr' => 'fr_FR', 'de' => 'de_DE', 'es' => 'es_ES', 'it' => 'it_IT', 'ja' => 'ja_JP', 'ko' => 'ko_KR', 'nl' => 'nl_NL', 'pt' => 'pt_PT', 'ru' => 'ru_RU', 'tr' => 'tr_TR', 'zh' => 'zh_CN', 'he' => 'he_IL', 'fa' => 'fa_IR', 'ur' => 'ur_PK', 'id' => 'id_ID', 'hi' => 'hi_IN', 'pl' => 'pl_PL', 'sv' => 'sv_SE'];
        return $defaults[$lang] ?? $lang . '_' . strtoupper($lang);
    }

    /** @return array<string, string> */
    function zadex_facebook_attrs(string $embed, string $href, array $zx_s): array
    {
        $pick = static fn($v, array $list, string $d): string => in_array($v, $list, true) ? (string) $v : $d;
        $bool = static fn($v, bool $d): string => ($v === null || $v === '' ? $d : (bool) $v) ? 'true' : 'false';
        $width = is_numeric($zx_s['width'] ?? null) && (float) $zx_s['width'] > 0 ? (string) (int) round((float) $zx_s['width']) : '';
        switch ($embed) {
            case 'page':
                $tabs = array_values(array_intersect(array_map('strval', (array) ($zx_s['tabs'] ?? ['timeline'])), ['timeline', 'events', 'messages']));
                $height = is_numeric($zx_s['height'] ?? null) && (float) $zx_s['height'] >= 70 ? (string) (int) round((float) $zx_s['height']) : '500';
                return ['class' => 'fb-page', 'data-href' => $href, 'data-tabs' => implode(',', $tabs), 'data-width' => $width !== '' ? $width : '500', 'data-height' => $height, 'data-small-header' => $bool($zx_s['small_header'] ?? null, false), 'data-hide-cover' => $bool($zx_s['hide_cover'] ?? null, false), 'data-show-facepile' => $bool($zx_s['show_facepile'] ?? null, true), 'data-adapt-container-width' => 'true'];
            case 'comments':
                $n = is_numeric($zx_s['num_posts'] ?? null) && (float) $zx_s['num_posts'] > 0 ? (string) min(100, (int) round((float) $zx_s['num_posts'])) : '10';
                return ['class' => 'fb-comments', 'data-href' => $href, 'data-numposts' => $n, 'data-order-by' => $pick($zx_s['order_by'] ?? null, ['reverse_time', 'time'], 'reverse_time'), 'data-width' => $width !== '' ? $width : '100%'];
            case 'post':
                return ['class' => 'fb-post', 'data-href' => $href, 'data-width' => $width !== '' ? $width : 'auto', 'data-show-text' => $bool($zx_s['show_text'] ?? null, true)];
            case 'video':
                return ['class' => 'fb-video', 'data-href' => $href, 'data-width' => $width !== '' ? $width : 'auto', 'data-show-text' => $bool($zx_s['show_text'] ?? null, true), 'data-allowfullscreen' => $bool($zx_s['allow_fullscreen'] ?? null, true)];
            case 'like':
                return ['class' => 'fb-like', 'data-href' => $href, 'data-layout' => $pick($zx_s['like_layout'] ?? null, ['standard', 'button_count', 'box_count', 'button'], 'button_count'), 'data-action' => $pick($zx_s['like_action'] ?? null, ['like', 'recommend'], 'like'), 'data-size' => $pick($zx_s['button_size'] ?? null, ['small', 'large'], 'small'), 'data-share' => $bool($zx_s['like_share'] ?? null, true)];
            default:
                return ['class' => 'fb-share-button', 'data-href' => $href, 'data-layout' => $pick($zx_s['share_layout'] ?? null, ['button_count', 'box_count', 'button'], 'button_count'), 'data-size' => $pick($zx_s['button_size'] ?? null, ['small', 'large'], 'small')];
        }
    }
}

$embeds = ['page', 'comments', 'post', 'video', 'like', 'share'];
$embed = in_array($settings['embed'] ?? 'page', $embeds, true) ? $settings['embed'] : 'page';
$fb_url = static fn($v): string => preg_match('#^https://((www|m|web|business)\.)?(facebook\.com|fb\.watch|fb\.com)/#i', trim((string) $v)) ? trim((string) $v) : '';
if (in_array($embed, ['page', 'post', 'video'], true)) {
    $href = $fb_url($settings[$embed . '_url'] ?? '');
} elseif (($settings['url_source'] ?? 'current') === 'custom') {
    $custom = trim((string) ($settings['target_url'] ?? ''));
    $href = preg_match('#^https?://[^\s/]+#i', $custom) ? $custom : '';
} else {
    // The post being rendered (context post of templates / loops), else the requested URL.
    $context_post = \Zadex\Theme\Widgets\ThemeData::post_id($renderer);
    $href = $context_post > 0 && function_exists('get_permalink') ? (string) get_permalink($context_post) : ProContent::current_url();
}
if ($href === '') {
    return; // nothing to embed
}

$xfbml = zadex_facebook_attrs($embed, (string) esc_url_raw($href), $settings);
$xfbml_attrs = '';
foreach ($xfbml as $zx_name => $value) {
    $xfbml_attrs .= ' ' . esc_attr($zx_name) . '="' . esc_attr($value) . '"';
}
$consent = !empty($settings['privacy_notice']);
$interaction = ($settings['load_on'] ?? 'visible') === 'interaction';
$app_id = preg_match('/^\d{5,20}$/', (string) ($settings['app_id'] ?? '')) ? (string) $settings['app_id'] : '';
$root_extra = ' data-zx-fb-locale="' . esc_attr(zadex_facebook_locale(function_exists('get_locale') ? (string) get_locale() : 'en_US')) . '"'
    . ' data-zx-fb-load="' . ($interaction ? 'interaction' : 'visible') . '"'
    . ($app_id !== '' ? ' data-zx-fb-app="' . esc_attr($app_id) . '"' : '')
    . ($consent ? ' data-zx-fb-consent data-zx-fb-remember="' . (!array_key_exists('remember_consent', $settings) || !empty($settings['remember_consent']) ? 'true' : 'false') . '"' : '');
$attrs = \Zadex\Theme\Widgets\ThemeData::add_classes($attrs, ['zx-facebook--' . $embed]);
$fb_icon = '<svg class="zx-facebook__icon" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false"><path fill="currentColor" d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>';

$gate = '';
if ($consent) {
    $gate = '<div class="zx-facebook__consent">'
        . '<p class="zx-facebook__consent-text">' . esc_html(trim((string) ($settings['privacy_text'] ?? '')) ?: __('This content is hosted by Facebook. Loading it sends data (such as your IP address) to Facebook.', 'zadex')) . '</p>'
        . '<button type="button" class="zx-facebook__consent-button has-text-color has-background">' . $fb_icon . '<span>' . esc_html(trim((string) ($settings['privacy_button'] ?? '')) ?: __('Load Facebook content', 'zadex')) . '</span></button>'
        . '</div>';
} elseif ($interaction) {
    $gate = '<button type="button" class="zx-facebook__load has-text-color has-background">' . $fb_icon . '<span>' . esc_html__('Load Facebook content', 'zadex') . '</span></button>';
}
$fallback = '<blockquote cite="' . esc_url($href) . '" class="fb-xfbml-parse-ignore"><a href="' . esc_url($href) . '">' . esc_html($href) . '</a></blockquote>';
$zx_plugin = '<div class="zx-facebook__plugin"' . ($gate !== '' ? ' hidden' : '') . '><div' . $xfbml_attrs . '>' . (in_array($embed, ['page', 'post', 'video'], true) ? $fallback : '') . '</div></div>';

echo wp_kses('<div ' . $attrs . $root_extra . '>' . $gate . $zx_plugin . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
