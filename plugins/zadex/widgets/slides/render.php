<?php
/**
 * Slides widget (T183): hero slider with per-slide background, Ken Burns, overlay and content.
 *
 * Static DOM for src/frontend/lib/slider.ts (through widgets/slides/frontend.ts). Per-slide backgrounds and
 * the per-slide "custom style" are inline styles: repeater items have no element CSS of their own.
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

$slides = is_array($settings['slides'] ?? null) ? array_values(array_filter($settings['slides'], 'is_array')) : [];
$count = count($slides);
$effect = ($settings['effect'] ?? 'slide') === 'fade' ? 'fade' : 'slide';
$speed = max(0, (int) ($settings['speed'] ?? 500));
$loop = !empty($settings['loop']);
$autoplay = !empty($settings['autoplay']) ? max(1000, (int) ($settings['autoplay_speed'] ?? 5000)) : 0;
$pause = !empty($settings['pause_on_hover']);
$pause_button = $autoplay > 0 && !empty($settings['pause_button']) && $count > 1;
$arrows = !empty($settings['arrows']) && $count > 1;
$dots = !empty($settings['dots']) && $count > 1;
$keyboard = !empty($settings['keyboard']);
$swipe = !empty($settings['swipe']);
$tags = ['h1', 'h2', 'h3', 'h4', 'div'];
$heading_tag = in_array($settings['heading_tag'] ?? 'h2', $tags, true) ? $settings['heading_tag'] : 'h2';
$skin = in_array($settings['button_skin'] ?? 'outline', ['outline', 'filled', 'text'], true) ? $settings['button_skin'] : 'outline';
$size = in_array($settings['button_size'] ?? 'md', ['sm', 'md', 'lg'], true) ? $settings['button_size'] : 'md';
$label = trim((string) ($settings['aria_label'] ?? ''));
if ($label === '') {
    $label = __('Slides', 'zadex');
}
$kb_duration = ($autoplay ?: 6000) + $speed;

$classes = 'zx-slider zx-slides--' . $effect . ' zx-slides--btn-' . $skin . ' zx-slides--btn-' . $size;
$attrs = preg_replace('/class="/', 'class="' . $classes . ' ', $attrs, 1);
$attrs .= ' role="region" aria-roledescription="' . esc_attr__('carousel', 'zadex') . '" aria-label="' . esc_attr($label) . '"';
$attrs .= ' data-zx-slides="{&quot;desktop&quot;:1}" data-zx-effect="' . esc_attr($effect) . '" data-zx-speed="' . esc_attr((string) $speed) . '"';
$attrs .= ' data-zx-loop="' . ($loop ? 'true' : 'false') . '" data-zx-autoplay="' . ($autoplay ?: 'false') . '" data-zx-pause="' . ($pause ? 'true' : 'false') . '"';
$attrs .= ' data-zx-arrows="' . ($arrows ? 'true' : 'false') . '" data-zx-dots="' . ($dots ? 'true' : 'false') . '"';
$attrs .= ' data-zx-keyboard="' . ($keyboard ? 'true' : 'false') . '" data-zx-drag="' . ($swipe ? 'true' : 'false') . '"';
$style = '--zx-kb-duration:' . $kb_duration . 'ms;--zx-speed:' . $speed . 'ms';
// Keep a style the renderer already printed (entrance animation delay) and append ours.
if (strpos($attrs, ' style="') !== false) {
    $attrs = preg_replace('/ style="/', ' style="' . $style . ';', $attrs, 1);
} else {
    $attrs .= ' style="' . $style . '"';
}

$link_attrs = static function (array $zx_link): string {
    $href = isset($zx_link['url']) && is_string($zx_link['url']) ? trim($zx_link['url']) : '';
    if ($href === '' || esc_url($href) === '') {
        return '';
    }
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    return ' href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
};
$flex = ['flex-start', 'center', 'flex-end'];

$slides_html = '';
foreach ($slides as $i => $slide) {
    $heading = (string) ($slide['heading'] ?? '');
    $description = (string) ($slide['description'] ?? '');
    $button_text = (string) ($slide['button_text'] ?? '');
    $zx_link = is_array($slide['link'] ?? null) ? $link_attrs($slide['link']) : '';
    $whole = $zx_link !== '' && ($slide['link_click'] ?? 'button') === 'slide';

    $slide_style = '';
    $inner_style = '';
    $content_style = '';
    $custom = !empty($slide['custom_style']);
    if ($custom) {
        $h = in_array($slide['h_position'] ?? '', $flex, true) ? $slide['h_position'] : 'center';
        $v = in_array($slide['v_position'] ?? '', $flex, true) ? $slide['v_position'] : 'center';
        $align = in_array($slide['text_align'] ?? '', ['left', 'center', 'right'], true) ? $slide['text_align'] : 'center';
        $inner_style = 'justify-content:' . $h . ';align-items:' . $v;
        $content_style = 'text-align:' . $align;
        $color = \Zadex\Frontend\InlineBackground::color($slide['text_color'] ?? '');
        if ($color !== '') {
            $slide_style = '--zx-slide-color:' . $color;
        }
    }
    $bg_css = \Zadex\Frontend\InlineBackground::css($slide['background'] ?? []);
    $kb = !empty($slide['ken_burns']) ? ' zx-slides__bg--kb zx-slides__bg--kb-' . (($slide['ken_burns_direction'] ?? 'in') === 'out' ? 'out' : 'in') : '';
    $overlay = \Zadex\Frontend\InlineBackground::color($slide['overlay'] ?? '');

    $html = '<div class="zx-slides__slide zx-slider__slide' . ($custom && $slide_style !== '' ? ' zx-slides__slide--custom' : '') . '" role="group" aria-roledescription="' . esc_attr__('slide', 'zadex') . '"'
        /* translators: 1: slide number, 2: number of slides */
        . ' aria-label="' . esc_attr(sprintf(__('%1$d of %2$d', 'zadex'), $i + 1, $count)) . '" data-zx-index="' . (int) $i . '"'
        . ($slide_style !== '' ? ' style="' . esc_attr($slide_style) . '"' : '') . '>';
    $html .= '<div class="zx-slides__bg' . $kb . '"' . ($bg_css !== '' ? ' style="' . esc_attr($bg_css) . '"' : '') . ' aria-hidden="true"></div>';
    if ($overlay !== '') {
        $html .= '<div class="zx-slides__overlay" style="' . esc_attr('background-color:' . $overlay) . '" aria-hidden="true"></div>';
    }
    $inner_tag = $whole ? 'a' : 'div';
    $html .= '<' . $inner_tag . ' class="zx-slides__inner"' . ($whole ? $zx_link : '') . ($inner_style !== '' ? ' style="' . esc_attr($inner_style) . '"' : '') . '>';
    $html .= '<div class="zx-slides__content"' . ($content_style !== '' ? ' style="' . esc_attr($content_style) . '"' : '') . '>';
    if ($heading !== '') {
        $html .= '<' . $heading_tag . ' class="zx-slides__heading">' . esc_html($heading) . '</' . $heading_tag . '>';
    }
    if ($description !== '') {
        $html .= '<div class="zx-slides__description">' . wp_kses_post($description) . '</div>';
    }
    if ($button_text !== '') {
        $html .= $zx_link !== '' && !$whole
            ? '<a class="zx-slides__button"' . $zx_link . '>' . esc_html($button_text) . '</a>'
            : '<span class="zx-slides__button">' . esc_html($button_text) . '</span>';
    }
    $html .= '</div></' . $inner_tag . '></div>';
    $slides_html .= $html;
}
echo wp_kses('<div ' . $attrs . ">\n", \Zadex\Frontend\Kses::allowed_html());
?>
<div class="zx-slides__viewport"><div class="zx-slides__track zx-slider__track" aria-live="<?php echo esc_attr($autoplay ? 'off' : 'polite'); ?>"><?php echo wp_kses($slides_html, \Zadex\Frontend\Kses::allowed_html()); ?></div></div>
<?php if ($arrows) : ?>
<button type="button" class="zx-slides__arrow zx-slides__arrow--prev zx-slider__prev has-text-color has-background" aria-label="<?php echo esc_attr__('Previous slide', 'zadex'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
<button type="button" class="zx-slides__arrow zx-slides__arrow--next zx-slider__next has-text-color has-background" aria-label="<?php echo esc_attr__('Next slide', 'zadex'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
<?php endif; ?>
<?php if ($dots) : ?>
<div class="zx-slides__dots zx-slider__dots"></div>
<?php endif; ?>
<?php if ($pause_button) : ?>
<button type="button" class="zx-slides__pause has-text-color has-background" aria-label="<?php echo esc_attr__('Pause slides', 'zadex'); ?>" data-label-pause="<?php echo esc_attr__('Pause slides', 'zadex'); ?>" data-label-play="<?php echo esc_attr__('Play slides', 'zadex'); ?>"><svg class="zx-slides__pause-icon" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg><svg class="zx-slides__play-icon" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>
<?php endif; ?>
</div>
