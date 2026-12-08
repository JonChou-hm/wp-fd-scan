<?php
/**
 * Basic contact form. The recipient address is NEVER printed: the REST handler (includes/Api/FormsController.php)
 * looks it up from the saved document using the post id + element id carried by the form.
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

$element_id = (string) ($element['id'] ?? '');
$uid = 'zx-' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $element_id);
$zx_post_id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
$zx_action = function_exists('rest_url') ? (string) rest_url('zadex/v1/forms/basic') : '/wp-json/zadex/v1/forms/basic';
$show_labels = !isset($settings['show_labels']) || !empty($settings['show_labels']);
$labels = [
    'name'    => (string) ($settings['name_label'] ?? 'Name'),
    'email'   => (string) ($settings['email_label'] ?? 'Email'),
    'message' => (string) ($settings['message_label'] ?? 'Message'),
];
$button = (string) ($settings['button_text'] ?? 'Send message');
$success = (string) ($settings['success_message'] ?? '');
$zx_error = (string) ($settings['error_message'] ?? '');

$attrs = preg_replace('/class="/', 'class="' . ($show_labels ? '' : 'zx-form-basic--no-labels ') . 'zx-form-basic--idle ', $attrs, 1);
$attrs .= ' action="' . esc_url($zx_action) . '" method="post" novalidate data-zx-post="' . esc_attr((string) $zx_post_id) . '"';
$attrs .= ' data-zx-success="' . esc_attr($success) . '" data-zx-error="' . esc_attr($zx_error) . '"';

$field = static function (string $zx_name, string $label, string $control) use ($uid, $show_labels): string {
    $zx_id = $uid . '-' . $zx_name;
    $html = '<div class="zx-form-basic__field zx-form-basic__field--' . esc_attr($zx_name) . '">';
    $html .= '<label class="zx-form-basic__label' . ($show_labels ? '' : ' zx-form-basic__label--hidden') . '" for="' . esc_attr($zx_id) . '">' . esc_html($label) . '</label>';
    $html .= str_replace('{id}', esc_attr($zx_id), $control);
    return $html . '</div>';
};

$zx_html = '<form ' . $attrs . ">\n"
    . $field('name', $labels['name'], '<input class="zx-form-basic__input" id="{id}" type="text" name="name" required autocomplete="name" placeholder="' . esc_attr($labels['name']) . '">')
    . $field('email', $labels['email'], '<input class="zx-form-basic__input" id="{id}" type="email" name="email" required autocomplete="email" placeholder="' . esc_attr($labels['email']) . '">')
    . $field('message', $labels['message'], '<textarea class="zx-form-basic__input zx-form-basic__textarea" id="{id}" name="message" rows="5" required placeholder="' . esc_attr($labels['message']) . '"></textarea>')
    . '<div class="zx-form-basic__hp" aria-hidden="true"><label for="' . esc_attr($uid) . '-website">Website</label><input id="' . esc_attr($uid) . '-website" type="text" name="website" tabindex="-1" autocomplete="off"></div>' . "\n"
    . '<button type="submit" class="zx-form-basic__button has-text-color has-background">' . esc_html($button) . "</button>\n"
    . '<div class="zx-form-basic__status" role="status" aria-live="polite"></div>' . "\n"
    . "</form>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
