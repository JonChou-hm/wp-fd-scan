<?php defined( 'WPINC' ) || exit;

/**
 * CRON task management for the Envelope Go plugin.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.1 (03-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/cron
 */

/**
 * Class for managing CRON tasks related to mailing.
 *
 * Responsible for:
 * - Scheduling the start of mailing
 * - Step-by-step mailing
 * - Registration of custom cron intervals
 *
 * @package    ENGO
 * @subpackage ENGO/includes/cron
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Cron_Manager {

	/**
	 * Registers all hooks related to this component through the given loader.
	 *
	 * This method sets up the functionality of the current module by attaching callbacks for:
	 * - Adding custom cron schedules (e.g. every minute, every three hours).
	 * - Starting the full mailing creation process via CRON.
	 * - Executing incremental mailing generation every minute until complete.
	 * 
	 * Each hook is registered with proper priority and context via the loader, ensuring
	 * reliable and organized integration with the WordPress hook system.
	 *
	 * @access  public
	 *
	 * @param ENGO_Loader $loader The loader instance responsible for managing WordPress actions and filters.
	 *
	 * @return void
	 */
	public function init_hooks( ENGO_Loader $loader ) {

		// Add cron intervals to WordPress
		$loader->add_action( 'cron_schedules', $this, 'add_cron_intervals' );

		// этот крон срабатывает в момент запуска рассылки
		$loader->add_action( 'engo_cron_start_sending_emails', $this, 'do_start_sending_emails' );

		// этот крон срабатывает в процессе рассылки писем. вызывается кроном `engo_cron_start_sending_emails`
		$loader->add_action( 'engo_cron_process_sending_emails', $this, 'do_it_every_minute' );

		// этот крон срабатывает в процессе рассылки писем типа Post-purchase automated email
		// вызывается кроном `cron_planing_mailing_process`
		$loader->add_action( 'engo_cron_process_sending_every_day', $this, 'do_it_every_minute' );

		// этот крон срабатывает в процессе рассылки писем. вызывается `andle_new_user_registration`
		$loader->add_action( 'engo_cron_send_series_email_to_user', $this, 'do_send_series_email_to_user', 10, 4 );

	}

	/**
	 * Add cron intervals to WordPress. Function for `cron_schedules` action-hook.
	 * 
	 * @param array $schedules
	 * 
	 * @return array
	 */
	public function add_cron_intervals( $schedules ) {

		$schedules['every_minute'] = [
			'interval' => 60,
			'display' => __( 'Every minute', 'envelope-go' )
		];
		return $schedules;

	}

	/**
	 * Крон планирует рассылку.
	 * 
	 * @param string $mailing_id
	 * @param int $delay_second Scheduling task CRON in N seconds.
	 * 
	 * @return bool|WP_Error
	 */
	public static function cron_planing_mailing_process( $mailing_id, int $delay_second = 0 ) {

		$planning_result = false;
		$engo_mailing_status = ENGO_Options::settings_get(
			'engo_mailing_status',
			'enabled',
			$mailing_id,
			'engo'
		);
		// ! Сбрасываем индекс только при новом запуске.
		// ! `paused` — возобновление после паузы, `in_progress` — рассылка
		// ! уже идёт (повторный клик по кнопке запуска). В обоих случаях
		// ! продолжаем с сохранённого места, а не с нуля.
		if ( ! in_array( $engo_mailing_status, [ 'paused', 'in_progress' ], true ) ) {
			ENGO_Options::update(
				'engo_last_email_index_' . $mailing_id,
				0
			);
		}

		ENGO_Cron_Manager::clear_cron( $mailing_id, [ 'engo_cron_start_sending_emails' ] );
		if ( ! wp_next_scheduled( 'engo_cron_start_sending_emails', [ $mailing_id ] ) ) {
			$cron_start_time = ENGO_Options::settings_get(
				'engo_cron_start_time',
				'now',
				$mailing_id,
				'engo'
			);
			switch ( $cron_start_time ) {
				case 'now':

					$cron_interval = current_time( 'timestamp', 1 ) + 2; // добавим 2 сек

					break;
				default:

					$gmt_offset = (float) get_option( 'gmt_offset' );
					$offset_in_seconds = $gmt_offset * 3600;
					$cron_interval = strtotime( $cron_start_time ) - $offset_in_seconds;
					if ( $cron_interval < current_time( 'timestamp', 1 ) ) {
						// если нужный час уже прошел. запланируем на следующие сутки
						$cron_interval = $cron_interval + 86400;
					}
			}

			// Определяем тип рассылки
			$mailing_rules = ENGO_Options::settings_get(
				'engo_mailing_rules',
				'one_time_email',
				$mailing_id,
				'engo'
			);
			if ( $mailing_rules === 'post_purchase_automated_email' ) {
				// Ежедневная повторяющаяся задача
				// ! проверка строго с теми же аргументами, что и планирование ниже:
				// ! событие `hook + [mailing_id]` и событие `hook` без аргументов —
				// ! для WordPress разные события, без аргументов проверка всегда
				// ! вернёт false и дубли будут накапливаться
				if ( ! wp_next_scheduled( 'engo_cron_process_sending_every_day', [ $mailing_id ] ) ) {
					$planning_result = wp_schedule_event(
						$cron_interval + $delay_second,
						'daily', // будет повторяться каждый день
						'engo_cron_process_sending_every_day',
						[ $mailing_id ]
					);
				}
				self::update_mailing_status( $mailing_id, 'in_progress' );
			} else {
				// планируем крон-задачу на начало рассылки в нужный час. Однократная задача
				$planning_result = wp_schedule_single_event(
					$cron_interval + $delay_second,
					'engo_cron_start_sending_emails',
					[ $mailing_id ]
				);
			}

		}

		return $planning_result;

	}

	/**
	 * Планирует серию писем для нового пользователя при его регистрации.
	 *
	 * Этот метод вызывается при срабатывании хука `user_register`.
	 * Проверяет, активна ли рассылка типа "email_series" с указанным $mailing_id,
	 * и если да — планирует цепочку писем (onboarding series) для этого пользователя
	 * с учётом задержек между шагами.
	 *
	 * Используется для сценариев:
	 * - Приветственная серия после регистрации.
	 * - Онбординг-цепочка.
	 * - Персонализированная автоматическая рассылка.
	 *
	 * Каждое письмо в серии запланировано как отдельное CRON-событие
	 * через `wp_schedule_single_event()` с привязкой к времени регистрации.
	 *
	 * @hooked user_register - на событие регистрации пользователя
	 *
	 * @param string $mailing_id Уникальный идентификатор рассылки, строка из чисел (например, '5').
	 * @param int    $user_id    ID только что зарегистрированного пользователя.
	 *
	 * @return void
	 *
	 * @uses ENGO_Options::settings_get()     Для получения статуса рассылки.
	 * @uses ENGO_Mailing_Rule_Email_Series   Для получения плана задержек между письмами.
	 * @uses wp_schedule_single_event()       Для планирования каждого шага серии.
	 *
	 * @example
	 * // При регистрации пользователя:
	 * do_action( 'user_register', $user_id );
	 * // → вызывает cron_planing_mailing_process_for_user( $mailing_id, $user_id )
	 *
	 * @see class-engo-mailing-rule-email-series.php::get_schedule_plan()
	 * @see class-engo-cron-manager.php::init_hooks() - регистрация хука
	 */
	public static function cron_planing_mailing_process_for_user( $mailing_id, $user_id ) {

		// Проверяем, активна ли серия писем
		$status = ENGO_Options::settings_get(
			'engo_mailing_status',
			'enabled',
			$mailing_id,
			'engo'
		);

		if ( $status !== 'in_progress' ) {
			return;
		}

		$rule = new ENGO_Mailing_Rule_Email_Series( $mailing_id );
		$plan = $rule->get_schedule_plan(); // получаем задержки: +0, +1, +3 дня и т.д.

		$start_timestamp = current_time( 'timestamp', true ); // GMT

		foreach ( $plan as $task ) {
			$send_at = $start_timestamp + ( $task['delay_seconds'] ?? 0 );
			wp_schedule_single_event(
				$send_at,
				'engo_cron_send_series_email_to_user',
				[
					'mailing_id' => $mailing_id,
					'user_id' => $user_id,
					'step' => $task['step'],
					'email_template_id' => $task['template_id']
				]
			);
		}

	}

	/**
	 * The function responsible for starting the sending emails.
	 * Function for `engo_cron_start_sending_emails` action-hook.
	 * 
	 * @param string $mailing_id
	 * 
	 * @return void
	 */
	public static function do_start_sending_emails( $mailing_id ) {

		ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
			$mailing_id,
			__( 'The CRON task for sending emails has started', 'envelope-go' ),
			__( 'File', 'envelope-go' ),
			'class-engo-cron-manager.php',
			__( 'Line', 'envelope-go' ),
			__LINE__
		) );

		$mailing_rules = ENGO_Options::settings_get(
			'engo_mailing_rules',
			'one_time_email',
			$mailing_id,
			'engo'
		);

		switch ( $mailing_rules ) {
			case 'one_time_email':

				$planning_result = self::cron_sending_emails_task_planning( $mailing_id, 5 );
				if ( false === $planning_result ) {
					ENGO_Error_Log::record( sprintf(
						'Mailing ID #%1$s; ERROR: %2$s `engo_cron_process_sending_emails`; %3$s: %4$s; %5$s: %6$s',
						$mailing_id,
						__( 'Failed to schedule a CRON task', 'envelope-go' ),
						__( 'File', 'envelope-go' ),
						'class-engo-cron-manager.php',
						__( 'Line', 'envelope-go' ),
						__LINE__
					) );
				} else {
					ENGO_Error_Log::record( sprintf(
						'Mailing ID #%1$s; %2$s `engo_cron_process_sending_emails`; %3$s: %4$s; %5$s: %6$s',
						$mailing_id,
						__( 'Successful CRON task planning', 'envelope-go' ),
						__( 'File', 'envelope-go' ),
						'class-engo-cron-manager.php',
						__( 'Line', 'envelope-go' ),
						__LINE__
					) );
					self::update_mailing_status( $mailing_id, 'in_progress' );
				}

				break;
			case 'email_series':

				self::update_mailing_status( $mailing_id, 'in_progress' );

				break;
			default:
				// Неизвестный тип правил рассылки
				ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s `%3$s`; %4$s: %5$s; %6$s: %7$s',
					$mailing_id,
					__( 'Unknown rule', 'envelope-go' ),
					$mailing_rules,
					__( 'File', 'envelope-go' ),
					'class-engo-cron-manager.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );

				return;
		}

		// общая логика старта рассылок
		$date_mailing_start = current_time( 'Y-m-d H:i' );
		ENGO_Options::settings_update(
			'engo_date_mailing_start',
			$date_mailing_start,
			'no',
			$mailing_id,
			'engo'
		);

	}

	/**
	 * Вспомогательный метод для обновления статуса рассылки.
	 * 
	 * @param string $mailing_id
	 * @param string $status
	 * 
	 * @return void
	 */
	private static function update_mailing_status( $mailing_id, string $status ) {

		ENGO_Options::settings_update(
			'engo_mailing_status',
			$status,
			'no',
			$mailing_id,
			'engo'
		);

	}

	/**
	 * The function is called every minute until the mailing is interrupted.
	 * Function for `engo_cron_process_sending_emails` action-hook.
	 * 
	 * @param string $mailing_id
	 * 
	 * @return string
	 */
	public function do_it_every_minute( $mailing_id ) {

		ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s `engo_cron_process_sending_emails`; %3$s: %4$s; %5$s: %6$s',
			$mailing_id,
			__( 'The CRON task started', 'envelope-go' ),
			__( 'File', 'envelope-go' ),
			'class-engo-cron-manager.php',
			__( 'Line', 'envelope-go' ),
			__LINE__
		) );

		$start_time = microtime( true );

		$mailing_status = ENGO_Options::settings_get(
			'engo_mailing_status',
			'enabled',
			$mailing_id,
			'engo'
		);
		if ( in_array( $mailing_status, [ 'paused', 'completed', 'failed' ], true ) ) {
			// ! Рассылка на паузе или завершена: тик не выполняется и НЕ планирует
			// ! следующий. Цепочка тиков естественным образом обрывается — уже
			// ! запланированное событие сработает один раз и умрёт здесь.
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s `%3$s`; %4$s: %5$s; %6$s: %7$s',
				$mailing_id,
				__( 'Mailing is paused or finished. Skipping tick', 'envelope-go' ),
				$mailing_status,
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			return microtime( true ) - $start_time;
		}

		// защита от двойного запуска
		if ( get_transient( "engo_mailing_lock_{$mailing_id}" ) ) {
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
				$mailing_id,
				__( 'Already running. Skipping', 'envelope-go' ),
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			return $execution_time = microtime( true ) - $start_time;
		}
		set_transient( "engo_mailing_lock_{$mailing_id}", true, 5 * MINUTE_IN_SECONDS );

		try {
			$mailing_process = new ENGO_Mailing_Process( $mailing_id );
			$mailing_process->run();

			// ? Гигачат предложил: убрав планирование крона из run()
			// $mailing_process = new ENGO_Mailing_Process( $mailing_id );
			// $completed = $mailing_process->run(); // ← true, если завершено
			// if ( ! $completed && $mailing_status === 'in_progress' ) {
			// 	if ( ! wp_next_scheduled( 'engo_cron_process_sending_emails', [ $mailing_id ] ) ) {
			// 		wp_schedule_single_event(
			// 			time() + 60,
			// 			'engo_cron_process_sending_emails',
			// 			[ $mailing_id ]
			// 		);
			// 	}
			// }
		} catch (\Throwable $e) {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; ERROR in run() (calling from do_it_every_minute): %2$s; File: %3$s; Line: %4$s',
				$mailing_id,
				$e->getMessage(),
				$e->getFile(),
				$e->getLine()
			) );
			ENGO_Options::settings_update( 'engo_mailing_status', 'failed', 'no', $mailing_id, 'engo' );
		}

		delete_transient( "engo_mailing_lock_{$mailing_id}" );
		// end защита от двойного запуска

		$execution_time = microtime( true ) - $start_time;

		ENGO_Error_Log::record( sprintf(
			'Mailing ID #%1$s; %2$s: %.3f sec; %3$s: %4$s; %5$s: %6$s',
			$mailing_id,
			__( 'The CRON task completed in', 'envelope-go' ),
			$execution_time,
			__( 'File', 'envelope-go' ),
			'class-engo-cron-manager.php',
			__LINE__
		) );
		return $execution_time;

	}

	/**
	 * Cron sending emails (cron sborki) task planning.
	 * 
	 * @param string $mailing_id
	 * @param int $delay_second Scheduling task CRON in N seconds.
	 * 
	 * @return bool|WP_Error
	 */
	public static function cron_sending_emails_task_planning( $mailing_id, $delay_second = 5 ) {

		ENGO_Cron_Manager::clear_cron( $mailing_id, [ 'engo_cron_process_sending_emails' ] );
		if ( ! wp_next_scheduled( 'engo_cron_process_sending_emails', [ $mailing_id ] ) ) {
			$planning_result = wp_schedule_single_event(
				current_time( 'timestamp', 1 ) + $delay_second, // добавим 5 секунд
				'engo_cron_process_sending_emails',
				[ $mailing_id ]
			);
		} else {
			// TODO: false — это ошибка? Или просто «уже запланировано»?
			// TODO: Лучше возвращать true, если задача уже есть: return true; // уже запланировано
			$planning_result = false;
		}

		return $planning_result;

	}

	/**
	 * Обработчик отправки одного письма из серии — для конкретного пользователя.
	 *
	 * @param string|int $mailing_id          ID рассылки.
	 * @param int        $user_id             ID пользователя.
	 * @param int        $step                Номер шага в серии.
	 * @param int        $email_template_id   ID шаблона письма.
	 * 
	 * @return void
	 */
	public function do_send_series_email_to_user( $mailing_id, $user_id, $step, $email_template_id ) {

		ENGO_Error_Log::record( sprintf(
			'do_send_series_email_to_user called; mailing_id=%s, user_id=%d, step=%d, email_template_id=%d',
			$mailing_id,
			$user_id,
			$step,
			$email_template_id
		) );

		if (
			empty( $mailing_id ) ||
			! is_numeric( $user_id ) || $user_id <= 0 ||
			! is_numeric( $step ) || $step <= 0 ||
			! is_numeric( $email_template_id ) || $email_template_id <= 0
		) {
			ENGO_Error_Log::record( sprintf(
				'Invalid args — skipping. Received: mailing_id=%s, user_id=%s, step=%s, email_template_id=%s',
				print_r( $mailing_id, true ),
				print_r( $user_id, true ),
				print_r( $step, true ),
				print_r( $email_template_id, true )
			) );
			return;
		}

		$mailing_id = (string) $mailing_id;
		$user_id = (int) $user_id;
		$step = (int) $step;
		$email_template_id = (int) $email_template_id;

		// Блокировка параллельного запуска
		$lock_key = "engo_series_user_lock_{$mailing_id}_user_{$user_id}_step_{$step}";
		if ( get_transient( $lock_key ) ) {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; %2$s #%3$s %4$s #%5$s %6$s; %7$s: %8$s; %9$s: %10$s',
				$mailing_id,
				__( 'Step', 'envelope-go' ),
				$step,
				__( 'for user', 'envelope-go' ),
				$$user_id,
				__( 'is already running. Skipping', 'envelope-go' ),
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			return;
		}
		set_transient( $lock_key, true, 10 * MINUTE_IN_SECONDS );

		ENGO_Error_Log::record( sprintf(
			'Mailing ID #%1$s; %2$s #%3$s %4$s #%5$s (email_template_id %6$s); %7$s: %8$s; %9$s: %10$s',
			$mailing_id,
			__( 'Sending step', 'envelope-go' ),
			$step,
			__( 'to user', 'envelope-go' ),
			$user_id,
			$email_template_id,
			__( 'File', 'envelope-go' ),
			'class-engo-cron-manager.php',
			__( 'Line', 'envelope-go' ),
			__LINE__
		) );

		// Проверяем, существует ли пользователь и не отписан ли он
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			delete_transient( $lock_key );
			return;
		}

		// Отправляем письмо
		$sent = ENGO_Mailer::send_to_user( [
			'user_id' => $user_id,
			'mailing_id' => $mailing_id,
			'email_template_id' => $email_template_id,
			'series_step' => $step // можно использовать для аналитики
		] );

		if ( true === $sent ) {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; SUCCESS: %2$s #%3$s %4$s #%5$s (email_template_id %6$s); %7$s: %8$s; %9$s: %10$s',
				$mailing_id,
				__( 'Sending step', 'envelope-go' ),
				$step,
				__( 'to user', 'envelope-go' ),
				$user_id,
				$email_template_id,
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
		} else {
			ENGO_Error_Log::record( sprintf(
				'Mailing ID #%1$s; ERROR: %2$s #%3$s %4$s #%5$s (email_template_id %6$s); %7$s: %8$s; %9$s: %10$s',
				$mailing_id,
				__( 'Failed to send step', 'envelope-go' ),
				$step,
				__( 'to user', 'envelope-go' ),
				$user_id,
				$email_template_id,
				__( 'File', 'envelope-go' ),
				'class-engo-cron-manager.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
		}
		delete_transient( $lock_key );

	}

	/**
	 * Clear cron intervals to WordPress.
	 * 
	 * @param string $mailing_id
	 * @param array $cron_name_arr Default: `engo_cron_process_sending_emails`, `engo_cron_start_sending_emails`.
	 * 
	 * @return void
	 */
	public static function clear_cron( $mailing_id, $cron_name_arr = [ 'engo_cron_process_sending_emails', 'engo_cron_start_sending_emails', 'engo_cron_process_sending_every_day' ] ) {

		foreach ( $cron_name_arr as $cron_name ) {
			wp_clear_scheduled_hook( $cron_name, [ $mailing_id ] );
		}

	}

}