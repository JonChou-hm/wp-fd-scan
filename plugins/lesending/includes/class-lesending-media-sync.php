<?php
/**
 * 同步文章内图片与特色图到远程站点。
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesending_Media_Sync {

	const META_MAP = '_lesending_remote_media_map';
	const MAX_IMAGES = 30;

	/**
	 * 为远程发布准备正文与媒体字段。
	 *
	 * @param array    $site    远程站点配置（含 id、auth_mode 等）。
	 * @param \WP_Post $post    本地文章。
	 * @param int      $post_id 本地文章 ID。
	 * @return array{content:string,excerpt:string,featured_media?:int,featured_image_url?:string,sideload_images?:array<int,string>}|WP_Error
	 */
	public static function prepare_for_remote( $site, WP_Post $post, $post_id ) {
		$sync = Lesending_Plugin::is_media_sync_enabled()
			&& apply_filters( 'lesending_sync_media', true, $post, $site );
		if ( ! $sync ) {
			return array(
				'content' => $post->post_content,
				'excerpt' => $post->post_excerpt,
			);
		}

		$site_id = isset( $site['id'] ) ? (string) $site['id'] : '';
		$auth    = ( isset( $site['auth_mode'] ) && 'bridge' === $site['auth_mode'] ) ? 'bridge' : 'rest';

		$sources = self::collect_image_sources( $post );
		if ( empty( $sources ) ) {
			return array(
				'content' => $post->post_content,
				'excerpt' => $post->post_excerpt,
			);
		}

		if ( 'bridge' === $auth ) {
			return self::prepare_for_bridge( $post, $sources );
		}

		return self::prepare_for_rest( $site, $post, $post_id, $site_id, $sources );
	}

	/**
	 * @param \WP_Post $post 文章。
	 * @return array<int,array{url:string,attachment_id:int}>
	 */
	private static function collect_image_sources( WP_Post $post ) {
		$found = array();
		$urls  = array();

		if ( preg_match_all( '#<img[^>]+src=["\']([^"\']+)#i', $post->post_content, $matches ) ) {
			foreach ( $matches[1] as $raw ) {
				$urls[] = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( preg_match_all( '#wp-image-(\d+)#i', $post->post_content, $id_matches ) ) {
			foreach ( $id_matches[1] as $aid ) {
				$url = wp_get_attachment_url( (int) $aid );
				if ( $url ) {
					$urls[] = $url;
				}
			}
		}

		$thumb_id = (int) get_post_thumbnail_id( $post->ID );
		if ( $thumb_id > 0 ) {
			$thumb_url = wp_get_attachment_url( $thumb_id );
			if ( $thumb_url ) {
				$urls[] = $thumb_url;
			}
		}

		$uploads = wp_upload_dir();
		$baseurl = isset( $uploads['baseurl'] ) ? $uploads['baseurl'] : '';

		foreach ( array_unique( $urls ) as $url ) {
			$url = esc_url_raw( $url );
			if ( $url === '' ) {
				continue;
			}
			if ( $baseurl !== '' && 0 !== strpos( $url, $baseurl ) ) {
				continue;
			}
			$aid = (int) attachment_url_to_postid( $url );
			if ( $aid <= 0 ) {
				$aid = self::attachment_id_from_scaled_url( $url );
			}
			$canonical = $aid > 0 ? wp_get_attachment_url( $aid ) : $url;
			if ( ! $canonical ) {
				$canonical = $url;
			}
			$key = $aid > 0 ? 'att:' . $aid : 'url:' . md5( $canonical );
			if ( ! isset( $found[ $key ] ) ) {
				$found[ $key ] = array(
					'url'             => $canonical,
					'attachment_id'   => $aid,
				);
			}
			if ( count( $found ) >= self::MAX_IMAGES ) {
				break;
			}
		}

		return array_values( $found );
	}

	/**
	 * @param string $url 可能带 -300x200 缩略图后缀的 URL。
	 * @return int
	 */
	private static function attachment_id_from_scaled_url( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || $path === '' ) {
			return 0;
		}
		$dir  = dirname( $path );
		$file = basename( $path );
		if ( preg_match( '/^(.+)-\d+x\d+(\.[a-zA-Z0-9]+)$/', $file, $m ) ) {
			$guess = $dir . '/' . $m[1] . $m[2];
			$aid   = (int) attachment_url_to_postid( home_url( $guess ) );
			if ( $aid > 0 ) {
				return $aid;
			}
		}
		return 0;
	}

	/**
	 * @param \WP_Post $post    文章。
	 * @param array    $sources 图片源。
	 * @return array{content:string,excerpt:string,featured_image_url:string,sideload_images:array<int,string>}
	 */
	private static function prepare_for_bridge( WP_Post $post, array $sources ) {
		$list = array();
		foreach ( $sources as $row ) {
			if ( ! empty( $row['url'] ) ) {
				$list[] = $row['url'];
			}
		}
		$list = array_values( array_unique( $list ) );

		$featured_url = '';
		$thumb_id     = (int) get_post_thumbnail_id( $post->ID );
		if ( $thumb_id > 0 ) {
			$featured_url = (string) wp_get_attachment_url( $thumb_id );
		}

		return array(
			'content'             => $post->post_content,
			'excerpt'             => $post->post_excerpt,
			'featured_image_url'  => $featured_url,
			'sideload_images'     => $list,
		);
	}

	/**
	 * @param array    $site    站点。
	 * @param \WP_Post $post    文章。
	 * @param int      $post_id 文章 ID。
	 * @param string   $site_id 站点 UUID。
	 * @param array    $sources 图片源。
	 * @return array{content:string,excerpt:string,featured_media:int}|WP_Error
	 */
	private static function prepare_for_rest( $site, WP_Post $post, $post_id, $site_id, array $sources ) {
		$base = Lesending_Remote_Api::normalize_base_url( $site['url'] ?? '' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$rest_cfg = Lesending_Remote_Api::resolve_rest_config( $base );
		if ( is_wp_error( $rest_cfg ) ) {
			return $rest_cfg;
		}

		$map      = self::get_site_media_map( $post_id, $site_id );
		$replace  = array();
		$featured = 0;

		foreach ( $sources as $row ) {
			$cache_key = $row['attachment_id'] > 0 ? 'att:' . $row['attachment_id'] : 'url:' . md5( $row['url'] );
			if ( isset( $map[ $cache_key ]['remote_url'] ) ) {
				$replace[ $row['url'] ] = $map[ $cache_key ]['remote_url'];
				if ( $row['attachment_id'] > 0 && (int) get_post_thumbnail_id( $post->ID ) === $row['attachment_id'] ) {
					$featured = (int) ( $map[ $cache_key ]['remote_id'] ?? 0 );
				}
				continue;
			}

			$upload = Lesending_Remote_Api::upload_media( $site, $rest_cfg, $row['attachment_id'], $row['url'] );
			if ( is_wp_error( $upload ) ) {
				continue;
			}
			$map[ $cache_key ] = array(
				'remote_id'  => (int) $upload['id'],
				'remote_url' => (string) $upload['url'],
			);
			$replace[ $row['url'] ] = (string) $upload['url'];
			if ( $row['attachment_id'] > 0 && (int) get_post_thumbnail_id( $post->ID ) === $row['attachment_id'] ) {
				$featured = (int) $upload['id'];
			}
		}

		self::save_site_media_map( $post_id, $site_id, $map );

		foreach ( $sources as $row ) {
			if ( empty( $replace[ $row['url'] ] ) ) {
				continue;
			}
			self::expand_replace_variants( $post->post_content, $row['url'], $replace[ $row['url'] ], $replace );
			self::expand_replace_variants( $post->post_excerpt, $row['url'], $replace[ $row['url'] ], $replace );
		}

		$content = self::replace_urls_in_html( $post->post_content, $replace );
		$excerpt = self::replace_urls_in_html( $post->post_excerpt, $replace );

		return array(
			'content'         => $content,
			'excerpt'         => $excerpt,
			'featured_media'  => $featured,
		);
	}

	/**
	 * 将正文里同一张图的缩略图 URL 也纳入替换表。
	 *
	 * @param string $html       HTML。
	 * @param string $local_url  原图 URL。
	 * @param string $remote_url 远程 URL。
	 * @param array  $replace    替换表（引用传递）。
	 */
	private static function expand_replace_variants( $html, $local_url, $remote_url, array &$replace ) {
		$path = wp_parse_url( $local_url, PHP_URL_PATH );
		if ( ! is_string( $path ) || $path === '' || $html === '' ) {
			return;
		}
		$dir  = dirname( $path );
		$file = basename( $path );
		$name = preg_replace( '/\.[^.]+$/', '', $file );
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		if ( $name === '' || $ext === '' ) {
			return;
		}
		$pattern = '#https?://[^"\'\s<>]+' . preg_quote( $dir, '#' ) . '/' . preg_quote( $name, '#' ) . '(?:-\d+x\d+)?\.' . preg_quote( $ext, '#' ) . '#i';
		if ( preg_match_all( $pattern, $html, $matches ) ) {
			foreach ( array_unique( $matches[0] ) as $variant ) {
				$replace[ $variant ] = $remote_url;
			}
		}
	}

	/**
	 * @param string $html     HTML。
	 * @param array  $replace  本地 URL => 远程 URL。
	 * @return string
	 */
	private static function replace_urls_in_html( $html, array $replace ) {
		if ( $html === '' || empty( $replace ) ) {
			return $html;
		}
		uksort(
			$replace,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $replace as $from => $to ) {
			$html = str_replace( $from, $to, $html );
		}
		return $html;
	}

	/**
	 * @param int    $post_id 文章 ID。
	 * @param string $site_id 站点 ID。
	 * @return array<string,array{remote_id:int,remote_url:string}>
	 */
	private static function get_site_media_map( $post_id, $site_id ) {
		$all = get_post_meta( $post_id, self::META_MAP, true );
		if ( ! is_array( $all ) ) {
			return array();
		}
		if ( ! isset( $all[ $site_id ] ) || ! is_array( $all[ $site_id ] ) ) {
			return array();
		}
		return $all[ $site_id ];
	}

	/**
	 * @param int    $post_id 文章 ID。
	 * @param string $site_id 站点 ID。
	 * @param array  $map     映射。
	 */
	private static function save_site_media_map( $post_id, $site_id, array $map ) {
		$all = get_post_meta( $post_id, self::META_MAP, true );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $site_id ] = $map;
		update_post_meta( $post_id, self::META_MAP, $all );
	}
}
