<?php defined( 'WPINC' ) || exit;

/**
 * Handles WordPress events (e.g. `user_register`) and triggers mailing logic.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/events
 */

/**
 * Handles WordPress events (e.g. `user_register`) and triggers mailing logic.
 * 
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/events
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Event_Handler {

	/**
	 * Initializes the event listeners.
	 *
	 * @param ENGO_Loader $loader The loader instance responsible for managing WordPress actions and filters.
	 *
	 * @return void
	 */
	public function init_hooks( ENGO_Loader $loader ) {

		$loader->add_action( 'user_register', $this, 'handle_new_user_registration' );

		// Можно добавить:
		// $loader->add_action( 'woocommerce_order_status_completed', ... );
		// $loader->add_action( 'user_meta_updated', ... );

	}

	/**
	 * Обрабатывает регистрацию пользователя и запускает все активные email_series.
	 *
	 * @hooked user_register
	 * 
	 * @param int $user_id
	 * 
	 * @return void
	 */
	public function handle_new_user_registration( int $user_id ) {

		ENGO_Error_Log::record( sprintf(
			'handle_new_user_registration called; user_id=%s',
			$user_id
		) );

		$active_series = $this->get_active_email_series_mailings();

		foreach ( $active_series as $mailing_id ) {
			ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s ID = %3$s; %4$s: %5$s; %6$s: %7$s',
				$mailing_id,
				__( 'Planning the mailing process for the user', 'envelope-go' ),
				$user_id,
				__( 'File', 'envelope-go' ),
				'class-engo-event-handler.php',
				__( 'Line', 'envelope-go' ),
				__LINE__
			) );
			ENGO_Cron_Manager::cron_planing_mailing_process_for_user( $mailing_id, $user_id );
		}

	}

	/**
	 * Возвращает список mailing_id активных рассылок типа "email_series".
	 *
	 * @return array
	 */
	private function get_active_email_series_mailings() {

		// Получаем настройки всех рассылок
		$settings_arr = is_multisite()
			? get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] )
			: get_option( 'engo_settings_arr', [] );

		$result = [];

		if ( empty( $settings_arr ) ) {
			return $result;
		}

		foreach ( $settings_arr as $mailing_id => $settings ) {
			$rules = ENGO_Options::settings_get(
				'engo_mailing_rules',
				'one_time_email',
				$mailing_id,
				'engo'
			);

			$status = ENGO_Options::settings_get(
				'engo_mailing_status',
				'enabled',
				$mailing_id,
				'engo'
			);

			if ( $rules === 'email_series' && $status === 'in_progress' ) {
				$result[] = $mailing_id;
			}
		}

		return $result;

	}

}