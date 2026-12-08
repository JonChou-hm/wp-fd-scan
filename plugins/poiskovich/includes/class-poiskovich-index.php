<?php
/**
 * Индекс: где какое слово встречается.
 *
 * Почему индекс, а не поиск на лету. `LIKE '%слово%'` не использует
 * индексы MySQL — каждый запрос посетителя означает полный просмотр
 * таблицы записей. На сотне страниц это незаметно, на каталоге в тысячи
 * товаров сайт ложится. Поэтому слова раскладываются заранее.
 *
 * Почему таблица компактнее, чем у Relevanssi. У них на каждое слово
 * одиннадцать колонок-счётчиков (заголовок, текст, метки, поля, автор,
 * комментарии…) плюс три поля longtext с подробностями. Здесь одна
 * строка на пару «слово + запись» с полем источника и весом — таблица
 * выходит в разы меньше, а на большом каталоге размер индекса и есть
 * то, обо что упирается скорость.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Index {

	/**
	 * Источники и их вес.
	 *
	 * Заголовок весит вчетверо против текста: если слово вынесено в
	 * название, запись почти наверняка об этом и есть. Рубрики и метки
	 * посередине — их проставляют руками, но они общие для многих записей.
	 */
	const SOURCE_TITLE    = 1;
	const SOURCE_CONTENT  = 2;
	const SOURCE_EXCERPT  = 3;
	const SOURCE_TAXONOMY = 4;
	const SOURCE_META     = 5;

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		// Запись правится — переиндексируем только её.
		add_action( 'save_post', array( $this, 'reindex_post' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'forget_post' ) );
		add_action( 'trashed_post', array( $this, 'forget_post' ) );
	}

	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'poiskovich_index';
	}

	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		/*
		 * Ключ по слову — главный: поиск всегда начинается с него.
		 * Ключ по записи нужен, чтобы быстро выбросить её строки при
		 * переиндексации, иначе удаление превращалось бы в скан таблицы.
		 */
		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				stem VARCHAR(50) NOT NULL DEFAULT '',
				post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				post_type VARCHAR(20) NOT NULL DEFAULT '',
				source TINYINT UNSIGNED NOT NULL DEFAULT 2,
				hits SMALLINT UNSIGNED NOT NULL DEFAULT 1,
				PRIMARY KEY (id),
				KEY stem (stem),
				KEY post_id (post_id),
				KEY stem_type (stem, post_type)
			) {$collate};"
		);
	}

	public static function table_exists() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/** Типы записей, которые индексируем. */
	public static function post_types() {
		$types = Poiskovich_Settings::get( 'post_types' );

		if ( ! $types ) {
			$types = array( 'post', 'page' );

			if ( post_type_exists( 'product' ) ) {
				$types[] = 'product';
			}
		}

		return apply_filters( 'poiskovich_post_types', $types );
	}

	/**
	 * Разложить одну запись на слова.
	 *
	 * Возвращает число строк, которые ушли в индекс, — по нему видно, что
	 * запись действительно проиндексирована, а не молча пропущена.
	 */
	public function reindex_post( $post_id, $post = null ) {
		$post = $post ? $post : get_post( $post_id );

		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return 0;
		}

		$this->forget_post( $post->ID );

		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return 0;
		}

		// Записи под паролем в выдачу не попадают: посетитель всё равно
		// не увидит их содержимого.
		if ( '' !== $post->post_password ) {
			return 0;
		}

		$rows = array();

		$this->collect( $rows, $post->post_title, self::SOURCE_TITLE );
		$this->collect( $rows, $post->post_excerpt, self::SOURCE_EXCERPT );

		// Шорткоды раскрывать не пытаемся: они могут делать запросы к базе
		// и слать письма. Вырезаем их вместе с содержимым.
		$this->collect( $rows, strip_shortcodes( $post->post_content ), self::SOURCE_CONTENT );

		$this->collect_terms( $rows, $post );
		$this->collect_meta( $rows, $post );

		if ( ! $rows ) {
			return 0;
		}

		return $this->store( $post, $rows );
	}

	/** Слова из строки — в общую копилку. */
	private function collect( array &$rows, $text, $source ) {
		if ( ! $text ) {
			return;
		}

		foreach ( Poiskovich_Morphology::tokenize( $text ) as $stem => $hits ) {
			$key = $stem . ':' . $source;

			$rows[ $key ] = array(
				'stem'   => $stem,
				'source' => $source,
				// Ограничиваем: слово, повторённое двести раз, не делает
				// запись в двести раз релевантнее.
				'hits'   => isset( $rows[ $key ] ) ? min( 255, $rows[ $key ]['hits'] + $hits ) : min( 255, $hits ),
			);
		}
	}

	/** Рубрики, метки, категории товара. */
	private function collect_terms( array &$rows, $post ) {
		$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );

		foreach ( $taxonomies as $tax ) {
			if ( ! $tax->public || ! $tax->show_ui ) {
				continue;
			}

			$terms = get_the_terms( $post->ID, $tax->name );

			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				$this->collect( $rows, $term->name, self::SOURCE_TAXONOMY );
			}
		}
	}

	/**
	 * Произвольные поля.
	 *
	 * Только те, что владелец указал сам. Индексировать всё подряд нельзя:
	 * там служебные данные плагинов, сериализованные массивы и мусор,
	 * который забьёт индекс и испортит выдачу.
	 */
	private function collect_meta( array &$rows, $post ) {
		$keys = Poiskovich_Settings::get( 'meta_keys' );

		if ( ! $keys ) {
			return;
		}

		foreach ( (array) $keys as $key ) {
			$value = get_post_meta( $post->ID, $key, true );

			if ( is_string( $value ) && '' !== $value ) {
				$this->collect( $rows, $value, self::SOURCE_META );
			}
		}
	}

	/** Запись строк одним запросом. */
	private function store( $post, array $rows ) {
		global $wpdb;

		$table  = self::table();
		$values = array();

		foreach ( $rows as $row ) {
			$values[] = $wpdb->prepare(
				'(%s, %d, %s, %d, %d)',
				$row['stem'],
				$post->ID,
				$post->post_type,
				$row['source'],
				$row['hits']
			);
		}

		// Пачками: один запрос на тысячи строк упрётся в max_allowed_packet,
		// а по строке за запрос — это тысячи обращений на одну запись.
		$written = 0;

		foreach ( array_chunk( $values, 200 ) as $chunk ) {
			/*
			 * Каждая строка значений уже собрана через $wpdb->prepare() выше,
			 * здесь склеиваются только готовые безопасные фрагменты, а имя
			 * таблицы приходит из $wpdb->prefix. Готовить запрос повторно
			 * нечем — плейсхолдеров в строке уже не осталось.
			 *
			 * Собираем строку отдельной командой: phpcs:ignore действует
			 * только на следующую строку, а в многострочном вызове
			 * проблемное место оказывалось ниже и оставалось непокрытым.
			 */
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql = "INSERT INTO {$table} (stem, post_id, post_type, source, hits) VALUES " . implode( ',', $chunk );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$written += (int) $wpdb->query( $sql );
		}

		return $written;
	}

	public function forget_post( $post_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ), array( '%d' ) );
	}

	/**
	 * Полная переиндексация порциями.
	 *
	 * Порциями, а не разом: на большом каталоге единый проход упрётся в
	 * лимит времени PHP, и владелец получит белый экран вместо индекса.
	 *
	 * @param int $offset С какой записи продолжать.
	 * @param int $batch  Сколько записей за раз.
	 * @return array Сколько обработано и сколько осталось.
	 */
	public function rebuild( $offset = 0, $batch = 50 ) {
		global $wpdb;

		if ( 0 === $offset ) {
			// Имя таблицы собрано из $wpdb->prefix, пользовательских данных в
			// запросе нет; идентификаторы $wpdb->prepare() подготавливать не умеет.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() );
		}

		$types = self::post_types();

		$posts = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => $batch,
				'offset'           => $offset,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);

		$done = 0;

		foreach ( $posts as $post ) {
			$this->reindex_post( $post->ID, $post );
			$done++;
		}

		$total = 0;

		foreach ( $types as $type ) {
			$counts = wp_count_posts( $type );
			$total += isset( $counts->publish ) ? (int) $counts->publish : 0;
		}

		return array(
			'done'      => $done,
			'processed' => $offset + $done,
			'total'     => $total,
			'finished'  => ( $offset + $done ) >= $total || ! $posts,
		);
	}

	/** Сколько всего строк и записей в индексе. */
	public static function stats() {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return array( 'rows' => 0, 'posts' => 0, 'size' => 0 );
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$posts = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$table}" );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$size = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT (data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s AND table_name = %s',
				DB_NAME,
				$table
			)
		);

		return array(
			'rows'  => $rows,
			'posts' => $posts,
			'size'  => $size,
		);
	}
}
