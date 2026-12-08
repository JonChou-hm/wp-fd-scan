<?php defined( 'WPINC' ) || exit;

/**
 * Универсальный трекер электронных писем
 *
 * Позволяет отслеживать статусы писем: отправлено, доставлено, прочитано.
 * Использует уникальный токен и пиксель-трекер для фиксации открытий.
 * Поддерживает кастомную таблицу `engo_email_logs` для хранения логов.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 */

/**
 * Универсальный трекер электронных писем.
 *
 * Реализует механизм отслеживания открытия email через пиксель-трекер.
 * Генерирует уникальные токены, сохраняет статусы писем в базе данных
 * и позволяет различать автоматическую загрузку (доставка) и реальное открытие (прочтение).
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/mailing
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Email_Tracker {

	public static $table_name;

	/**
	 * Инициализация: определяем имя таблицы.
	 */
	public static function init() {

		global $wpdb;
		self::$table_name = $wpdb->prefix . 'engo_email_logs';

	}

	/**
	 * Генерирует уникальный токен для одной отправки письма.
	 *
	 * Каждый вызов — новый токен.
	 * Не зависит от `order_id`, `user_id` или `campaign_id`.
	 * Используется как уникальный идентификатор события отправки.
	 *
	 * @return string Уникальный токен (16 символов).
	 */
	public static function generate_token() {
		return wp_generate_password( 16, false );
	}

	// === ТРЕКИНГ ОТКРЫТИЯ ===

	/**
	 * Помечает письмо как открытое по уникальному токену.
	 *
	 * Используется обработчиком пикселя (`/engo-tracking/open.png`).
	 * Находит запись в базе по токену и обновляет поле opened_at.
	 *
	 * @param string $token Уникальный токен отслеживания.
	 * 
	 * @return bool Успешно ли найдена и обновлена запись
	 */
	public static function mark_as_opened_by_token( string $token ) {

		global $wpdb;

		// Проверяем, существует ли запись с таким токеном

		// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
		$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', self::$table_name );

		// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
		$safe_table_name = '`' . $safe_table_name . '`';

		// 3. Подставляем в SQL строку
		$sql = "SELECT id, sent_at, email_status FROM " . $safe_table_name . " WHERE token = %s";

		// 4. Выполняем prepare только для данных (token)
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $token ) );

		/*$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, sent_at, email_status FROM %s WHERE token = %s",
			self::$table_name,
			$token
		) );*/

		if ( ! $row ) {
			return false; // Токен не найден
		}

		// Если уже продвинулись дальше — не откатываем статус назад
		$protected_statuses = [ 'clicked', 'converted', 'unsubscribed' ];
		if ( in_array( $row->email_status, $protected_statuses, true ) ) {
			return true; // Статус уже выше, ничего не трогаем
		}

		$sent_at = strtotime( $row->sent_at );
		$now = strtotime( current_time( 'mysql' ) );
		$diff_sec = $now - $sent_at;

		// --- Шаг 1: Обновление статуса ---
		// $update_data = [];
		// $format = [];

		// --- Определяем, что обновлять ---
		if ( $diff_sec < 6 ) {
			// Система загрузила пиксель → доставлено
			// Но только если статус ещё sent (не повышаем уже открытые обратно в доставленные)
			if ( $row->email_status === 'sent' ) {
				$result = $wpdb->update(
					self::$table_name,
					[ 'email_status' => 'delivered' ],
					[ 'token' => $token ],
					[ '%s' ],
					[ '%s' ]
				);
			} else {
				// Уже delivered или opened — не трогаем
				return true;
			}
		} else { // ? elseif ( $diff_sec >= 6 )
			// Человек открыл позже → прочитано
			$result = $wpdb->update(
				self::$table_name,
				[
					'email_status' => 'opened',
					'opened_at' => current_time( 'mysql' )
				],
				[ 'token' => $token ],
				[ '%s', '%s' ],  // формат для email_status и opened_at
				[ '%s' ]         // формат для token в WHERE
			);
		}

		// Если ничего не нужно обновлять, выходим
		if ( ! isset( $result ) ) {
			return true;
		}

		return $result !== false;

	}

	/**
	 * Помечает первый клик по ссылке в письме (не отписка).
	 *
	 * @param string $token Уникальный токен.
	 * 
	 * @return bool Успешно ли найдена и обновлена запись.
	 */
	public static function mark_content_click( string $token ) {

		global $wpdb;

		// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
		$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', self::$table_name );

		// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
		$safe_table_name = '`' . $safe_table_name . '`';

		// 3. Подставляем в SQL строку
		$sql = "SELECT id, clicked_at_content FROM " . $safe_table_name . " WHERE token = %s";

		// 4. Выполняем prepare только для данных (token)
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $token ) );

		/*
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, clicked_at_content FROM %s WHERE token = %s",
			self::$table_name,
			$token
		) );
		*/

		if ( ! $row ) {
			return false;
		}

		// Уже был клик — не обновляем
		if ( $row->clicked_at_content ) {
			return true;
		}

		$result = $wpdb->update(
			self::$table_name,
			[
				'clicked_at_content' => current_time( 'mysql' ),
				'email_status' => 'clicked'
			],
			[ 'token' => $token ],
			[ '%s', '%s' ],
			[ '%s' ]
		);

		return $result !== false;

	}

	/**
	 * Помечает отписку по токену.
	 *
	 * @param string $token Уникальный токен.
	 * 
	 * @return bool Успешно ли найдена и обновлена запись.
	 */
	public static function mark_unsubscribe( string $token ) {

		global $wpdb;

		// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
		$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', self::$table_name );

		// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
		$safe_table_name = '`' . $safe_table_name . '`';

		// 3. Подставляем в SQL строку
		$sql = "SELECT id, unsubscribed_at, email_status FROM " . $safe_table_name . " WHERE token = %s";

		// 4. Выполняем prepare только для данных (token)
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $token ) );
		/*
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, unsubscribed_at FROM %s WHERE token = %s",
			self::$table_name,
			$token
		) );
		*/

		if ( ! $row ) {
			return false;
		}

		// Уже отписан — ничего не делаем
		if ( $row->unsubscribed_at ) {
			return true;
		}

		// Если уже была конверсия — сохраняем этот статус,
		// но всё равно фиксируем отписку в unsubscribed_at
		if ( $row->email_status === 'converted' ) {
			$result = $wpdb->update(
				self::$table_name,
				[ 'unsubscribed_at' => current_time( 'mysql' ) ],
				[ 'token' => $token ],
				[ '%s' ],
				[ '%s' ]
			);
			return $result !== false;
		}

		$result = $wpdb->update(
			self::$table_name,
			[
				'unsubscribed_at' => current_time( 'mysql' ),
				'email_status' => 'unsubscribed'
			],
			[ 'token' => $token ],
			[ '%s', '%s' ],
			[ '%s' ]
		);

		return $result !== false;

	}

	/**
	 * Помечает конверсию: пользователь перешёл и купил.
	 *
	 * @param string $token Уникальный токен.
	 * @param int $order_id ID заказа.
	 * @param float $value Сумма заказа.
	 * 
	 * @return bool Успешно ли найдена и обновлена запись.
	 */
	public static function mark_conversion( string $token, int $order_id, float $value ) {

		global $wpdb;

		// 1. Гарантируем, что имя таблицы состоит только из допустимых символов
		$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', self::$table_name );

		// 2. Оборачиваем в бэктики для защиты от зарезервированных слов в MySQL
		$safe_table_name = '`' . $safe_table_name . '`';

		// 3. Подставляем в SQL строку
		$sql = "SELECT id, converted_at FROM " . $safe_table_name . " WHERE token = %s";

		// 4. Выполняем prepare только для данных (token)
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $token ) );
		/*
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, converted_at FROM %s WHERE token = %s",
			self::$table_name,
			$token
		) );
		*/

		if ( ! $row ) {
			return false;
		}

		// Уже была конверсия — не обновляем
		if ( $row->converted_at ) {
			return true;
		}

		$result = $wpdb->update(
			self::$table_name,
			[
				'converted_at' => current_time( 'mysql' ),
				'order_id' => $order_id,
				'order_value' => $value,
				'email_status' => 'converted'
			],
			[ 'token' => $token ],
			[ '%s', '%d', '%f', '%s' ],
			[ '%s' ]
		);

		return $result !== false;

	}

	// === ПИКСЕЛЬ ===

	/**
	 * Генерирует URL пикселя отслеживания.
	 *
	 * Включает только токен — безопасно.
	 *
	 * @param string $token Уникальный токен.
	 * @return string Полный URL.
	 * 
	 * @return string URL пикселя.
	 */
	public static function get_tracking_pixel_url( string $token ) {

		return add_query_arg(
			[
				'token' => $token
			],
			home_url( '/engo-tracking/open.png' )
		);

	}

	/**
	 * Обрабатывает ссылки в письме для отслеживания кликов.
	 *
	 * Пиксель открытия вставляется через `{ENGO_EMAIL_PIXEL}` в HTML-шаблоне.
	 *
	 * @param string $message Тело письма.
	 * @param string $token   Уникальный токен.
	 *
	 * @return string Письмо с отслеживаемыми ссылками.
	 */
	public static function inject_tracking( string $message, string $token ) {

		// Обрабатываем все ссылки в письме
		$tracked_message = preg_replace_callback(
			'/<a[^>]+href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/i',
			function ( $matches ) use ( $token ) {
				$original_url = $matches[1];
				$link_text = $matches[2];

				// Пропускаем служебные ссылки (отписка, например)
				if ( strpos( $original_url, 'engo-tracking' ) !== false ) {
					return $matches[0]; // не трогаем
				}

				$tracked_url = self::get_click_tracking_url( $token, $original_url );

				// Сохраняем остальные атрибуты
				$rest = str_replace( 'href="' . $original_url . '"', '', $matches[0] );
				$rest = str_replace( "href='" . $original_url . "'", '', $rest );
				$rest = preg_replace( '/<a /', '<a ', $rest ); // восстанавливаем начало

				return '<a href="' . esc_url( $tracked_url ) . '"' . substr( $rest, 2 );
			},
			$message
		);

		return $tracked_message;

	}

	/**
	 * Генерирует URL для отслеживания клика по ссылке.
	 *
	 * @param string $token Уникальный токен.
	 * @param string $url   Целевой URL (не закодированный).
	 * 
	 * @return string Закодированный URL с прокси-трекером.
	 */
	public static function get_click_tracking_url( string $token, string $url ) {

		return add_query_arg(
			[
				'token' => $token,
				'url' => urlencode( $url )
			],
			home_url( '/engo-tracking/click' )
		);

	}

	/**
	 * Сохраняет статус отправки письма.
	 *
	 * Фиксирует: email, пользователя, кампанию, токен, статус и время.
	 * Если запись с таким токеном уже существует — обновляет её.
	 *
	 * @param string $campaign_id  Идентификатор кампании (например, `free_mailing_4403`).
	 * @param string $email        Email получателя.
	 * @param int    $user_id      ID пользователя.
	 * @param string $token        Уникальный токен.
	 * @param bool   $sent_result  Результат вызова wp_mail().
	 * @param int|null $email_template_id ID шаблона письма (опционально).
	 * 
	 * @return void
	 */
	public static function save_mail_status( string $campaign_id, string $email, int $user_id, string $token, $sent_result, $email_template_id = null ) {

		global $wpdb;

		// Подготовка данных
		$data = [
			'campaign_id' => $campaign_id,
			'email_template_id' => ! empty( $email_template_id ) ? (int) $email_template_id : null,
			'email' => sanitize_email( $email ),
			'user_id' => (int) $user_id,
			'token' => $token,
			'email_status' => $sent_result ? 'sent' : 'failed',
			'sent_at' => current_time( 'mysql' )
		];

		$format = [
			'%s', // campaign_id
			'%d', // email_template_id
			'%s', // email
			'%d', // user_id
			'%s', // token
			'%s', // email_status
			'%s' // sent_at
		];

		// Проверяем, есть ли уже запись с таким токеном
		$safe_table_name = preg_replace( '/[^a-z0-9_]/i', '', self::$table_name );
		$safe_table_name = '`' . $safe_table_name . '`';
		$sql = "SELECT id FROM " . $safe_table_name . " WHERE token = %s";
		$existing_id = $wpdb->get_var( $wpdb->prepare( $sql, $token ) );
		/*
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %s WHERE token = %s",
				self::$table_name,
				$token
			)
		);
		*/

		if ( $existing_id ) {
			// Обновляем существующую запись
			$wpdb->update(
				self::$table_name,
				$data,
				[ 'token' => $token ],
				$format,
				[ '%s' ] // формат для условия WHERE
			);
		} else {
			// Вставляем новую
			$wpdb->insert( self::$table_name, $data, $format );
		}

	}

	/**
	 * Удаляет запись из лога по её ID.
	 *
	 * @param int $id ID записи в таблице.
	 * 
	 * @return bool|int Количество удаленных строк (1 при успехе, 0 или false при ошибке).
	 */
	public static function delete_by_id( int $id ) {

		global $wpdb;

		$table = self::$table_name;

		$sql = $wpdb->prepare( "DELETE FROM $table WHERE id = %d", $id );

		return $wpdb->query( $sql );

	}

	/**
	 * Удаляет запись из лога по её campaign_id.
	 *
	 * @param string $campaign_id ID кампании вида `mailing_2_template_6394` в БД.
	 * 
	 * @return bool|int Количество удаленных строк (1 при успехе, 0 или false при ошибке).
	 */
	public static function delete_by_campaign_id( string $campaign_id ) {

		global $wpdb;

		$table = self::$table_name;

		$sql = $wpdb->prepare( "DELETE FROM $table WHERE campaign_id = %s", $campaign_id );

		return $wpdb->query( $sql );

	}

	// === СТАТИСТИКА И ВЫБОРКА ДАННЫХ ===

	/**
	 * Получает список записей с пагинацией и фильтрами.
	 *
	 * @param array $filters Поддерживаемые: `email_template_id`, `order_id`, `campaign_id`, 
	 * `email`, `status`, `limit`, `offset`.
	 * 
	 * @return array ['data' => ['id', 'campaign_id', ... ], 'total' => int].
	 */
	public static function get_statistics( $filters = [] ) {

		global $wpdb;

		$table = self::$table_name;

		// Поля по умолчанию
		$limit = absint( $filters['limit'] ?? 20 );
		$offset = absint( $filters['offset'] ?? 0 );
		$search = trim( $filters['search'] ?? '' );

		// Фильтры
		$where = [];
		$args = [];

		if ( ! empty( $filters['email_template_id'] ) ) {
			$where[] = 'email_template_id = %d';
			$args[] = (int) $filters['email_template_id'];
		}

		if ( ! empty( $filters['order_id'] ) ) {
			$where[] = 'order_id = %d';
			$args[] = (int) $filters['order_id'];
		}

		if ( ! empty( $filters['campaign_id'] ) ) {
			$where[] = 'campaign_id = %s';
			$args[] = sanitize_text_field( $filters['campaign_id'] );
		}

		if ( ! empty( $filters['email'] ) ) {
			$where[] = 'email = %s';
			$args[] = sanitize_email( $filters['email'] );
		}

		if ( ! empty( $filters['email_status'] ) ) {
			$where[] = 'email_status = %s';
			$args[] = $filters['email_status'];
		}

		if ( ! empty( $search ) ) {
			$where[] = '(email LIKE %s OR campaign_id LIKE %s)';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		// Формируем WHERE
		$where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';

		// Общий запрос: количество
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table $where_sql", $args ) );

		// Запрос данных
		$args[] = $limit;
		$args[] = $offset;

		$data = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table $where_sql ORDER BY sent_at DESC LIMIT %d OFFSET %d", $args ) );

		return [
			'data' => $data,
			'total' => (int) $total
		];

	}

	/**
	 * Получает статистику по всем уникальным идентификаторам рассылок (campaign_id).
	 *
	 * Для каждой кампании вычисляется общее количество писем и распределение по статусам.
	 * Включает: `sent`, `delivered`, `opened`, `failed`, `clicked`, `converted`, 
	 * `unsubscribed` и `revenue`.
	 *
	 * @return object[] Массив объектов со статистикой по кампаниям.
	 * @psalm-return array<object{
	 *     campaign_id: string,
	 *     total: int,
	 *     sent: int,
	 *     delivered: int,
	 *     opened: int,
	 *     failed: int,
	 *     clicked: int,
	 *     converted: int,
	 *     unsubscribed: int,
	 *     revenue: float|null
	 * }>
	 **/
	public static function get_campaign_stats() {

		global $wpdb;
		$table = self::$table_name;

		return $wpdb->get_results( "SELECT 
				campaign_id,
				COUNT(*) as total,
				SUM(CASE WHEN email_status != 'failed' THEN 1 ELSE 0 END) as sent,
				SUM(CASE WHEN email_status IN ('delivered', 'opened', 'clicked', 'converted', 'unsubscribed') THEN 1 ELSE 0 END) as delivered,
				SUM(CASE WHEN email_status IN ('opened', 'clicked', 'converted', 'unsubscribed') THEN 1 ELSE 0 END) as opened,
				SUM(CASE WHEN email_status = 'failed' THEN 1 ELSE 0 END) as failed,
				SUM(CASE WHEN clicked_at_content IS NOT NULL THEN 1 ELSE 0 END) as clicked,
				SUM(CASE WHEN converted_at IS NOT NULL THEN 1 ELSE 0 END) as converted,
				SUM(CASE WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) as unsubscribed,
				SUM(order_value) as revenue
			FROM $table 
			WHERE campaign_id IS NOT NULL AND campaign_id != ''
			GROUP BY campaign_id
			ORDER BY total DESC" );

	}

	/**
	 * Получает все уникальные email_template_id и статистику по ним.
	 *
	 * @return array Список с количеством писем и статусами.
	 */
	public static function get_template_stats() {

		global $wpdb;

		$table = self::$table_name;

		return $wpdb->get_results( "SELECT 
				email_template_id,
				COUNT(*) as total,
				SUM(CASE WHEN email_status = 'sent' THEN 1 ELSE 0 END) as sent,
				SUM(CASE WHEN email_status = 'delivered' THEN 1 ELSE 0 END) as delivered,
				SUM(CASE WHEN email_status = 'opened' THEN 1 ELSE 0 END) as opened,
				SUM(CASE WHEN email_status = 'failed' THEN 1 ELSE 0 END) as failed
			FROM $table 
			WHERE email_template_id IS NOT NULL AND email_template_id != 0
			GROUP BY email_template_id
			ORDER BY total DESC
		" );

	}

	/**
	 * Получает статистику по заказам (если используется order_id).
	 *
	 * @return array
	 */
	public static function get_order_stats() {

		global $wpdb;

		$table = self::$table_name;

		return $wpdb->get_results( "SELECT 
				order_id,
				COUNT(*) as total,
				SUM(CASE WHEN email_status = 'opened' THEN 1 ELSE 0 END) as opened
			FROM $table 
			WHERE order_id IS NOT NULL AND order_id != 0
			GROUP BY order_id
			ORDER BY total DESC
		" );

	}

	/**
	 * Получает статистику по email-адресам (повторные рассылки, активность).
	 *
	 * @return array
	 */
	public static function get_email_stats() {

		global $wpdb;

		$table = self::$table_name;

		return $wpdb->get_results( "SELECT 
				email,
				COUNT(*) as total_sent,
				SUM(CASE WHEN email_status = 'opened' THEN 1 ELSE 0 END) as total_opened
			FROM $table 
			WHERE email IS NOT NULL
			GROUP BY email
			ORDER BY total_sent DESC
			LIMIT 100
		" );

	}

	/**
	 * Возвращает статистику вовлечённости по кампаниям с расчётом CTOR.
	 *
	 * Открытие = открыт пиксель ИЛИ был клик (клик возможен без загрузки картинок).
	 * CTOR = клики / открытия.
	 *
	 * @param int|null $min_age_hours Минимальный возраст кампании в часах.
	 * Молодым рассылкам даём накопить события; null — без ограничения.
	 *
	 * @return object[] { campaign_id, sent, opened, clicked, ctor }
	 */
	public static function get_ctor_stats( $min_age_hours = 48 ) {

		global $wpdb;
		$table = self::$table_name;

		$having = '';
		$args = [];

		if ( $min_age_hours !== null ) {
			$having = 'HAVING MIN(sent_at) < DATE_SUB( %s, INTERVAL %d HOUR )';
			$args = [ current_time( 'mysql' ), (int) $min_age_hours ];
		}

		return $wpdb->get_results( $wpdb->prepare(
				"SELECT
				campaign_id,
				SUM(CASE WHEN email_status != 'failed' THEN 1 ELSE 0 END) as sent,
				SUM(CASE WHEN opened_at IS NOT NULL OR clicked_at_content IS NOT NULL THEN 1 ELSE 0 END) as opened,
				SUM(CASE WHEN clicked_at_content IS NOT NULL THEN 1 ELSE 0 END) as clicked
			FROM {$table}
			WHERE campaign_id IS NOT NULL AND campaign_id != ''
			GROUP BY campaign_id
			{$having}",
				$args
		) );

	}

}

// Инициализация
ENGO_Email_Tracker::init();
