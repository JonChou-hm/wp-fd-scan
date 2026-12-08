<?php
namespace CIH\AiBlogAgent;


defined( 'ABSPATH' ) || exit;

/**
 * IndexNow（0.9.6）：公開・中身の変更・公開取りやめ／削除のときだけ、Bing などへ「このURLが変わりました」と知らせる。
 *
 * 送るとき：一般公開になった／公開中の記事・固定ページのタイトル・本文・URLが変わった／公開をやめた・ゴミ箱・削除。
 * 送らないとき：下書き・自動保存・リビジョン・予約だけ・非公開・パスワード付き・テスト環境・検索エンジンに表示しない設定・
 *              ほかの IndexNow プラグインが動いているとき・設定でオフのとき。
 * 送るのは後で（WP-Cron）。失敗しても公開は止めない。結果は記録して、「設定」→「設定」タブに出す。
 */
final class IndexNow {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';
	const OPT_KEY  = 'aiag_indexnow_key';
	const OPT_Q    = 'aiag_indexnow_queue';
	const OPT_LOG  = 'aiag_indexnow_log';
	const OPT_SENT = 'aiag_indexnow_sent';
	const HOOK     = 'aiag_indexnow_send';
	const RESEND   = 600; // 同じURLを10分以内に何度も送らない

