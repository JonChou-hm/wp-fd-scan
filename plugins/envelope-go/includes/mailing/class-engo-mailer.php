<?php defined( 'WPINC' ) || exit;

/**
 * Отправляет письмо конкретному пользователю.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Отправляет письмо конкретному пользователю.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailer {

	/**
	 * Отправляет письмо конкретному пользователю на основе шаблона.
	 *
	 * @param $args_arr array{`user_id`: int, `mailing_id`: int, `email_template_id`: int}
	 * 
	 * @return true|string `true` или `error message`.
	 */
	public static function send_to_user( $args_arr ) {

		$user_id = $args_arr['user_id'] ?? null;
		$mailing_id = $args_arr['mailing_id'] ?? null;
		$email_template_id = $args_arr['email_template_id'] ?? null;

		// ! debug рассылки
		// ! ENGO_Error_Log::record( sprintf( 'user_id = %1$s; $email_template_id = %2$s',
		// ! $user_id,
		// ! $email_template_id
		// ! ) );
		// ! return true;

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return sprintf( '%s ID = %s %s',
				__( 'The user with the', 'envelope-go' ),
				$user_id,
				__( 'was not found', 'envelope-go' )
			);
		}

		$post = get_post( $email_template_id );
		if ( ! $post || 'engo_email_template' !== $post->post_type ) {
			return sprintf( '%s ID = %s %s',
				__( 'The email template with the', 'envelope-go' ),
				$email_template_id,
				__( 'was not found', 'envelope-go' )
			);
		}

		$email = $user->user_email;

		if ( self::is_user_unsubscribed( $email, $user_id ) ) {
			// Логируем: не отправлено из-за отписки
			return sprintf( '%s - %s', $email, __( 'user has unsubscribed', 'envelope-go' ) );
		}

		// Сохраняем текущего пользователя
		$original_user_id = get_current_user_id();
		wp_set_current_user( $user->ID );

		// Генерируем токен ОДИН раз
		$token = ENGO_Email_Tracker::generate_token();

		// Обрабатываем контент
		$renderer = new ENGO_Email_Html_Renderer();
		$content = $renderer->render( $post->post_content );
		// $content = apply_filters( 'the_content', $post->post_content );
		$content = do_shortcode( $content );

		// Восстанавливаем текущего пользователя
		wp_set_current_user( $original_user_id );

		// Определяем путь к HTML-шаблону по post_meta
		$template_file = engo_resolve_template_file( $email_template_id );

		// Универсальные данные
		$campaign_id = "mailing_{$mailing_id}_template_{$email_template_id}"; // Уникальный тип

		// Добавляем пиксель трекинга
		$content = ENGO_Email_Tracker::inject_tracking( $content, $token );

		// Ссылка на отписку
		$unsubscribe_url = add_query_arg(
			[ 'token' => $token ],
			home_url( '/engo-tracking/unsubscribe' )
		);

		$mail_composer = new ENGO_Email_Composer( $template_file, $content, $unsubscribe_url, $token );
		$mail_content = $mail_composer->compose();

		// Отправитель: сначала проверяем метаполя шаблона, затем глобальные настройки
		$template_sender_name = get_post_meta( $email_template_id, 'engo_sender_name', true );
		$template_sender_email = get_post_meta( $email_template_id, 'engo_sender_email', true );
		$template_reply_to = get_post_meta( $email_template_id, 'engo_reply_to_email', true );
		$template_subject = get_post_meta( $email_template_id, 'engo_email_subject', true );

		$sender_name = $template_sender_name ?: ENGO_Options::settings_get(
			'engo_sender_name',
			get_bloginfo( 'name' ),
			$mailing_id,
			'engo'
		);

		$sender_email = $template_sender_email ?: ENGO_Options::settings_get(
			'engo_sender_email',
			'no-reply@' . $_SERVER['HTTP_HOST'],
			$mailing_id,
			'engo'
		);

		$reply_to = $template_reply_to ?: ENGO_Options::settings_get(
			'engo_reply_to_email',
			$sender_email, // по умолчанию ответы летят отправителю
			$mailing_id,
			'engo'
		);

		$subject = $template_subject ?: $post->post_title;

		// Заголовки
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', wp_specialchars_decode( $sender_name ), $sender_email ),
			'List-Unsubscribe: <' . $unsubscribe_url . '>'
		];

		$sender_email = sanitize_email( $sender_email );
		$reply_to = sanitize_email( $reply_to );
		if ( is_email( $reply_to ) && $reply_to !== $sender_email ) {
			$headers[] = sprintf( 'Reply-To: %s', $reply_to );
		}

		// удалим фильтры, которые могут изменять заголовок $headers
		// remove_all_filters( 'wp_mail_from' );
		// remove_all_filters( 'wp_mail_from_name' );


		$plugin_virtual_mode = ENGO_Options::get( 'engo_plugin_virtual_mode', 'disabled' );
		if ( $plugin_virtual_mode === 'enabled' ) {
			$sent_result = true;
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; VIRTUAL_MODE: %2$s; %3$s: %4$s; %5$s: %6$s',
				$mailing_id,
				__( 'Real email sending is disabled', 'envelope-go' ),
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
		} else {
			// Отправка
			$sent_result = wp_mail( $email, $subject, $mail_content, $headers );

			// Логируем
			ENGO_Email_Tracker::save_mail_status( $campaign_id, $email, $user_id, $token, $sent_result, $email_template_id );
		}

		if ( true === $sent_result ) {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; %2$s `%3$s` (user ID = %4$s); %5$s: %6$s; %7$s: %8$s',
				$mailing_id,
				__( 'The email was sent to', 'envelope-go' ),
				$email,
				$user_id,
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			return true;
		} else {
			return sprintf( '%s wp_mail (%s)', __( 'Error during function operation', 'envelope-go' ), $email );
		}

	}

	/**
	 * Проверяет, отписан ли пользователь.
	 *
	 * Проверяет:
	 * - По email в таблице `engo_unsubscribe_list`
	 * - По user_meta (если user_id > 0)
	 *
	 * @param string $email
	 * @param int|null $user_id
	 * 
	 * @return bool
	 */
	private static function is_user_unsubscribed( string $email, ?int $user_id = null ) {

		global $wpdb;

		$table = $wpdb->prefix . 'engo_unsubscribe_list';

		// Проверка по email в общей таблице
		$is_unsubscribed = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table WHERE email = %s",
			sanitize_email( $email )
		) );

		if ( $is_unsubscribed ) {
			return true;
		}

		// Дополнительно: если есть user_id — проверить meta
		if ( $user_id ) {
			$meta = get_user_meta( $user_id, 'engo_unsubscribed', true );
			if ( $meta === 'yes' ) {
				return true;
			}
		}

		return false;

	}

	/**
	 * Возвращает шапку письма.
	 * 
	 * @return string
	 */
	private static function get_email_header() {

		return '<html lang="ru-RU" style="margin:0;padding:0"><head>
			<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<meta http-equiv="X-UA-Compatible" content="IE=edge" />
			<meta name="format-detection" content="telephone=no" /></head>';

	}

	/**
	 * Возвращает стили для письма.
	 * 
	 * @return string
	 */
	private static function get_email_style_css() {

		return '<style type="text/css">@media screen and (max-width: 480px) {.engo_button {width:100% !important;}}
		@media screen and (max-width: 599px) {.engo_header {padding: 10px 20px;} 
		.engo_button {width: 100% !important; padding: 5px 0 !important; box-sizing:border-box !important;} 
		div, .engo_cols-two, .engo_cols-three {max-width: 100% !important;}}</style>';

	}

	/**
	 * Возвращает футер.
	 * 
	 * @return string
	 */
	private static function get_email_footer() {

		return '</html>';

	}

}
/* Дебаг wp_mail: Как перехватить ошибки возникшие при отправке письма
https://wp-kama.ru/function/wp_mail#example_41420 
add_action( 'wp_mail_failed', 'mail_failed_error_log' );
function mail_failed_error_log( \WP_Error $wp_error ) {
	global $phpmailer;

	$err_data = json_encode( $wp_error->get_error_data(), JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE );
	$msg = <<<MSG
		wp_email() Error:
		- PHPMailer ErrorInfo: {$phpmailer->ErrorInfo}
		- WP_Error Message: {$wp_error->get_error_message()}
		- WP_Error Error Data: {$err_data}
		MSG;

	error_log( $msg );
}
*/
