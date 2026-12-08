<?php
/**
 * Сам поиск.
 *
 * Подменяем результаты штатного поиска WordPress, а не рисуем свою
 * страницу: тогда работает шаблон темы, пагинация и всё, к чему привык
 * сайт. Мы лишь подставляем список идентификаторов в нужном порядке.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Search {

	private static $instance = null;

	/** Основы текущего запроса — нужны потом для подсветки. */
	private $stems = array();

	/** Найденные записи текущего запроса — их же требует WooCommerce. */
	private $found = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		// Приоритет поздний: пусть сначала отработают фильтры темы.
		add_action( 'pre_get_posts', array( $this, 'take_over' ), 20 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
	}

	/** Наш ли это запрос. */
	private function is_target( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return false;
		}

		if ( ! Poiskovich_Index::table_exists() ) {
			return false;
		}

		return '' !== trim( (string) $query->get( 's' ) );
	}

	/**
	 * Подменяем выдачу.
	 *
	 * Отдаём готовый список ID и просим WordPress не сортировать его
	 * заново — иначе он выстроит записи по дате и от релевантности не
	 * останется ничего.
	 */
	public function take_over( $query ) {
		if ( ! $this->is_target( $query ) ) {
			return;
		}

		$search = trim( (string) $query->get( 's' ) );
		$ids    = $this->find( $search );

		/**
		 * Итоговый список — на случай, если сайту нужно вмешаться.
		 */
		$ids = apply_filters( 'poiskovich_results', $ids, $search );

		if ( ! $ids ) {
			// Пустой поиск должен дать пустую выдачу, а не всё подряд:
			// post__in с пустым массивом WordPress игнорирует, поэтому
			// подставляем заведомо несуществующий идентификатор.
			$ids = array( 0 );
		}

		$query->set( 'post__in', $ids );
		$query->set( 'orderby', 'post__in' );
		$query->set( 'order', 'DESC' );
		$query->set( 'post_type', Poiskovich_Index::post_types() );

		/*
		 * Своё условие поиска WordPress строит отдельно, и оно выбросило бы
		 * часть найденного нами. Убираем именно его — фильтром, а НЕ
		 * обнулением `s`: без `s` пропадает заголовок «Результаты поиска
		 * «запрос»», перестают работать `get_search_query()` и поле поиска
		 * в шапке, куда тема подставляет введённое.
		 */
		add_filter( 'posts_search', array( $this, 'drop_default_search' ), 10, 2 );

		/*
		 * WooCommerce считает запрос «продуктовым», раз в типах есть товар,
		 * и в своём обработчике `pre_get_posts` перезаписывает `post__in`
		 * значением фильтра `loop_shop_post_in` — то есть пустым массивом.
		 * Наши результаты при этом пропадали, и выдача оказывалась пустой.
		 * Отдаём ему тот же список через его же точку расширения.
		 */
		$this->found = $ids;

		add_filter( 'loop_shop_post_in', array( $this, 'keep_results' ) );

		if ( Poiskovich_Settings::get( 'log_enabled' ) ) {
			Poiskovich_Log::record( $search, count( $ids ) === 1 && 0 === $ids[0] ? 0 : count( $ids ) );
		}
	}

	/**
	 * Идентификаторы записей по запросу, от самых подходящих.
	 */
	public function find( $search, $limit = 200 ) {
		global $wpdb;

		$stems = array_keys( Poiskovich_Morphology::tokenize( $search ) );

		$this->stems = $stems;

		if ( ! $stems ) {
			return array();
		}

		$table = Poiskovich_Index::table();

		$placeholders = implode( ',', array_fill( 0, count( $stems ), '%s' ) );

		/*
		 * Вес источника подставляем прямо в SQL — так база сама считает
		 * итоговую сумму, и в PHP не приходится тянуть тысячи строк.
		 */
		$weights = array();

		foreach ( array(
			Poiskovich_Index::SOURCE_TITLE,
			Poiskovich_Index::SOURCE_CONTENT,
			Poiskovich_Index::SOURCE_EXCERPT,
			Poiskovich_Index::SOURCE_TAXONOMY,
			Poiskovich_Index::SOURCE_META,
		) as $source ) {
			$weights[] = $wpdb->prepare( 'WHEN %d THEN %d', $source, Poiskovich_Settings::source_weight( $source ) );
		}

		$score = 'SUM(i.hits * CASE i.source ' . implode( ' ', $weights ) . ' ELSE 1 END)';

		$having = '';

		// Все слова обязательны: иначе «красный диван» вернёт всё красное.
		if ( Poiskovich_Settings::get( 'match_all' ) && count( $stems ) > 1 ) {
			$having = $wpdb->prepare( 'HAVING COUNT(DISTINCT i.stem) = %d', count( $stems ) );
		}

		$exclude = array_map( 'intval', (array) Poiskovich_Settings::get( 'exclude_ids' ) );
		$where   = '';

		if ( $exclude ) {
			$where = ' AND i.post_id NOT IN (' . implode( ',', $exclude ) . ')';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.post_id, i.post_type, {$score} AS score
				FROM {$table} i
				WHERE i.stem IN ({$placeholders}){$where}
				GROUP BY i.post_id
				{$having}
				ORDER BY score DESC
				LIMIT %d",
				array_merge( $stems, array( (int) $limit ) )
			)
		);

		if ( ! $rows ) {
			return array();
		}

		/*
		 * Вес типа записи применяем здесь, а не в SQL: типов немного,
		 * строк после группировки тоже, а запрос остаётся читаемым.
		 */
		$type_weights = (array) Poiskovich_Settings::get( 'type_weights' );
		$scored       = array();

		foreach ( $rows as $row ) {
			$multiplier = isset( $type_weights[ $row->post_type ] ) ? (float) $type_weights[ $row->post_type ] : 1.0;

			$scored[ (int) $row->post_id ] = (float) $row->score * $multiplier;
		}

		arsort( $scored );

		return array_keys( $scored );
	}

	/**
	 * Отдать найденное WooCommerce.
	 *
	 * Он сам сложит наш список со своими ограничениями (скрытые товары,
	 * наличие), поэтому подменять его целиком неправильно — возвращаем
	 * ровно наши результаты и даём ему отфильтровать своё.
	 */
	public function keep_results( $ids ) {
		return $this->found ? $this->found : $ids;
	}

	/**
	 * Снять условие поиска, которое строит сам WordPress.
	 *
	 * Только для главного запроса и один раз: фильтр вешается в
	 * `pre_get_posts` и должен уйти сразу после, иначе он снимет поиск и
	 * у вложенных запросов темы — например, в блоке «похожие товары».
	 */
	public function drop_default_search( $search_sql, $query ) {
		if ( ! $query->is_main_query() || ! $query->is_search() ) {
			return $search_sql;
		}

		remove_filter( 'posts_search', array( $this, 'drop_default_search' ), 10 );

		return '';
	}

	/** Основы текущего запроса — для подсветки в результатах. */
	public function stems() {
		return $this->stems;
	}

	/**
	 * Перенаправление частых запросов.
	 *
	 * «Ищут доставку — отправь на страницу доставки». У Relevanssi это
	 * платная возможность; здесь она бесплатна и работает по основам,
	 * поэтому одно правило покрывает все формы слова.
	 */
	public function maybe_redirect() {
		if ( ! is_search() ) {
			return;
		}

		$search = trim( (string) get_search_query() );

		if ( '' === $search ) {
			return;
		}

		$rules = (array) Poiskovich_Settings::get( 'redirects' );

		if ( ! $rules ) {
			return;
		}

		$key = implode( ' ', array_keys( Poiskovich_Morphology::tokenize( $search ) ) );

		foreach ( $rules as $rule ) {
			if ( empty( $rule['key'] ) || $rule['key'] !== $key ) {
				continue;
			}

			if ( Poiskovich_Settings::get( 'log_enabled' ) ) {
				Poiskovich_Log::record( $search, -1 );
			}

			wp_safe_redirect( $rule['url'], 302 );
			exit;
		}
	}
}
