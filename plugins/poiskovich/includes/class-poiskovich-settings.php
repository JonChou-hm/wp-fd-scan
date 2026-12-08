<?php
/**
 * Настройки.
 *
 * Одна опция на всё: их немного, и дробить незачем. Значения по
 * умолчанию подобраны так, чтобы плагин был полезен сразу после
 * включения, без похода в настройки, — как мы выяснили на «Примерке»,
 * настройка, без которой продукт не работает, воспринимается как поломка.
 *
 * @package Poiskovich
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Poiskovich_Settings {

	const OPTION = 'poiskovich_options';

	public static function defaults() {
		$types = array( 'post', 'page' );

		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}

		return array(
			'post_types' => $types,

			/*
			 * Веса источников. Заголовок весит вчетверо против текста:
			 * если слово вынесено в название, запись почти наверняка об
			 * этом. Рубрики посередине — их ставят руками, но они общие
			 * для многих записей.
			 */
			'weight_title'    => 8,
			'weight_excerpt'  => 4,
			'weight_taxonomy' => 3,
			'weight_content'  => 2,
			'weight_meta'     => 2,

			/*
			 * Вес по типу записи. У Relevanssi это платная возможность;
			 * здесь она бесплатна. Для магазина товары обычно важнее
			 * статей блога, но решает владелец.
			 */
			'type_weights' => array(),

			// Все слова запроса обязательны. Иначе поиск «красный диван»
			// вернёт всё красное и все диваны — и утонет нужное.
			'match_all'    => 1,

			'highlight'    => 1,
			'log_enabled'  => 1,

			// Произвольные поля: только те, что указал владелец.
			'meta_keys'    => array(),

			// Записи и разделы, которых в выдаче быть не должно.
			'exclude_ids'  => array(),

			// «Ищут X → отправить на страницу Y». У Relevanssi платно.
			'redirects'    => array(),
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Какие ключи опций относится к какой вкладке админки.
	 *
	 * Используется sanitize(), чтобы сохранение одной вкладки не обнуляло
	 * настройки остальных — та же беда уже случалась в ProstoSEO: форма без
	 * скрытого маркера секции стирала соседние вкладки, потому что
	 * отсутствующее в $_POST поле неотличимо от «очистили руками».
	 */
	public static function sections() {
		return array(
			'where'     => array( 'post_types', 'meta_keys', 'exclude_ids' ),
			'relevance' => array( 'weight_title', 'weight_excerpt', 'weight_taxonomy', 'weight_content', 'weight_meta', 'type_weights', 'match_all', 'highlight', 'log_enabled' ),
			'redirects' => array( 'redirects' ),
		);
	}

	/**
	 * Санитайзер формы.
	 *
	 * Без $section — старое поведение: разбирает $input целиком, начиная от
	 * значений по умолчанию (нужно там, где форма и правда одна на всю
	 * страницу). С $section — разбирает $input тем же способом, но в
	 * сохранённый результат идут только ключи этой вкладки, остальные
	 * берутся из $existing нетронутыми.
	 */
	public static function sanitize( array $input, $section = null, array $existing = array() ) {
		$full = self::sanitize_full( $input );

		if ( null === $section ) {
			return $full;
		}

		$sections = self::sections();
		$base     = wp_parse_args( $existing, self::defaults() );

		if ( isset( $sections[ $section ] ) ) {
			foreach ( $sections[ $section ] as $key ) {
				$base[ $key ] = $full[ $key ];
			}
		}

		return $base;
	}

	private static function sanitize_full( array $input ) {
		$defaults = self::defaults();
		$clean    = array();

		foreach ( array( 'weight_title', 'weight_excerpt', 'weight_taxonomy', 'weight_content', 'weight_meta' ) as $key ) {
			$value = isset( $input[ $key ] ) ? (int) $input[ $key ] : $defaults[ $key ];

			// Ноль означает «не учитывать источник» — это осмысленно.
			$clean[ $key ] = max( 0, min( 20, $value ) );
		}

		foreach ( array( 'match_all', 'highlight', 'log_enabled' ) as $key ) {
			$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$clean['post_types'] = array();

		if ( isset( $input['post_types'] ) ) {
			foreach ( (array) $input['post_types'] as $type ) {
				$type = sanitize_key( $type );

				if ( $type && post_type_exists( $type ) ) {
					$clean['post_types'][] = $type;
				}
			}
		}

		if ( ! $clean['post_types'] ) {
			$clean['post_types'] = $defaults['post_types'];
		}

		$clean['type_weights'] = array();

		if ( isset( $input['type_weights'] ) ) {
			foreach ( (array) $input['type_weights'] as $type => $weight ) {
				$type = sanitize_key( $type );

				if ( $type && post_type_exists( $type ) ) {
					$clean['type_weights'][ $type ] = max( 0, min( 10, (float) $weight ) );
				}
			}
		}

		// Ключи полей приходят строкой по одному на строку — так их проще
		// вводить, чем в поле через запятую.
		$clean['meta_keys'] = array();

		if ( isset( $input['meta_keys'] ) ) {
			$raw = is_array( $input['meta_keys'] ) ? implode( "\n", $input['meta_keys'] ) : (string) $input['meta_keys'];

			foreach ( preg_split( '/[\r\n,]+/', $raw ) as $key ) {
				$key = sanitize_text_field( trim( $key ) );

				if ( '' !== $key ) {
					$clean['meta_keys'][] = $key;
				}
			}
		}

		$clean['exclude_ids'] = array();

		if ( isset( $input['exclude_ids'] ) ) {
			$raw = is_array( $input['exclude_ids'] ) ? implode( ',', $input['exclude_ids'] ) : (string) $input['exclude_ids'];

			foreach ( preg_split( '/[^0-9]+/', $raw ) as $id ) {
				if ( '' !== $id && (int) $id > 0 ) {
					$clean['exclude_ids'][] = (int) $id;
				}
			}
		}

		$clean['redirects'] = self::sanitize_redirects( isset( $input['redirects'] ) ? $input['redirects'] : array() );

		return $clean;
	}

	/**
	 * Правила «запрос → адрес».
	 *
	 * Запрос приводим к основам: тогда правило на «доставку» сработает и
	 * на «доставка», и на «доставке» — иначе владельцу пришлось бы
	 * заводить строку на каждую форму слова.
	 */
	private static function sanitize_redirects( $input ) {
		$out = array();

		if ( ! is_array( $input ) ) {
			return $out;
		}

		foreach ( $input as $rule ) {
			if ( empty( $rule['query'] ) || empty( $rule['url'] ) ) {
				continue;
			}

			$query = sanitize_text_field( $rule['query'] );
			$url   = esc_url_raw( $rule['url'] );

			if ( '' === $query || '' === $url ) {
				continue;
			}

			$out[] = array(
				'query' => $query,
				'key'   => implode( ' ', array_keys( Poiskovich_Morphology::tokenize( $query ) ) ),
				'url'   => $url,
			);
		}

		return $out;
	}

	/** Вес источника по его коду в индексе. */
	public static function source_weight( $source ) {
		$map = array(
			Poiskovich_Index::SOURCE_TITLE    => 'weight_title',
			Poiskovich_Index::SOURCE_CONTENT  => 'weight_content',
			Poiskovich_Index::SOURCE_EXCERPT  => 'weight_excerpt',
			Poiskovich_Index::SOURCE_TAXONOMY => 'weight_taxonomy',
			Poiskovich_Index::SOURCE_META     => 'weight_meta',
		);

		return isset( $map[ $source ] ) ? (int) self::get( $map[ $source ] ) : 1;
	}
}
