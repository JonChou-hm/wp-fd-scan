<?php
/**
 * Code Highlight widget. The server prints the escaped code, one `.zx-code-highlight__line` per line, so readers
 * without JavaScript still see it; frontend.ts re-renders every line with tokens from tokenize.ts (the single
 * tokenizer) and wires the copy button. Line splitting / highlighted ranges mirror tokenize.ts.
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

if (!function_exists('zadex_code_highlight_lines')) {
    /**
     * "1, 3-5" -> [1 => true, 3 => true, 4 => true, 5 => true], limited to [$first, $last]. Mirrors parseLineRanges().
     *
     * @return array<int, true>
     */
    function zadex_code_highlight_lines(string $spec, int $first, int $last): array
    {
        $out = [];
        foreach (explode(',', $spec) as $part) {
            if (!preg_match('/^\s*(\d+)\s*(?:-\s*(\d+)\s*)?$/', $part, $zx_m)) {
                continue;
            }
            $a = (int) $zx_m[1];
            $b = isset($zx_m[2]) && $zx_m[2] !== '' ? (int) $zx_m[2] : $a;
            if ($a > $b) {
                [$a, $b] = [$b, $a];
            }
            for ($n = max($a, $first); $n <= min($b, $last); $n++) {
                $out[$n] = true;
            }
        }
        return $out;
    }
}

$languages = ['html', 'css', 'js', 'php', 'json', 'bash', 'python', 'text'];
$language = in_array($settings['language'] ?? 'js', $languages, true) ? $settings['language'] : 'text';
$code = is_scalar($settings['code'] ?? null) ? (string) $settings['code'] : '';
$code = rtrim((string) preg_replace('/\r\n?/', "\n", $code), "\n");
if (trim($code) === '') {
    return;
}

$theme = ($settings['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$numbers = !empty($settings['line_numbers']);
$wrap = !empty($settings['word_wrap']);
$copy = !empty($settings['copy_button']);
$start = max(1, (int) ($settings['start_line'] ?? 1));
$lines = explode("\n", $code);
$last = $start + count($lines) - 1;
$highlighted = zadex_code_highlight_lines((string) ($settings['highlight_lines'] ?? ''), $start, $last);

$classes = 'zx-code-highlight--' . $theme . ($numbers ? ' zx-code-highlight--numbers' : '') . ($wrap ? ' zx-code-highlight--wrap' : '');
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);

$body = '';
foreach ($lines as $i => $line) {
    $n = $start + $i;
    // htmlspecialchars (double encoding on) instead of esc_html: code like "&amp;" must stay visible as written.
    $body .= '<span class="zx-code-highlight__line' . (isset($highlighted[$n]) ? ' zx-code-highlight__line--hl' : '') . '" data-line="' . esc_attr((string) $n) . '">'
        . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
}

$copy_html = '';
if ($copy) {
    $copy_label = trim((string) ($settings['copy_label'] ?? '')) !== '' ? (string) $settings['copy_label'] : __('Copy', 'zadex');
    $copied_label = trim((string) ($settings['copied_label'] ?? '')) !== '' ? (string) $settings['copied_label'] : __('Copied!', 'zadex');
    $copy_html = '<button type="button" class="zx-code-highlight__copy has-text-color has-background" data-zx-copied="' . esc_attr($copied_label) . '">'
        . '<svg class="zx-code-highlight__copy-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"></rect><path d="M5 15V5a2 2 0 0 1 2-2h10"></path></svg>'
        . '<span class="zx-code-highlight__copy-label">' . esc_html($copy_label) . '</span></button>'
        . '<span class="zx-code-highlight__status" role="status" aria-live="polite"></span>';
}
$digits = strlen((string) $last);

$zx_html = '<div ' . $attrs . ' data-zx-lang="' . esc_attr($language) . '">' . $copy_html
    . '<pre class="zx-code-highlight__pre" tabindex="0" style="--zx-code-digits:' . esc_attr((string) (int) $digits) . '">'
    . '<code class="zx-code-highlight__code language-' . esc_attr($language) . '">' . $body . "</code></pre></div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