	/** 公開をやめる前のURL（変わる前に控える）。 */
	private static $before = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'pre_post_update', array( __CLASS__, 'remember' ), 10, 1 );
		add_action( 'wp_trash_post', array( __CLASS__, 'remember' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'on_updated' ), 10, 3 );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
	}

	/** 鍵（32文字の英数字）。なければ作る。 */
	public static function key() {
		$k = (string) get_option( self::OPT_KEY, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) ) {
			$k = bin2hex( random_bytes( 16 ) );
			update_option( self::OPT_KEY, $k, false );
		}
		return $k;
	}

	/** 鍵をクエリで受け取るときの名前（パーマリンクが「基本」のサイト用）。 */
	const KEY_QUERY = 'aiag_indexnow_key';

	/**
	 * 鍵のURL。パーマリンクが「基本」のサイトでは「/鍵.txt」が WordPress に届かないので、
	 * サイトの一番上に ?aiag_indexnow_key=鍵 を付けた形にする。
	 */
	public static function key_url() {
		$k = self::key();
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( self::KEY_QUERY, $k, home_url( '/' ) );
		}
		return home_url( '/' . $k . '.txt' );
	}

	/** 「鍵.txt」（または ?aiag_indexnow_key=鍵）に、鍵だけを返す（IndexNow の持ち主確認）。 */
	public static function serve_key() {
		$k = (string) get_option( self::OPT_KEY, '' );
		if ( '' === $k || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- だれでも読める公開の確認用。鍵と同じときだけ鍵を返す。
		$q   = isset( $_GET[ self::KEY_QUERY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::KEY_QUERY ] ) ) : '';
		$hit = $path === (string) wp_parse_url( home_url( '/' . $k . '.txt' ), PHP_URL_PATH )
			|| ( '' !== $q && hash_equals( $k, $q ) );
		if ( ! $hit ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $k; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 英数字だけ
		exit;
	}

	/** ほかに IndexNow を送っているプラグインの名前（なければ空）。 */
	public static function other_plugin() {
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			if ( false !== stripos( $p, 'indexnow' ) || false !== stripos( $p, 'index-now' ) ) {
				return dirname( $p );
			}
		}
		$rm = get_option( 'rank_math_modules' );
		if ( defined( 'RANK_MATH_VERSION' ) && is_array( $rm ) && in_array( 'instant-indexing', $rm, true ) ) {
			return 'Rank Math（Instant Indexing）';
		}
		return (string) apply_filters( 'aiag_indexnow_other_plugin', '' );
	}

	/** テスト環境か（localhost・.test などの名前、IPアドレス、production 以外の環境）。 */
	public static function is_test_env() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$test = 'production' !== wp_get_environment_type()
			|| '' === $host
			|| filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP )
			|| 'localhost' === $host
			|| (bool) preg_match( '/\.(localhost|test|local|invalid|example|internal)$/', $host );
		return (bool) apply_filters( 'aiag_indexnow_test_env', $test, $host );
	}

	/** 今、送れる状態か。送れないときは理由。 */
	public static function state() {
		if ( 'off' === Settings::get( 'indexnow' ) ) {
			return array( 'ok' => false, 'state' => 'off', 'message' => 'オフにしています。' );
		}
		if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
			return array( 'ok' => false, 'state' => 'not_public', 'message' => '「検索エンジンがサイトをインデックスしないようにする」が付いているので、送りません。' );
		}
		$other = self::other_plugin();
		if ( '' !== $other ) {
			return array( 'ok' => false, 'state' => 'other_plugin', 'message' => 'ほかのプラグイン（' . $other . '）が IndexNow を送っているので、MISAGO からは送りません。' );
		}
		if ( self::is_test_env() ) {
			return array( 'ok' => false, 'state' => 'test_env', 'message' => 'テスト環境（localhost など）なので、送りません。' );
		}
		return array( 'ok' => true, 'state' => 'on', 'message' => '公開・変更・公開取りやめのときに、自動で知らせます。' );
	}

	/** 知らせる対象の記事か（一般公開できる種類・パスワードなし・リビジョンや自動保存ではない）。 */
	private static function target( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || '' !== (string) $post->post_password ) {
			return false;
		}
		return true;
	}

	public static function remember( $post_id ) {
		$p = get_post( $post_id );
		// ゴミ箱は、先に wp_trash_post で控える（その後 URL に __trashed が付くので、上書きしない）
		if ( $p && 'publish' === $p->post_status && self::target( $p ) && empty( self::$before[ (int) $post_id ] ) ) {
			self::$before[ (int) $post_id ] = get_permalink( $p );
		}
	}

	public static function on_delete( $post_id ) {
		$p = get_post( $post_id );
		if ( $p && 'publish' === $p->post_status && self::target( $p ) ) {
			self::queue( array( get_permalink( $p ) ), 'delete' );
		}
	}

	public static function on_transition( $new, $old, $post ) {
		if ( $new === $old || ! self::target( $post ) ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::queue( array( get_permalink( $post ) ), 'publish' );
		} elseif ( 'publish' === $old ) {
			$url = self::$before[ (int) $post->ID ] ?? '';
			unset( self::$before[ (int) $post->ID ] );
			self::queue( array( $url ), 'unpublish' );
		}
	}

	/** 公開中のまま、タイトル・本文・URL が変わったとき。 */
	public static function on_updated( $post_id, $after, $before ) {
		if ( 'publish' !== $after->post_status || 'publish' !== $before->post_status || ! self::target( $after ) ) {
			return;
		}
		$old_url = self::$before[ (int) $post_id ] ?? '';
		unset( self::$before[ (int) $post_id ] );
		if ( $after->post_title === $before->post_title && $after->post_content === $before->post_content && $after->post_name === $before->post_name ) {
			return; // 中身が変わっていない（メタだけ等）は送らない
		}
		$urls = array( get_permalink( $after ) );
		if ( $after->post_name !== $before->post_name && '' !== $old_url ) {
			$urls[] = $old_url; // 古いURLも知らせる
		}
		self::queue( $urls, 'update' );
	}

	/** 送る予定に入れる（すぐには送らない）。 */
	public static function queue( array $urls, $why = '' ) {
		if ( ! self::state()['ok'] ) {
			return;
		}
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$q    = (array) get_option( self::OPT_Q, array() );
		foreach ( $urls as $u ) {
			$u = (string) $u;
			if ( '' === $u || strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) !== $host ) {
				continue;
			}
			$q[ $u ] = $why;
		}
		$q = array_slice( $q, -500, null, true );
		update_option( self::OPT_Q, $q, false );
		if ( $q && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
	}

	/** まとめて送る（WP-Cron）。 */
	public static function send() {
		$q = (array) get_option( self::OPT_Q, array() );
		update_option( self::OPT_Q, array(), false );
		$st = self::state();
		if ( ! $q || ! $st['ok'] ) {
			return;
		}
		$now  = time();
		$sent = (array) get_option( self::OPT_SENT, array() );
		$urls = array();
		foreach ( array_keys( $q ) as $u ) {
			if ( isset( $sent[ $u ] ) && $now - (int) $sent[ $u ] < self::RESEND ) {
				continue;
			}
			$urls[] = $u;
		}
		if ( ! $urls ) {
			return;
		}
		$body = array(
			'host'        => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'key'         => self::key(),
			'keyLocation' => self::key_url(),
			'urlList'     => array_values( $urls ),
		);
		$res  = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( in_array( $code, array( 200, 202 ), true ) ) {
			foreach ( $urls as $u ) {
				$sent[ $u ] = $now;
			}
			arsort( $sent );
			update_option( self::OPT_SENT, array_slice( $sent, 0, 500, true ), false );
		}
		self::log( $code, $urls, $q, is_wp_error( $res ) ? $res->get_error_message() : '' );
	}

	/** 結果のことば（初心者向け）。 */
	public static function describe( $code ) {
		switch ( (int) $code ) {
			case 200:
				return '送りました。';
			case 202:
				return '受け付けられました（鍵の確認待ち）。初めてのときはこうなります。';
			case 400:
				return '送った形が正しくありませんでした。';
			case 403:
				return '鍵が確かめられませんでした。サイトの一番上に鍵のファイルが見えるか確かめてください。';
			case 422:
				return 'このサイトのURLではない、と言われました。';
			case 429:
				return '送りすぎと言われました。しばらく待ちます。';
			case 0:
				return 'つながりませんでした。次の公開・変更のときにまた送ります。';
			default:
				return '思わぬ答え（' . (int) $code . '）でした。';
		}
	}

	private static function log( $code, array $urls, array $why, $err ) {
		$log = (array) get_option( self::OPT_LOG, array() );
		array_unshift(
			$log,
			array(
				'at'      => current_time( 'mysql' ),
				'code'    => (int) $code,
				'message' => self::describe( $code ) . ( $err ? '（' . mb_substr( $err, 0, 100 ) . '）' : '' ),
				'count'   => count( $urls ),
				'urls'    => array_slice( $urls, 0, 5 ),
				'why'     => array_values( array_unique( array_intersect_key( $why, array_flip( $urls ) ) ) ),
			)
		);
		update_option( self::OPT_LOG, array_slice( $log, 0, 30 ), false );
	}

	/** 画面用の様子。 */
	public static function status() {
		$st = self::state();
		return array(
			'enabled' => 'off' !== Settings::get( 'indexnow' ),
			'state'   => $st['state'],
			'message' => $st['message'],
			'key_url' => get_option( self::OPT_KEY ) ? self::key_url() : '',
			'pending' => count( (array) get_option( self::OPT_Q, array() ) ),
			'log'     => array_slice( (array) get_option( self::OPT_LOG, array() ), 0, 10 ),
		);
	}
}
