<?php defined( 'WPINC' ) || exit;

/**
 * Fired during plugin activation
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.7.1 (25-10-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
class ENGO_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    0.1.0
	 */
	public static function activate() {

		global $wpdb;

		// Логируем для проверки
		error_log( 'ENGO: Activation started' );

		$charset_collate = $wpdb->get_charset_collate();

		// ТАБЛИЦА ДЛЯ СБОРА СТАТИСТИКИ
		$table_name = $wpdb->prefix . 'engo_email_logs';

		$sql = "CREATE TABLE IF NOT EXISTS $table_name (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Уникальный ID записи',
			order_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID заказа (если есть)',
			user_id BIGINT(20) UNSIGNED NULL DEFAULT NULL COMMENT 'ID пользователя',
			email VARCHAR(255) NOT NULL COMMENT 'Email получателя',
			campaign_id VARCHAR(100) NOT NULL COMMENT 'Идентификатор кампании, например: mailing_4403_template_514',
			email_template_id BIGINT(20) UNSIGNED NULL DEFAULT NULL COMMENT 'ID шаблона письма (если применимо)',
			sent_at DATETIME NULL COMMENT 'Время отправки',
			opened_at DATETIME NULL COMMENT 'Время первого открытия человеком',
			clicked_at_content DATETIME NULL COMMENT 'Первый клик по контенту (не отписка)',
			converted_at DATETIME NULL COMMENT 'Время покупки после перехода из письма',
			unsubscribed_at DATETIME NULL COMMENT 'Время отписки от рассылки',
			order_value DECIMAL(10,2) NULL COMMENT 'Сумма заказа, привязанного к письму',
			email_status ENUM('pending','sent','delivered','opened','clicked','converted','unsubscribed','failed') DEFAULT 'pending' COMMENT 'Статус письма',
			token VARCHAR(255) NOT NULL COMMENT 'Уникальный токен отслеживания',
			ip_address VARCHAR(45) NULL DEFAULT NULL COMMENT 'IP адрес при открытии',
			user_agent TEXT NULL COMMENT 'User-Agent почтового клиента',
			PRIMARY KEY (id),
			UNIQUE KEY idx_token (token),
			KEY idx_order_campaign (order_id, campaign_id),
			KEY idx_user_campaign (user_id, campaign_id),
			KEY idx_email (email),
			KEY idx_sent_at (sent_at),
			KEY idx_opened_at (opened_at),
			KEY idx_clicked_content (clicked_at_content),
			KEY idx_unsubscribed_at (unsubscribed_at),
			KEY idx_order_value (order_value),
			KEY idx_converted_at (converted_at),
			KEY idx_campaign (campaign_id),
			KEY idx_email_template_id (email_template_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Проверим, создалась ли таблица
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) !== $table_name ) {
			error_log( "ENGO: Table creation FAILED for $table_name" );
		} else {
			error_log( "ENGO: Table OK: $table_name" );
		}

		// ТАБЛИЦА ДЛЯ ОТПИСАВШИХСЯ
		$unsubscribe_table_name = $wpdb->prefix . 'engo_unsubscribe_list';

		$unsubscribe_sql = "CREATE TABLE IF NOT EXISTS $unsubscribe_table_name (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Уникальный ID записи',
			email VARCHAR(255) NOT NULL COMMENT 'Email адрес отписавшегося',
			user_id BIGINT(20) UNSIGNED NULL DEFAULT NULL COMMENT 'ID пользователя (если авторизован)',
			unsubscribed_at DATETIME NOT NULL COMMENT 'Дата и время отписки',
			PRIMARY KEY (id),
			UNIQUE KEY idx_email (email),
			KEY idx_user_id (user_id)
		) $charset_collate;";

		dbDelta( $unsubscribe_sql );

		// Проверим, создалась ли таблица для отписавшихся
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$unsubscribe_table_name'" ) !== $unsubscribe_table_name ) {
			error_log( "ENGO: Unsubscribe table creation FAILED for $unsubscribe_table_name" );
		} else {
			error_log( "ENGO: Unsubscribe table OK: $unsubscribe_table_name" );
		}

		// Важно: загрузить классы до flush_rewrite_rules
		if ( ! class_exists( 'ENGO' ) ) {
			require_once plugin_dir_path( dirname( __FILE__ ) ) . 'class-engo.php';
		}

		// ! Прямо в активаторе регистрируем правила редиректа
		$public = new ENGO_Public( 'envelope-go', ENGO_PLUGIN_VERSION );
		$public->register_tracking_endpoint(); // ! ДО flush_rewrite_rules()

		if ( is_multisite() ) {
			add_blog_option( get_current_blog_id(), 'engo_version', ENGO_PLUGIN_VERSION );
			add_blog_option( get_current_blog_id(), 'engo_keeplogs', 'disabled' );
			add_blog_option( get_current_blog_id(), 'engo_plugin_notifications', 'enabled' );
			add_blog_option( get_current_blog_id(), 'engo_plugin_virtual_mode', 'disabled' );
			add_blog_option( get_current_blog_id(), 'engo_mailing_content', '' ); // kejo

			add_blog_option( get_current_blog_id(), 'engo_settings_arr', [] );
			add_blog_option( get_current_blog_id(), 'engo_last_mailing_id', '0' );
			// * в процессе работы плагина будут созданы опции типа `engo_last_element_mailing_{1}`
		} else {
			add_option( 'engo_version', ENGO_PLUGIN_VERSION, '', true ); // без автозагрузки
			add_option( 'engo_keeplogs', 'disabled' );
			add_option( 'engo_plugin_notifications', 'enabled' );
			add_option( 'engo_plugin_virtual_mode', 'disabled' );
			add_option( 'engo_mailing_content', '' ); // kejo

			add_option( 'engo_settings_arr', [] );
			add_option( 'engo_last_mailing_id', '0' );
			// * в процессе работы плагина будут созданы опции типа `engo_last_element_mailing_{1}`
		}

		$engo = new ENGO();
		$engo->run(); // Запускаем хуки

		flush_rewrite_rules();

	}

}
