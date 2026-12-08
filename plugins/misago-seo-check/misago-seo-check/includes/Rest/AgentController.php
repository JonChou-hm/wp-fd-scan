<?php
namespace CIH\AiBlogAgent\Rest;

use CIH\AiBlogAgent\Control;
use CIH\AiBlogAgent\Db;
use CIH\AiBlogAgent\Errors;
use CIH\AiBlogAgent\Improve;
use CIH\AiBlogAgent\Keywords;
use CIH\AiBlogAgent\Lock;
use CIH\AiBlogAgent\Logger;
use CIH\AiBlogAgent\Normalizer;
use CIH\AiBlogAgent\Plugin;
use CIH\AiBlogAgent\Prompts;
use CIH\AiBlogAgent\Requests;
use CIH\AiBlogAgent\Onboarding;
use CIH\AiBlogAgent\Settings;
use CIH\AiBlogAgent\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * エージェント用API（アプリケーションパスワード、またはブラウザ方式）。無料版の入口は「読む」と「提案する」だけ。
 * 記事を書く入口は、直販版（MISAGO Pro）が同じ aiag/v1 に足す（その共通部分として route・simple_write などを公開する）。
 *
 * 確認の順番：権限 → 回数の上限 → 緊急停止（書き込みのとき） → 入力検証。
 */
final class AgentController {

	const NS = 'aiag/v1';

	/** 権限：読む・提案する・書く（書くは直販版）。 */
	const CAP_READ    = 'aiag_agent_read';
	const CAP_PROPOSE = 'aiag_agent_propose';
	const CAP_WRITE   = 'aiag_agent_write';

	/**
	 * 入口を登録する（直販版も使う）。
	 *
	 * @param string        $cap   必要な権限
	 * @param bool          $write 書き込みか（緊急停止を確かめる）
	 * @param callable|null $gate  書き込みの前に確かめること（直販版のライセンスなど）。WP_Error を返すと断る
	 */
	public static function route( $route, $method, $cb, $cap, $write = false, $gate = null ) {
		register_rest_route(
			self::NS,
			$route,
			array(
				'methods'             => $method,
				'callback'            => function ( \WP_REST_Request $req ) use ( $cb, $write, $gate ) {
					return self::run( $req, $cb, $write, $gate );
				},
				'permission_callback' => function () use ( $cap ) {
					return self::permission( $cap );
				},
			)
		);
	}

	public static function register() {
		$read    = self::CAP_READ;
		$propose = self::CAP_PROPOSE;
		self::route( '/context', 'GET', array( __CLASS__, 'context' ), $read );
		self::route( '/requests/(?P<key>[A-Za-z0-9_-]{16,64})', 'GET', array( __CLASS__, 'get_request' ), $read );
		self::route( '/keywords', 'GET', array( __CLASS__, 'keywords' ), $read );
		self::route( '/keywords/research', 'POST', array( __CLASS__, 'keywords_research' ), $propose, true );
		self::route( '/link-candidates', 'GET', array( __CLASS__, 'link_candidates' ), $read );
		self::route( '/rankings', 'GET', array( __CLASS__, 'rankings' ), $read );
		self::route( '/rankings/import', 'POST', array( __CLASS__, 'rankings_import' ), $propose, true );
		self::route( '/logs', 'POST', array( __CLASS__, 'add_log' ), $propose, true );
		self::route( '/handoff', 'POST', array( __CLASS__, 'add_handoff' ), $propose, true ); // 0.9.31：作業メモ（引き継ぎ）
		self::route( '/keywords', 'POST', array( __CLASS__, 'keywords_add' ), $propose, true );
		self::route( '/site-profile', 'POST', array( __CLASS__, 'site_profile' ), $propose, true );
		self::route( '/diagnostics', 'GET', array( __CLASS__, 'diagnostics' ), $read );
		self::route( '/analytics/pages', 'GET', array( \CIH\AiBlogAgent\Ga::class, 'for_agent' ), $read ); // 0.9.34：管理者が許可したときだけ
		self::route( '/improve/candidates', 'GET', array( __CLASS__, 'improve_candidates' ), $read );
		self::route( '/improve/targets', 'GET', array( __CLASS__, 'improve_targets' ), $read );
		self::route( '/improve/posts/(?P<id>\d+)', 'GET', array( __CLASS__, 'improve_post' ), $read );
		self::route( '/improve', 'GET', array( __CLASS__, 'improve_list' ), $read );
		self::route( '/improve', 'POST', array( __CLASS__, 'improve_add' ), $propose, true );
		// 0.9.11：設定の一覧（お客様にやってもらうこと）
		self::route( '/setup', 'GET', array( __CLASS__, 'setup_get' ), $read );
		self::route( '/setup', 'POST', array( __CLASS__, 'setup_mark' ), $propose, true );
	}

