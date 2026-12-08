<?php
/**
 * SoundCloud widget.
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

$url = trim((string) ($settings['url'] ?? ''));
$visual = !isset($settings['visual']) || !empty($settings['visual']);
$color = ltrim(trim((string) ($settings['color'] ?? '#ff5500')), '#');
if (!preg_match('/^[0-9a-f]{6}$/i', $color)) {
    $color = 'ff5500';
}
$flag = static fn(string $key, bool $default): string => (!isset($settings[$key]) ? $default : !empty($settings[$key])) ? 'true' : 'false';

$valid = $url !== '' && preg_match('#^https?://(www\.|on\.|m\.)?soundcloud\.com/#i', $url) === 1;
$attrs = preg_replace('/class="/', 'class="' . ($visual ? 'zx-soundcloud--visual' : 'zx-soundcloud--classic') . ' ', $attrs, 1);

$src = '';
if ($valid) {
    $src = 'https://w.soundcloud.com/player/?' . http_build_query([
        'url'           => $url,
        'color'         => '#' . $color,
        'auto_play'     => $flag('autoplay', false),
        'buying'        => $flag('buying', true),
        'sharing'       => $flag('sharing', true),
        'show_comments' => $flag('comments', true),
        'show_user'     => $flag('show_user', true),
        'show_reposts'  => 'false',
        'hide_related'  => 'false',
        'visual'        => $visual ? 'true' : 'false',
    ], '', '&', PHP_QUERY_RFC3986);
}
$zx_inner = $src !== ''
    ? '<iframe class="zx-soundcloud__iframe" src="' . esc_url($src) . '" width="100%" height="' . esc_attr($visual ? '300' : '166') . '" scrolling="no" frameborder="no" allow="autoplay" loading="lazy" title="' . esc_attr__('SoundCloud player', 'zadex') . '"></iframe>'
    : '<div class="zx-soundcloud__empty">' . esc_html__('Enter a SoundCloud track or playlist URL.', 'zadex') . '</div>';
echo wp_kses('<div ' . $attrs . '>' . $zx_inner . '</div>', \Zadex\Frontend\Kses::allowed_html());
