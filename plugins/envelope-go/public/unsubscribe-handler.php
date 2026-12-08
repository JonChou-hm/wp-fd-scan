<?php defined( 'WPINC' ) || exit;

/**
 * Обработчик отписки от рассылки.
 *
 * Принимает токен, добавляет email в список отписавшихся,
 * обновляет статус и перенаправляет.
 *
 * @version    0.7.0 (25-10-2026)
 * @package    ENGO
 * @subpackage ENGO/public
 */

// Если доступ через прямой URL — подключаем ядро
if ( ! defined( 'WP_USE_THEMES' ) && ! isset( $wpdb ) ) {
	require_once( '../../../wp-load.php' );
}

$token = sanitize_text_field( $_GET['token'] ?? '' );

// Валидация
if ( empty( $token ) ) {
	status_header( 400 );
	wp_die( esc_html__( 'Bad Request', 'envelope-go' ), esc_html__( 'Error', 'envelope-go' ), [ 'response' => 400 ] );
}

global $wpdb;

// Получаем данные из лога по токену
// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', $wpdb->prefix . 'engo_email_logs' );

// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
$safe_table_name = '`' . $safe_table_name . '`';

// 3. Подставляем в SQL строку
$sql = "SELECT id, email, user_id FROM " . $safe_table_name . " WHERE token = %s";

// 4. Выполняем prepare только для данных (token)
$log_entry = $wpdb->get_row( $wpdb->prepare( $sql, $token ) );

/*
$log_entry = $wpdb->get_row( $wpdb->prepare(
	"SELECT id, email, user_id FROM %sengo_email_logs WHERE token = %s",
	$wpdb->prefix,
	$token
) ); */

if ( ! $log_entry ) {
	status_header( 404 );
	wp_die(
		esc_html__(
			'This email campaign is no longer available. You’re already unsubscribed or the campaign has been removed',
			'envelope-go'
		),
		esc_html__( 'Not Found', 'envelope-go' ),
		[ 'response' => 404 ]
	);
}

$email = sanitize_email( $log_entry->email );
$user_id = $log_entry->user_id ?: null;

// --- Фиксируем отписку ---

// 1. Добавляем в глобальный список отписавшихся

// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
$safe_unsubscribe_table = preg_replace( '/[^a-z0-9_]/i', '', $wpdb->prefix . 'engo_unsubscribe_list' );

// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
$safe_unsubscribe_table = '`' . $safe_unsubscribe_table . '`';

// 3. Подставляем в SQL строку
$sql_check = "SELECT id FROM " . $safe_unsubscribe_table . " WHERE email = %s";

// 4. Выполняем prepare только для данных (email)
$already_unsubscribed = $wpdb->get_var( $wpdb->prepare( $sql_check, $email ) );
/*
$already_unsubscribed = $wpdb->get_var( $wpdb->prepare(
	"SELECT id FROM %sengo_unsubscribe_list WHERE email = %s",
	$wpdb->prefix,
	$email
) );
*/
$unsubscribe_table = $wpdb->prefix . 'engo_unsubscribe_list';
if ( ! $already_unsubscribed ) {
	$result = $wpdb->insert(
		$unsubscribe_table,
		[
			'email' => $email,
			'user_id' => $user_id,
			'unsubscribed_at' => current_time( 'mysql' )
		],
		[ '%s', '%d', '%s' ]
	);

	if ( $result === false ) {
		error_log( "ENGO: Failed to insert into unsubscribe_list for email: $email" );
	}
}

// 2. Обновляем user_meta, если пользователь авторизован
if ( $user_id ) {
	update_user_meta( $user_id, 'engo_unsubscribed', 'yes' );
	update_user_meta( $user_id, 'engo_unsubscribed_at', current_time( 'mysql' ) );
}

// 3. Помечаем запись в логах как отписанную
if ( class_exists( 'ENGO_Email_Tracker' ) ) {
	ENGO_Email_Tracker::mark_unsubscribe( $token );
}

// --- Устанавливаем заголовки безопасности ---
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
header( 'Pragma: no-cache' );
header( 'Expires: 0' );
header( 'X-Frame-Options: DENY' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Referrer-Policy: no-referrer' );

// --- Редирект на страницу отписки ---
if ( is_multisite() ) {
	$unsubscribed_page_id = (int) get_blog_option( get_current_blog_id(), 'engo_unsubscribe_page_id', 0 );
} else {
	$unsubscribed_page_id = (int) get_option( 'engo_unsubscribe_page_id', 0 );
}
if ( $unsubscribed_page_id > 0 && get_post_status( $unsubscribed_page_id ) === 'publish' ) {
	wp_safe_redirect( get_permalink( $unsubscribed_page_id ), 302 );
} else {
	wp_safe_redirect( home_url( '/unsubscribed/' ), 302 );
}
exit;