	public static function setup_get() {
		return \CIH\AiBlogAgent\Setup::status();
	}

	public static function setup_mark( \WP_REST_Request $req ) {
		$key  = sanitize_key( (string) $req->get_param( 'key' ) );
		$done = (bool) $req->get_param( 'done' );
		$note = sanitize_text_field( (string) $req->get_param( 'note' ) );
		return self::simple_write(
			$req,
			'POST /aiag/v1/setup',
			array( 'key' => $key, 'done' => $done, 'note' => $note ),
			function () use ( $key, $done, $note ) {
				return \CIH\AiBlogAgent\Setup::mark( $key, $done, 'ai', $note );
			}
		);
	}

	public static function permission( $cap ) {
		if ( ! is_user_logged_in() ) {
			return Errors::make( 'aiag_unauthorized', 'ログインが必要です。', 401, 'アプリケーションパスワードで接続してください。' );
		}
		if ( ! current_user_can( $cap ) ) {
			if ( self::CAP_WRITE === $cap && current_user_can( self::CAP_READ ) ) {
				return Errors::make( 'aiag_forbidden', 'このサイトでは、AIに記事を書かせる設定になっていません。', 403, '記事の作成・修正には、直販版（MISAGO Pro）が必要です。' );
			}
			return Errors::make( 'aiag_forbidden', 'エージェント用ユーザーではありません。', 403 );
		}
		return true;
	}

	public static function run( \WP_REST_Request $req, callable $cb, $write, $gate = null ) {
		Onboarding::seen(); // 「はじめに」の［つながったか確かめる］で使う
		try {
			$rl = self::rate_limit();
			if ( $rl ) {
				return Errors::to_response( $rl );
			}
			if ( $write ) {
				if ( $gate ) {
					$g = call_user_func( $gate );
					if ( is_wp_error( $g ) ) {
						return Errors::to_response( $g );
					}
				}
				if ( Control::is_killed() ) {
					return Errors::to_response( Errors::killed() );
				}
			}
			$res = call_user_func( $cb, $req );
			if ( is_wp_error( $res ) ) {
				return Errors::to_response( $res );
			}
			return rest_ensure_response( $res );
		} catch ( \LogicException $e ) {
			Lock::release_all();
			Logger::log( 'error', 'system', 'logic_error', null, null, $e->getMessage() );
			return Errors::to_response( Errors::make( 'aiag_internal', '内部エラーが起きました。', 500 ) );
		} catch ( \Throwable $e ) {
			Lock::release_all();
			Logger::log( 'error', 'system', 'exception', null, null, $e->getMessage() );
			return Errors::to_response( Errors::busy() );
		}
	}

