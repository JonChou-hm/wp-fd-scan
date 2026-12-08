<?php
/**
 * Подсветка найденных слов.
 *
 * Делается в браузере, а не фильтрами `the_title`/`get_the_excerpt`.
 * Причина простая и обнаружилась сразу на живом сайте: темы выводят
 * заголовки и описания через `esc_html()`, и вставленный нами тег
 * приезжает на страницу текстом — посетитель видит
 * «&lt;mark&gt;плагины&lt;/mark&gt;» вместо подсветки. Определить заранее,
 * экранирует тема или нет, невозможно.
 *
 * Подсветка на клиенте от этого не зависит вовсе: мы не вставляем HTML в
 * контент, а обходим готовые текстовые узлы. Заодно это безопаснее —
 * содержимое записи не проходит через нашу склейку строк.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Highlight {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets() {
		if ( is_admin() || ! is_search() || ! Poiskovich_Settings::get( 'highlight' ) ) {
			return;
		}

		$stems = Poiskovich_Search::instance()->stems();

		if ( ! $stems ) {
			$stems = array_keys( Poiskovich_Morphology::tokenize( get_search_query() ) );
		}

		if ( ! $stems ) {
			return;
		}

		wp_enqueue_script(
			'poiskovich-highlight',
			POISKOVICH_URL . 'assets/highlight.js',
			array(),
			(string) filemtime( POISKOVICH_DIR . 'assets/highlight.js' ),
			true
		);

		/*
		 * Отдаём не сами основы, а готовые пары «слово → основа» для слов
		 * запроса плюс список основ. Сверять основы в браузере нечем —
		 * стеммер живёт на сервере, а тащить его копию в JS значило бы
		 * держать две реализации морфологии, которые разойдутся.
		 * Поэтому в браузере сравниваем по началу слова: основа это и есть
		 * начало всех его форм.
		 */
		wp_localize_script(
			'poiskovich-highlight',
			'PoiskovichHighlight',
			array( 'stems' => array_values( $stems ) )
		);

		/*
		 * Правила подсветки отдаём через WordPress, а не печатаем в wp_head.
		 * Отдельного файла ради трёх строк по-прежнему заводить незачем, но
		 * встроенный стиль должен быть привязан к зарегистрированному
		 * дескриптору: тогда его видят кеширующие и оптимизирующие плагины и
		 * не ломают порядок загрузки.
		 *
		 * Регистрируем пустой стиль-носитель: у него нет своего файла, он
		 * нужен только как якорь для wp_add_inline_style().
		 */
		wp_register_style( 'poiskovich-highlight', false, array(), POISKOVICH_VERSION );
		wp_enqueue_style( 'poiskovich-highlight' );
		wp_add_inline_style( 'poiskovich-highlight', $this->styles() );
	}

	/**
	 * Оформление подсветки.
	 *
	 * Цвет текста наследуется у темы, чтобы подсветка не спорила с её видом.
	 *
	 * @return string
	 */
	public function styles() {
		return '.poiskovich-mark{background:rgba(255,215,0,.45);color:inherit;padding:0 .1em;border-radius:2px}';
	}
}
