<?php defined( 'WPINC' ) || exit;

/**
 * Интеграция с WooCommerce: отслеживание конверсий.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.5.0 (07-09-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/woocommerce
 */

/**
 * Интеграция с WooCommerce: отслеживание конверсий.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/woocommerce
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_WooCommerce_Integration {

	/**
	 * Инициализация хуков.
	 * 
	 * @param ENGO_Loader $loader The loader object responsible for managing WordPress hooks.
	 * 
	 * @return void
	 */
	public function init_hooks( $loader ) {

		$loader->add_action( 'woocommerce_thankyou', $this, 'save_conversion_on_thankyou' );

		// Добавляем хук на смену статуса на "Processing" и "Completed"
		// Эти хуки срабатывают даже при Webhooks и AJAX
		$loader->add_action( 'woocommerce_order_status_processing', $this, 'save_conversion_on_status_change' );
		$loader->add_action( 'woocommerce_order_status_completed', $this, 'save_conversion_on_status_change' );

	}

	/**
	 * Сохраняет конверсию при успешном заказе.
	 *
	 * @param int $order_id
	 * 
	 * @return void
	 */
	public function save_conversion_on_thankyou( $order_id ) {

		// Пытаемся получить токен
		$token = null;

		if ( ! empty( $_COOKIE['engo_conversion_token'] ) ) {
			$token = sanitize_text_field( $_COOKIE['engo_conversion_token'] );
		} elseif ( session_id() && ! empty( $_SESSION['engo_conversion_token'] ) ) {
			$token = sanitize_text_field( $_SESSION['engo_conversion_token'] );
		}

		if ( ! $token ) {
			return; // Не из письма — не трекаем
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$total = $order->get_total();

		// Фиксируем конверсию
		if ( class_exists( 'ENGO_Email_Tracker' ) ) {
			ENGO_Email_Tracker::mark_conversion( $token, $order_id, $total );

			// Сохраняем мета-данные заказа, чтобы не повторяться
			$order->update_meta_data( 'engo_conversion_token', $token );
			$order->save();
		}

		// Очищаем метку
		$this->cleanup_tracking_token( $token, $order->get_billing_email() );

	}

	/**
	 * Общий метод для проверки конверсии при смене статуса.
	 * 
	 * @param int $order_id
	 * 
	 * @return void
	 */
	public function save_conversion_on_status_change( $order_id ) {

		// Проверяем, не была ли конверсия уже учтена ранее
		if ( get_post_meta( $order_id, 'engo_conversion_token', true ) ) {
			return;
		}

		// Получаем токен из текущей сессии или cookie
		$token = null;

		if ( ! empty( $_COOKIE['engo_conversion_token'] ) ) {
			$token = sanitize_text_field( $_COOKIE['engo_conversion_token'] );
		} elseif ( isset( $_SESSION['engo_conversion_token'] ) ) {
			$token = sanitize_text_field( $_SESSION['engo_conversion_token'] );
		}

		// Если токена нет, проверяем, не привязан ли он к Email покупателя
		// (этот токен был сохранен в момент клика по ссылке из письма)
		if ( ! $token ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$billing_email = $order->get_billing_email();
				if ( $billing_email ) {
					// Ищем токен, который был привязан к этому email при клике
					$token = get_transient( 'engo_token_from_email_click_' . $billing_email );
				}
			}
		}

		// Если токена так и нет, значит покупка не из этой рассылки
		if ( ! $token ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( $order ) {
			$total = $order->get_total();

			// Фиксируем конверсию
			if ( class_exists( 'ENGO_Email_Tracker' ) ) {
				ENGO_Email_Tracker::mark_conversion( $token, $order_id, $total );

				// Сохраняем мета-данные заказа, чтобы не повторяться
				$order->update_meta_data( 'engo_conversion_token', $token );
				$order->save();
			}

			// Очищаем метки
			$this->cleanup_tracking_token( $token );
		}

	}

	/**
	 * Вспомогательная функция очистки.
	 * 
	 * @param string $token Токен для очистки.
	 * @param string $email Email пользователя (для очистки transient, опционально).
	 * 
	 * @return void
	 */
	private function cleanup_tracking_token( $token, $email = null ) {

		// 1. Очистка сессии, если токен совпадает
		if ( session_id() && isset( $_SESSION['engo_conversion_token'] ) ) {
			if ( $_SESSION['engo_conversion_token'] === $token ) {
				unset( $_SESSION['engo_conversion_token'] );
			}
		}

		// 2. Очистка куки
		if ( isset( $_COOKIE['engo_conversion_token'] ) ) {
			setcookie( 'engo_conversion_token', '', time() - 3600, '/' );
		}

		// 3. Очистка transient-ов (если передан email)
		// Если email известен, удаляем конкретный transient, чтобы не ждать TTL
		if ( ! empty( $email ) ) {
			delete_transient( 'engo_token_from_email_click_' . $email );
		}

	}

}