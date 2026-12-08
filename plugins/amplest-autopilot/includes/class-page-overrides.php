<?php
/**
 * 投稿ではないページ（トップのブログ一覧・カテゴリ・タグ・著者アーカイブなど）に
 * 適用した値の置き場。
 *
 * 1.7.5 までは、適用先を url_to_postid() で投稿に引き当てられないと
 * "Post not found for URL" で必ず失敗していた。診断はトップやアーカイブも
 * 回るので、提案の多く（しかもスコアが低く提案が集まりやすいトップ）が
 * 一度も反映できなかった（2026-12-01、本番の通し確認で12件中9件）。
 *
 * 投稿メタの代わりに、URL のパスをキーにしたオプション1つに保存する。
 * キーに入れる値の名前は投稿メタと同じ（_amplest_meta_title など）にして、
 * 出力側が「投稿メタ → ここ」の順に見るだけで済むようにしている。
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Amplest_Page_Overrides {

	const OPTION = 'amplest_page_overrides';

	/**
	 * 投稿以外のページに保存できる値。
	 * パンくず・引用は個別ページの出力にしか使われないので入れない。
	 */
	const FIELDS = array(
		'_amplest_meta_title',
		'_amplest_meta_description',
		'_amplest_faq',
		'_amplest_custom_schema',
		'_amplest_alt_overrides',
	);

	/**
	 * パスを比較用の形にそろえる（"/"、"/category/news/" の形）。
	 *
	 * @param string $path
	 * @return string
	 */
	public static function normalize_path( $path ) {
		$path = rawurldecode( (string) $path );
		$path = '/' . trim( $path, '/' );
		return '/' === $path ? '/' : $path . '/';
	}

	/**
	 * ページの見分けに使わないクエリ変数（ページ送り・表示形式など）。
	 */
	const IGNORED_QUERY_VARS = array( 'paged', 'page', 'cpage', 'preview', 'embed', 'feed', 'tb', 'pb' );

	/**
	 * クエリ文字列のうち、どのページかを決める WordPress のクエリ変数だけを残す。
	 *
	 * 基本パーマリンク（?cat=12 / ?author=2）ではアーカイブがトップと同じ "/" になる。
	 * パスだけをキーにすると、アーカイブに適用した値がトップや別のアーカイブにも
	 * 出てしまう。一方 utm_* などの関係ない変数まで含めると、広告経由の訪問で
	 * 適用した値が出なくなるので、WordPress が解釈する変数だけに絞る。
	 *
	 * @param string $query
	 * @return string 並べ替え済みのクエリ（無ければ ''）
	 */
	public static function routing_query( $query ) {
		if ( '' === (string) $query ) {
			return '';
		}
		parse_str( (string) $query, $args );
		global $wp;
		$public = ( $wp && ! empty( $wp->public_query_vars ) ) ? $wp->public_query_vars : array(
			'm', 'p', 'cat', 'tag', 'tag_id', 'author', 'author_name', 'category_name',
			'year', 'monthnum', 'day', 'w', 's', 'post_type', 'taxonomy', 'term', 'page_id', 'name', 'pagename',
		);
		$keep = array();
		foreach ( $args as $name => $value ) {
			if ( is_string( $value ) && '' !== $value
				&& in_array( $name, $public, true )
				&& ! in_array( $name, self::IGNORED_QUERY_VARS, true ) ) {
				$keep[ $name ] = $value;
			}
		}
		ksort( $keep );
		return http_build_query( $keep );
	}

	/**
	 * パスとクエリからキーを作る。
	 *
	 * @param string $path
	 * @param string $query
	 * @return string
	 */
	private static function make_key( $path, $query ) {
		$key   = self::normalize_path( $path );
		$query = self::routing_query( $query );
		return '' === $query ? $key : $key . '?' . $query;
	}

	/**
	 * 適用先 URL からキーを作る。このサイトの URL でなければ ''。
	 *
	 * @param string $url
	 * @return string
	 */
	public static function key_for_url( $url ) {
		$parts = wp_parse_url( (string) $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( empty( $parts['host'] ) || empty( $home['host'] ) ) {
			return '';
		}
		if ( strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return '';
		}
		return self::make_key(
			isset( $parts['path'] ) ? $parts['path'] : '/',
			isset( $parts['query'] ) ? $parts['query'] : ''
		);
	}

	/**
	 * いま表示しているページのキー。管理画面・2ページ目以降は ''。
	 *
	 * 2ページ目以降に同じ説明文や FAQ を出すと重複になるため、
	 * 適用したそのページ（1ページ目）だけに出す。
	 *
	 * @return string
	 */
	public static function current_key() {
		if ( is_admin() || ( function_exists( 'is_paged' ) && is_paged() ) ) {
			return '';
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path  = wp_parse_url( (string) $uri, PHP_URL_PATH );
		$query = wp_parse_url( (string) $uri, PHP_URL_QUERY );
		return self::make_key( is_string( $path ) ? $path : '/', is_string( $query ) ? $query : '' );
	}

	/**
	 * いま表示しているページの URL（FAQPage の @id 用）。
	 * キーにはサブディレクトリが含まれるので、home_url() に足すと二重になる。
	 *
	 * @return string
	 */
	public static function current_url() {
		$home = wp_parse_url( home_url( '/' ) );
		$host = isset( $home['host'] ) ? $home['host'] : '';
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';
		$scheme = isset( $home['scheme'] ) ? $home['scheme'] : 'https';
		return $scheme . '://' . $host . $port . self::current_key();
	}

	/**
	 * @param string $key
	 * @param string $field
	 * @return mixed '' when unset.
	 */
	public static function get( $key, $field ) {
		if ( '' === $key ) {
			return '';
		}
		$all = get_option( self::OPTION, array() );
		return ( is_array( $all ) && isset( $all[ $key ][ $field ] ) ) ? $all[ $key ][ $field ] : '';
	}

	/**
	 * @param string $key
	 * @param string $field
	 * @param mixed  $value
	 */
	public static function set( $key, $field, $value ) {
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
			$all[ $key ] = array();
		}
		$all[ $key ][ $field ] = $value;
		update_option( self::OPTION, $all, true );
	}

	/**
	 * @param string $key
	 * @param string $field
	 */
	public static function delete( $key, $field ) {
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $key ][ $field ] ) ) {
			return;
		}
		unset( $all[ $key ][ $field ] );
		if ( empty( $all[ $key ] ) ) {
			unset( $all[ $key ] );
		}
		if ( empty( $all ) ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, $all, true );
	}

	/**
	 * いま表示しているページに保存された値。
	 *
	 * @param string $field
	 * @return mixed '' when unset.
	 */
	public static function current( $field ) {
		return self::get( self::current_key(), $field );
	}
}
