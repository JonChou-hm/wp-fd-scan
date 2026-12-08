<?php
/**
 * Plugin Name: Poiskovich – Site Search with Morphology & Relevance
 * Plugin URI:  https://wpmarkets.ru/product/poiskovich/
 * Description: Search that understands Russian word forms: a query for "светильники" finds "светильник". Builds its own index, ranks results by relevance, logs what visitors could not find.
 * Version:     0.0.6
 * Author:      WPMarkets.Ru
 * Author URI:  https://wpmarkets.ru
 * License:     GPLv2 or later
 * Text Domain: poiskovich
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POISKOVICH_VERSION', '0.0.6' );
define( 'POISKOVICH_FILE', __FILE__ );
define( 'POISKOVICH_DIR', plugin_dir_path( __FILE__ ) );
define( 'POISKOVICH_URL', plugin_dir_url( __FILE__ ) );

require_once POISKOVICH_DIR . 'includes/class-poiskovich-morphology.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-settings.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-index.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-log.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-search.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-highlight.php';
require_once POISKOVICH_DIR . 'includes/class-poiskovich-admin.php';

add_action(
	'plugins_loaded',
	function () {
		Poiskovich_Index::instance();
		Poiskovich_Search::instance();
		Poiskovich_Highlight::instance();

		if ( is_admin() ) {
			Poiskovich_Admin::instance();
		}
	}
);

/*
 * load_plugin_textdomain() здесь больше нет.
 *
 * С WordPress 4.6 переводы подгружаются сами, в момент первого обращения к
 * строке, и берутся как из языковых пакетов каталога, так и из папки самого
 * плагина — для этого достаточно заголовка `Domain Path` в шапке, он у нас
 * есть. Официальная проверка Plugin Check помечает ручной вызов как
 * устаревший, и она права: он только заставляет грузить перевод раньше, чем
 * тот понадобится.
 */

/**
 * WordPress по умолчанию предпочитает языковой пакет из каталога
 * (wp-content/languages/plugins/), а не перевод, который лежит внутри
 * самого плагина. У нас на translate.wordpress.org пока нет переводчиков
 * кроме нас самих, и после каждой правки строк в коде каталожный пакет
 * отстаёт — на живом сайте это выглядит так, будто половина интерфейса
 * не переведена. Свой файл — источник истины, поэтому берём его всегда,
 * когда он на месте, и только при его отсутствии отдаём то, что нашёл
 * WordPress.
 */
add_filter(
	'load_textdomain_mofile',
	function ( $mofile, $domain ) {
		if ( 'poiskovich' !== $domain ) {
			return $mofile;
		}

		$bundled = POISKOVICH_DIR . 'languages/poiskovich-' . get_locale() . '.mo';

		return file_exists( $bundled ) ? $bundled : $mofile;
	},
	10,
	2
);

/**
 * Создание таблиц.
 *
 * Отдельной функцией, а не только на активации: при обновлении кода уже
 * активного плагина хук активации не срабатывает, и таблица новой версии
 * не появится. Проверка дешёвая, зато плагин не окажется без индекса.
 */
function poiskovich_install() {
	Poiskovich_Index::install();
	Poiskovich_Log::install();

	update_option( 'poiskovich_db_version', POISKOVICH_VERSION );
}

register_activation_hook( __FILE__, 'poiskovich_install' );

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'poiskovich_db_version' ) !== POISKOVICH_VERSION ) {
			poiskovich_install();
		}
	},
	5
);

// Чистка журнала — раз в сутки.
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'poiskovich_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'poiskovich_daily' );
		}
	}
);

add_action( 'poiskovich_daily', array( 'Poiskovich_Log', 'purge' ) );

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'poiskovich_daily' );
	}
);
