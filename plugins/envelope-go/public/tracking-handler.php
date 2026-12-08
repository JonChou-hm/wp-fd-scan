<?php defined( 'WPINC' ) || exit;

/**
 * Обработчик пикселя трекинга открытия письма.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/public/
 */

// Инициализируем WordPress (если доступ через прямой URL)
if ( ! defined( 'WP_USE_THEMES' ) && ! isset( $wpdb ) ) {
	require_once( '../../../wp-load.php' );
}

// Прозрачный 1x1 пиксель (PNG)
$pixel = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' );

// Устанавливаем заголовки — запрещаем кэширование
header( 'Content-Type: image/png' );
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );
header( 'X-Frame-Options: DENY' );
header( 'Content-Length: ' . strlen( $pixel ) );

$token = sanitize_text_field( $_GET['token'] ?? '' );
if ( empty( $token ) ) {
	echo esc_html( $pixel ); // Всё равно отдаём пиксель
	exit;
}

// Отправляем пиксель ВСЕГДА — чтобы письмо не сломалось
echo esc_html( $pixel );

// --- А вот логику трекинга выполняем только после проверки времени ---
if ( class_exists( 'ENGO_Email_Tracker' ) ) {
	// Метод mark_as_opened_by_token сам решит: delivered или opened
	ENGO_Email_Tracker::mark_as_opened_by_token( $token );
}

exit;