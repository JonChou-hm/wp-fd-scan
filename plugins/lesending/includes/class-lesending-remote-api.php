<?php
/**
 * 通过 WordPress REST API 与远程站点通信。
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lesending_Remote_Api {

	/**
	 * 规范化站点根 URL（带尾斜杠的 home）。
	 *
	 * @param string $url 用户填写的地址。
	 * @return string|\WP_Error
	 */
	public static function normalize_base_url( $url ) {
		$url = trim( (string) $url );
		$pos = stripos( $url, '/wp-admin' );
		if ( false !== $pos ) {
			$url = substr( $url, 0, $pos );
		}
		$pos = stripos( $url, '/wp-login.php' );
		if ( false !== $pos ) {
			$url = substr( $url, 0, $pos );
		}
		$url = esc_url_raw( $url );
		if ( $url === '' ) {
			return new WP_Error( 'lesending_empty_url', __( '站点地址不能为空。', 'lesending' ) );
		}
		$secure = self::assert_https_url( $url );
		if ( is_wp_error( $secure ) ) {
			return $secure;
		}
		$url = untrailingslashit( $url );
		return $url;
	}

	/**
	 * 默认要求 HTTPS；本地调试可用过滤器放行。
	 *
	 * @param string $url URL。
	 * @return true|\WP_Error
	 */
	public static function assert_https_url( $url ) {
		$allow_http = (bool) apply_filters( 'lesending_allow_insecure_remote', false, $url );
		if ( $allow_http ) {
			return true;
		}
		if ( 0 === strpos( $url, 'https://' ) ) {
			return true;
		}
		return new WP_Error(
			'lesending_https_required',
			__( '远程站点与桥接地址须使用 HTTPS。本地调试可使用过滤器 lesending_allow_insecure_remote。', 'lesending' )
		);
	}

	/**
	 * 出站 HTTP（优先 wp_safe_remote_*，凭据请求禁止跟随重定向）。
	 *
	 * @param string               $method  GET|POST|PUT|...
	 * @param string               $url     URL。
	 * @param array<string,mixed>  $args    请求参数。
	 * @param bool                 $auth    是否携带凭据（Basic / 桥接密钥）。
	 * @return array|\WP_Error
	 */
	private static function remote_request( $method, $url, array $args, $auth = false ) {
		$secure = self::assert_https_url( $url );
		if ( is_wp_error( $secure ) ) {
			return $secure;
		}
		$args['method']      = strtoupper( (string) $method );
		$args['timeout']     = isset( $args['timeout'] ) ? (int) $args['timeout'] : 20;
		$args['sslverify']   = (bool) apply_filters( 'lesending_remote_sslverify', true );
		$args['redirection'] = $auth ? 0 : ( isset( $args['redirection'] ) ? (int) $args['redirection'] : 3 );
		$args['user-agent']  = isset( $args['user-agent'] )
			? $args['user-agent']
			: ( 'Lesending/' . ( defined( 'LESENDING_VERSION' ) ? LESENDING_VERSION : '1' ) . '; ' . home_url( '/' ) );

		if ( function_exists( 'wp_safe_remote_request' ) ) {
			return wp_safe_remote_request( $url, $args );
		}
		return wp_remote_request( $url, $args );
	}

	/**
	 * 测试远程连接（REST 或桥接）。
	 *
	 * @param array $site 站点配置。
	 * @return true|\WP_Error
	 */
	public static function test_connection( $site ) {
		$mode = isset( $site['auth_mode'] ) && 'bridge' === $site['auth_mode'] ? 'bridge' : 'rest';
		if ( 'bridge' === $mode ) {
			return self::bridge_test_ping( $site );
		}

		$base = self::normalize_base_url( $site['url'] ?? '' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$rest_cfg = self::resolve_rest_config( $base );
		if ( is_wp_error( $rest_cfg ) ) {
			return $rest_cfg;
		}

		$endpoint = self::rest_route_url( $rest_cfg, '/wp/v2/users/me' );
		$response = self::remote_request(
			'GET',
			$endpoint,
			array(
				'timeout' => 20,
				'headers' => array_merge(
					self::authorization_header( $site['username'] ?? '', $site['password_plain'] ?? '' ),
					array( 'Accept' => 'application/json' )
				),
			),
			true
		);
		return self::interpret_response(
			$response,
			__( '无法连接远程站点，请检查地址与凭据。', 'lesending' ),
			true,
			self::rest_config_label( $rest_cfg )
		);
	}

	/**
	 * 创建或更新远程文章。
	 *
	 * @param array    $site            站点配置（含解密密码）。
	 * @param \WP_Post $post            本地文章对象。
	 * @param int|null $existing_remote 已缓存的远程文章 ID。
	 * @return array{id:int,link:string}|\WP_Error
	 */
	public static function upsert_post( $site, WP_Post $post, $existing_remote = null ) {
		$mode = isset( $site['auth_mode'] ) && 'bridge' === $site['auth_mode'] ? 'bridge' : 'rest';
		if ( 'bridge' === $mode ) {
			return self::bridge_upsert_post( $site, $post, $existing_remote );
		}

		$base = self::normalize_base_url( $site['url'] ?? '' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		$rest_cfg = self::resolve_rest_config( $base );
		if ( is_wp_error( $rest_cfg ) ) {
			return $rest_cfg;
		}

		$payload = self::build_payload( $post );
		$payload = self::apply_media_to_payload( $site, $post, $payload );
		$label   = self::rest_config_label( $rest_cfg );
		$timeout = ! empty( $payload['featured_media'] ) ? 90 : 30;

		if ( $existing_remote ) {
			$url      = self::rest_route_url( $rest_cfg, '/wp/v2/posts/' . (int) $existing_remote );
			$response = self::remote_request(
				'PUT',
				$url,
				array(
					'timeout' => $timeout,
					'headers' => self::auth_headers( $site['username'] ?? '', $site['password_plain'] ?? '' ),
					'body'    => wp_json_encode( $payload ),
				),
				true
			);
		} else {
			$url      = self::rest_route_url( $rest_cfg, '/wp/v2/posts' );
			$response = self::remote_request(
				'POST',
				$url,
				array(
					'timeout' => $timeout,
					'headers' => self::auth_headers( $site['username'] ?? '', $site['password_plain'] ?? '' ),
					'body'    => wp_json_encode( $payload ),
				),
				true
			);
		}

		$ok = self::interpret_response( $response, __( '远程发布失败。', 'lesending' ), false, $label );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['id'] ) ) {
			return new WP_Error( 'lesending_bad_response', __( '远程返回数据无效。', 'lesending' ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'lesending_http', __( '远程 HTTP 状态异常。', 'lesending' ) );
		}

		return array(
			'id'   => (int) $body['id'],
			'link' => isset( $body['link'] ) ? (string) $body['link'] : '',
		);
	}

	/**
	 * 桥接：测试连通性。
	 *
	 * @param array $site 含 bridge_endpoint、bridge_secret_plain。
	 * @return true|\WP_Error
	 */
	private static function bridge_test_ping( $site ) {
		$url = self::normalize_bridge_endpoint( $site['bridge_endpoint'] ?? '' );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$endpoint = add_query_arg( 'lesending_action', 'ping', $url );
		$response = self::remote_request(
			'GET',
			$endpoint,
			array(
				'timeout' => 20,
				'headers' => self::bridge_headers( $site['bridge_secret_plain'] ?? '' ),
			),
			true
		);
		return self::interpret_bridge_response( $response, __( '桥接脚本无响应，请检查脚本地址、HTTPS 与密钥是否一致。', 'lesending' ) );
	}

	/**
	 * 桥接：创建或更新文章。
	 *
	 * @param array    $site            站点。
	 * @param \WP_Post $post            本地文章。
	 * @param int|null $existing_remote 远程文章 ID。
	 * @return array{id:int,link:string}|\WP_Error
	 */
	private static function bridge_upsert_post( $site, WP_Post $post, $existing_remote = null ) {
		$url = self::normalize_bridge_endpoint( $site['bridge_endpoint'] ?? '' );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$payload = self::build_payload( $post );
		$payload = self::apply_media_to_payload( $site, $post, $payload );
		if ( $existing_remote ) {
			$payload['remote_post_id'] = (int) $existing_remote;
		}
		$timeout  = ! empty( $payload['sideload_images'] ) ? 120 : 45;
		$endpoint = add_query_arg( 'lesending_action', 'publish', $url );
		$response = self::remote_request(
			'POST',
			$endpoint,
			array(
				'timeout' => $timeout,
				'headers' => array_merge(
					self::bridge_headers( $site['bridge_secret_plain'] ?? '' ),
					array( 'Content-Type' => 'application/json' )
				),
				'body'    => wp_json_encode( $payload ),
			),
			true
		);
		$ok = self::interpret_bridge_response( $response, __( '桥接发布失败。', 'lesending' ) );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['ok'] ) || empty( $body['id'] ) ) {
			$msg = isset( $body['message'] ) ? (string) $body['message'] : __( '远程返回数据无效。', 'lesending' );
			return new WP_Error( 'lesending_bridge_bad', $msg );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'lesending_bridge_http', __( '远程 HTTP 状态异常。', 'lesending' ) );
		}
		return array(
			'id'   => (int) $body['id'],
			'link' => isset( $body['link'] ) ? (string) $body['link'] : '',
		);
	}

	/**
	 * @param string $url 桥接脚本完整 URL。
	 * @return string|\WP_Error
	 */
	private static function normalize_bridge_endpoint( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( $url === '' ) {
			return new WP_Error( 'lesending_empty_bridge', __( '请填写桥接脚本完整地址。', 'lesending' ) );
		}
		if ( 0 !== strpos( $url, 'https://' ) && 0 !== strpos( $url, 'http://' ) ) {
			return new WP_Error( 'lesending_bad_bridge', __( '桥接地址必须以 http:// 或 https:// 开头。', 'lesending' ) );
		}
		$secure = self::assert_https_url( $url );
		if ( is_wp_error( $secure ) ) {
			return $secure;
		}
		return $url;
	}

	/**
	 * @param string $secret 共享密钥。
	 * @return array<string,string>
	 */
	private static function bridge_headers( $secret ) {
		return array(
			'X-Lesending-Secret' => (string) $secret,
		);
	}

	/**
	 * @param array|\WP_Error $response Response.
	 * @param string          $default_message Message.
	 * @return true|\WP_Error
	 */
	private static function interpret_bridge_response( $response, $default_message ) {
		if ( is_wp_error( $response ) ) {
			$msg = $response->get_error_message();
			if ( stripos( $msg, 'SSL' ) !== false || stripos( $msg, 'certificate' ) !== false ) {
				return new WP_Error(
					'lesending_ssl',
					$msg . ' ' . __( '若为内网或自签名证书，可请开发者通过过滤器 lesending_remote_sslverify 临时关闭校验（仅限调试）。', 'lesending' )
				);
			}
			return new WP_Error(
				$response->get_error_code() ? $response->get_error_code() : 'lesending_http_transport',
				$msg ? $msg : $default_message
			);
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = $default_message . ' (HTTP ' . (int) $code . ')';
			if ( is_array( $data ) && isset( $data['message'] ) ) {
				$msg .= ' ' . (string) $data['message'];
			} elseif ( is_string( $body ) && $body !== '' ) {
				if ( preg_match( '/"message"\s*:\s*"([^"]+)"/', $body, $m ) ) {
					$msg .= ' ' . html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
				} elseif ( strlen( $body ) < 500 && strpos( $body, '<html' ) === false ) {
					$msg .= ' ' . trim( wp_strip_all_tags( $body ) );
				}
			}
			return new WP_Error( 'lesending_bridge_http', $msg, array( 'status' => $code ) );
		}
		if ( ! is_array( $data ) || empty( $data['ok'] ) ) {
			$msg = $default_message;
			if ( is_array( $data ) && isset( $data['message'] ) ) {
				$msg .= ' ' . (string) $data['message'];
			}
			return new WP_Error( 'lesending_bridge_denied', $msg );
		}
		return true;
	}

	/**
	 * 解析并缓存 WordPress REST 配置（路径 /wp-json 或 ?rest_route=）。
	 *
	 * @param string $base 站点首页 URL。
	 * @return array{type:string,root?:string,index?:string}|\WP_Error
	 */
	public static function resolve_rest_config( $base ) {
		$base      = untrailingslashit( (string) $base );
		$cache_key = 'lesending_rest_cfg_' . md5( $base );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && $cached !== '' ) {
			$cfg = json_decode( $cached, true );
			if ( is_array( $cfg ) && self::verify_rest_config( $cfg ) ) {
				return $cfg;
			}
		}

		$discovered = self::discover_rest_config( $base );
		if ( is_wp_error( $discovered ) ) {
			return $discovered;
		}

		set_transient( $cache_key, wp_json_encode( $discovered ), HOUR_IN_SECONDS );
		// 清理旧版 transient 键。
		delete_transient( 'lesending_rest_' . md5( $base ) );

		return $discovered;
	}

	/**
	 * @param array{type:string,root?:string,index?:string} $cfg REST 配置。
	 * @param string                                        $route 如 /wp/v2/users/me。
	 * @return string
	 */
	private static function rest_route_url( array $cfg, $route ) {
		$route = '/' . ltrim( (string) $route, '/' );
		if ( isset( $cfg['type'] ) && 'query' === $cfg['type'] && ! empty( $cfg['index'] ) ) {
			return add_query_arg( 'rest_route', $route, $cfg['index'] );
		}
		$root = isset( $cfg['root'] ) ? (string) $cfg['root'] : '';
		return untrailingslashit( $root ) . $route;
	}

	/**
	 * @param array{type:string,root?:string,index?:string} $cfg REST 配置。
	 * @return string
	 */
	private static function rest_config_label( array $cfg ) {
		if ( isset( $cfg['type'] ) && 'query' === $cfg['type'] && ! empty( $cfg['index'] ) ) {
			return $cfg['index'] . '?rest_route=';
		}
		return isset( $cfg['root'] ) ? (string) $cfg['root'] : '';
	}

	/**
	 * @param string $base 站点首页 URL。
	 * @return array{type:string,root?:string,index?:string}|\WP_Error
	 */
	private static function discover_rest_config( $base ) {
		$candidates = array(
			array(
				'type' => 'path',
				'root' => $base . '/wp-json',
			),
			array(
				'type' => 'path',
				'root' => $base . '/index.php/wp-json',
			),
			array(
				'type'  => 'query',
				'index' => $base . '/index.php',
			),
		);

		$last_transport = '';

		foreach ( $candidates as $candidate ) {
			if ( self::verify_rest_config( $candidate ) ) {
				return $candidate;
			}
		}

		$home_response = self::remote_request(
			'GET',
			trailingslashit( $base ),
			array(
				'timeout'     => 15,
				'redirection' => 3,
			),
			false
		);

		if ( is_wp_error( $home_response ) ) {
			$last_transport = $home_response->get_error_message();
		} else {
			$from_header = self::parse_worg_link_from_headers( $home_response );
			if ( $from_header !== null && self::verify_rest_config( $from_header ) ) {
				return $from_header;
			}
			$body = wp_remote_retrieve_body( $home_response );
			if ( is_string( $body ) ) {
				if ( preg_match( '#href=["\']([^"\']+(?:wp-json/?|[^"\']*rest_route=[^"\']*))["\']#i', $body, $matches ) ) {
					$from_html = self::rest_config_from_api_url( $matches[1] );
					if ( $from_html !== null && self::verify_rest_config( $from_html ) ) {
						return $from_html;
					}
				}
			}
		}

		$msg = __( '未找到 WordPress REST API。请确认远程为 WordPress；若使用朴素固定链接，插件会尝试 index.php?rest_route= 形式。仍失败可改用「桥接文件」。', 'lesending' );
		if ( $last_transport !== '' ) {
			$msg .= ' ' . $last_transport;
		}

		return new WP_Error( 'lesending_rest_not_found', $msg );
	}

	/**
	 * @param string $url API 链接（wp-json 或 rest_route）。
	 * @return array{type:string,root?:string,index?:string}|null
	 */
	private static function rest_config_from_api_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( $url === '' ) {
			return null;
		}
		if ( false !== stripos( $url, 'rest_route=' ) ) {
			$parts = wp_parse_url( $url );
			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return null;
			}
			$index = $parts['scheme'] . '://' . $parts['host'];
			if ( ! empty( $parts['port'] ) ) {
				$index .= ':' . $parts['port'];
			}
			$index .= isset( $parts['path'] ) && $parts['path'] !== '' ? $parts['path'] : '/index.php';
			return array(
				'type'  => 'query',
				'index' => untrailingslashit( $index ),
			);
		}
		if ( false !== stripos( $url, 'wp-json' ) ) {
			return array(
				'type' => 'path',
				'root' => untrailingslashit( preg_replace( '#/\?.*$#', '', $url ) ),
			);
		}
		return null;
	}

	/**
	 * @param array{type:string,root?:string,index?:string} $cfg REST 配置。
	 * @return bool
	 */
	private static function verify_rest_config( array $cfg ) {
		return self::is_rest_index_url( self::rest_route_url( $cfg, '/' ) );
	}

	/**
	 * @param string $url REST 索引 URL。
	 * @return bool
	 */
	private static function is_rest_index_url( $url ) {
		$response = self::remote_request(
			'GET',
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
			),
			false
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		if ( (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return false;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) && isset( $data['namespaces'] );
	}

	/**
	 * @param array|\WP_Error $response HTTP 响应。
	 * @return array{type:string,root?:string,index?:string}|null
	 */
	private static function parse_worg_link_from_headers( $response ) {
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$link = wp_remote_retrieve_header( $response, 'link' );
		if ( is_array( $link ) ) {
			$link = implode( ', ', $link );
		}
		if ( ! is_string( $link ) || $link === '' ) {
			return null;
		}
		if ( preg_match( '#<([^>]+)>;\s*rel="https://api\.w\.org/"#i', $link, $matches ) ) {
			return self::rest_config_from_api_url( trim( $matches[1] ) );
		}
		return null;
	}

	/**
	 * 上传媒体到远程 REST 媒体库。
	 *
	 * @param array  $site          站点配置。
	 * @param array  $rest_cfg      REST 配置。
	 * @param int    $attachment_id 本地附件 ID（可为 0）。
	 * @param string $fallback_url  无法读本地文件时用于下载的 URL。
	 * @return array{id:int,url:string}|\WP_Error
	 */
	public static function upload_media( $site, array $rest_cfg, $attachment_id, $fallback_url ) {
		$filename = 'image.jpg';
		$mime     = 'image/jpeg';
		$bytes    = '';

		if ( $attachment_id > 0 ) {
			$path = get_attached_file( $attachment_id );
			if ( is_string( $path ) && $path !== '' && is_readable( $path ) ) {
				$bytes    = file_get_contents( $path );
				$filename = basename( $path );
				$mime     = get_post_mime_type( $attachment_id ) ?: 'image/jpeg';
			}
		}

		if ( $bytes === '' || $bytes === false ) {
			$url = esc_url_raw( (string) $fallback_url );
			if ( $url === '' ) {
				return new WP_Error( 'lesending_media_empty', __( '无法读取本地图片文件。', 'lesending' ) );
			}
			$response = self::remote_request(
				'GET',
				$url,
				array(
					'timeout'     => 45,
					'redirection' => 2,
				),
				false
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 300 ) {
				return new WP_Error( 'lesending_media_fetch', __( '下载图片失败。', 'lesending' ) );
			}
			$bytes = wp_remote_retrieve_body( $response );
			if ( $bytes === '' ) {
				return new WP_Error( 'lesending_media_empty', __( '图片内容为空。', 'lesending' ) );
			}
			$path_part = wp_parse_url( $url, PHP_URL_PATH );
			if ( is_string( $path_part ) && $path_part !== '' ) {
				$filename = basename( $path_part );
			}
			$mime = wp_remote_retrieve_header( $response, 'content-type' );
			if ( ! is_string( $mime ) || $mime === '' ) {
				$mime = wp_check_filetype( $filename )['type'] ?: 'image/jpeg';
			}
			$mime = strtok( $mime, ';' );
		}

		$endpoint = self::rest_route_url( $rest_cfg, '/wp/v2/media' );
		$safe_name = sanitize_file_name( $filename );
		$response  = self::remote_request(
			'POST',
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => array_merge(
					self::authorization_header( $site['username'] ?? '', $site['password_plain'] ?? '' ),
					array(
						'Content-Disposition' => 'attachment; filename="' . $safe_name . '"',
						'Content-Type'        => $mime,
					)
				),
				'body'    => $bytes,
			),
			true
		);

		$ok = self::interpret_response( $response, __( '远程上传图片失败。', 'lesending' ), false, self::rest_config_label( $rest_cfg ) );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['id'] ) ) {
			return new WP_Error( 'lesending_media_bad', __( '远程媒体接口返回无效。', 'lesending' ) );
		}

		$remote_url = '';
		if ( ! empty( $body['source_url'] ) ) {
			$remote_url = (string) $body['source_url'];
		} elseif ( ! empty( $body['guid']['rendered'] ) ) {
			$remote_url = (string) $body['guid']['rendered'];
		}

		return array(
			'id'  => (int) $body['id'],
			'url' => $remote_url,
		);
	}

	/**
	 * 合并媒体同步结果到发布 payload。
	 *
	 * @param array    $site    站点。
	 * @param \WP_Post $post    文章。
	 * @param array    $payload 基础 payload。
	 * @return array<string,mixed>
	 */
	private static function apply_media_to_payload( $site, WP_Post $post, array $payload ) {
		if ( ! class_exists( 'Lesending_Media_Sync' ) ) {
			return $payload;
		}
		$media = Lesending_Media_Sync::prepare_for_remote( $site, $post, (int) $post->ID );
		if ( is_wp_error( $media ) ) {
			return $payload;
		}
		if ( isset( $media['content'] ) ) {
			$payload['content'] = $media['content'];
		}
		if ( isset( $media['excerpt'] ) ) {
			$payload['excerpt'] = $media['excerpt'];
		}
		if ( ! empty( $media['featured_media'] ) ) {
			$payload['featured_media'] = (int) $media['featured_media'];
		}
		if ( ! empty( $media['featured_image_url'] ) ) {
			$payload['featured_image_url'] = (string) $media['featured_image_url'];
		}
		if ( ! empty( $media['sideload_images'] ) && is_array( $media['sideload_images'] ) ) {
			$payload['sideload_images'] = array_values( $media['sideload_images'] );
		}
		return $payload;
	}

	/**
	 * @param \WP_Post $post 本地文章。
	 * @return array<string,mixed>
	 */
	private static function build_payload( WP_Post $post ) {
		$status = $post->post_status;
		if ( 'future' === $status ) {
			$status = 'future';
		} elseif ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ) {
			$status = 'draft';
		}

		return array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
			'excerpt' => $post->post_excerpt,
			'status'  => $status,
			'slug'    => $post->post_name,
		);
	}

	/**
	 * @param string $user 用户名。
	 * @param string $pass 应用密码（可含空格）。
	 * @return array<string,string>
	 */
	private static function authorization_header( $user, $pass ) {
		$user  = (string) $user;
		$pass  = preg_replace( '/\s+/', '', (string) $pass );
		$token = base64_encode( $user . ':' . $pass );
		return array(
			'Authorization' => 'Basic ' . $token,
		);
	}

	/**
	 * @param string $user 用户名。
	 * @param string $pass 应用密码（可含空格）。
	 * @return array<string,string>
	 */
	private static function auth_headers( $user, $pass ) {
		return array_merge(
			self::authorization_header( $user, $pass ),
			array( 'Content-Type' => 'application/json' )
		);
	}

	/**
	 * @param array|\WP_Error $response wp_remote_* 返回值。
	 * @param string          $default_message 默认错误信息。
	 * @param bool            $auth_hint 是否为连接测试（附加 401 说明）。
	 * @param string          $rest_root 已解析的 REST 根（用于错误提示）。
	 * @return true|\WP_Error
	 */
	private static function interpret_response( $response, $default_message, $auth_hint = false, $rest_root = '' ) {
		if ( is_wp_error( $response ) ) {
			$msg = $response->get_error_message();
			if ( stripos( $msg, 'SSL' ) !== false || stripos( $msg, 'certificate' ) !== false ) {
				return new WP_Error(
					'lesending_ssl',
					$msg . ' ' . __( '若为内网或自签名证书，可请开发者通过过滤器 lesending_remote_sslverify 临时关闭校验（仅限调试）。', 'lesending' )
				);
			}
			return new WP_Error(
				$response->get_error_code() ? $response->get_error_code() : 'lesending_http_transport',
				$msg ? $msg : $default_message
			);
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$body = wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );
			$msg  = $default_message . ' (HTTP ' . (int) $code . ')';
			if ( is_array( $data ) && isset( $data['message'] ) ) {
				$msg .= ' ' . (string) $data['message'];
			} elseif ( is_string( $body ) && $body !== '' && strlen( $body ) < 500 && strpos( $body, '<html' ) === false ) {
				$msg .= ' ' . trim( wp_strip_all_tags( $body ) );
			}
			if ( $auth_hint && ( 401 === (int) $code || 403 === (int) $code ) ) {
				$msg .= ' ' . __( '请确认：1) 使用远程站点「用户」→「个人资料」中生成的「应用密码」，不是后台登录密码；2) 用户名填写的是登录名（通常为小写英文）；3) 远程站点未禁用 REST 或未拦截未登录访问。', 'lesending' );
			}
			if ( $auth_hint && 404 === (int) $code ) {
				$msg .= ' ' . __( '常见原因：WordPress 使用 index.php 形式的固定链接（本插件会自动尝试发现）；若仍失败请检查站点地址是否为首页，或改用桥接文件模式。', 'lesending' );
				if ( is_string( $rest_root ) && $rest_root !== '' ) {
					$msg .= ' REST: ' . $rest_root;
				}
			}
			return new WP_Error( 'lesending_remote_http', $msg, array( 'status' => $code ) );
		}
		return true;
	}
}
