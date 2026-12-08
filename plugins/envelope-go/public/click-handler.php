<?php defined( 'WPINC' ) || exit;

/**
 * Обработчик клика по ссылке в письме.
 * 
 * @version    0.5.2 (02-10-2026)
 * @package    ENGO
 * @subpackage ENGO/public/
 */

// Если доступ через прямой URL — подключаем ядро
if ( ! defined( 'WP_USE_THEMES' ) && ! isset( $wpdb ) ) {
	require_once( '../../../wp-load.php' );
}

$token = sanitize_text_field( $_GET['token'] ?? '' );
$redirect_url = esc_url_raw( $_GET['url'] ?? '' );

// Валидация
if ( empty( $token ) || empty( $redirect_url ) ) {
	status_header( 400 );
	wp_die( 'Bad Request', 'Error', [ 'response' => 400 ] );
}

// Устанавливаем заголовки — запрещаем кэширование
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );
header( 'X-Frame-Options: DENY' );
header( 'X-Content-Type-Options: nosniff' );
// Дополнительно (по желанию):
header( 'Referrer-Policy: no-referrer' ); // Не передавать Referer при редиректе (приватность)
header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' ); // Только если сайт на HTTPS

// --- Фиксируем клик ---
if ( class_exists( 'ENGO_Email_Tracker' ) ) {
	ENGO_Email_Tracker::mark_content_click( $token );
}

// === ДОБАВЛЯЕМ: сохраняем токен для отслеживания конверсии покупки WooCommerce ===

// Запомним куку перехода из письма на 7 дней
setcookie( 'engo_conversion_token', $token, time() + 7 * DAY_IN_SECONDS, '/', '', is_ssl(), true );

// Или через сессию (если используется)
if ( ! session_id() ) {
	session_start();
}

$_SESSION['engo_conversion_token'] = $token;

// Если пользователь авторизован, привяжем токен к его Email в базу (транзиенты)
if ( is_user_logged_in() ) {
	$user_email = wp_get_current_user()->user_email;
	// Сохраняем связь: Email -> Token, полученный при клике из письма
	// Срок жизни 7 дней (пока действует окно атрибуции покупки)
	set_transient( 'engo_token_from_email_click_' . $user_email, $token, 7 * DAY_IN_SECONDS );
}

// === end ДОБАВЛЯЕМ: сохраняем токен для отслеживания конверсии покупки WooCommerce ===

// --- Редирект ---

// $redirect_url = wp_validate_redirect( $redirect_url, home_url() ); // валидация
// wp_safe_redirect( $redirect_url, 302 );

// --- Редирект (новый вариант) ---

// Очищаем URL от переносов строк и других опасных символов
$redirect_url = wp_sanitize_redirect( $redirect_url );

// Разрешаем редирект на любые https:// ссылки (безопасный протокол)
// Запрещаем javascript:, data:, и другие опасные протоколы
$scheme = parse_url( $redirect_url, PHP_URL_SCHEME );
if ( in_array( $scheme, [ 'https', 'http' ], true ) ) {
	// Защита от protocol-relative URL (//example.com)
	if ( strpos( $redirect_url, '//' ) === 0 ) {
		$redirect_url = home_url();
	}

	header( 'Location: ' . $redirect_url, true, 302 );
	exit;
}

// Если протокол не https/http — редирект на главную
header( 'Location: ' . home_url(), true, 302 );
exit;
