<?php
/**
 * Form widget. Same DOM as Preview.vue. Only what the browser needs is printed: field markup, messages,
 * the step text and the reCAPTCHA SITE key. Email recipients, action settings and the reCAPTCHA secret stay
 * in the saved document; includes/Forms/SubmitController.php reads them with the post id + element id.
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

use Zadex\Forms\Fields;

$el_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($element['id'] ?? '')) ?? '';
$zx_post_id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
$zx_action = function_exists('rest_url') ? (string) rest_url('zadex/v1/forms/submit') : '/wp-json/zadex/v1/forms/submit';
$bool = static fn($v, bool $def): bool => $v === null || $v === '' ? $def : (bool) $v;
$text = static fn($v, string $def): string => $v === null ? $def : (is_scalar($v) ? (string) $v : $def);

$fields = Fields::normalize($settings['fields'] ?? []);
$steps = Fields::steps($fields);
$total = count($steps);
$multi = $total > 1;
$show_labels = $bool($settings['show_labels'] ?? null, true);
$inline = $show_labels && ($settings['label_position'] ?? 'top') === 'inline';
$mark = $bool($settings['mark_required'] ?? null, true);
$show_progress = $multi && $bool($settings['show_progress'] ?? null, true);
$show_titles = $multi && $bool($settings['show_step_titles'] ?? null, true);
$honeypot = $bool($settings['honeypot'] ?? null, true);
$recaptcha = in_array($settings['recaptcha'] ?? 'off', ['v2', 'v3'], true) ? (string) $settings['recaptcha'] : 'off';
$site_key = '';
if ($recaptcha !== 'off' && function_exists('get_option')) {
    $opts = get_option('zadex_settings', []);
    $site_key = is_array($opts) && isset($opts['recaptcha_site_key']) && is_string($opts['recaptcha_site_key']) ? trim($opts['recaptcha_site_key']) : '';
}
$step_text = $text($settings['step_text'] ?? null, 'Step {current} of {total}');
$button_text = $text($settings['button_text'] ?? null, 'Send');
$next_text = $text($settings['next_text'] ?? null, 'Next');
$prev_text = $text($settings['prev_text'] ?? null, 'Back');

$config = [
    'messages' => [
        'success'  => $text($settings['success_message'] ?? null, ''),
        'error'    => $text($settings['error_message'] ?? null, ''),
        'required' => $text($settings['required_message'] ?? null, ''),
        'invalid'  => $text($settings['invalid_message'] ?? null, ''),
    ],
    'stepText'  => $step_text,
    'reset'     => $bool($settings['reset_on_success'] ?? null, true),
    'recaptcha' => $recaptcha === 'off' ? null : ['version' => $recaptcha, 'siteKey' => $site_key],
];

$classes = array_filter([
    $multi ? 'zx-form--steps' : '',
    $show_labels ? '' : 'zx-form--no-labels',
    $inline ? 'zx-form--labels-inline' : '',
    $bool($settings['button_full'] ?? null, false) ? 'zx-form--button-full' : '',
]);
if ($classes) {
    $attrs = preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1) ?? $attrs;
}
$attrs .= ' data-zx-form="' . esc_attr($el_id) . '" data-post="' . esc_attr((string) $zx_post_id) . '" action="' . esc_url($zx_action) . '" method="post" enctype="multipart/form-data" novalidate';
$attrs .= ' data-zx-config="' . esc_attr((string) wp_json_encode($config)) . '"';

$icon = is_array($settings['button_icon'] ?? null) ? $settings['button_icon'] : [];
$icon_html = '';
if (!empty($icon['svg']) && is_string($icon['svg'])) {
    $icon_html = '<span class="zx-form__button-icon" aria-hidden="true"><span>' . \Zadex\Documents\Sanitizer::clean_svg($icon['svg']) . '</span></span>';
} elseif (!empty($icon['value']) && is_string($icon['value'])) {
    $icon_html = '<span class="zx-form__button-icon" aria-hidden="true"><i class="' . esc_attr(trim((string) ($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
}

$inline_html = static fn(string $zx_s): string => function_exists('wp_kses') ? wp_kses($zx_s, ['a' => ['href' => true, 'target' => true, 'rel' => true], 'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'br' => [], 'span' => ['class' => true]]) : esc_html($zx_s);

$render_field = static function (array $f) use ($el_id, $mark, $inline_html): string {
    $zx_id = 'zx-' . $el_id . '-' . $f['id'];
    $zx_name = 'fields[' . $f['id'] . ']';
    $zx_type = $f['type'];
    if ($zx_type === 'hidden') {
        return '<input type="hidden" name="' . esc_attr($zx_name) . '" value="' . esc_attr($f['default']) . '" id="' . esc_attr($zx_id) . '">';
    }
    $cls = 'zx-form__field zx-form__field--' . $zx_type . ' zx-form__field--w' . $f['width'] . ($f['required'] ? ' is-required' : '');
    if ($zx_type === 'html') {
        $html = function_exists('wp_kses_post') ? wp_kses_post($f['html']) : esc_html($f['html']);
        return '<div class="' . esc_attr($cls) . '" data-zx-field="' . esc_attr($f['id']) . '">' . $html . '</div>';
    }
    $req_mark = $f['required'] && $mark ? '<span class="zx-form__req" aria-hidden="true">*</span>' : '';
    $group = $zx_type === 'radio' || $zx_type === 'checkbox';
    $has_label = !($zx_type === 'acceptance' && $f['label'] === '');
    $required = $f['required'] ? ' required' : '';
    $described = ' aria-describedby="' . esc_attr($zx_id . '-error') . '"';
    $out = '<div class="' . esc_attr($cls) . '" data-zx-field="' . esc_attr($f['id']) . '" data-field-type="' . esc_attr($zx_type) . '">';
    if ($has_label) {
        if ($group || $zx_type === 'acceptance') {
            $out .= '<span class="zx-form__label" id="' . esc_attr($zx_id . '-label') . '">' . esc_html($f['label']) . $req_mark . '</span>';
        } else {
            $out .= '<label class="zx-form__label" for="' . esc_attr($zx_id) . '">' . esc_html($f['label']) . $req_mark . '</label>';
        }
    }
    $placeholder = $f['placeholder'] !== '' ? ' placeholder="' . esc_attr($f['placeholder']) . '"' : '';
    switch ($zx_type) {
        case 'textarea':
            $out .= '<textarea class="zx-form__input zx-form__textarea" id="' . esc_attr($zx_id) . '" name="' . esc_attr($zx_name) . '" rows="' . esc_attr((string) (int) $f['rows']) . '"' . $placeholder . $required . $described . '>' . esc_textarea($f['default']) . '</textarea>';
            break;
        case 'select':
            $out .= '<select class="zx-form__input zx-form__select" id="' . esc_attr($zx_id) . '" name="' . esc_attr($zx_name) . '"' . $required . $described . '>';
            if ($f['placeholder'] !== '') {
                $out .= '<option value="">' . esc_html($f['placeholder']) . '</option>';
            }
            foreach ($f['options'] as $o) {
                $out .= '<option value="' . esc_attr($o['value']) . '"' . ($o['value'] === $f['default'] ? ' selected' : '') . '>' . esc_html($o['label']) . '</option>';
            }
            $out .= '</select>';
            break;
        case 'radio':
        case 'checkbox':
            $defaults = array_map('trim', explode(',', $f['default']));
            $out .= '<div class="zx-form__options" id="' . esc_attr($zx_id) . '" role="group"' . ($has_label ? ' aria-labelledby="' . esc_attr($zx_id . '-label') . '"' : '') . $described . '>';
            foreach ($f['options'] as $i => $o) {
                $out .= '<label class="zx-form__option"><input class="zx-form__choice" type="' . esc_attr($zx_type) . '" id="' . esc_attr($zx_id . '-' . $i) . '" name="' . esc_attr($zx_type === 'checkbox' ? $zx_name . '[]' : $zx_name) . '" value="' . esc_attr($o['value']) . '"'
                    . ($f['required'] && $zx_type === 'radio' ? ' required' : '') . (in_array($o['value'], $defaults, true) && $f['default'] !== '' ? ' checked' : '') . '>'
                    . '<span class="zx-form__option-label">' . esc_html($o['label']) . '</span></label>';
            }
            $out .= '</div>';
            break;
        case 'acceptance':
            $out .= '<label class="zx-form__option"><input class="zx-form__choice" type="checkbox" id="' . esc_attr($zx_id) . '" name="' . esc_attr($zx_name) . '" value="on"' . $required . $described . '>'
                . '<span class="zx-form__option-label">' . $inline_html($f['acceptance_text']) . '</span></label>';
            break;
        case 'upload':
            $out .= '<input class="zx-form__input zx-form__file" type="file" id="' . esc_attr($zx_id) . '" name="' . esc_attr($f['multiple'] ? $zx_name . '[]' : $zx_name) . '"'
                . ($f['multiple'] ? ' multiple' : '') . ($f['accept'] !== '' ? ' accept="' . esc_attr($f['accept']) . '"' : '')
                . ' data-max-size="' . esc_attr((string) $f['max_size']) . '"' . $required . $described . '>';
            break;
        default:
            $extra = ' type="' . esc_attr($zx_type) . '"';
            foreach (['min', 'max', 'step'] as $k) {
                if ($f[$k] !== '') {
                    $extra .= ' ' . $k . '="' . esc_attr($f[$k]) . '"';
                }
            }
            if ($f['default'] !== '') {
                $extra .= ' value="' . esc_attr($f['default']) . '"';
            }
            $auto = ['email' => 'email', 'tel' => 'tel'][$zx_type] ?? '';
            if ($auto !== '') {
                $extra .= ' autocomplete="' . esc_attr($auto) . '"';
            }
            $out .= '<input class="zx-form__input"' . $extra . ' id="' . esc_attr($zx_id) . '" name="' . esc_attr($zx_name) . '"' . $placeholder . $required . $described . '>';
    }
    $out .= '<div class="zx-form__error" id="' . esc_attr($zx_id . '-error') . '" aria-live="polite"></div>';
    return $out . '</div>';
};

$html = '';
if ($show_progress) {
    $first = str_replace(['{current}', '{total}'], ['1', (string) $total], $step_text);
    $html .= '<div class="zx-form__progress"><div class="zx-form__progress-text" aria-live="polite">' . esc_html($first) . '</div>'
        . '<div class="zx-form__progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="' . esc_attr((string) $total) . '" aria-valuenow="1" aria-valuetext="' . esc_attr($first) . '">'
        . '<span class="zx-form__progress-fill" style="width:' . esc_attr((string) (int) round(100 / $total)) . '%"></span></div></div>';
}
if ($show_titles) {
    $html .= '<ol class="zx-form__steps-nav">';
    foreach ($steps as $zx_s) {
        $zx_title = $zx_s['title'] !== '' ? $zx_s['title'] : sprintf(/* translators: %d: step number. */ __('Step %d', 'zadex'), $zx_s['index'] + 1);
        $html .= '<li class="zx-form__step-title' . ($zx_s['index'] === 0 ? ' is-active' : '') . '" data-zx-step-title="' . esc_attr((string) $zx_s['index']) . '"' . ($zx_s['index'] === 0 ? ' aria-current="step"' : '') . '>'
            . '<span class="zx-form__step-num">' . esc_html((string) ($zx_s['index'] + 1)) . '</span><span class="zx-form__step-label">' . esc_html($zx_title) . '</span></li>';
    }
    $html .= '</ol>';
}
foreach ($steps as $zx_s) {
    $i = $zx_s['index'];
    $html .= '<div class="zx-form__step' . ($i === 0 ? ' is-active' : '') . '" data-zx-step="' . esc_attr((string) $i) . '"' . ($i === 0 ? '' : ' hidden') . '><div class="zx-form__fields">';
    foreach ($zx_s['fields'] as $f) {
        $html .= $render_field($f);
    }
    $html .= '</div><div class="zx-form__nav">';
    if ($i > 0) {
        $html .= '<button type="button" class="zx-form__button zx-form__button--prev has-text-color has-background" data-zx-prev>' . esc_html($prev_text) . '</button>';
    }
    if ($i < $total - 1) {
        $html .= '<button type="button" class="zx-form__button zx-form__button--primary zx-form__button--next has-text-color has-background" data-zx-next>' . esc_html($next_text) . '</button>';
    } else {
        $html .= '<button type="submit" class="zx-form__button zx-form__button--primary zx-form__button--submit has-text-color has-background">' . $icon_html . '<span class="zx-form__button-text">' . esc_html($button_text) . '</span></button>';
    }
    $html .= '</div></div>';
}
if ($honeypot) {
    $hp = 'zx-' . $el_id . '-hp';
    $html .= '<div class="zx-form__hp" aria-hidden="true"><label for="' . esc_attr($hp) . '">' . esc_html__('Leave this field empty', 'zadex') . '</label><input id="' . esc_attr($hp) . '" type="text" name="zx_hp" tabindex="-1" autocomplete="off"></div>';
}
if ($recaptcha === 'v2') {
    $html .= '<div class="zx-form__recaptcha"></div>';
}
$html .= '<div class="zx-form__message" role="status" aria-live="polite"></div>';

echo wp_kses('<form ' . $attrs . '>' . $html . '</form>' . "\n", \Zadex\Frontend\Kses::allowed_html());