	/**
	 * エージェント用APIは1分あたり60回まで（ユーザーごと）。
	 * 数え方は、データベースの1行への加算を1つのSQLで行う（同時に呼ばれても数え漏れない）。
	 */
	private static function rate_limit() {
		global $wpdb;
		$limit = (int) apply_filters( 'aiag_rate_limit_per_minute', 60 );
		$key   = 'rl:' . get_current_user_id() . ':' . gmdate( 'YmdHi' );
		$ok    = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (k, n, expires_at) VALUES (%s, LAST_INSERT_ID(1), %s) ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(n + 1)', Db::t( 'counters' ),
				$key,
				gmdate( 'Y-m-d H:i:s', time() + 120 )
			)
		);
		if ( false === $ok ) {
			return null; // 数えられないときは止めない（ほかの安全策は効いている）
		}
		$n = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		if ( $n > $limit ) {
			return Errors::make( 'aiag_rate_limited', '呼び出しが多すぎます（1分あたり' . $limit . '回まで）。', 429, '1分ほど待ってから、同じキーで送り直してください。' );
		}
		return null;
	}

	/**
	 * 書き込み系の共通手順：受付 → 要求ロック → 読み直し → 処理。
	 *
	 * @param callable $process function(object $row): WP_REST_Response|WP_Error
	 */
	public static function idempotent( \WP_REST_Request $req, $endpoint, array $payload, callable $process, $hash_source = null ) {
		$key = (string) $req->get_header( 'idempotency-key' );
		if ( '' === $key ) {
			return Errors::make( 'aiag_idempotency_required', 'Idempotency-Key ヘッダーが必要です。', 400, '操作ごとに新しいキー（16〜64文字の英数字・-・_）を付けてください。' );
		}
		if ( ! Requests::valid_key( $key ) ) {
			return Errors::make( 'aiag_idempotency_invalid', 'Idempotency-Key の形式が正しくありません。', 400, '16〜64文字の英数字・-・_ にしてください。' );
		}
		$hash   = Requests::hash( $req->get_method(), $endpoint, null === $hash_source ? $payload : $hash_source );
		$opened = Requests::open( $key, $endpoint, $hash, $payload );
		if ( is_wp_error( $opened ) || $opened instanceof \WP_REST_Response ) {
			return $opened;
		}
		if ( ! Lock::acquire( 'req', $key ) ) {
			return Errors::in_progress();
		}
		try {
			$row = Requests::get( $opened['row']->id );
			$r   = Requests::stored_response( $row );
			if ( $r ) {
				return $r;
			}
			return $process( $row );
		} finally {
			Lock::release( 'req', $key );
		}
	}

	/* ---------- 読み取り ---------- */

	public static function context( \WP_REST_Request $req ) {
		$c    = Control::fresh();
		$mode = $c['kill'] ? 'killed' : 'normal';
		/**
		 * 直販版がライセンスを確かめて mode を変える（locked など）。
		 */
		$mode = (string) apply_filters( 'aiag_agent_mode', $mode );
		$base = array(
			'mode'    => $mode,
			'version' => AIAG_VERSION,
		);
		$base = (array) apply_filters( 'aiag_agent_context_base', $base );
		if ( 'normal' !== $mode ) {
			$base['hint'] = 'killed' === $mode ? '管理者がAIを止めています。再開されるまで書き込みはできません。' : 'ライセンスが有効ではありません。管理者に確認してください。';
			return $base;
		}
		$s    = Settings::all();
		$next = \CIH\AiBlogAgent\NextStep::get(); // 0.9.34：ホームの「次にすること」と同じもの
		$out  = $base + array(
			'handoff'      => \CIH\AiBlogAgent\Handoff::for_agent(), // 0.9.31：前回までの作業メモ（最初に読む）
			'next_action'  => $next['next_action'],
			'next_hint'    => 'next_action は、管理者のホームの「次にすること」と同じ1つ。who が ai なら ask のとおりに作業する。who が admin なら、管理者に title の1つだけを頼む（button の名前・どの画面か・終わったら何と書くか）。作業の最後には GET /context を読み直し、新しい next_action の1つだけを管理者に頼む（ちがうことを頼まない）。',
			'pending_actions' => $next['pending_actions'],
			'data_as_of'   => $next['data_as_of'],
			'freshness'    => $next['freshness'],
			'routines'     => \CIH\AiBlogAgent\Routine::for_agent(),
			'analytics'    => \CIH\AiBlogAgent\Ga::context_summary(),
			'site'         => array(
				'name'     => get_bloginfo( 'name' ),
				'url'      => home_url( '/' ),
				'timezone' => wp_timezone_string(),
				'profile'  => (array) $s['site_profile'],
				'targets'  => (array) $s['targets'],
			),
			'setup'        => array(
				'profile_empty' => array_values(
					array_diff(
						array_keys( Settings::PROFILE_FIELDS ),
						array_keys( array_filter( (array) $s['site_profile'], 'strlen' ) )
					)
				),
				'hint'          => 'site.profile の空の項目は、このサイトのページ（トップ・会社概要・サービス・お問い合わせ）を読んで POST /site-profile で入れられる（body：{"profile":{項目:値},"targets":[…]}）。サイトに書いてあることだけを入れ、分からない項目は空のまま。管理者が入れた項目は上書きされない。',
			),
			// 0.9.10：大事なページが検索に出ているか（トップページが出ていないサイトもあるため）
			'search'       => array(
				'gsc_available'   => \CIH\AiBlogAgent\Gsc::available(),
				'gsc_imported'    => \CIH\AiBlogAgent\Gsc::imported(),
				'important_pages' => \CIH\AiBlogAgent\Gsc::imported() ? \CIH\AiBlogAgent\Gsc::important_pages() : array(),
				'hint'            => \CIH\AiBlogAgent\Gsc::imported() ? 'important_pages は直近28日の Google の表示回数。トップページやサービスのページが 0 か少ないときは、ブログ記事から、そのページで上げたいキーワードの文でリンクして、大事なページだと伝える（直販版は「上げたいページへのリンク」の設定）。報告で利用者に伝える。' : ( \CIH\AiBlogAgent\Gsc::available() ? 'Search Console の数字をまだ取り込んでいない。利用者に「MISAGO SEO → 調べる・なおす → 検索順位 タブの［Search Console から取り込む］を押して」と頼む。' : 'Site Kit の Search Console がつながっていない。利用者に「MISAGO SEO → 調べる・なおす → 検索順位 タブの案内に沿って Site Kit をつなぎ、［Search Console から取り込む］を押して」と頼む。' ),
			),
			// 0.9.11：設定の一覧（済んだ数と、まだの項目）。くわしくは GET /setup
			'setup'        => ( function () {
				$st = \CIH\AiBlogAgent\Setup::status();
				return array(
					'done'    => $st['done'],
					'total'   => $st['total'],
					'pending' => array_values( array_map( static function ( $r ) { return $r['no'] . '. ' . $r['title'] . '（' . $r['key'] . '）'; }, array_filter( $st['items'], static function ( $r ) { return ! $r['done']; } ) ) ),
					'hint'    => 'GET /setup に、項目ごとの手順（steps）がある。最初の設定の後は、まだの項目を上から1つずつ、お客様に案内して済ませる。',
				);
			} )(),
			'prompts'      => Prompts::for_agent(),
			'proposals'    => array(
				'proposed' => \CIH\AiBlogAgent\Proposals::count( 'proposed' ),
				'selected' => \CIH\AiBlogAgent\Proposals::count( 'selected' ),
				'hint'     => 'タイトル案と設計表は prompts.plan の手順で作る（GET /posts/history・POST /titles/check・POST /proposals・POST /proposals/select・POST /proposals/{id}/design）。',
			),
			'improve'      => array(
				'targets'      => array_slice( $targets = Targets::all( 100 ), 0, 10 ),
				'targets_hint' => Targets::hint( count( $targets ) ),
				'hint' => '公開済みの記事の改善：まず GET /improve/targets（管理者が選んだ上げたいキーワード）を上から順に1つ選び、そのキーワードで出ているページ（page_post_id）を GET /improve/posts/{id} で読み、GET /improve/posts/{id} で本文を読み、POST /improve に sections（足すとよいH2を1〜3個。H2ごとに heading と aim＝何を書くか）・target_chars（直した後の目標の字数）・plan（何が足りず、どう厚くするか）と advice（どこを・どう直すか）を送る。本文（body）や置き換える文は送らない。keyword_id と base_hash（GET /improve/posts/{id} で読んだときの page_hash）を必ず付ける。案は管理者が見て判断する。',
			),
			'capabilities' => array(
				'read'    => true,
				'propose' => true,
				'write'   => current_user_can( self::CAP_WRITE ),
			),
		);
		/**
		 * 直販版が、記事を書くための情報（決まり・枠・レシピ・タイトル案など）を足す。
		 */
		return (array) apply_filters( 'aiag_agent_context', $out, $s );
	}

	public static function get_request( \WP_REST_Request $req ) {
		$row = Requests::by_key( (string) $req['key'] );
		if ( ! $row || ( (int) $row->actor_id !== get_current_user_id() && ! current_user_can( 'aiag_manage' ) ) ) {
			return Errors::make( 'aiag_not_found', '要求が見つかりません。', 404 );
		}
		$hint = array(
			'processing'   => '処理中です。少し待ってから同じキーで送り直してください。',
			'done'         => '完了しています。',
			'failed'       => '失敗しました。内容を直して、新しいキーで送ってください。',
			'needs_review' => '管理者の確認待ちです。送り直さないでください。',
		);
		return array(
			'status'  => $row->status,
			'post_id' => $row->post_id ? (int) $row->post_id : null,
			'hint'    => $hint[ $row->status ] ?? '',
		);
	}

	/* ---------- 改善（公開済みの記事・固定ページ） ---------- */

	public static function improve_candidates() {
		return Improve::candidates();
	}

	public static function improve_post( \WP_REST_Request $req ) {
		return Improve::post_for_agent( (int) $req['id'] );
	}

	public static function improve_list( \WP_REST_Request $req ) {
		$st = (string) ( $req['status'] ?? '' );
		return array(
			'items' => Improve::list_items( in_array( $st, array( 'proposed', 'fix_requested', 'applied', 'skipped', 'reverted' ), true ) ? $st : '', (int) ( $req['post_id'] ?? 0 ), 100 ),
			'hint'  => Improve::writer()
				? 'fix_requested は、管理者が［AIに直してもらう］を押したアドバイス。POST /improve/{id}/fix に find と replace、replacements（[{find, replace}] 何か所もまとめて・40か所まで）、meta（Rank Math の {title, description}）、または sections・target_chars・plan を送ると、そのまま反映される。applied で result があるものは、14日後の順位の比べ（verdict）。'
				: 'proposed は管理者の確認待ち、skipped は見送り。applied で result があるものは、14日後の順位の比べ（verdict）。',
		);
	}

	public static function improve_targets() {
		$t = Targets::all( 100 );
		return array(
			'targets' => $t,
			'hint'    => Targets::hint( count( $t ) ),
		);
	}

	public static function improve_add( \WP_REST_Request $req ) {
		$v = Improve::validate( $req->get_json_params() );
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		// 改善は「上げたいキーワード」に結び付けて出す（管理者が選んだキーワードを、順に上げる）
		$kid = (int) $req->get_param( 'keyword_id' );
		if ( $kid ) {
			$snap = Targets::snapshot( $kid );
			if ( ! $snap ) {
				return Errors::make( 'aiag_invalid', 'keyword_id は「上げたいキーワード」のどれかにしてください。', 422, 'GET /improve/targets の keyword_id を使ってください。' );
			}
			$v['target'] = $snap;
		} elseif ( apply_filters( 'aiag_improve_require_target', true ) ) {
			if ( ! Targets::all( 1 ) ) {
				return Errors::make( 'aiag_no_targets', '管理者がまだ「上げたいキーワード」を選んでいません。', 409, Targets::hint( 0 ) );
			}
			return Errors::make( 'aiag_invalid', 'keyword_id（どのキーワードを上げるための案か）を付けてください。', 422, 'GET /improve/targets を上から順に。1回の案は1つのキーワードに絞ります。' );
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/improve',
			$v,
			function ( $row ) use ( $v ) {
				return Improve::save( $v, $row->request_key, (int) $row->actor_id );
			},
			201
		);
	}

	public static function keywords( \WP_REST_Request $req ) {
		return Keywords::list_items( (int) ( $req['cursor'] ?? 0 ), min( 100, max( 1, (int) ( $req['limit'] ?? 50 ) ) ) );
	}

	public static function link_candidates( \WP_REST_Request $req ) {
		return array( 'items' => Keywords::link_candidates( (int) $req['keyword_id'] ) );
	}

	public static function rankings( \WP_REST_Request $req ) {
		return Keywords::rankings( (int) $req['keyword_id'], $req['from'], $req['to'], $req['source'] ? sanitize_key( $req['source'] ) : '' );
	}

	public static function diagnostics() {
		global $wpdb;
		$out = array(
			'plugin'        => AIAG_VERSION,
			'wp'            => get_bloginfo( 'version' ),
			'php'           => PHP_VERSION,
			'db'            => $wpdb->db_server_info(),
			'db_charset'    => Db::charsets(), // 1.0.2：utf8 の表は4バイトの絵文字を入れられない（プラグインが &#x…; にして守る）
			'theme'         => wp_get_theme()->get( 'Name' ),
			'killed'        => Control::is_killed(),
			'cron'          => array(
				'disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			),
			'recent_errors' => $wpdb->get_results( $wpdb->prepare( "SELECT created_at, action, message FROM %i WHERE level = 'error' ORDER BY id DESC LIMIT 10", Db::t( 'logs' ) ) ), // phpcs:ignore
		);
		return (array) apply_filters( 'aiag_agent_diagnostics', $out );
	}

	/* ---------- 書き込み ---------- */

	/**
	 * 枠を使わない単純な書き込みの共通形（直販版も使う）。
	 *
	 * 公開ゲートの中で停止・接続世代を確かめてから、操作と「完了」の記録を1つのトランザクションで行う。
	 * 途中で止まった場合はどちらも保存されていないので、同じキーの再送でやり直しても重複しない。
	 */
	public static function simple_write( \WP_REST_Request $req, $endpoint, array $payload, callable $op, $status = 200 ) {
		return self::idempotent(
			$req,
			$endpoint,
			$payload,
			function ( $row ) use ( $op, $status ) {
				Plugin::test_point( 'simple_before_gate' );
				return Lock::with(
					array( array( 'gate', null ) ),
					function () use ( $row, $op, $status ) {
						$c = Control::fresh();
						if ( $c['kill'] ) {
							return Errors::killed(); // 要求は processing のまま。再開後に同じキーで送り直せる
						}
						if ( (int) $c['auth_epoch'] !== (int) $row->auth_epoch ) {
							$e = Errors::revoked();
							Requests::finish( $row->id, 'failed', Errors::to_response( $e )->get_data(), 403 );
							return $e;
						}
						Db::begin();
						try {
							$out = $op( $row );
							if ( is_wp_error( $out ) ) {
								Db::rollback();
								Requests::finish( $row->id, 'failed', Errors::to_response( $out )->get_data(), (int) $out->get_error_data()['status'] );
								return $out;
							}
							Plugin::test_point( 'simple_after_op' );
							Requests::finish( $row->id, 'done', $out, $status );
							Db::commit();
						} catch ( \Throwable $t ) {
							Db::rollback();
							throw $t;
						}
						return new \WP_REST_Response( $out, $status );
					}
				);
			}
		);
	}

	public static function keywords_research( \WP_REST_Request $req ) {
		$kid  = (int) $req->get_param( 'keyword_id' );
		$cand = (array) $req->get_param( 'candidates' );
		if ( count( $cand ) > 100 ) {
			return Errors::make( 'aiag_invalid', 'candidates は100件までです。', 422 );
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/keywords/research',
			array( 'keyword_id' => $kid, 'candidates' => $cand ),
			function () use ( $kid, $cand ) {
				return array( 'saved_ids' => Keywords::save_research( $kid, $cand ) );
			},
			201
		);
	}

	public static function rankings_import( \WP_REST_Request $req ) {
		$rows = (array) $req->get_param( 'rows' );
		if ( count( $rows ) > 1000 ) {
			return Errors::make( 'aiag_invalid', 'rows は1000件までです。', 422 );
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/rankings/import',
			array( 'rows' => $rows ),
			function () use ( $rows ) {
				return Keywords::import_rankings( $rows );
			}
		);
	}

	public static function add_log( \WP_REST_Request $req ) {
		$p = array(
			'action'  => mb_substr( sanitize_key( (string) $req->get_param( 'action' ) ), 0, 64 ),
			'message' => mb_substr( sanitize_textarea_field( (string) $req->get_param( 'message' ) ), 0, 2000 ),
		);
		return self::simple_write(
			$req,
			'POST /aiag/v1/logs',
			$p,
			function () use ( $p ) {
				global $wpdb;
				Db::check(
					$wpdb->insert(
						Db::t( 'logs' ),
						array( 'level' => 'info', 'actor' => 'agent', 'actor_id' => get_current_user_id(), 'action' => substr( 'agent_' . $p['action'], 0, 64 ), 'message' => $p['message'], 'created_at' => Db::now() )
					)
				);
				return array( 'id' => (int) $wpdb->insert_id );
			},
			201
		);
	}

	/** 0.9.31：作業メモ（やったこと・決まったこと・次にやること）を残す。 */
	public static function add_handoff( \WP_REST_Request $req ) {
		$p = array(
			'done'    => (string) $req->get_param( 'done' ),
			'decided' => (string) $req->get_param( 'decided' ),
			'next'    => (string) $req->get_param( 'next' ),
		);
		$routine = $req->get_param( 'routine' ); // 0.9.34：やることが少ない日の作業が済んだ（作業の key）
		if ( null !== $routine && '' !== $routine ) {
			$p['routine'] = array_values( array_map( 'strval', (array) $routine ) );
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/handoff',
			$p,
			function () use ( $p ) {
				$r = \CIH\AiBlogAgent\Handoff::add( $p, 'agent' );
				if ( ! is_wp_error( $r ) && ! empty( $p['routine'] ) ) {
					$r['routine'] = \CIH\AiBlogAgent\Routine::mark( $p['routine'] );
				}
				return $r;
			},
			201
		);
	}

	/** AIがサイトを読んで、サイトの情報の空の項目を入れる。 */
	public static function site_profile( \WP_REST_Request $req ) {
		$profile = $req->get_param( 'profile' );
		$targets = $req->get_param( 'targets' );
		if ( null !== $profile && ! is_array( $profile ) ) {
			return Errors::make( 'aiag_invalid', 'profile は項目名と値のオブジェクトにしてください。', 422 );
		}
		$profile = (array) $profile;
		if ( ! $profile && null === $targets ) {
			return Errors::make( 'aiag_invalid', 'profile か targets を送ってください。', 422 );
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/site-profile',
			array( 'profile' => $profile, 'targets' => $targets ),
			function () use ( $profile, $targets ) {
				return Settings::fill_from_ai( $profile, $targets );
			}
		);
	}

	/** AIがキーワードの案を足す（1回50個まで。同じ言葉はまとめる。管理者は「記事の提案」→「キーワード」タブで外せる）。 */
	public static function keywords_add( \WP_REST_Request $req ) {
		$list = $req->get_param( 'keywords' );
		if ( ! is_array( $list ) || ! $list ) {
			return Errors::make( 'aiag_invalid', 'keywords に [{"term":"…","kind":"…","priority":1,"parent":"親の検索語"}] の形で送ってください。', 422 );
		}
		if ( count( $list ) > 50 ) {
			return Errors::make( 'aiag_invalid', 'keywords は1回50個までです。', 422 );
		}
		$rows = array();
		foreach ( array_values( $list ) as $i => $k ) {
			$k = is_array( $k ) ? $k : array( 'term' => $k );
			$rows[] = array(
				'term'     => (string) ( $k['term'] ?? '' ),
				'kind'     => (string) ( $k['kind'] ?? 'other' ),
				'priority' => $k['priority'] ?? null,
				'location' => (string) ( $k['location'] ?? '' ),
				// 0.9.10：親（メイン・サブ・サブサブ）。parent_id か、親の検索語 parent（同じ送信の上の行でもよい）
				'parent_id' => absint( $k['parent_id'] ?? 0 ),
				'parent'    => (string) ( $k['parent'] ?? '' ),
			);
		}
		return self::simple_write(
			$req,
			'POST /aiag/v1/keywords',
			array( 'keywords' => $rows ),
			function () use ( $rows ) {
				$added   = array();
				$errors  = array();
				$by_term = array();
				foreach ( $rows as $i => $r ) {
					$pid = $r['parent_id'];
					if ( ! $pid && '' !== $r['parent'] ) {
						$pid = $by_term[ Normalizer::norm( $r['parent'] ) ] ?? Keywords::find_id( $r['parent'] );
						if ( ! $pid ) {
							$errors[] = array( 'index' => $i, 'message' => '親のキーワード「' . $r['parent'] . '」が見つかりません。先に親を入れてください（同じ送信なら、親を上の行に）。' );
							continue;
						}
					}
					// 0.9.34：サブ・サブサブは短い言葉だけ（上の段の言葉が入っていたら断る）。検索する言葉は上からつないだ言葉になる
					$ptm     = $pid ? (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT search_term FROM %i WHERE id = %d', \CIH\AiBlogAgent\Db::t( 'keywords' ), (int) $pid ) ) : '';
					$full    = '' !== $ptm ? $ptm . ' ' . $r['term'] : $r['term'];
					if ( Keywords::is_ignored( $r['term'] ) || Keywords::is_ignored( $full ) ) { // 検索する言葉（つないだ言葉）でも確かめる
						$errors[] = array( 'index' => $i, 'message' => '管理者が「不要」にした言葉なので、入れませんでした。' );
						continue;
					}
					$existed = Keywords::find_id( $full );
					$id      = Keywords::add( $r['term'], $r['kind'], $r['priority'], $r['location'], 'all', 'ai', $pid, 'word' );
					if ( ! is_wp_error( $id ) && $existed && $pid ) {
						$set = Keywords::set_parent( $id, $pid ); // もう入っている言葉の親を付け直す
						if ( is_wp_error( $set ) ) {
							$errors[] = array( 'index' => $i, 'message' => $set->get_error_message() );
						}
					}
					if ( is_wp_error( $id ) ) {
						$errors[] = array( 'index' => $i, 'message' => $id->get_error_message() );
					} else {
						$by_term[ Normalizer::norm( $full ) ] = (int) $id; // 親は「検索する言葉」（上からつないだ言葉）で指す
						$added[] = array( 'id' => $id, 'word' => $r['term'], 'term' => $full, 'parent_id' => $pid ? (int) $pid : null );
					}
				}
				return array( 'added' => $added, 'errors' => $errors );
			},
			201
		);
	}
}
