<?php defined( 'WPINC' ) || exit;

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.9.1 (03-12-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 * 
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/admin
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    0.1.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    0.1.0
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Registers all administrative hooks and actions through the given loader.
	 *
	 * This method sets up the plugin's backend functionality by attaching callbacks for:
	 * - Enqueuing admin styles and scripts.
	 *
	 * The loader ensures proper priority and execution context for each hook.
	 *
	 * @since   0.1.0
	 * @access  public
	 *
	 * @param ENGO_Loader $loader The loader instance responsible for managing WordPress hooks in the admin area.
	 *
	 * @return void
	 */
	public function init_hooks( ENGO_Loader $loader ) {

		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_styles' );
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_scripts' );

		$loader->add_action( 'init', $this, 'listen_submits' ); // слушаем кнопку сабмита
		$loader->add_action( 'admin_menu', $this, 'add_plugin_admin_menu' ); // слушаем кнопку сабмита

		// Settings API: регистрация настроек и полей
		$loader->add_action( 'admin_init', $this, 'register_settings' );

		// AJAX живого превью письма
		$loader->add_action( 'wp_ajax_engo_admin_email_preview', $this, 'ajax_email_preview' );

		// выводим различные оповещения
		$loader->add_action( 'admin_init', $this, 'notices' );

		// вызываем служебные классы в админке
		// $this->loader->add_action( 'init', $plugin_admin, 'enqueue_classes' );

	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    0.1.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in ENGO_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The ENGO_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/engo-admin.css', [], $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    0.1.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in ENGO_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The ENGO_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/engo-admin.js', [ 'jquery' ], $this->version, false );

		wp_enqueue_script( $this->plugin_name . '-email-preview', plugin_dir_url( __FILE__ ) . 'js/engo-email-preview.js', [ 'jquery' ], $this->version, false );

	}

	/**
	 * Listen submits buttons. 
	 * 
	 * Function for `admin_init` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function listen_submits() {

		// сохранение настроек рассылки
		if ( isset( $_REQUEST['engo_submit_action_save'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {
				$this->save_plugin_option();
			}
		}

		// запуск рассылки
		if ( isset( $_REQUEST['engo_submit_action_start_mailing'] ) && isset( $_POST['engo_mailing_id_for_save'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {

				$mailing_id = sanitize_text_field( $_POST['engo_mailing_id_for_save'] );
				ENGO_Cron_Manager::cron_planing_mailing_process( $mailing_id );

			}
		}

		// пауза рассылки
		if ( isset( $_REQUEST['engo_submit_action_pause_mailing'] ) && isset( $_POST['engo_mailing_id_for_save'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {

				$mailing_id = sanitize_text_field( $_POST['engo_mailing_id_for_save'] );
				ENGO_Options::settings_update(
					'engo_mailing_status',
					'paused',
					'no',
					$mailing_id,
					'engo'
				);
				ENGO_Cron_Manager::clear_cron( $mailing_id );
				ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
					$mailing_id,
					__( 'Mailing paused by admin', 'envelope-go' ),
					__( 'File', 'envelope-go' ),
					'class-engo-admin.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );

			}
		}

		// стоп рассылки
		if ( isset( $_REQUEST['engo_submit_action_stop_mailing'] ) && isset( $_POST['engo_mailing_id_for_save'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {

				$mailing_id = sanitize_text_field( $_POST['engo_mailing_id_for_save'] );
				ENGO_Options::settings_update(
					'engo_mailing_status',
					'completed',
					'no',
					$mailing_id,
					'engo'
				);
				ENGO_Cron_Manager::clear_cron( $mailing_id );

			}
		}

		// создание рассылки
		if ( isset( $_REQUEST['engo_submit_action_add_new_mailing'] ) ) {
			if ( ! empty( $_POST )
				&& check_admin_referer( 'engo_nonce_action_add_new_mailing', 'engo_nonce_field_add_new_mailing' ) ) {
				$this->add_new_mailing();
			}
		}

		// массовое удаление рассылок по чекбоксу checkbox_mailing
		if ( isset( $_GET['engo_form_id'] ) && ( $_GET['engo_form_id'] === 'engo_mailing_list_table' ) ) {
			if ( is_array( $_GET['checkbox_mailing'] ) && ! empty( $_GET['checkbox_mailing'] ) ) {
				if ( check_admin_referer( 'engo_nonce_action_f', 'engo_nonce_field_f' ) ) {
					if ( $_GET['action'] === 'delete' || $_GET['action2'] === 'delete' ) {
						$this->delete_mailing();
					}
				}
			}
		}

		// дублировать рассылку
		if ( isset( $_GET['mailing_id'] )
			&& isset( $_GET['_wpnonce'] )
			&& isset( $_GET['action'] )
			&& sanitize_text_field( $_GET['action'] ) === 'duplicate'
		) {
			$mailing_id = (string) sanitize_text_field( $_GET['mailing_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nonce_duplicate' . $mailing_id ) ) {
				$this->duplicate_mailing( $mailing_id );
			} else {
				echo esc_html__( 'Error', 'envelope-go' );
			}
		}

		// начать/возобновить рассылку по линку
		if ( isset( $_GET['mailing_id'] )
			&& isset( $_GET['_wpnonce'] )
			&& isset( $_GET['action'] )
			&& sanitize_text_field( $_GET['action'] ) === 'start_mailing'
		) {
			$mailing_id = (string) sanitize_text_field( $_GET['mailing_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nonce_start_mailing' . $mailing_id ) ) {

				ENGO_Cron_Manager::cron_planing_mailing_process( $mailing_id );

			} else {
				echo esc_html__( 'Error', 'envelope-go' );
			}
		}

		// пауза рассылки по линку
		if ( isset( $_GET['mailing_id'] )
			&& isset( $_GET['_wpnonce'] )
			&& isset( $_GET['action'] )
			&& sanitize_text_field( $_GET['action'] ) === 'pause_mailing'
		) {
			$mailing_id = (string) sanitize_text_field( $_GET['mailing_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nonce_pause_mailing' . $mailing_id ) ) {

				ENGO_Options::settings_update(
					'engo_mailing_status',
					'paused',
					'no',
					$mailing_id,
					'engo'
				);
				ENGO_Cron_Manager::clear_cron( $mailing_id );
				ENGO_Error_Log::record( sprintf( 'Mailing ID #%1$s; %2$s; %3$s: %4$s; %5$s: %6$s',
					$mailing_id,
					__( 'Mailing paused by admin', 'envelope-go' ),
					__( 'File', 'envelope-go' ),
					'class-engo-admin.php',
					__( 'Line', 'envelope-go' ),
					__LINE__
				) );

			} else {
				echo esc_html__( 'Error', 'envelope-go' );
			}
		}

		// стоп рассылки по линку
		if ( isset( $_GET['mailing_id'] )
			&& isset( $_GET['_wpnonce'] )
			&& isset( $_GET['action'] )
			&& sanitize_text_field( $_GET['action'] ) === 'stop_mailing'
		) {
			$mailing_id = (string) sanitize_text_field( $_GET['mailing_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nonce_stop_mailing' . $mailing_id ) ) {

				ENGO_Options::settings_update(
					'engo_mailing_status',
					'completed',
					'no',
					$mailing_id,
					'engo'
				);
				ENGO_Cron_Manager::clear_cron( $mailing_id );

			} else {
				echo esc_html__( 'Error', 'envelope-go' );
			}
		}

		if ( isset( $_GET['engo_form_id'] ) && ( $_GET['engo_form_id'] === 'engo_statistics_list_table' ) ) {
			if ( is_array( $_GET['checkbox_statistics'] ) && ! empty( $_GET['checkbox_statistics'] ) ) {
				if ( check_admin_referer( 'engo_nonce_action_f', 'engo_nonce_field_f' ) ) {
					if ( $_GET['action'] === 'delete' || $_GET['action2'] === 'delete' ) {
						$this->delete_statistics_details();
					}
				}
			}
		}

		// массовое удаление отдельныйх email-ов внутри статистики рассылок по чекбоксу checkbox_statistics_details
		if ( isset( $_GET['engo_form_id'] ) && ( $_GET['engo_form_id'] === 'engo_statistics_details_list_table' ) ) {
			if ( is_array( $_GET['checkbox_statistics_details'] ) && ! empty( $_GET['checkbox_statistics_details'] ) ) {
				if ( check_admin_referer( 'engo_nonce_action_f', 'engo_nonce_field_f' ) ) {
					if ( $_GET['action'] === 'delete' || $_GET['action2'] === 'delete' ) {
						$this->delete_email_from_statistics_details();
					}
				}
			}
		}

		// сохранение опций на странице отладки
		if ( isset( $_REQUEST['engo_submit_action_debug_options'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {
				$this->save_debug_options();
			}
		}

		// очистка файла логов
		if ( isset( $_REQUEST['engo_submit_action_clear_logs'] ) ) {
			if ( ! empty( $_POST ) && check_admin_referer( 'engo_nonce_action', 'engo_nonce_field' ) ) {
				$this->clear_logs();
			}
		}
	}

	/**
	 * Delete statistics by `campaign_id`.
	 * - Remove all statistics by `campaign_id`;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function delete_statistics_details() {

		// Проверка прав пользователя
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to perform this action', 'envelope-go' ), 403 );
		}

		$checkbox_statistics_arr = isset( $_GET['checkbox_statistics'] ) ? array_map( 'sanitize_text_field', $_GET['checkbox_statistics'] ) : [];
		if ( empty( $checkbox_statistics_arr ) ) {
			wp_safe_redirect( remove_query_arg( [ 'action', 'action2', 'checkbox_statistics', '_wpnonce', '_wp_http_referer' ] ) );
			exit;
		}
		$deleted_count = 0;
		$msg = '';

		for ( $i = 0; $i < count( $checkbox_statistics_arr ); $i++ ) {

			// TODO: защита от CVSS 6.8 уязвимостей. Проверить, что строка вида mailing_2_template_6394
			$campaign_id = $checkbox_statistics_arr[ $i ] ?? '';
			$campaign_id_str = (string) $campaign_id;

			ENGO_Email_Tracker::delete_by_campaign_id( $campaign_id_str );
			$deleted_count++;
			$msg .= sprintf( '%s ID = %s %s;<br/>',
				__( 'Statistics with', 'envelope-go' ),
				esc_html( $campaign_id_str ),
				__( 'has been successfully deleted', 'envelope-go' )
			);

		}

		if ( $deleted_count > 0 ) {
			$msg .= _n(
				'%s record have been deleted from the database',
				'%s records have been deleted from the database',
				$deleted_count,
				'envelope-go'
			);
			new ENGO_Set_Admin_Notices( $msg, 'success' );
		}

		// Убираем параметры действия и делаем редирект
		$redirect_url = remove_query_arg( [ 'action', 'action2', 'checkbox_mailing', '_wpnonce', '_wp_http_referer' ], wp_get_referer() );
		if ( ! $redirect_url ) {
			$redirect_url = admin_url( 'edit.php?post_type=engo_email_template&page=envelope-go-statistics' );
		}

		wp_safe_redirect( $redirect_url );
		exit; // Важно: завершить выполнение

	}

	/**
	 * Delete email from statistics details.
	 * - Remove email from statistics details;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function delete_email_from_statistics_details() {

		// Проверка прав пользователя
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to perform this action', 'envelope-go' ), 403 );
		}

		$checkbox_statistics_details_arr = isset( $_GET['checkbox_statistics_details'] ) ? array_map( 'sanitize_text_field', $_GET['checkbox_statistics_details'] ) : [];
		if ( empty( $checkbox_statistics_details_arr ) ) {
			wp_safe_redirect( remove_query_arg( [ 'action', 'action2', 'checkbox_statistics_details', '_wpnonce', '_wp_http_referer' ] ) );
			exit;
		}
		$deleted_count = 0;
		$msg = '';

		for ( $i = 0; $i < count( $checkbox_statistics_details_arr ); $i++ ) {

			// защита от CVSS 6.8 уязвимостей
			$raw_statistics_details_id = $checkbox_statistics_details_arr[ $i ] ?? '';
			// Проверяем: только цифры
			if ( ! ctype_digit( (string) $raw_statistics_details_id ) ) {
				// Логируем подозрительную попытку
				ENGO_Error_Log::record( 'SECURITY: Invalid statistics_details_id detected: ' . $raw_statistics_details_id );
				continue; // ? возможно стоит делать return, а не шерстить цикл дальше
			}
			$statistics_details_id_str = (int) $raw_statistics_details_id;

			ENGO_Email_Tracker::delete_by_id( $statistics_details_id_str );
			$deleted_count++;
			$msg .= sprintf( '%s ID = %s %s;<br/>',
				__( 'Statistics with', 'envelope-go' ),
				esc_html( $statistics_details_id_str ),
				__( 'has been successfully deleted', 'envelope-go' )
			);

		}

		if ( $deleted_count > 0 ) {
			$msg .= _n(
				'%s record have been deleted from the database',
				'%s records have been deleted from the database',
				$deleted_count,
				'envelope-go'
			);
			new ENGO_Set_Admin_Notices( $msg, 'success' );
		}

		// Убираем параметры действия и делаем редирект
		$redirect_url = remove_query_arg( [ 'action', 'action2', 'checkbox_mailing', '_wpnonce', '_wp_http_referer' ], wp_get_referer() );
		if ( ! $redirect_url ) {
			// TODO:в конце строки надо дописать вместо &campaign_id=' что-то типа &campaign_id=mailing_999999_template_6394'
			$redirect_url = admin_url( 'edit.php?post_type=engo_email_template&page=envelope-go-statistics&current_display=statistics_details&campaign_id=' );
		}

		wp_safe_redirect( $redirect_url );
		exit; // Важно: завершить выполнение

	}

	/**
	 * Save the plugin option.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function save_plugin_option() {

		if ( ! isset( $_POST['engo_mailing_id_for_save'] ) ) {
			return;
		}

		$mailing_id = sanitize_text_field( $_POST['engo_mailing_id_for_save'] );
		ENGO_Options::settings_update(
			'engo_date_save_set',
			current_time( 'timestamp', 1 ),
			'no',
			$mailing_id,
			'engo'
		);

		$plugin_date = new ENGO_Data();
		$options_name_and_default_date_arr = $plugin_date->get_opts_name_and_def_date( 'public' );
		foreach ( $options_name_and_default_date_arr as $option_name => $value ) {
			$save_if_empty = 'no';
			$save_if_empty = apply_filters(
				'engo_f_flag_save_if_empty',
				$save_if_empty,
				[ 'opt_name' => $option_name ]
			);
			$this->save_mailing_set( $option_name, $mailing_id, $save_if_empty );
		}
		new ENGO_Set_Admin_Notices( __( 'Updated', 'envelope-go' ), 'success' );

	}

	/**
	 * Save plugin settings.
	 * 
	 * @param string $option_name
	 * @param string $mailing_id
	 * @param string $save_if_empty Maybe: `empty_str`, `empty_arr` or `no`.
	 * 
	 * @return void
	 */
	private function save_mailing_set( $option_name, $mailing_id, $save_if_empty = 'no' ) {

		if ( isset( $_POST[ $option_name ] ) ) {
			if ( is_array( $_POST[ $option_name ] ) ) {
				// массивы храним отдельно от других параметров
				ENGO_Options::update( $option_name . $mailing_id, wp_kses_post_deep( $_POST[ $option_name ] ) );
			} else {
				$option_value = preg_replace( '#<script(.*?)>(.*?)</script>#is', '', sanitize_text_field( $_POST[ $option_name ] ) );
				ENGO_Options::settings_update( $option_name, $option_value, 'no', $mailing_id, 'engo' );
			}
		} else {
			if ( 'empty_str' === $save_if_empty ) {
				ENGO_Options::settings_update(
					$option_name,
					'',
					'no',
					$mailing_id,
					'engo'
				);
			}
			if ( 'empty_arr' === $save_if_empty ) {
				// массивы храним отдельно от других параметров
				ENGO_Options::update( sprintf( '%s%s', $option_name, $mailing_id ), [] );
			}
		}

	}

	/**
	 * Add new mailing.
	 * - Adds an element to the array stored in the `engo_settings_arr` option;
	 * - Increase option `engo_last_mailing_id` it by one.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function add_new_mailing() {

		// защита от CVSS 6.8 уязвимостей
		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
			$last_mailing_id = (int) get_blog_option( get_current_blog_id(), 'engo_last_mailing_id', '0' );
		} else {
			$settings_arr = get_option( 'engo_settings_arr', [] );
			$last_mailing_id = (int) get_option( 'engo_last_mailing_id', '0' );
		}
		$new_mailing_id_str = (string) $last_mailing_id + 1;

		$plugin_date = new ENGO_Data();
		$settings_arr[ $new_mailing_id_str ] = $plugin_date->get_opts_name_and_def_date( 'all' );
		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'engo_settings_arr', $settings_arr );
			update_blog_option( get_current_blog_id(), 'engo_last_mailing_id', $new_mailing_id_str );
		} else {
			update_option( 'engo_settings_arr', $settings_arr );
			update_option( 'engo_last_mailing_id', $new_mailing_id_str );
		}

		$url = sprintf(
			'%sedit.php?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&current_display=%s',
			admin_url(),
			'envelope-go-mailing',
			'edit',
			esc_attr( $new_mailing_id_str ),
			'settings_mailing',
		);
		wp_safe_redirect( $url );

	}

	/**
	 * Delete mailing.
	 * - Remove mailing ID folder;
	 * - Remove mailing file;
	 * - Remove an element to the array stored in the `engo_settings_arr` option;
	 * - Clear CRON scheduled;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function delete_mailing() {

		// Проверка прав пользователя
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to perform this action', 'envelope-go' ), 403 );
		}

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
		} else {
			$settings_arr = get_option( 'engo_settings_arr', [] );
		}

		$checkbox_mailing_arr = isset( $_GET['checkbox_mailing'] ) ? array_map( 'sanitize_text_field', $_GET['checkbox_mailing'] ) : [];
		if ( empty( $checkbox_mailing_arr ) ) {
			wp_safe_redirect( remove_query_arg( [ 'action', 'action2', 'checkbox_mailing', '_wpnonce', '_wp_http_referer' ] ) );
			exit;
		}
		$deleted_count = 0;
		for ( $i = 0; $i < count( $checkbox_mailing_arr ); $i++ ) {

			// защита от CVSS 6.8 уязвимостей
			$raw_mailing_id = $checkbox_mailing_arr[ $i ] ?? '';
			// Проверяем: только цифры
			if ( ! ctype_digit( (string) $raw_mailing_id ) ) {
				// Логируем подозрительную попытку
				ENGO_Error_Log::record( 'SECURITY: Invalid mailing_id detected: ' . $raw_mailing_id );
				continue; // ? возможно стоит делать return, а не шерстить цикл дальше
			}
			$mailing_id_str = (string) $raw_mailing_id;

			if ( isset( $settings_arr[ $mailing_id_str ] ) ) {
				unset( $settings_arr[ $mailing_id_str ] );
				if ( is_multisite() ) {
					delete_blog_option( get_current_blog_id(), 'engo_last_element_mailing_' . $mailing_id_str );
				} else {
					delete_option( 'engo_last_element_mailing_' . $mailing_id_str );
				}
				$deleted_count++;
			}

			// Отключение CRON рассылок
			ENGO_Cron_Manager::clear_cron( $mailing_id_str );

			// Очистка CRON (пример)
			// ENGO_Cron_Manager::unschedule_mailing( $mailing_id_str );

			new ENGO_Set_Admin_Notices(
				sprintf( '%s ID = %s %s',
					__( 'Mailing with', 'envelope-go' ),
					esc_html( $mailing_id_str ),
					__( 'has been successfully deleted', 'envelope-go' )
				),
				'success'
			);

		}

		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'engo_settings_arr', $settings_arr );
		} else {
			update_option( 'engo_settings_arr', $settings_arr );
		}

		if ( $deleted_count > 0 ) {
			new ENGO_Set_Admin_Notices(
				sprintf(
					// translators: %s: number of mailings deleted
					_n( '%s mailing deleted', '%s mailings deleted', $deleted_count, 'envelope-go' ),
					$deleted_count
				),
				'success'
			);
		}

		// Убираем параметры действия и делаем редирект
		$redirect_url = remove_query_arg( [ 'action', 'action2', 'checkbox_mailing', '_wpnonce', '_wp_http_referer' ], wp_get_referer() );
		if ( ! $redirect_url ) {
			$redirect_url = admin_url( 'edit.php?post_type=engo_email_template&page=envelope-go-mailing' );
		}

		wp_safe_redirect( $redirect_url );
		exit; // Важно: завершить выполнение

	}

	/**
	 * Duplicate mailing.
	 * - Creates mailing ID folder;
	 * - Adds an element to the array stored in the `engo_settings_arr` option;
	 * - Increase option `engo_last_mailing_id` it by one;
	 * - Print notice.
	 *
	 * @since 0.1.0
	 * 
	 * @param string $mailing_id
	 * 
	 * @return void
	 */
	private function duplicate_mailing( $mailing_id ) {

		if ( is_multisite() ) {
			$settings_arr = get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
			$last_mailing_id = (int) get_blog_option( get_current_blog_id(), 'engo_last_mailing_id', '0' );
		} else {
			$settings_arr = get_option( 'engo_settings_arr', [] );
			$last_mailing_id = (int) get_option( 'engo_last_mailing_id', '0' );
		}
		$new_mailing_id_str = (string) $last_mailing_id + 1;


		$new_data_arr = $settings_arr[ $mailing_id ];
		// обнулим часть значений т.к рассылка ещё не запускалась
		$new_data_arr['engo_date_save_set'] = '1'; // timestamp format
		$new_data_arr['engo_count_products_in_mailing'] = '-1';
		$new_data_arr['engo_mailing_status'] = 'enabled';

		$settings_arr[ $new_mailing_id_str ] = $new_data_arr;
		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'engo_settings_arr', $settings_arr );
			update_blog_option( get_current_blog_id(), 'engo_last_mailing_id', $new_mailing_id_str );
		} else {
			update_option( 'engo_settings_arr', $settings_arr );
			update_option( 'engo_last_mailing_id', $new_mailing_id_str );
		}
		$url = sprintf(
			'%sedit.php?post_type=engo_email_template&page=%s&action=%s&mailing_id=%s&current_display=%s',
			admin_url(),
			'envelope-go-mailing',
			'edit',
			esc_attr( $new_mailing_id_str ),
			'settings_mailing',
		);
		wp_safe_redirect( $url );

	}

	/**
	 * Register the administration menu for this plugin into the WordPress Dashboard menu. 
	 * Add a settings page for this plugin to the Admin menu.
	 * Function for `admin_menu` action-hook.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function add_plugin_admin_menu() {

		add_submenu_page(
			'edit.php?post_type=engo_email_template', // Правильный parent_slug
			__( 'Mailings list', 'envelope-go' ), // Заголовок страницы
			__( 'Mailings list', 'envelope-go' ), // Название в меню
			'manage_options', // Минимальная роль (или 'edit_posts', если хотите для авторов)
			$this->plugin_name . '-mailing', // Уникальный slug
			[ $this, 'display_plugin_mailing_page' ]   // Callback
		);

		add_submenu_page(
			'edit.php?post_type=engo_email_template',
			__( 'Debug page', 'envelope-go' ),
			__( 'Debug page', 'envelope-go' ),
			'manage_options',
			$this->plugin_name . '-debug',
			[ $this, 'display_plugin_debug_page' ]
		);

		add_submenu_page(
			'edit.php?post_type=engo_email_template', // Правильный parent_slug
			__( 'Mailing statistics', 'envelope-go' ), // Заголовок страницы
			__( 'Mailing statistics', 'envelope-go' ), // Название в меню
			'manage_options', // Минимальная роль (или 'edit_posts', если хотите для авторов)
			$this->plugin_name . '-statistics', // Уникальный slug
			[ $this, 'display_plugin_statistics_page' ]   // Callback
		);

		add_submenu_page(
			'edit.php?post_type=engo_email_template',
			'Envelope Go - ' . __( 'Plugin settings', 'envelope-go' ),
			__( 'Settings', 'envelope-go' ),
			'manage_options',
			$this->plugin_name . '-settings',
			[ $this, 'display_plugin_settings_page' ]
		);

	}

	/**
	 * Возвращает HTML письма (результат ENGO_Email_Html_Renderer) для живого превью.
	 *
	 * @return void
	 */
	public function ajax_email_preview() {

		check_ajax_referer( 'engo_preview_nonce', 'nonce' );

		// Недостаточно прав
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not enough rights', 'envelope-go' ) ] );
		}

		// пустое содержимое письма
		$raw_html = wp_unslash( $_POST['content'] ?? '' );
		if ( '' === trim( (string) $raw_html ) ) {
			wp_send_json_error( [ 'message' => __( 'Empty email content', 'envelope-go' ) ] );
		}

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;

		$renderer = new ENGO_Email_Html_Renderer();
		$body_html = $renderer->render( $raw_html );
		$body_html = do_shortcode( $body_html );

		// Определяем путь к HTML-шаблону по post_meta
		$template_file = engo_resolve_template_file( $post_id );
		$mail_composer = new ENGO_Email_Composer( $template_file, $body_html, '', '' );
		$email_html = $mail_composer->compose();

		wp_send_json_success( [ 'html' => $email_html ] );

	}

	/**
	 * Render the Debug page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_debug_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/debug-page/class-engo-debug-page.php';
		$debug_page = new ENGO_Debug_Page();
		$debug_page->render();

	}

	/**
	 * Render the Mailing page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_mailing_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/mailing-page/class-engo-mailing-page.php';
		$debug_page = new ENGO_Mailing_Page();
		$debug_page->render();

	}

	/**
	 * Render the Statistics page for this plugin.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	public function display_plugin_statistics_page() {

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/partials/statistics-page/class-engo-statistics-page.php';
		$debug_page = new ENGO_Statistics_Page();
		$debug_page->render();

	}

	/**
	 * Render the Settings page for this plugin.
	 * 
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public function display_plugin_settings_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to perform this action', 'envelope-go' ), 403 );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'engo_plugin_settings_group' );
				do_settings_sections( $this->plugin_name . '-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Регистрирует настройки через Settings API.
	 * 
	 * @since 0.7.0
	 * 
	 * @return void
	 */
	public function register_settings() {

		$settings_group = 'engo_plugin_settings_group';

		register_setting(
			$settings_group,
			'engo_subscription_page_id',
			[ 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ]
		);

		register_setting(
			$settings_group,
			'engo_unsubscribe_page_id',
			[ 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ]
		);

		add_settings_section(
			'engo_pages_section',
			__( 'Service pages', 'envelope-go' ),
			[ $this, 'render_pages_section_description' ],
			$this->plugin_name . '-settings'
		);

		add_settings_field(
			'engo_subscription_page_id',
			__( 'Subscription page', 'envelope-go' ),
			[ $this, 'render_page_select_field' ],
			$this->plugin_name . '-settings',
			'engo_pages_section',
			[
				'option_name' => 'engo_subscription_page_id',
				'description' => sprintf( '%s:',
					__( 'If "None" is selected, users will be redirected to the fallback page', 'envelope-go' )
				),
				'fallback_url' => home_url( '/subscribed/' ),
			]
		);

		add_settings_field(
			'engo_unsubscribe_page_id',
			__( 'Unsubscribe page', 'envelope-go' ),
			[ $this, 'render_page_select_field' ],
			$this->plugin_name . '-settings',
			'engo_pages_section',
			[
				'option_name' => 'engo_unsubscribe_page_id',
				'description' => sprintf( '%s:',
					__( 'If "None" is selected, users will be redirected to the fallback page', 'envelope-go' )
				),
				'fallback_url' => home_url( '/unsubscribed/' ),
			]
		);

	}

	/**
	 * Описание секции.
	 * 
	 * @since 0.7.0
	 * 
	 * @return void
	 */
	public function render_pages_section_description() {

		printf( '<p class="description">%s.</p>',
			esc_html__(
				'Select the pages used by the mailing plugin. Leave "None" to use fallback URLs',
				'envelope-go'
			)
		);

	}

	/**
	 * Выводит <select> со списком страниц сайта и описанием с fallback-ссылкой.
	 *
	 * @since 0.7.0
	 *
	 * @param array $args {
	 *     @type string $option_name  Имя опции.
	 *     @type string $description  Описание поля (не экранируется, проходит wp_kses_post).
	 *     @type string $fallback_url Резервный URL для ссылки в описании.
	 * }
	 *
	 * @return void
	 */
	public function render_page_select_field( array $args ) {

		$option_name = (string) $args['option_name'];
		$selected = (int) get_option( $option_name, 0 );

		$dropdown_html = wp_dropdown_pages( [
			'name' => $option_name,
			'id' => $option_name,
			'selected' => $selected,
			'show_option_none' => __( '— None —', 'envelope-go' ),
			'option_none_value' => '0',
			'post_status' => [ 'publish', 'private' ],
			'sort_column' => 'post_title',
			'echo' => false
		] );

		echo $dropdown_html; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_dropdown_pages уже экранирует

		if ( ! empty( $args['description'] ) ) {

			$description = wp_kses_post( (string) $args['description'] );

			// Добавляем кликабельную ссылку на fallback-страницу
			$fallback_url = esc_url( (string) ( $args['fallback_url'] ?? '' ) );
			if ( '' !== $fallback_url ) {
				$description .= ' <a href="' . $fallback_url . '" target="_blank" rel="noopener">'
					. esc_html( $fallback_url )
					. '</a>';
			}

			echo '<p class="description">' . $description . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- уже пропущено через wp_kses_post
		}

	}

	/**
	 * Save the plugin debug options.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function save_debug_options() {

		if ( isset( $_POST['engo_keeplogs'] ) ) {
			$keeplogs = sanitize_text_field( $_POST['engo_keeplogs'] );
		} else {
			$keeplogs = 'disabled';
		}

		if ( isset( $_POST['engo_plugin_notifications'] ) ) {
			$plugin_notifications = sanitize_text_field( $_POST['engo_plugin_notifications'] );
		} else {
			$plugin_notifications = 'disabled';
		}

		if ( isset( $_POST['engo_plugin_virtual_mode'] ) ) {
			$plugin_virtual_mode = sanitize_text_field( $_POST['engo_plugin_virtual_mode'] );
		} else {
			$plugin_virtual_mode = 'disabled';
		}

		if ( is_multisite() ) {
			update_blog_option( get_current_blog_id(), 'engo_keeplogs', $keeplogs );
			update_blog_option( get_current_blog_id(), 'engo_plugin_notifications', $plugin_notifications );
			update_blog_option( get_current_blog_id(), 'engo_plugin_virtual_mode', $plugin_virtual_mode );
		} else {
			update_option( 'engo_keeplogs', $keeplogs );
			update_option( 'engo_plugin_notifications', $plugin_notifications );
			update_option( 'engo_plugin_virtual_mode', $plugin_virtual_mode );
		}
		new ENGO_Set_Admin_Notices( __( 'Updated', 'envelope-go' ), 'success' );

	}

	/**
	 * Clear plugin logs.
	 *
	 * @since 0.1.0
	 * 
	 * @return void
	 */
	private function clear_logs() {

		$logs_file_name = ENGO_PLUGIN_UPLOADS_DIR_PATH . '/' . ENGO_Error_Log::get_log_file_name();
		if ( file_exists( $logs_file_name ) ) {
			$res = wp_delete_file( $logs_file_name );
		} else {
			$res = false;
		}
		if ( true === $res ) {
			$message = __( 'Logs were cleared', 'envelope-go' );
			$class = 'success';
		} else {
			$message = __(
				'Error accessing log file. The log file may have been deleted previously',
				'envelope-go'
			);
			$class = 'warning';
		}
		new ENGO_Set_Admin_Notices( $message, $class );

	}

	/**
	 * Show notifications in the admin panel. 
	 * 
	 * Function for `admin_init` action-hook.
	 *
	 * @since 0.7.1
	 * 
	 * @return void
	 */
	public function notices() {

		if ( is_multisite() ) {
			$plugin_notifications = get_blog_option( get_current_blog_id(), 'engo_plugin_notifications', 'enabled' );
			$settings_arr = get_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
		} else {
			$plugin_notifications = get_option( 'engo_plugin_notifications', 'enabled' );
			$settings_arr = get_option( 'engo_settings_arr', [] );
		}
		if ( $plugin_notifications === 'disabled' ) {
			return;
		}

		if ( ! empty( $settings_arr ) ) {
			$mailing_ids_arr = array_keys( $settings_arr );
			if ( ! empty( $mailing_ids_arr ) ) {

				for ( $i = 0; $i < count( $mailing_ids_arr ); $i++ ) {
					$mailing_id_str = (string) $mailing_ids_arr[ $i ];

					$mailing_rules = ENGO_Options::settings_get(
						'engo_mailing_rules',
						'one_time_email',
						$mailing_id_str,
						'engo'
					);
					if ( $mailing_rules == 'one_time_email' ) {
						$mailing_status = ENGO_Options::settings_get(
							'engo_mailing_status',
							'disabled',
							$mailing_id_str,
							'engo'
						);
						if ( $mailing_status === 'in_progress' ) {
							$last_email_index = (int) ENGO_Options::get(
								'engo_last_email_index_' . $mailing_id_str,
								0
							);

							new ENGO_Set_Admin_Notices(
								sprintf( '<span class="engo_bold">ENGO:</span> %s #%s. %s (%s: %s).',
									__( 'Mailing', 'envelope-go' ),
									esc_html( $mailing_id_str ),
									esc_html__( 'Emails are being sent out now', 'envelope-go' ),
									esc_html__( 'Emails processed', 'envelope-go' ),
									$last_email_index
								),
								'success'
							);
						}
					}
				}
			}
		}

	}

}
