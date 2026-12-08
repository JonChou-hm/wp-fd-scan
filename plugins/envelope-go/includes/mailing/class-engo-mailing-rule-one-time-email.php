<?php defined( 'WPINC' ) || exit;

/**
 * Запускает отправку писем в цикле для правила `one_time_email`.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.1 (03-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Запускает отправку писем в цикле для правила `one_time_email`.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Mailing_Rule_One_Time_Email {

	use ENGO_T_Skip_Reasons;

	/**
	 * Mailing ID.
	 * 
	 * @access private
	 * @var string
	 */
	private $mailing_id; // или public, если нужно

	/**
	 * The maximum number of email messages sent in one minute.
	 * 
	 * @access private
	 * @var int
	 */
	private $emails_per_minute_limit; // или public, если нужно

	/**
	 * Constructor.
	 *
	 * @param string $mailing_id Mailing ID.
	 */
	public function __construct( string $mailing_id, int $emails_per_minute_limit ) {

		$this->mailing_id = $mailing_id;
		$this->emails_per_minute_limit = $emails_per_minute_limit;

	}

	/**
	 * Запускает отправку писем в цикле.
	 * 
	 * @return bool
	 */
	public function run() {

		// Получаем индекс последнего отправленного письма
		$last_email_index = (int) ENGO_Options::get(
			'engo_last_email_index_' . $this->get_mailing_id(),
			0
		);

		$total_recipients_count = $this->get_total_recipients_count();

		// Сохраняем полный размер списка для колонки Summary в таблице рассылок
		ENGO_Options::update(
			'engo_total_recipients_' . $this->get_mailing_id(),
			(string) $total_recipients_count,
			'no'
		);

		// Если всё отправлено
		if ( $last_email_index >= $total_recipients_count ) {
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s ($last_email_index = %3$s); %4$s: %5$s; %6$s: %7$s',
				$this->get_mailing_id(),
				__( 'All emails have been sent', 'envelope-go' ),
				$last_email_index,
				__( 'File', 'envelope-go' ),
				'class-engo-mailing-rule-one-time-email.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			$this->stop( 'success', 'completed' );
			return true;
		}

		// Получаем следующую порцию
		$recipients = $this->get_user_ids( $last_email_index );
		$recipients_arr = $recipients['send_ids'];

		$email_template_id = ENGO_Options::settings_get( 'engo_email_template', -1, $this->get_mailing_id(), 'engo' );

		if ( $email_template_id <= -1 ) {
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; ERROR: %2$s; %3$s: %4$s; %5$s: %6$s',
				$this->get_mailing_id(),
				__( 'No template set', 'envelope-go' ),
				__( 'File', 'envelope-go' ),
				'class-engo-mailing-rule-one-time-email.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			$this->stop( 'error', 'failed' );
			return false;
		}

		$planning_result = ENGO_Cron_Manager::cron_sending_emails_task_planning( $this->get_mailing_id(), 15 );
		if ( false === $planning_result ) {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; ERROR: %2$s `engo_cron_process_sending_emails` %3$s; %4$s: %5$s; %6$s: %7$s',
				$this->get_mailing_id(),
				__( 'Failed to schedule a CRON task', 'envelope-go' ),
				__( 'in the process of sending emails', 'envelope-go' ),
				__( 'File', 'envelope-go' ),
				'class-engo-mailing-rule-one-time-email.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
		}

		if ( empty( $recipients_arr ) ) {
			$new_email_index = $last_email_index + (int) $this->get_emails_per_minute_limit();
			ENGO_Options::update(
				'engo_last_email_index_' . $this->get_mailing_id(),
				(string) $new_email_index,
				'no'
			);
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; NOTICE: %2$s, $new_email_index = %3$s; %4$s: %5$s; %6$s: %7$s',
				$this->get_mailing_id(),
				__( 'No more recipients found', 'envelope-go' ),
				$this->get_emails_per_minute_limit(),
				$new_email_index,
				'class-engo-mailing-rule-one-time-email.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			return false;
		}

		$time_start = time();
		$email_processed_count = 0;
		foreach ( $recipients_arr as $user_id ) {
			$user_id = (int) $user_id;

			// Отправляем через ENGO_Mailer
			$sent_result = ENGO_Mailer::send_to_user( [
				'user_id' => $user_id,
				'mailing_id' => $this->get_mailing_id(),
				'email_template_id' => $email_template_id
			] );

			if ( true !== $sent_result ) {
				// Логируем
				$this->set_skip_reasons_arr(
					sprintf(
						'Mailing ID #%1$s; ERROR: %2$s ID %3$s, %4$s: %5$s',
						$this->get_mailing_id(),
						__( 'Failed to send to user', 'envelope-go' ),
						$user_id,
						__( 'Reason', 'envelope-go' ),
						$sent_result
					)
				);
				ENGO_Error_Log::record( sprintf(
					'Mailing ID #%1$s; ERROR: %2$s ID %3$s; %4$s: %5$s; %6$s: %7$s; %8$s: %9$s',
					$this->get_mailing_id(),
					__( 'Failed to send to user', 'envelope-go' ),
					$user_id,
					__( 'Reason', 'envelope-go' ),
					$sent_result,
					__( 'File', 'envelope-go' ),
					'class-engo-mailing-rule-one-time-email.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );
			}

			$email_processed_count++;

			// Защита от таймаута
			$time_end = time();
			$time = $time_end - $time_start;
			if ( $time > 28 ) {
				break;
			}
		}

		// ! Пропущенные по маске занимают позиции пачки, поэтому индекс
		// ! сдвигается на отправленные + пропущенные. Иначе следующая
		// ! пачка начинается раньше и хвост уходит повторно
		$new_email_index = $last_email_index + $email_processed_count + count( $recipients['skipped_ids'] );

		ENGO_Options::update(
			'engo_last_email_index_' . $this->get_mailing_id(),
			(string) $new_email_index,
			'no'
		);

		ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; Sent: %2$s; %3$s: %4$s / %5$s; %6$s: %7$s; %8$s: %9$s',
			$this->get_mailing_id(),
			$email_processed_count,
			__( 'Progress', 'envelope-go' ),
			$new_email_index,
			$total_recipients_count,
			__( 'File', 'envelope-go' ),
			'class-engo-mailing-rule-one-time-email.php',
			__( 'Line', 'envelope-go' ),
			__LINE__
		) );

		// Если всё — останавливаем рассылку
		if ( $new_email_index >= $total_recipients_count ) {
			$this->stop( 'success', 'completed' );
			return true;
		}
		return false;

	}

	/**
	 * Stops the mailing.
	 * 
	 * @param string $reason_stop
	 * @param string $new_mailing_status
	 * 
	 * @return void
	 */
	public function stop( string $reason_stop = 'success', string $new_mailing_status = 'completed' ) {

		if ( $reason_stop === 'success' ) {
			$date_mailing_end = current_time( 'Y-m-d H:i' );
			ENGO_Options::settings_update(
				'engo_date_mailing_end',
				$date_mailing_end,
				'no',
				$this->get_mailing_id(),
				'engo'
			);
		}
		ENGO_Options::settings_update(
			'engo_mailing_status',
			$new_mailing_status,
			'no',
			$this->get_mailing_id(),
			'engo'
		);
		ENGO_Cron_Manager::clear_cron( $this->get_mailing_id() );
		do_action( 'engo_after_mailing', $this->get_mailing_id(), $reason_stop, $new_mailing_status );

	}

	/**
	 * Получает список получателей для рассылки.
	 *
	 * Возвращает структуру: кого отправлять в этой пачке и кого
	 * пропустить (исключения по email/доменам, а также пользователи
	 * без email). Пропущенные занимают позиции в offset-пространстве
	 * так же, как отправленные — `run()` обязан учесть их в счётчике,
	 * иначе пачки пересекутся и появятся дубли отправки.
	 *
	 * @param int $offset
	 *
	 * @return array {
	 *     @type int[] $send_ids    ID пользователей для отправки.
	 *     @type int[] $skipped_ids ID пропущенных пользователей.
	 * }
	 */
	private function get_user_ids( int $offset = 0 ) {

		$args = [
			'role__in' => $this->get_role_in(),
			'number' => $this->get_emails_per_minute_limit(), // -1, // все
			'fields' => 'ID',
			'offset' => (int) $offset,
			'orderby' => 'ID',   // ! стабильная сортировка: соседние пачки
			'order' => 'ASC'     // ! больше не перекрываются на границе
		];

		// проверим наличие фильтрации юзеров по купленным товарам
		$product_ids = $this->get_mailing_product_filter();
		if ( ! empty( $product_ids ) ) {
			$buyer_ids = $this->get_cached_buyer_ids( $product_ids );

			if ( empty( $buyer_ids ) ) {
				// Никто не покупал — никого не отправляем
				// чтобы рассылка не ушла всем подряд
				return [ 'send_ids' => [], 'skipped_ids' => [] ];
			}

			$args['include'] = $buyer_ids;
		}

		// get_users() с 'fields' => 'ID' возвращает плоский массив int[]
		$user_ids = get_users( $args );

		// Разбираем пачку на «отправить» и «пропустить»
		$result = [ 'send_ids' => [], 'skipped_ids' => [] ];
		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user || empty( $user->user_email ) || $this->is_email_excluded( $user->user_email ) ) {
				$result['skipped_ids'][] = (int) $user_id;
				ENGO_Error_Log::record( sprintf(
					'Mailing ID #%1$s; SKIP: %2$s `%3$s` (user ID = %4$s); %5$s: %6$s; %7$s: %8$s',
					$this->get_mailing_id(),
					__( 'Skip email by mask', 'envelope-go' ),
					$user ? $user->user_email : 'no user / no email',
					$user_id,
					__( 'File', 'envelope-go' ),
					'class-engo-mailing-rule-one-time-email.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );
			} else {
				$result['send_ids'][] = (int) $user_id;
			}
		}

		return $result;

	}

	/**
	 * Возвращает роли получателей согласно настройкам рассылки.
	 *
	 * Единственная точка истины для выборки и подсчёта:
	 * `get_user_ids()` и `get_total_recipients_count()` обязаны
	 * строить запросы по одному и тому же набору ролей.
	 *
	 * @return array Массив ролей.
	 */
	private function get_role_in(): array {

		$recipients = ENGO_Options::settings_get(
			'engo_recipients',
			'all_subscribers_and_subscribers',
			$this->get_mailing_id(),
			'engo'
		);

		switch ( $recipients ) {
			case 'all_customers':
			case 'all_customers_last_30_days':
				return [ 'customer' ];
			case 'all_subscribers':
				return [ 'subscriber' ];
			case 'all_subscribers_and_subscribers':
			default:
				return [ 'customer', 'subscriber' ];
		}

	}

	/**
	 * Возвращает уникальные ID пользователей (из КЭШа), купивших указанные товары.
	 *
	 * @param array $product_ids Массив ID товаров.
	 * 
	 * @return array Массив user_id (может быть пустым).
	 */
	private function get_cached_buyer_ids( array $product_ids ): array {

		sort( $product_ids );
		$cache_key = 'engo_buyers_' . md5( implode( ',', $product_ids ) . '_' . $this->get_mailing_id() );
		$buyer_ids = get_transient( $cache_key );

		if ( false === $buyer_ids ) {
			$buyer_ids = $this->get_buyers_by_products( $product_ids );
			set_transient( $cache_key, $buyer_ids, HOUR_IN_SECONDS );
		}

		return $buyer_ids;

	}

	/**
	 * Получает список исключённых email/доменов из настроек рассылки.
	 *
	 * @return array Массив строк (домены или полные адреса).
	 */
	private function get_excluded_emails(): array {

		$raw = ENGO_Options::settings_get(
			'engo_exclude_emails',
			'',
			$this->get_mailing_id(),
			'engo'
		);

		if ( empty( $raw ) ) {
			return [];
		}

		// Разбиваем по запятым, убираем пробелы, пустые значения
		$parts = array_map( 'trim', explode( ',', $raw ) );
		return array_filter( $parts, function ( $v ) {
			return ! empty( $v );
		} );

	}

	/**
	 * Извлекает домен из email.
	 *
	 * @param string $email
	 *
	 * @return string Домен в нижнем регистре или пустая строка, если email без `@`.
	 */
	private function get_email_domain( string $email ): string {

		$pos = strrpos( $email, '@' );
		return ( false === $pos ) ? '' : substr( $email, $pos + 1 );

	}

	/**
	 * Проверяет, попадает ли email под список исключений.
	 *
	 * Полные адреса (с `@`) сравниваются точно; остальное считается
	 * доменом и сравнивается с доменом email строго, целиком:
	 * маска `gmail.com` не сработает для `user@notgmail.com`.
	 * Если нужно исключать субдомены — укажите их отдельными масками
	 * (`mail.gmail.com`).
	 *
	 * @param string $email Email в любом регистре.
	 *
	 * @return bool true — email исключён из рассылки.
	 */
	private function is_email_excluded( string $email ): bool {

		$excluded = $this->get_excluded_emails();
		if ( empty( $excluded ) ) {
			return false;
		}

		$email = strtolower( trim( $email ) );
		$domain = $this->get_email_domain( $email );

		foreach ( $excluded as $exclude_item ) {
			$exclude_item = strtolower( trim( $exclude_item ) );
			if ( empty( $exclude_item ) ) {
				continue;
			}

			if ( strpos( $exclude_item, '@' ) !== false ) {
				// Полный адрес — точное сравнение
				if ( $email === $exclude_item ) {
					return true;
				}
			} elseif ( $domain !== '' && $domain === $exclude_item ) {
				// Домен — строгое сравнение целиком
				return true;
			}
		}

		return false;

	}

	/**
	 * Возвращает уникальные ID пользователей (НЕ из КЭШа), купивших указанные товары.
	 *
	 * @param array $product_ids Массив ID товаров.
	 * 
	 * @return array Массив user_id (может быть пустым).
	 */
	private function get_buyers_by_products( array $product_ids ): array {

		$product_ids = array_map( 'intval', $product_ids );

		if ( empty( $product_ids ) ) {
			return [];
		}

		$orders = wc_get_orders( [
			'status' => [ 'wc-completed', 'wc-processing' ],
			'limit' => -1,
			'return' => 'ids'
		] );

		$buyer_ids = [];

		foreach ( $orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! $order instanceof \WC_Order ) {
				// WC_Order_Refund — это заказы типа refund (возврат/возвратный заказ). 
				// WooCommerce создаёт отдельный заказ с типом shop_order_refund, 
				// когда оформляется возврат средств. У таких объектов класс 
				// WC_Order_Refund, который наследуется от WC_Order, но не имеет
				// get_customer_id() — он привязан к родительскому заказу.
				continue;
			}

			$customer_id = $order->get_customer_id();
			if ( ! $customer_id || in_array( $customer_id, $buyer_ids ) ) {
				continue;
			}

			foreach ( $order->get_items() as $item ) {
				$item_product_id = $item->get_product_id();
				$item_variation_id = $item->get_variation_id();

				if (
					in_array( $item_product_id, $product_ids ) ||
					in_array( $item_variation_id, $product_ids )
				) {
					$buyer_ids[] = $customer_id;
					break;
				}
			}
		}

		return $buyer_ids;

	}

	/**
	 * Получает ID товаров для фильтрации из настроек рассылки.
	 *
	 * @return array Массив integer ID товаров (пустой, если фильтр не задан).
	 */
	private function get_mailing_product_filter(): array {

		$raw = ENGO_Options::settings_get(
			'engo_products_ids',
			'',
			$this->get_mailing_id(),
			'engo'
		);

		if ( empty( $raw ) ) {
			return [];
		}

		return array_filter( array_map( 'intval', explode( ',', $raw ) ) );

	}

	/**
	 * Get the total number of recipients.
	 *
	 * Возвращает ПОЛНЫЙ размер списка получателей (роли + фильтр
	 * по товарам), без вычитания исключённых по email: пропуски
	 * учитываются в run() как позиции пачки.
	 *
	 * @return int
	 */
	public function get_total_recipients_count() {

		$args = [
			'role__in' => $this->get_role_in(),
			'number' => -1, // всё
			'fields' => 'ID',
			'count_total' => true // WordPress автоматически посчитает
		];

		// проверим наличие фильтрации юзеров по купленным товарам
		$product_ids = $this->get_mailing_product_filter();
		if ( ! empty( $product_ids ) ) {
			$buyer_ids = $this->get_cached_buyer_ids( $product_ids );

			if ( empty( $buyer_ids ) ) {
				// Никто не покупал — получателей нет
				return 0;
			}

			$args['include'] = $buyer_ids;
		}

		$users_query = new WP_User_Query( $args );
		$all_ids = $users_query->get_results();

		// Прогресс и offset живут в пространстве позиций ПО ВСЕМ
		// подходящим пользователям: исключённые занимают позицию, но
		// пропускаются в get_user_ids(). Здесь ничего не вычитаем —
		// иначе рассылка завершится раньше конца списка
		return count( $all_ids );


	}

	/**
	 * Get mailing ID.
	 * 
	 * @return string
	 */
	public function get_mailing_id() {
		return $this->mailing_id;
	}

	/**
	 * Get the maximum number of email messages sent in one minute.
	 * 
	 * @return int
	 */
	public function get_emails_per_minute_limit() {
		return (int) $this->emails_per_minute_limit;
	}

}