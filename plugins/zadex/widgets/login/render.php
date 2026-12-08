<?php
/**
 * Login widget (T194): the WordPress login form posting to wp-login.php (`log`, `pwd`, `rememberme`, `redirect_to`),
 * or, for a logged-in visitor, a message with a log out link. A failed login returns to this page with
 * `?zx-login=failed` (ProContent::login_failed()), where the error message is shown above the form.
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

$zx_id = preg_replace('/[^a-z0-9]/i', '', (string) ($element['id'] ?? '')) ?: 'login';
$on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$text = static fn(string $key, string $fallback): string => trim((string) ($settings[$key] ?? '')) !== '' ? trim((string) $settings[$key]) : $fallback;
$url_of = static function ($value): string {
    $url = is_array($value) && isset($value['url']) && is_string($value['url']) ? trim($value['url']) : '';
    return $url !== '' ? (string) esc_url_raw($url) : '';
};
$here = ProContent::current_url(['zx-login', 'loggedout']);

if (function_exists('is_user_logged_in') && is_user_logged_in()) {
    if (!$on('logged_in_message')) {
        return;
    }
    $user = wp_get_current_user();
    $zx_name = is_object($user) && isset($user->display_name) ? (string) $user->display_name : '';
    $message = str_replace('{name}', $zx_name, $text('logged_in_text', __('You are logged in as {name}.', 'zadex')));
    $after_logout = $url_of($settings['redirect_logout'] ?? null) ?: $here;
    $zx_html = '<div ' . $attrs . '><p class="zx-login__message zx-login__message--logged-in">' . esc_html($message)
        . ' <a class="zx-login__link zx-login__logout" href="' . esc_url(wp_logout_url($after_logout)) . '">' . esc_html($text('logout_text', __('Log out', 'zadex'))) . '</a></p></div>';
    echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
    return;
}

$show_labels = $on('show_labels');
$redirect = $url_of($settings['redirect_login'] ?? null) ?: $here;
// Display-only flag set by ProContent::login_failed() on the redirect back here: it only shows the "wrong
// credentials" message and changes nothing, so it carries no nonce.
$failed = isset($_GET['zx-login']) && sanitize_key(wp_unslash($_GET['zx-login'])) === 'failed'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$user_id = 'zx-login-user-' . $zx_id;
$pass_id = 'zx-login-pass-' . $zx_id;
$error_id = 'zx-login-error-' . $zx_id;
$full = ($settings['button_width'] ?? 'auto') === 'full';
if ($full) {
    $attrs = \Zadex\Theme\Widgets\ThemeData::add_classes($attrs, ['zx-login--full-button']);
}

$field = static function (string $input_id, string $label, string $input) use ($show_labels): string {
    return '<div class="zx-login__field">'
        . '<label class="zx-login__label' . ($show_labels ? '' : ' zx-login__label--hidden') . '" for="' . esc_attr($input_id) . '">' . esc_html($label) . '</label>'
        . $input . '</div>';
};
$described = $failed ? ' aria-describedby="' . esc_attr($error_id) . '" aria-invalid="true"' : '';

$html = '<form class="zx-login__form" method="post" action="' . esc_url(site_url('wp-login.php', 'login_post')) . '">';
if ($failed) {
    $html .= '<p class="zx-login__message zx-login__message--error" id="' . esc_attr($error_id) . '" role="alert">' . esc_html($text('error_text', __('The username or password is incorrect.', 'zadex'))) . '</p>';
}
$html .= $field($user_id, $text('user_label', __('Username or email', 'zadex')), '<input class="zx-login__input" type="text" name="log" id="' . esc_attr($user_id) . '" autocomplete="username" autocapitalize="off" required placeholder="' . esc_attr((string) ($settings['user_placeholder'] ?? '')) . '"' . $described . '>');
$html .= $field($pass_id, $text('password_label', __('Password', 'zadex')), '<input class="zx-login__input" type="password" name="pwd" id="' . esc_attr($pass_id) . '" autocomplete="current-password" required placeholder="' . esc_attr((string) ($settings['password_placeholder'] ?? '')) . '"' . $described . '>');

$extras = '';
if ($on('remember')) {
    $extras .= '<label class="zx-login__remember"><input type="checkbox" name="rememberme" value="forever"> ' . esc_html($text('remember_label', __('Remember me', 'zadex'))) . '</label>';
}
if ($on('lost_password')) {
    $extras .= '<a class="zx-login__link zx-login__lost" href="' . esc_url(wp_lostpassword_url($here)) . '">' . esc_html($text('lost_password_text', __('Lost your password?', 'zadex'))) . '</a>';
}
if ($extras !== '') {
    $html .= '<div class="zx-login__row">' . $extras . '</div>';
}
$html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirect) . '">'
    . '<input type="hidden" name="zx_login_widget" value="' . esc_attr(wp_create_nonce(ProContent::LOGIN_NONCE)) . '">'
    . '<button type="submit" class="zx-login__button has-text-color has-background">' . esc_html($text('button_text', __('Log in', 'zadex'))) . '</button>';
if (!empty($settings['register']) && get_option('users_can_register')) {
    $html .= '<a class="zx-login__link zx-login__register" href="' . esc_url(wp_registration_url()) . '">' . esc_html($text('register_text', __('Register', 'zadex'))) . '</a>';
}
$html .= '</form>';

$zx_html = '<div ' . $attrs . '>' . $html . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
