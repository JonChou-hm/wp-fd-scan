<?php
/**
 * Animated headline widget (T184): highlighted (animated SVG stroke) or rotating words.
 *
 * The full sentence is the heading's aria-label; the animated parts are aria-hidden. Without JS (or with
 * prefers-reduced-motion) the highlight is drawn and the first word shows statically;
 * widgets/animated-headline/frontend.ts runs the cycle.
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

$zx_type = ($settings['headline_type'] ?? 'highlighted') === 'rotating' ? 'rotating' : 'highlighted';
$shapes_file = __DIR__ . '/shapes.json';
$shapes = is_file($shapes_file) ? wp_json_file_decode($shapes_file, ['associative' => true]) : [];
$shapes = is_array($shapes) ? $shapes : [];
$shape = isset($settings['shape']) && is_string($settings['shape']) && isset($shapes[$settings['shape']]) ? $settings['shape'] : 'circle';
$animations = ['typing', 'clip', 'flip', 'swirl', 'blinds', 'drop-in', 'wave', 'slide'];
$animation = in_array($settings['animation'] ?? 'typing', $animations, true) ? $settings['animation'] : 'typing';
$letters = in_array($animation, ['typing', 'swirl', 'blinds', 'wave'], true);
$tags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span'];
$zx_tag = in_array($settings['tag'] ?? 'h3', $tags, true) ? $settings['tag'] : 'h3';

$clean = static fn($v): string => trim(preg_replace('/\s+/u', ' ', (string) (is_scalar($v) ? $v : '')) ?? '');
$before = $clean($settings['before_text'] ?? '');
$after = $clean($settings['after_text'] ?? '');
$words = [];
if ($zx_type === 'rotating') {
    foreach (preg_split('/\r\n|\r|\n/', (string) ($settings['rotating_text'] ?? '')) ?: [] as $line) {
        $line = $clean($line);
        if ($line !== '') {
            $words[] = $line;
        }
    }
} else {
    $highlighted = $clean($settings['highlighted_text'] ?? '');
    if ($highlighted !== '') {
        $words[] = $highlighted;
    }
}
$full = trim(implode(' ', array_filter([$before, implode(', ', $words), $after], static fn(string $zx_s): bool => $zx_s !== '')));

$duration = max(500, (int) ($settings['duration'] ?? 2500));
$draw = max(100, (int) ($settings['highlight_duration'] ?? 1200));
$type_speed = max(10, (int) ($settings['type_speed'] ?? 90));
$loop = !empty($settings['loop']);

$classes = 'zx-animated-headline--' . $zx_type . ($zx_type === 'highlighted' ? ' zx-animated-headline--shape-' . $shape : ' zx-animated-headline--anim-' . $animation . ($letters ? ' zx-animated-headline--letters' : ''));
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);
$attrs .= ' aria-label="' . esc_attr($full) . '" data-zx-headline="' . esc_attr($zx_type) . '" data-zx-animation="' . esc_attr($zx_type === 'rotating' ? $animation : 'draw') . '"';
$attrs .= ' data-zx-duration="' . esc_attr((string) $duration) . '" data-zx-draw="' . esc_attr((string) $draw) . '" data-zx-type-speed="' . esc_attr((string) $type_speed) . '" data-zx-loop="' . ($loop ? 'true' : 'false') . '"';

$word_html = static function (string $word, int $i) use ($letters, $zx_type): string {
    $inner = esc_html($word);
    if ($zx_type === 'rotating' && $letters) {
        $inner = '';
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($chars as $j => $char) {
            $inner .= '<span class="zx-animated-headline__letter" style="--i:' . (int) $j . '">' . esc_html($char) . '</span>';
        }
    }
    return '<span class="zx-animated-headline__word' . ($i === 0 ? ' is-visible' : '') . '">' . $inner . '</span>';
};

$dynamic = '';
if ($words) {
    $dynamic = '<span class="zx-animated-headline__dynamic" aria-hidden="true">';
    foreach ($words as $i => $word) {
        $dynamic .= $word_html($word, (int) $i);
    }
    if ($zx_type === 'highlighted') {
        $dynamic .= '<svg class="zx-animated-headline__svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 500 150" preserveAspectRatio="none" aria-hidden="true" focusable="false">';
        foreach ((array) $shapes[$shape] as $d) {
            if (is_string($d) && preg_match('/^[MmCcLlHhVvSsQqTtAaZz0-9.,\s-]+$/', $d)) {
                $dynamic .= '<path pathLength="1" d="' . esc_attr($d) . '"/>';
            }
        }
        $dynamic .= '</svg>';
    }
    $dynamic .= '</span>';
}

$parts = [];
if ($before !== '') {
    $parts[] = '<span class="zx-animated-headline__plain zx-animated-headline__before" aria-hidden="true">' . esc_html($before) . '</span>';
}
if ($dynamic !== '') {
    $parts[] = $dynamic;
}
if ($after !== '') {
    $parts[] = '<span class="zx-animated-headline__plain zx-animated-headline__after" aria-hidden="true">' . esc_html($after) . '</span>';
}
$content = implode(' ', $parts);

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? trim($zx_link['url']) : '';
if ($href !== '' && esc_url($href) !== '') {
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $content = '<a class="zx-animated-headline__link" href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . ' aria-label="' . esc_attr($full) . '">' . $content . '</a>';
}

$zx_tag_escaped = tag_escape($zx_tag);
echo wp_kses('<' . $zx_tag_escaped . ' ' . $attrs . '>' . $content . '</' . $zx_tag_escaped . ">\n", \Zadex\Frontend\Kses::allowed_html());
