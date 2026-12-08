<?php
/**
 * Amplest Autopilot REST API
 *
 * v1.5: Pull型アーキテクチャに移行。
 * WPプラグイン側の wp-cron が Amplest クラウドに承認済みアクションを取りに行き、
 * ローカルで実行して結果を報告する。Amplest クラウドからのインバウンドリクエストは不要。
 *
 * Endpoints (inbound — still required):
 *   POST /wp-json/amplest/v1/rollback    — ロールバック（ダッシュボードから手動実行）
 *   POST /wp-json/amplest/v1/posts/draft — AI生成記事の下書き保存
 *   GET  /wp-json/amplest/v1/ping        — ヘルスチェック（認証不要）
 *
 * Outbound (Pull):
 *   GET  https://amplest.cloud/api/wp/pending-actions  — 承認済みアクション取得
 *   POST https://amplest.cloud/api/wp/confirm-action   — 実行結果報告
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Amplest_REST_API
 */
class Amplest_REST_API {

	/**
	 * @var Amplest_License_Manager
	 */
	private $license;

	/**
	 * @param Amplest_License_Manager $license
	 */
	public function __construct( $license ) {
		$this->license = $license;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'amplest_pull_actions', array( $this, 'pull_and_apply' ) );
	}

	/**
	 * X-Amplest-License-Key ヘッダーを検証する（インバウンドエンドポイント用）。
	 *
	 * @param WP_REST_Request $request
	 * @return true|WP_Error
	 */
	private function verify_license_key( $request ) {
		$provided = $request->get_header( 'X-Amplest-License-Key' );
		if ( empty( $provided ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'X-Amplest-License-Key header is required.', 'amplest-autopilot' ),
				array( 'status' => 401 )
			);
		}
		$license_data = get_option( 'amplest_license_data', array() );
		$stored       = ! empty( $license_data['license_key'] ) ? $license_data['license_key'] : '';
		if ( empty( $stored ) || ! hash_equals( $stored, $provided ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Invalid license key.', 'amplest-autopilot' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * REST ルートを登録する。
	 */
	public function register_routes() {
		// ロールバック（ダッシュボードから手動トリガー）
		register_rest_route(
			'amplest/v1',
			'/rollback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rollback_fix' ),
				'permission_callback' => function( $request ) {
					return $this->verify_license_key( $request );
				},
				'args'                => array(
					'action_id'       => array(
						'required'    => true,
						'type'        => 'string',
					),
					'target_page_url' => array(
						'required'    => true,
						'type'        => 'string',
						'format'      => 'uri',
					),
				),
			)
		);

		// AI生成記事の下書き保存（記事生成機能）
		register_rest_route(
			'amplest/v1',
			'/posts/draft',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_draft_post' ),
				'permission_callback' => function( $request ) {
					return $this->verify_license_key( $request );
				},
				'args'                => array(
					'topic_id'        => array( 'required' => false, 'type' => 'string' ),
					'title'           => array( 'required' => true,  'type' => 'string' ),
					'body_html'       => array( 'required' => true,  'type' => 'string' ),
					'description'     => array( 'required' => false, 'type' => 'string' ),
					'tags'            => array( 'required' => false, 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'faq'             => array( 'required' => false, 'type' => 'array' ),
					'target_keyword'  => array( 'required' => false, 'type' => 'string' ),
					'slug'            => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);

		// 手動 pull trigger（Amplest クラウド側 heartbeat や admin が明示的に発火させる用）
		// v1.5.1: WP-cron が動かないサイト (DISABLE_WP_CRON / 低トラフィック / WAF 等) でも
		// pull を強制実行できる経路。X-Amplest-License-Key 認証。
		register_rest_route(
			'amplest/v1',
			'/trigger-pull',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'trigger_pull_now' ),
				'permission_callback' => function( $request ) {
					return $this->verify_license_key( $request );
				},
			)
		);

		// ヘルスチェック（認証不要）
		register_rest_route(
			'amplest/v1',
			'/ping',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => function() {
					$seo_plugin = class_exists( 'Amplest_Structured_Data' )
						? Amplest_Structured_Data::detect_seo_plugin()
						: '';
					return rest_ensure_response( array(
						'ok'                  => true,
						'version'             => AMPLEST_AUTOPILOT_VERSION,
						'architecture'        => 'pull',
						// apply_action_locally() が処理できる種別と一致させること。
						// ここが古いと、クラウド側が能力を誤って判断する
						'supported_actions'   => array(
							'improve_meta',
							'optimize_meta_for_ctr',
							'add_faq_schema',
							'add_structured_data',
							'improve_alt',
							'add_breadcrumb',
							'add_author_info',
							'add_citations',
							'fix_sitemap',
							'add_organization_schema',
						),
						'endpoints'           => array(
							'rollback'     => true,
							'posts_draft'  => true,
							'pull_actions' => true,
							'trigger_pull' => true,
						),
						'last_pull_at'        => get_option( 'amplest_last_pull_at', null ),
						'detected_seo_plugin' => $seo_plugin,
					) );
				},
				'permission_callback' => '__return_true',
			)
		);
	}

	// ─── Pull型：Amplestクラウドからアクションを取得してローカル実行 ────────────

	/**
	 * Amplestクラウドから承認済みアクションを取得してローカルで実行する。
	 * wp-cron の amplest_pull_actions イベントと admin_init から呼ばれる。
	 *
	 * @return array { processed: int, success: int, failed: int, skipped_reason?: string }
	 */
	public function pull_and_apply() {
		// wp-cron・管理画面の予備・/trigger-pull が重なると、同じアクションを並行して適用したり、
		// 届かなかった報告の置き場を互いに上書きしたりする（1.8.1〜 同時に1つだけ走らせる）
		if ( ! $this->acquire_pull_lock() ) {
			return array( 'processed' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0, 'skipped_reason' => 'locked' );
		}
		try {
			return $this->run_pull_and_apply();
		} finally {
			$this->release_pull_lock();
		}
	}

	/** 取り込みの鍵。値は取った時刻 */
	const PULL_LOCK_OPTION = 'amplest_pull_lock';

	/** 鍵をこの秒数より長く持っていたら、途中で落ちたものとみなして取り直す */
	const PULL_LOCK_TTL = 600;

	/**
	 * 取り込みの鍵を取る。INSERT IGNORE で、同時に取れるのは1つだけ。
	 */
	private function acquire_pull_lock() {
		global $wpdb;
		$now      = time();
		$inserted = $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
			self::PULL_LOCK_OPTION,
			(string) $now
		) );
		if ( $inserted ) {
			return true;
		}
		$held = $wpdb->get_var( $wpdb->prepare(
			"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
			self::PULL_LOCK_OPTION
		) );
		if ( null !== $held && $now - (int) $held < self::PULL_LOCK_TTL ) {
			return false;
		}
		// 古い鍵は、読んだ値のままのときだけ取り直す（取り直しも1つだけが成功する）
		$taken = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
			(string) $now,
			self::PULL_LOCK_OPTION,
			(string) $held
		) );
		return (bool) $taken;
	}

	private function release_pull_lock() {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::PULL_LOCK_OPTION ) );
	}

	private function run_pull_and_apply() {
		$result = array( 'processed' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0 );

		$license_data = get_option( 'amplest_license_data', array() );
		$license_key  = ! empty( $license_data['license_key'] ) ? $license_data['license_key'] : '';
		if ( empty( $license_key ) ) {
			$result['skipped_reason'] = 'no_license_key';
			return $result;
		}

		// last_pull_at は実行のたびに更新 (cloud heartbeat が「いつ最後に pull したか」見るため)
		update_option( 'amplest_last_pull_at', gmdate( 'c' ), false );

		// 前回届かなかった報告を先に送り直す（1.8.1〜）
		$this->flush_pending_reports( $license_key );

		$response = wp_remote_get(
			AMPLEST_WP_API_URL . '/pending-actions',
			array(
				// プラグイン版を申告し、サーバー側が「この版で適用できる種別」だけを
				// 配信できるようにする（未対応種別を受け取って失敗するのを防ぐ）
				'headers' => array(
					'X-Amplest-License-Key'  => $license_key,
					'X-Amplest-Plugin-Version' => AMPLEST_AUTOPILOT_VERSION,
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			$result['skipped_reason'] = 'wp_error: ' . $response->get_error_message();
			return $result;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$result['skipped_reason'] = 'http_' . $status;
			return $result;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// 「他の出力元が既に出している実体」はアクションが1件も無いときにも届く。
		// actions のチェックより先に保存しないと、承認待ちが空の間ずっと更新されない。
		if ( isset( $body['schema_suppression'] ) && is_array( $body['schema_suppression'] ) ) {
			$suppression = array();
			foreach ( $body['schema_suppression'] as $key => $value ) {
				$suppression[ sanitize_key( $key ) ] = (bool) $value;
			}
			update_option( 'amplest_schema_suppression', $suppression, false );
		}

		if ( empty( $body['success'] ) || empty( $body['actions'] ) || ! is_array( $body['actions'] ) ) {
			$result['skipped_reason'] = 'no_actions';
			return $result;
		}

		foreach ( $body['actions'] as $action ) {
			if ( empty( $action['id'] ) || empty( $action['action_type'] ) ) {
				continue;
			}
			$result['processed']++;

			// 適用済みで報告だけ届いていないアクションは、もう一度適用しない。
			// 適用し直すと、その間に利用者が手で直した内容を上書きしてしまう。
			$pending = $this->get_pending_report( (string) $action['id'] );
			if ( null !== $pending ) {
				$result['resent'] = isset( $result['resent'] ) ? $result['resent'] + 1 : 1;
				$this->report_action_result(
					$license_key,
					$action['id'],
					$pending['status'],
					isset( $pending['message'] ) ? $pending['message'] : '',
					isset( $pending['reason_code'] ) ? $pending['reason_code'] : ''
				);
				continue;
			}

			$outcome = $this->apply_action_locally( $action );
			$success = $outcome[0];
			$message = $outcome[1];
			$reason  = isset( $outcome[2] ) ? $outcome[2] : '';

			// 「やることが無かった」は失敗ではない。利用者の画面で赤いエラーとして
			// 出ると、壊れたのか対応不要なのか区別がつかなくなる。
			if ( $success ) {
				$status = 'implemented';
				$result['success']++;
			} elseif ( in_array( $reason, self::SKIP_REASONS, true ) ) {
				$status = 'skipped';
				$result['skipped']++;
			} else {
				$status = 'failed';
				$result['failed']++;
			}

			$this->report_action_result( $license_key, $action['id'], $status, $message, $reason );
		}

		return $result;
	}

	/**
	 * 手動 pull trigger REST callback.
	 * v1.5.1: WP-cron に依存せず Amplest クラウドの heartbeat / admin が直接発火可能。
	 */
	public function trigger_pull_now( $request ) {
		$start  = microtime( true );
		$result = $this->pull_and_apply();
		$result['duration_ms'] = (int) round( ( microtime( true ) - $start ) * 1000 );
		$result['triggered_at'] = gmdate( 'c' );
		return rest_ensure_response( $result );
	}

	/**
	 * 「失敗ではない」理由。クラウドへは skipped として報告する。
	 *
	 * - already_satisfied: 既に満たされていた
	 * - nothing_to_do:     変えるものが無かった（例: alt の上書きが0件）
	 * - not_applicable:    このページの種類には意味が無い（例: トップにパンくず）
	 */
	const SKIP_REASONS = array( 'already_satisfied', 'nothing_to_do', 'not_applicable' );

	/** スナップショットの置き場（1.8.0〜）。action_id をキーにする */
	const SNAPSHOT_OPTION = 'amplest_action_snapshots';

	/** 残すスナップショットの数。古いものから捨てる */
	const SNAPSHOT_LIMIT = 200;

	/**
	 * アクション配列をローカルで実行する。
	 *
	 * @param array $action { id, action_type, target_page_url, after_content }
	 * @return array { bool $success, string $message, string $reason? }
	 */
	private function apply_action_locally( array $action ) {
		$action_type     = sanitize_text_field( $action['action_type'] );
		$target_page_url = esc_url_raw( $action['target_page_url'] ?? '' );
		$after_content   = $action['after_content'] ?? '';
		$action_id       = sanitize_text_field( $action['id'] );

		// Freeプランは自動反映不可
		$plan_tier = method_exists( $this->license, 'get_plan_tier' ) ? $this->license->get_plan_tier() : 'free';
		if ( 'free' === $plan_tier ) {
			return array( false, 'Auto-apply requires a paid plan.' );
		}

		$result = array( 'success' => false, 'message' => '' );

		// ── サイト単位の操作（ページは関係ない） ──
		if ( 'fix_sitemap' === $action_type ) {
			return $this->apply_fix_sitemap( $after_content, $action_id );
		}

		// add_organization_schema はサイト全体の会社情報オプションを埋める操作。
		if ( 'add_organization_schema' === $action_type ) {
			return $this->apply_organization_schema( $after_content, $action_id );
		}

		// 他のSEOプラグインがパンくずJSON-LDを出している場合、有効にしても
		// 描画側が譲るため何も出力されない。「適用済み」と報告すると
		// やっていないことをやったと伝えることになるので、先に打ち切る。
		if ( 'add_breadcrumb' === $action_type
			&& class_exists( 'Amplest_Structured_Data', false )
			&& Amplest_Structured_Data::seo_plugin_emits_breadcrumb() ) {
			return array(
				false,
				__( 'Another SEO plugin already outputs breadcrumb structured data, so nothing was added.', 'amplest-autopilot' ),
				'nothing_to_do'
			);
		}

		$target = $this->resolve_target( $target_page_url );

		// ── ユーザー単位の操作 ──
		if ( 'add_author_info' === $action_type ) {
			$author_id = $this->resolve_author_id( $target, $target_page_url );
			if ( ! $author_id ) {
				return array( false, 'No author found to update.' );
			}
			$this->create_snapshot(
				$target ? $target : array( 'type' => 'site' ),
				$action_id,
				$action_type,
				array( 'user' => $this->capture_user( $author_id ) )
			);
			$result = $this->apply_add_author_info( $author_id, $after_content, $result );
			return array( $result['success'], $result['message'], isset( $result['reason'] ) ? $result['reason'] : '' );
		}

		// ── ページ単位の操作 ──
		if ( ! $target ) {
			return array( false, sprintf( 'Post not found for URL: %s', $target_page_url ), 'target_not_found' );
		}

		// パンくずと引用は個別ページの出力にしか使われない。
		// トップやアーカイブに保存しても何も出ないので、失敗ではなく対象外として返す。
		if ( 'url' === $target['type'] && in_array( $action_type, array( 'add_breadcrumb', 'add_citations' ), true ) ) {
			return array(
				false,
				__( 'This change only applies to individual posts and pages, not to the home page or archive pages.', 'amplest-autopilot' ),
				'not_applicable'
			);
		}

		$this->create_snapshot( $target, $action_id, $action_type );

		switch ( $action_type ) {
			case 'improve_meta':
			case 'optimize_meta_for_ctr':
				$result = $this->apply_improve_meta( $target, $after_content, $result );
				break;
			case 'add_faq_schema':
				$result = $this->apply_faq_schema( $target, $after_content, $result );
				break;
			case 'add_structured_data':
				$result = $this->apply_structured_data( $target, $after_content, $result );
				break;
			case 'improve_alt':
				$result = $this->apply_improve_alt( $target, $after_content, $result );
				break;
			case 'add_breadcrumb':
				$result = $this->apply_add_breadcrumb( $target['id'], $after_content, $result );
				break;
			case 'add_citations':
				$result = $this->apply_add_citations( $target['id'], $after_content, $result );
				break;
			default:
				return array( false, sprintf( 'Unsupported action_type: %s', $action_type ), 'unsupported_action_type' );
		}

		return array( $result['success'], $result['message'], isset( $result['reason'] ) ? $result['reason'] : '' );
	}

	/**
	 * 適用先 URL を、投稿か「投稿ではないページ」に引き当てる。
	 *
	 * @param string $url
	 * @return array|null { type: 'post', id: int } | { type: 'url', key: string }
	 */
	private function resolve_target( $url ) {
		$post_id = $this->get_post_id_by_url( $url );
		if ( $post_id ) {
			return array( 'type' => 'post', 'id' => (int) $post_id );
		}
		// トップ（ブログ一覧）・カテゴリ・タグ・著者アーカイブなど。
		// 適用先 URL はクラウドがこのサイトを実際に巡回して得たものなので、
		// 同じホストであれば実在するページとして扱う。
		$key = class_exists( 'Amplest_Page_Overrides' ) ? Amplest_Page_Overrides::key_for_url( $url ) : '';
		return '' !== $key ? array( 'type' => 'url', 'key' => $key ) : null;
	}

	/**
	 * 著者情報の書き込み先ユーザーを決める。
	 * 投稿ならその投稿者、著者アーカイブならその著者、それ以外は最初の管理者。
	 *
	 * @param array|null $target
	 * @param string     $url
	 * @return int
	 */
	private function resolve_author_id( $target, $url ) {
		if ( $target && 'post' === $target['type'] ) {
			$author_id = (int) get_post_field( 'post_author', $target['id'] );
			if ( $author_id ) {
				return $author_id;
			}
		}
		if ( $target && 'url' === $target['type'] ) {
			global $wp_rewrite;
			$base = ( $wp_rewrite && ! empty( $wp_rewrite->author_base ) ) ? $wp_rewrite->author_base : 'author';
			$home = Amplest_Page_Overrides::normalize_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			$path = strtok( $target['key'], '?' );
			$rel  = substr( $path, strlen( rtrim( $home, '/' ) ) );
			if ( preg_match( '#^/' . preg_quote( $base, '#' ) . '/([^/]+)/$#', $rel, $m ) ) {
				$user = get_user_by( 'slug', $m[1] );
				if ( $user ) {
					return (int) $user->ID;
				}
			}
		}
		$query = wp_parse_url( (string) $url, PHP_URL_QUERY );
		if ( $query ) {
			parse_str( $query, $args );
			if ( ! empty( $args['author'] ) && get_userdata( (int) $args['author'] ) ) {
				return (int) $args['author'];
			}
		}
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		return ! empty( $admins ) ? (int) $admins[0]->ID : 0;
	}

	/**
	 * 適用先に保存された値を読む。
	 *
	 * @param array  $target
	 * @param string $key
	 * @return mixed
	 */
	private function target_get( $target, $key ) {
		if ( 'post' === $target['type'] ) {
			return get_post_meta( $target['id'], $key, true );
		}
		return Amplest_Page_Overrides::get( $target['key'], $key );
	}

	/**
	 * 適用先に値を保存する。
	 *
	 * 投稿メタは保存時に wp_unslash() されるので、wp_slash() で相殺して
	 * バックスラッシュを含む値（エスケープ付き JSON など）を壊さない。
	 *
	 * @param array  $target
	 * @param string $key
	 * @param mixed  $value
	 */
	private function target_set( $target, $key, $value ) {
		if ( 'post' === $target['type'] ) {
			update_post_meta( $target['id'], $key, wp_slash( $value ) );
			return;
		}
		Amplest_Page_Overrides::set( $target['key'], $key, $value );
	}

	/**
	 * @param array  $target
	 * @param string $key
	 */
	private function target_delete( $target, $key ) {
		if ( 'post' === $target['type'] ) {
			delete_post_meta( $target['id'], $key );
			return;
		}
		Amplest_Page_Overrides::delete( $target['key'], $key );
	}

	/**
	 * 実行結果を Amplest クラウドに報告する。
	 *
	 * @param string $license_key
	 * @param string $action_id
	 * @param string $status      implemented | skipped | failed
	 * @param string $message
	 * @param string $reason_code 機械可読な理由。クラウド側で日本語表示に変換する
	 */
	private function report_action_result( $license_key, $action_id, $status, $message, $reason_code = '' ) {
		$report = array(
			'status'      => $status,
			'message'     => $message,
			'reason_code' => $reason_code,
		);
		if ( 'retry' === $this->send_report( $license_key, $action_id, $report ) ) {
			$this->queue_report( $action_id, $report );
		} else {
			$this->dequeue_report( $action_id );
		}
	}

	/**
	 * 置いてある報告を外す（届いた・送り直しても通らないとき）。
	 */
	private function dequeue_report( $action_id ) {
		$queue = get_option( self::PENDING_REPORTS_OPTION, array() );
		if ( is_array( $queue ) && isset( $queue[ $action_id ] ) ) {
			unset( $queue[ $action_id ] );
			update_option( self::PENDING_REPORTS_OPTION, $queue, false );
		}
	}

	/** 届かなかった報告の置き場（1.8.1〜）。action_id をキーにする */
	const PENDING_REPORTS_OPTION = 'amplest_pending_reports';

	/** 届かなかった報告を送り直す回数の上限。取り込みごとに1回なので、15分間隔で約1日 */
	const PENDING_REPORT_MAX_ATTEMPTS = 96;

	/** 置いておく報告の数の上限。古いものから捨てる */
	const PENDING_REPORT_LIMIT = 200;

	/** 1回の取り込みで送り直す報告の数の上限 */
	const PENDING_REPORT_FLUSH_MAX = 10;

	/**
	 * 報告を1回送る。
	 *
	 * @return string 'sent'（届いた）| 'drop'（送り直しても通らない）| 'retry'（送り直す）
	 */
	private function send_report( $license_key, $action_id, array $report ) {
		$response = wp_remote_post(
			AMPLEST_WP_API_URL . '/confirm-action',
			array(
				'headers'     => array(
					'Content-Type'           => 'application/json',
					'X-Amplest-License-Key'  => $license_key,
				),
				'body'        => wp_json_encode( array(
					'action_id'   => $action_id,
					'status'      => $report['status'],
					'message'     => $report['message'],
					'reason_code' => $report['reason_code'],
				) ),
				'timeout'     => 10,
			)
		);

		// 通信できなかった・時間切れ・サーバー側の失敗は、届いていないものとして送り直す。
		// 届いていたのに応答だけ失われた場合も送り直すが、クラウド側は2回目を受け流す。
		if ( is_wp_error( $response ) ) {
			return 'retry';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return 'sent';
		}
		// 408・429 は時間を置けば通る
		if ( 408 === $code || 429 === $code || $code >= 500 ) {
			return 'retry';
		}
		// ほかの 4xx（ライセンス無効・アクションが無い・形式違い）は送り直しても同じ結果になる
		return 'drop';
	}

	/**
	 * 届かなかった報告を、次の取り込みで送り直すために置いておく。
	 */
	private function queue_report( $action_id, array $report ) {
		$queue = get_option( self::PENDING_REPORTS_OPTION, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$attempts = isset( $queue[ $action_id ]['attempts'] ) ? (int) $queue[ $action_id ]['attempts'] : 0;
		unset( $queue[ $action_id ] );
		$queue[ $action_id ] = array_merge(
			$report,
			array(
				'attempts'  => $attempts + 1,
				'queued_at' => gmdate( 'c' ),
			)
		);
		if ( count( $queue ) > self::PENDING_REPORT_LIMIT ) {
			$queue = array_slice( $queue, -self::PENDING_REPORT_LIMIT, self::PENDING_REPORT_LIMIT, true );
		}
		update_option( self::PENDING_REPORTS_OPTION, $queue, false );
	}

	/**
	 * 置いてある報告を送り直す。取り込みの最初に呼ぶ。
	 * 先に送り直しておけば、クラウドが同じアクションをもう一度配信してこない。
	 */
	private function flush_pending_reports( $license_key ) {
		$queue = get_option( self::PENDING_REPORTS_OPTION, array() );
		if ( ! is_array( $queue ) || empty( $queue ) ) {
			return;
		}
		$sent = 0;
		foreach ( array_keys( $queue ) as $action_id ) {
			// 1回の取り込みで送るのは上限まで。アクションの取得を待たせない
			if ( $sent >= self::PENDING_REPORT_FLUSH_MAX ) {
				break;
			}
			$report = $queue[ $action_id ];
			if ( ! is_array( $report ) || empty( $report['status'] ) ) {
				$this->dequeue_report( (string) $action_id );
				continue;
			}
			$sent++;
			$result = $this->send_report( $license_key, (string) $action_id, $report );
			if ( 'retry' !== $result ) {
				$this->dequeue_report( (string) $action_id );
				continue;
			}
			$attempts = ( isset( $report['attempts'] ) ? (int) $report['attempts'] : 0 ) + 1;
			if ( $attempts >= self::PENDING_REPORT_MAX_ATTEMPTS ) {
				$this->dequeue_report( (string) $action_id );
			} else {
				$this->set_report_attempts( (string) $action_id, $attempts );
			}
			// 届かなかったら、クラウドに届かない状態とみなして残りは次回に回す。
			// 1件ずつ時間切れを待つと、取り込みが件数×10秒止まる
			break;
		}
	}

	/**
	 * 置いてある報告の送信回数だけを書き換える（置き場を読み直してから書く）。
	 */
	private function set_report_attempts( $action_id, $attempts ) {
		$queue = get_option( self::PENDING_REPORTS_OPTION, array() );
		if ( is_array( $queue ) && isset( $queue[ $action_id ] ) && is_array( $queue[ $action_id ] ) ) {
			$queue[ $action_id ]['attempts'] = $attempts;
			update_option( self::PENDING_REPORTS_OPTION, $queue, false );
		}
	}

	/**
	 * 報告が届いていないアクションの結果を返す。無ければ null。
	 */
	private function get_pending_report( $action_id ) {
		$queue = get_option( self::PENDING_REPORTS_OPTION, array() );
		if ( is_array( $queue ) && isset( $queue[ $action_id ] ) && is_array( $queue[ $action_id ] ) ) {
			return $queue[ $action_id ];
		}
		return null;
	}

	// ─── インバウンドエンドポイント：ロールバック ────────────────────────────────

	/**
	 * ロールバック：スナップショットから修正前の状態に戻す。
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rollback_fix( $request ) {
		$action_id       = sanitize_text_field( $request->get_param( 'action_id' ) );
		$target_page_url = esc_url_raw( $request->get_param( 'target_page_url' ) );

		// 1.8.0 以降のスナップショット
		$snapshots = get_option( self::SNAPSHOT_OPTION, array() );
		if ( is_array( $snapshots ) && isset( $snapshots[ $action_id ] ) ) {
			$snapshot = $snapshots[ $action_id ];
			$this->restore_snapshot( $snapshot );
			return $this->rollback_response( $snapshot );
		}

		// 1.7.x の会社情報スナップショット（作るだけで戻す側が無かった）
		$legacy_org = get_option( 'amplest_org_snapshot_' . $action_id, null );
		if ( is_array( $legacy_org ) ) {
			foreach ( $legacy_org as $option => $value ) {
				update_option( sanitize_key( $option ), $value );
			}
			delete_option( 'amplest_org_snapshot_' . $action_id );
			return $this->rollback_response( array( 'action_type' => 'add_organization_schema' ) );
		}

		// 1.7.x までのスナップショット（投稿メタ）
		$post_id = $this->get_post_id_by_url( $target_page_url );
		if ( ! $post_id ) {
			return new WP_Error(
				'amplest_post_not_found',
				sprintf(
					/* translators: %s: target page URL */
					__( 'Could not find a post matching URL: %s', 'amplest-autopilot' ),
					$target_page_url
				),
				array( 'status' => 404 )
			);
		}

		$legacy = get_post_meta( $post_id, '_amplest_snapshots', true );

		if ( ! is_array( $legacy ) || ! isset( $legacy[ $action_id ] ) ) {
			return new WP_Error(
				'amplest_snapshot_not_found',
				sprintf(
					/* translators: %s: action ID */
					__( 'Snapshot not found for action: %s', 'amplest-autopilot' ),
					$action_id
				),
				array( 'status' => 404 )
			);
		}

		$snapshot = $legacy[ $action_id ];

		// 1.7.x は著者情報・サイトマップの変更前の値を保存していなかった。
		// 空のスナップショットを回して「戻しました」と返すと、サイトには
		// 値が残ったまま利用者だけが戻ったと信じる。戻せないと正直に返す。
		if ( in_array( $snapshot['action_type'], array( 'add_author_info', 'fix_sitemap' ), true ) ) {
			return new WP_Error(
				'amplest_snapshot_incomplete',
				__( 'This change was applied by an older plugin version that did not record the previous values, so it cannot be rolled back automatically. Please revert it manually in WordPress.', 'amplest-autopilot' ),
				array( 'status' => 409 )
			);
		}

		foreach ( $snapshot['meta'] as $meta_key => $meta_value ) {
			if ( false === $meta_value || '' === $meta_value || array() === $meta_value ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, wp_slash( $meta_value ) );
			}
		}

		return $this->rollback_response( $snapshot );
	}

	/**
	 * @param array $snapshot
	 * @return WP_REST_Response
	 */
	private function rollback_response( $snapshot ) {
		return new WP_REST_Response( array(
			'success'        => true,
			'message'        => __( 'Rollback completed successfully.', 'amplest-autopilot' ),
			'restored_to'    => isset( $snapshot['timestamp'] ) ? $snapshot['timestamp'] : '',
			'action_type'    => isset( $snapshot['action_type'] ) ? $snapshot['action_type'] : '',
			'wp_revision_id' => isset( $snapshot['wp_revision_id'] ) ? $snapshot['wp_revision_id'] : 0,
		), 200 );
	}

	/**
	 * スナップショットの中身をすべて元に戻す。
	 *
	 * @param array $snapshot
	 */
	private function restore_snapshot( $snapshot ) {
		// ページ単位の値
		if ( ! empty( $snapshot['target'] ) && ! empty( $snapshot['meta'] ) && is_array( $snapshot['meta'] ) ) {
			$target = $snapshot['target'];
			if ( 'post' === $target['type'] || 'url' === $target['type'] ) {
				foreach ( $snapshot['meta'] as $key => $value ) {
					if ( false === $value || '' === $value || array() === $value ) {
						$this->target_delete( $target, $key );
					} else {
						$this->target_set( $target, $key, $value );
					}
				}
			}
		}

		// ユーザー（著者情報）
		if ( ! empty( $snapshot['user']['id'] ) ) {
			$user = $snapshot['user'];
			wp_update_user( array(
				'ID'           => (int) $user['id'],
				'display_name' => $user['display_name'],
				'description'  => $user['description'],
			) );
			foreach ( $user['meta'] as $key => $state ) {
				if ( $state['exists'] ) {
					update_user_meta( (int) $user['id'], $key, wp_slash( $state['value'] ) );
				} else {
					delete_user_meta( (int) $user['id'], $key );
				}
			}
		}

		// サイト全体の設定
		if ( ! empty( $snapshot['options'] ) && is_array( $snapshot['options'] ) ) {
			foreach ( $snapshot['options'] as $name => $state ) {
				if ( 'aioseo:sitemap.general.enable' === $name ) {
					if ( function_exists( 'aioseo' ) && isset( aioseo()->options->sitemap->general ) ) {
						aioseo()->options->sitemap->general->enable = (bool) $state['value'];
						aioseo()->options->save();
					}
					continue;
				}
				if ( $state['exists'] ) {
					update_option( $name, $state['value'] );
				} else {
					delete_option( $name );
				}
			}
		}
	}

	// ─── インバウンドエンドポイント：AI記事下書き保存 ────────────────────────────

	/**
	 * AI生成記事を下書きとして保存する。
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_draft_post( $request ) {
		$plan_tier = method_exists( $this->license, 'get_plan_tier' ) ? $this->license->get_plan_tier() : 'free';
		if ( 'free' === $plan_tier ) {
			return new WP_Error(
				'amplest_plan_required',
				__( 'AI article generation requires a paid Amplest plan. Upgrade at https://amplest.cloud/pricing', 'amplest-autopilot' ),
				array( 'status' => 402, 'plan_tier' => 'free', 'upgrade_url' => 'https://amplest.cloud/pricing' )
			);
		}

		$topic_id       = sanitize_text_field( (string) $request->get_param( 'topic_id' ) );
		$title          = wp_strip_all_tags( (string) $request->get_param( 'title' ) );
		$body_html      = (string) $request->get_param( 'body_html' );
		$description    = sanitize_textarea_field( (string) $request->get_param( 'description' ) );
		$tags           = $request->get_param( 'tags' );
		$faq            = $request->get_param( 'faq' );
		$target_keyword = sanitize_text_field( (string) $request->get_param( 'target_keyword' ) );
		$slug           = sanitize_title( (string) $request->get_param( 'slug' ) );

		if ( '' === $title || '' === $body_html ) {
			return new WP_Error(
				'amplest_invalid_payload',
				__( 'title and body_html are required.', 'amplest-autopilot' ),
				array( 'status' => 400 )
			);
		}

		$body_html = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $body_html );
		$body_html = str_replace( '*', '', $body_html );
		$body_html = wp_kses_post( $body_html );

		$existing_post_id = 0;
		if ( '' !== $topic_id ) {
			$query = get_posts( array(
				'post_type'      => 'post',
				'post_status'    => array( 'draft', 'pending', 'auto-draft' ),
				'meta_key'       => '_amplest_topic_id',
				'meta_value'     => $topic_id,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			) );
			if ( ! empty( $query ) ) {
				$existing_post_id = (int) $query[0];
			}
		}

		$post_data = array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => $body_html,
		);
		if ( '' !== $slug ) {
			$post_data['post_name'] = $slug;
		}

		if ( $existing_post_id > 0 ) {
			$post_data['ID'] = $existing_post_id;
			$post_id         = wp_update_post( $post_data, true );
		} else {
			$post_id = wp_insert_post( $post_data, true );
		}

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( is_array( $tags ) && ! empty( $tags ) ) {
			$clean_tags = array_filter( array_map( 'sanitize_text_field', $tags ) );
			if ( ! empty( $clean_tags ) ) {
				wp_set_post_tags( $post_id, $clean_tags, false );
			}
		}

		if ( '' !== $description ) {
			update_post_meta( $post_id, '_amplest_meta_description', $description );
			$this->sync_description_to_seo_plugin( $post_id, $description );
		}

		if ( is_array( $faq ) && ! empty( $faq ) ) {
			$clean_faq = array();
			foreach ( $faq as $item ) {
				if ( is_array( $item ) && ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
					$clean_faq[] = array(
						'question' => sanitize_text_field( $item['question'] ),
						'answer'   => wp_kses_post( $item['answer'] ),
					);
				}
			}
			if ( ! empty( $clean_faq ) ) {
				update_post_meta( $post_id, '_amplest_faq', $clean_faq );
			}
		}

		if ( '' !== $topic_id ) {
			update_post_meta( $post_id, '_amplest_topic_id', $topic_id );
		}
		if ( '' !== $target_keyword ) {
			update_post_meta( $post_id, '_amplest_target_keyword', $target_keyword );
		}
		update_post_meta( $post_id, '_amplest_generated', 1 );

		return rest_ensure_response( array(
			'success'  => true,
			'post_id'  => $post_id,
			'edit_url' => get_edit_post_link( $post_id, '' ),
			'view_url' => get_permalink( $post_id ),
			'status'   => 'draft',
			'reused'   => $existing_post_id > 0,
		) );
	}

	// ─── Private helpers ──────────────────────────────────────────────────────

	/**
	 * 修正適用前のスナップショットを保存する。
	 *
	 * @param array  $target      resolve_target() の結果、またはサイト単位なら { type: 'site' }
	 * @param string $action_id
	 * @param string $action_type
	 * @param array  $extra       user / options など、ページ以外の変更前の値
	 * @return array
	 */
	private function create_snapshot( $target, $action_id, $action_type, $extra = array() ) {
		// 同じアクションの控えが既にあれば、それを残す（1.8.1〜）。
		// 適用の報告がクラウドに届かないと、同じアクションがもう一度配信される。
		// そのとき控えを取り直すと「適用後の値」で上書きされ、元に戻しても戻らなくなる。
		$existing = get_option( self::SNAPSHOT_OPTION, array() );
		if ( is_array( $existing ) && isset( $existing[ $action_id ] ) && is_array( $existing[ $action_id ] ) ) {
			return array(
				'wp_revision_id' => isset( $existing[ $action_id ]['wp_revision_id'] ) ? $existing[ $action_id ]['wp_revision_id'] : 0,
				'timestamp'      => isset( $existing[ $action_id ]['timestamp'] ) ? $existing[ $action_id ]['timestamp'] : '',
			);
		}

		$meta_keys_map = array(
			'improve_meta'          => array( '_amplest_meta_description', '_amplest_meta_title' ),
			'optimize_meta_for_ctr' => array( '_amplest_meta_description', '_amplest_meta_title' ),
			'add_faq_schema'        => array( '_amplest_faq' ),
			'add_structured_data'   => array( '_amplest_custom_schema' ),
			'improve_alt'           => array( '_amplest_alt_overrides' ),
			'add_breadcrumb'        => array( '_amplest_breadcrumb_enabled' ),
			'add_citations'         => array( '_amplest_citations' ),
			// add_author_info / fix_sitemap / add_organization_schema は
			// ページの値ではないので $extra の user / options に入れて渡す
		);

		$meta_snapshot = array();
		if ( 'post' === $target['type'] || 'url' === $target['type'] ) {
			$meta_keys = isset( $meta_keys_map[ $action_type ] ) ? $meta_keys_map[ $action_type ] : array();
			foreach ( $meta_keys as $key ) {
				$meta_snapshot[ $key ] = $this->target_get( $target, $key );
			}
		}

		$revision_id = 'post' === $target['type'] ? wp_save_post_revision( $target['id'] ) : 0;

		$entry = array_merge(
			array(
				'action_id'      => $action_id,
				'action_type'    => $action_type,
				'timestamp'      => current_time( 'mysql' ),
				'wp_revision_id' => is_int( $revision_id ) ? $revision_id : 0,
				'target'         => $target,
				'meta'           => $meta_snapshot,
			),
			$extra
		);

		$snapshots = get_option( self::SNAPSHOT_OPTION, array() );
		if ( ! is_array( $snapshots ) ) {
			$snapshots = array();
		}
		unset( $snapshots[ $action_id ] );
		$snapshots[ $action_id ] = $entry;

		if ( count( $snapshots ) > self::SNAPSHOT_LIMIT ) {
			$snapshots = array_slice( $snapshots, -self::SNAPSHOT_LIMIT, self::SNAPSHOT_LIMIT, true );
		}

		update_option( self::SNAPSHOT_OPTION, $snapshots, false );

		return array(
			'wp_revision_id' => $entry['wp_revision_id'],
			'timestamp'      => $entry['timestamp'],
		);
	}

	/**
	 * 著者情報として書き換える値の、いまの状態。
	 *
	 * @param int $user_id
	 * @return array
	 */
	private function capture_user( $user_id ) {
		$user = get_userdata( $user_id );
		$meta = array();
		foreach ( array( 'amplest_job_title', '_amplest_author_info' ) as $key ) {
			$meta[ $key ] = array(
				'exists' => metadata_exists( 'user', $user_id, $key ),
				'value'  => get_user_meta( $user_id, $key, true ),
			);
		}
		return array(
			'id'           => (int) $user_id,
			'display_name' => $user ? $user->display_name : '',
			'description'  => $user ? (string) get_user_meta( $user_id, 'description', true ) : '',
			'meta'         => $meta,
		);
	}

	/**
	 * オプションのいまの状態（存在したか・値）。
	 *
	 * @param string[] $names
	 * @return array
	 */
	private function capture_options( array $names ) {
		$out = array();
		foreach ( $names as $name ) {
			$sentinel     = new stdClass();
			$value        = get_option( $name, $sentinel );
			$out[ $name ] = array(
				'exists' => $value !== $sentinel,
				'value'  => $value !== $sentinel ? $value : null,
			);
		}
		return $out;
	}

	/**
	 * URLからpost_idを取得する。
	 *
	 * @param string $url
	 * @return int|null
	 */
	private function get_post_id_by_url( $url ) {
		$post_id = url_to_postid( $url );
		if ( $post_id ) {
			return $post_id;
		}
		if ( trailingslashit( $url ) === trailingslashit( home_url() ) ) {
			$front_page_id = (int) get_option( 'page_on_front' );
			return $front_page_id > 0 ? $front_page_id : null;
		}
		return null;
	}

	/**
	 * @param array  $target  resolve_target() の結果
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	private function apply_improve_meta( $target, $after_content, $result ) {
		$parsed = $this->parse_meta_input( $after_content );

		// 何も取り出せないものを成功扱いにしない。
		// 以前は HTML を受け取ると else 分岐でタグを剥いだ文字列を description に
		// 丸ごと入れたうえで success を返していたため、生成した title が
		// description に入った状態で「メタ情報を更新しました」と記録されていた。
		if ( empty( $parsed['title'] ) && empty( $parsed['description'] ) ) {
			$result['message'] = __( 'after_content must contain a title or description (JSON {"title","description"} or <title>/<meta name="description">).', 'amplest-autopilot' );
			return $result;
		}

		$updated = array();
		if ( ! empty( $parsed['description'] ) ) {
			$this->target_set( $target, '_amplest_meta_description', sanitize_textarea_field( $parsed['description'] ) );
			$updated[] = 'description';
		}
		if ( ! empty( $parsed['title'] ) ) {
			$this->target_set( $target, '_amplest_meta_title', sanitize_text_field( $parsed['title'] ) );
			$updated[] = 'title';
		}

		$result['success'] = true;
		/* translators: %s: comma-separated list of updated fields (title, description). */
		$result['message'] = sprintf( __( 'Meta information updated (%s).', 'amplest-autopilot' ), implode( ', ', $updated ) );
		return $result;
	}

	/**
	 * title / description を取り出す。
	 *
	 * カタログ（lib/action-types.ts）では JSON を正としているが、承認済みで
	 * 未適用のレコードには HTML 形式が残っているため、両方を受け付ける。
	 * 判別できない平文は description とみなす（1.7.2 以前の挙動を保つ）。
	 *
	 * @param string $after_content
	 * @return array{title:string,description:string}
	 */
	private function parse_meta_input( $after_content ) {
		$out = array(
			'title'       => '',
			'description' => '',
		);

		$decoded = json_decode( $after_content, true );
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['title'] ) && is_string( $decoded['title'] ) ) {
				$out['title'] = trim( $decoded['title'] );
			}
			if ( isset( $decoded['description'] ) && is_string( $decoded['description'] ) ) {
				$out['description'] = trim( $decoded['description'] );
			}
			return $out;
		}

		$has_tag = false;

		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $after_content, $m ) ) {
			$out['title'] = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
			$has_tag      = true;
		}

		// content は属性の順序が前後することがあるので name とは独立に拾う。
		// 閉じ引用符は開き引用符と同じ種類のものに限る（\1）。
		// 「どちらかの引用符」で閉じると、content="John's ..." のように
		// 中に別の引用符を含む説明文が途中で切れ、切れたまま保存されて成功扱いになる
		if ( preg_match( '/<meta[^>]*name=["\']description["\'][^>]*>/is', $after_content, $tag )
			&& preg_match( '/content=(["\'])(.*?)\1/is', $tag[0], $m ) ) {
			$out['description'] = trim( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) );
			$has_tag            = true;
		}

		if ( ! $has_tag ) {
			$plain = trim( $after_content );
			// タグが1つも無く、HTMLらしさも無いものだけ description として受ける
			if ( '' !== $plain && false === strpos( $plain, '<' ) ) {
				$out['description'] = $plain;
			}
		}

		return $out;
	}

	/**
	 * @param array  $target  resolve_target() の結果
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	private function apply_faq_schema( $target, $after_content, $result ) {
		// v1.5.2: 複数 format を許容
		// (a) Plain array: [{"question":"Q","answer":"A"}, ...]
		// (b) FAQPage JSON-LD: <script type="application/ld+json">{...mainEntity[{name, acceptedAnswer:{text}}]}</script>
		// (c) FAQPage JSON-LD without script wrapper
		$faq_items = $this->normalize_faq_input( $after_content );

		// 形は正しいが中身が0件（[] や mainEntity が空）は「作れる質問が無かった」。
		// 形の誤りと区別し、失敗ではなく対応不要として返す。
		if ( is_array( $faq_items ) && empty( $faq_items ) ) {
			$result['message'] = __( 'No FAQ items were proposed for this page, so nothing was changed.', 'amplest-autopilot' );
			$result['reason']  = 'nothing_to_do';
			return $result;
		}

		if ( ! is_array( $faq_items ) || empty( $faq_items ) ) {
			$result['message'] = __( 'after_content must be a JSON array of FAQ items or a FAQPage JSON-LD.', 'amplest-autopilot' );
			return $result;
		}

		$sanitized = array();
		foreach ( $faq_items as $item ) {
			if ( isset( $item['question'] ) && isset( $item['answer'] ) ) {
				$sanitized[] = array(
					'question' => sanitize_text_field( $item['question'] ),
					'answer'   => wp_kses_post( $item['answer'] ),
				);
			}
		}

		if ( empty( $sanitized ) ) {
			$result['message'] = __( 'No valid FAQ items found.', 'amplest-autopilot' );
			return $result;
		}

		$this->target_set( $target, '_amplest_faq', $sanitized );

		$result['success'] = true;
		$result['message'] = sprintf(
			/* translators: %d: number of FAQ items */
			__( 'FAQ schema updated with %d items.', 'amplest-autopilot' ),
			count( $sanitized )
		);
		return $result;
	}

	/**
	 * FAQ 入力を [{question, answer}, ...] 形式に正規化する。
	 *
	 * 受け付けるフォーマット:
	 *   1. Plain array: [{"question":"Q","answer":"A"}, ...]
	 *   2. <script type="application/ld+json">{...FAQPage...}</script> (raw)
	 *   3. FAQPage JSON object (no script wrapper): {"@type":"FAQPage","mainEntity":[...]}
	 *
	 * @param string $raw
	 * @return array|null
	 */
	private function normalize_faq_input( $raw ) {
		$json = $this->strip_jsonld_wrapper( $raw );
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}

		// (0) 空の配列
		if ( array() === $decoded ) {
			return array();
		}

		// (1) Plain array of {question, answer}
		if ( isset( $decoded[0]['question'] ) ) {
			return $decoded;
		}

		// (2/3) FAQPage JSON-LD → extract mainEntity
		if ( isset( $decoded['mainEntity'] ) && is_array( $decoded['mainEntity'] ) ) {
			$items = array();
			foreach ( $decoded['mainEntity'] as $q ) {
				if ( empty( $q['name'] ) || empty( $q['acceptedAnswer']['text'] ) ) {
					continue;
				}
				$items[] = array(
					'question' => $q['name'],
					'answer'   => $q['acceptedAnswer']['text'],
				);
			}
			return $items;
		}

		return null;
	}

	/**
	 * `<script type="application/ld+json">...</script>` ラッパーがあれば取り除く。
	 *
	 * @param string $raw
	 * @return string
	 */
	private function strip_jsonld_wrapper( $raw ) {
		$trimmed = trim( $raw );
		if ( preg_match( '#^<script[^>]*application/ld\+json[^>]*>(.+)</script>\s*$#is', $trimmed, $m ) ) {
			return trim( $m[1] );
		}
		return $trimmed;
	}

	/**
	 * @param int    $post_id
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	/**
	 * Organization スキーマを会社情報オプションへ反映する。
	 *
	 * 生成AIが作った JSON-LD をそのまま <script> として吐き出すと、
	 * すでに設定値から出力している Organization と二重になる。そのため
	 * マークアップではなく amplest_org_* オプションを埋める形で反映する。
	 *
	 * 重要な原則:
	 *   1. 既に値が入っている項目は絶対に上書きしない（サイト運営者が入力した
	 *      正しい会社情報を、推測で生成された値で壊さないため）
	 *   2. 裏の取れない値は捨てる（到達しないロゴURL・不完全な日付など）
	 *
	 * @param string $after_content JSON-LD（<script> ラッパー可）
	 * @param string $action_id
	 * @return array { bool, string }
	 */
	private function apply_organization_schema( $after_content, $action_id ) {
		$json    = $this->strip_jsonld_wrapper( $after_content );
		$decoded = json_decode( $json, true );

		if ( ! is_array( $decoded ) ) {
			return array( false, __( 'after_content must be valid JSON-LD.', 'amplest-autopilot' ), 'invalid_content' );
		}

		if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
			foreach ( $decoded['@graph'] as $node ) {
				if ( isset( $node['@type'] ) && $this->is_organization_type( $node['@type'] ) ) {
					$decoded = $node;
					break;
				}
			}
		}

		if ( ! isset( $decoded['@type'] ) || ! $this->is_organization_type( $decoded['@type'] ) ) {
			return array( false, __( 'JSON-LD @type must be Organization.', 'amplest-autopilot' ), 'invalid_content' );
		}

		$candidates = array();
		$rejected   = array();

		if ( ! empty( $decoded['name'] ) && is_string( $decoded['name'] ) ) {
			$candidates['amplest_org_name'] = sanitize_text_field( $decoded['name'] );
		}

		if ( ! empty( $decoded['description'] ) && is_string( $decoded['description'] ) ) {
			$candidates['amplest_org_description'] = sanitize_textarea_field( $decoded['description'] );
		}

		// ロゴは実際に取得できたものだけ採用する
		$logo = '';
		if ( ! empty( $decoded['logo'] ) ) {
			if ( is_array( $decoded['logo'] ) && ! empty( $decoded['logo']['url'] ) ) {
				$logo = $decoded['logo']['url'];
			} elseif ( is_string( $decoded['logo'] ) ) {
				$logo = $decoded['logo'];
			}
		}
		if ( '' !== $logo ) {
			if ( $this->url_is_reachable( $logo ) ) {
				$candidates['amplest_org_logo'] = esc_url_raw( $logo );
			} else {
				$rejected[] = 'logo(unreachable)';
			}
		}

		// 設立日は YYYY-MM-DD の完全な日付のみ（年だけの推測を弾く）
		if ( ! empty( $decoded['foundingDate'] ) && is_string( $decoded['foundingDate'] ) ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $decoded['foundingDate'] ) ) {
				$candidates['amplest_org_founding_date'] = $decoded['foundingDate'];
			} else {
				$rejected[] = 'foundingDate(incomplete)';
			}
		}

		// 住所は番地まであるものだけ（国＋都道府県だけの推測を弾く）
		if ( ! empty( $decoded['address'] ) && is_array( $decoded['address'] ) ) {
			if ( ! empty( $decoded['address']['streetAddress'] ) ) {
				$addr  = $decoded['address'];
				$parts = array();
				if ( ! empty( $addr['postalCode'] ) ) {
					$parts[] = '〒' . $addr['postalCode'];
				}
				if ( ! empty( $addr['addressRegion'] ) ) {
					$parts[] = $addr['addressRegion'];
				}
				if ( ! empty( $addr['addressLocality'] ) ) {
					$parts[] = $addr['addressLocality'];
				}
				$parts[] = $addr['streetAddress'];
				$candidates['amplest_org_address'] = sanitize_text_field( implode( ' ', $parts ) );
			} else {
				$rejected[] = 'address(no streetAddress)';
			}
		}

		if ( empty( $candidates ) ) {
			return array(
				false,
				sprintf(
					/* translators: %s: rejected field list */
					__( 'No verifiable organization fields to apply. Rejected: %s', 'amplest-autopilot' ),
					$rejected ? implode( ', ', $rejected ) : 'none'
				),
				'no_verifiable_fields',
			);
		}

		$applied = array();
		$skipped = array();

		// 変更前の状態を残す（復元で使う）。1.7.x は amplest_org_snapshot_* に
		// 保存するだけで、戻す側が無かった。
		$this->create_snapshot(
			array( 'type' => 'site' ),
			$action_id,
			'add_organization_schema',
			array( 'options' => $this->capture_options( array_keys( $candidates ) ) )
		);

		foreach ( $candidates as $key => $value ) {
			$current = get_option( $key, '' );
			// 既存の入力値は正とみなし、生成値で上書きしない
			if ( '' !== trim( (string) $current ) ) {
				$skipped[] = $key;
				continue;
			}
			update_option( $key, $value );
			$applied[] = $key;
		}

		if ( empty( $applied ) ) {
			return array(
				false,
				sprintf(
					/* translators: %s: field list */
					__( 'Organization info already set; nothing was overwritten (%s).', 'amplest-autopilot' ),
					implode( ', ', $skipped )
				),
				'already_satisfied',
			);
		}

		$message = sprintf(
			/* translators: 1: applied fields, 2: skipped fields, 3: rejected fields */
			__( 'Organization schema updated. Applied: %1$s / Kept existing: %2$s / Rejected: %3$s', 'amplest-autopilot' ),
			implode( ', ', $applied ),
			$skipped ? implode( ', ', $skipped ) : 'none',
			$rejected ? implode( ', ', $rejected ) : 'none'
		);

		return array( true, $message, 'applied' );
	}

	/**
	 * Organization 系の @type かどうか。
	 *
	 * @param mixed $type
	 * @return bool
	 */
	private function is_organization_type( $type ) {
		$allowed = array( 'Organization', 'Corporation', 'LocalBusiness', 'RealEstateAgent' );
		if ( is_array( $type ) ) {
			foreach ( $type as $t ) {
				if ( in_array( $t, $allowed, true ) ) {
					return true;
				}
			}
			return false;
		}
		return in_array( $type, $allowed, true );
	}

	/**
	 * URL が実際に取得できるか確認する。
	 * 生成AIが作った存在しないロゴURLを設定に書き込まないためのガード。
	 *
	 * @param string $url
	 * @return bool
	 */
	private function url_is_reachable( $url ) {
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}
		$response = wp_remote_head( $url, array( 'timeout' => 8, 'redirection' => 3 ) );
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 400;
	}

	private function apply_structured_data( $target, $after_content, $result ) {
		// v1.5.2: <script type="application/ld+json">...</script> ラッパーがあっても受け付ける
		$json = $this->strip_jsonld_wrapper( $after_content );
		$decoded = json_decode( $json );

		if ( null === $decoded ) {
			$result['message'] = __( 'after_content must be valid JSON-LD (object or wrapped in <script type="application/ld+json">).', 'amplest-autopilot' );
			return $result;
		}

		// 投稿メタは保存時に wp_unslash() される。エスケープ付きの JSON
		// （\u682a... や \" ）をそのまま渡すとバックスラッシュだけが剥がれ、
		// 社名が "u682au5f0f..." という文字列として公開される事故が起きていた
		// （アンフィスのトップページで 2026-09-16 から約6週間）。
		// target_set() が投稿メタのときに wp_slash() で相殺する。
		// JSON_UNESCAPED_UNICODE で日本語のエスケープ自体も減らしておく。
		$this->target_set(
			$target,
			'_amplest_custom_schema',
			wp_json_encode( $decoded, JSON_UNESCAPED_UNICODE )
		);

		$result['success'] = true;
		$result['message'] = __( 'Structured data updated.', 'amplest-autopilot' );
		return $result;
	}

	/**
	 * @param array  $target  resolve_target() の結果
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	private function apply_improve_alt( $target, $after_content, $result ) {
		$decoded = json_decode( $after_content, true );

		// {"overrides":[]} は「直すべき画像が無かった」。形の誤りと区別し、
		// 失敗ではなく対応不要として返す（2026-12-01、本番で failed になっていた）。
		if ( is_array( $decoded ) && isset( $decoded['overrides'] ) && array() === $decoded['overrides'] ) {
			$result['message'] = __( 'No images needed a new alt text, so nothing was changed.', 'amplest-autopilot' );
			$result['reason']  = 'nothing_to_do';
			return $result;
		}

		if ( ! is_array( $decoded ) || empty( $decoded['overrides'] ) || ! is_array( $decoded['overrides'] ) ) {
			$result['message'] = __( 'after_content must be a JSON object with an overrides array.', 'amplest-autopilot' );
			return $result;
		}

		$sanitized = array();
		foreach ( $decoded['overrides'] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['alt'] ) ) {
				continue;
			}
			$alt = sanitize_text_field( $entry['alt'] );
			if ( ! empty( $entry['attachment_id'] ) ) {
				$sanitized[] = array( 'attachment_id' => absint( $entry['attachment_id'] ), 'alt' => $alt );
			} elseif ( ! empty( $entry['image_url'] ) ) {
				$sanitized[] = array( 'image_url' => esc_url_raw( $entry['image_url'] ), 'alt' => $alt );
			}
		}

		if ( empty( $sanitized ) ) {
			$result['message'] = __( 'No valid alt override entries found.', 'amplest-autopilot' );
			return $result;
		}

		$this->target_set( $target, '_amplest_alt_overrides', $sanitized );

		$result['success'] = true;
		$result['message'] = sprintf(
			/* translators: %d: number of alt overrides */
			__( 'Image alt overrides updated (%d entries).', 'amplest-autopilot' ),
			count( $sanitized )
		);
		return $result;
	}

	/**
	 * @param int    $post_id
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	private function apply_add_breadcrumb( $post_id, $after_content, $result ) {
		$enabled = true;
		if ( ! empty( $after_content ) ) {
			$decoded = json_decode( $after_content, true );
			if ( is_array( $decoded ) && isset( $decoded['enabled'] ) ) {
				$enabled = (bool) $decoded['enabled'];
			}
		}

		update_post_meta( $post_id, '_amplest_breadcrumb_enabled', $enabled ? 1 : 0 );

		$result['success'] = true;
		$result['message'] = $enabled
			? __( 'Breadcrumb display enabled for this post.', 'amplest-autopilot' )
			: __( 'Breadcrumb display disabled for this post.', 'amplest-autopilot' );
		return $result;
	}

	/**
	 * @param int    $post_id
	 * @param string $description
	 */
	private function sync_description_to_seo_plugin( $post_id, $description ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $description );
		}
		if ( class_exists( 'RankMath', false ) || defined( 'RANK_MATH_VERSION' ) ) {
			update_post_meta( $post_id, 'rank_math_description', $description );
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			update_post_meta( $post_id, '_aioseo_description', $description );
		}
	}

	// ─── 新アクション: add_author_info ───────────────────────────────────

	/**
	 * 著者情報を更新する。
	 *
	 * after_content フォーマット（JSON）:
	 *   {"author_name":"田中 太郎","bio":"○○の専門家...","job_title":"Webコンサルタント"}
	 *
	 * 設計: SEOプラグインに関わらず WordPress ユーザーメタを更新する。
	 *   - display_name: wp_update_user() で更新
	 *   - bio (description): update_user_meta() で更新
	 *   - _amplest_author_info: カスタムメタに保存（JSON-LD生成に使用）
	 *   SEOプラグインが著者スキーマを管理している場合も、Amplestのデータを
	 *   _amplest_author_info に保存して class-structured-data.php で出力する。
	 *
	 * @param int    $author_id  WordPressユーザーID
	 * @param string $after_content  JSON文字列
	 * @param array  $result
	 * @return array
	 */
	private function apply_add_author_info( $author_id, $after_content, $result ) {
		$decoded = json_decode( $after_content, true );
		if ( ! is_array( $decoded ) ) {
			$result['message'] = __( 'after_content must be a JSON object.', 'amplest-autopilot' );
			return $result;
		}

		$author_name = isset( $decoded['author_name'] ) ? sanitize_text_field( $decoded['author_name'] ) : '';
		$bio         = isset( $decoded['bio'] )         ? sanitize_textarea_field( $decoded['bio'] )       : '';
		$job_title   = isset( $decoded['job_title'] )   ? sanitize_text_field( $decoded['job_title'] )     : '';

		// 3項目とも空なら何も書かない。以前は空のまま成功と報告し、
		// _amplest_author_info を空で上書きしていた。
		if ( '' === $author_name && '' === $bio && '' === $job_title ) {
			$result['message'] = __( 'No author details were proposed, so nothing was changed.', 'amplest-autopilot' );
			$result['reason']  = 'nothing_to_do';
			return $result;
		}

		// WordPress ユーザーメタを更新
		$user_data = array( 'ID' => $author_id );
		if ( $author_name ) {
			$user_data['display_name'] = $author_name;
		}
		if ( $bio ) {
			$user_data['description'] = $bio;
		}

		$update_result = wp_update_user( $user_data );
		if ( is_wp_error( $update_result ) ) {
			$result['message'] = $update_result->get_error_message();
			return $result;
		}

		if ( $job_title ) {
			update_user_meta( $author_id, 'amplest_job_title', $job_title );
		}

		// Amplest専用メタに保存（JSON-LD出力用）
		update_user_meta( $author_id, '_amplest_author_info', array(
			'author_name' => $author_name,
			'bio'         => $bio,
			'job_title'   => $job_title,
		) );

		$result['success'] = true;
		$result['message'] = __( 'Author information updated.', 'amplest-autopilot' );
		return $result;
	}

	// ─── 新アクション: add_citations ────────────────────────────────────

	/**
	 * 参考文献・引用を投稿メタに保存し、Article JSON-LDのcitationフィールドに追記する。
	 *
	 * after_content フォーマット（JSON配列）:
	 *   [{"text":"参照テキスト","url":"https://...","title":"文献タイトル"}]
	 *
	 * 保存先: _amplest_citations（既存データはマージせず上書き）
	 * レンダリング: class-structured-data.php がこのメタを読んでArticle JSON-LDのcitationに追記。
	 *
	 * @param int    $post_id
	 * @param string $after_content
	 * @param array  $result
	 * @return array
	 */
	private function apply_add_citations( $post_id, $after_content, $result ) {
		$decoded = json_decode( $after_content, true );

		// 単一オブジェクトの場合も配列化して受け入れる
		if ( is_array( $decoded ) && isset( $decoded['url'] ) ) {
			$decoded = array( $decoded );
		}

		if ( array() === $decoded ) {
			$result['message'] = __( 'No citations were proposed for this page, so nothing was changed.', 'amplest-autopilot' );
			$result['reason']  = 'nothing_to_do';
			return $result;
		}

		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			$result['message'] = __( 'after_content must be a JSON array of citation objects.', 'amplest-autopilot' );
			return $result;
		}

		$sanitized = array();
		foreach ( $decoded as $item ) {
			if ( empty( $item['url'] ) ) {
				continue;
			}
			$sanitized[] = array(
				'text'  => isset( $item['text'] )  ? sanitize_text_field( $item['text'] )  : '',
				'url'   => esc_url_raw( $item['url'] ),
				'title' => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '',
			);
		}

		if ( empty( $sanitized ) ) {
			$result['message'] = __( 'No valid citation items found.', 'amplest-autopilot' );
			return $result;
		}

		update_post_meta( $post_id, '_amplest_citations', $sanitized );

		$result['success'] = true;
		$result['message'] = sprintf(
			/* translators: %d: number of citations */
			__( 'Citations updated with %d items.', 'amplest-autopilot' ),
			count( $sanitized )
		);
		return $result;
	}

	// ─── 新アクション: fix_sitemap ──────────────────────────────────────

	/**
	 * サイトマップの有効化・設定を行う。
	 *
	 * after_content フォーマット（JSON）:
	 *   {"enable_sitemap": true, "lastmod_enabled": true, "exclude_post_types": []}
	 *
	 * 設計（SEOプラグイン優先）:
	 *   Yoast SEO   → wp_options: wpseo → xml_sitemap_index を有効化
	 *   Rank Math   → wp_options: rank-math-options-sitemap を更新
	 *   AIOSEO      → aioseo()->options->sitemap->general->enable を更新
	 *   なし        → WordPress 5.5+ 標準 wp_sitemaps API を有効化
	 *
	 * @param string $after_content  JSON文字列
	 * @return array { bool, string }
	 */
	private function apply_fix_sitemap( $after_content, $action_id = '' ) {
		$decoded = json_decode( $after_content, true );
		if ( ! is_array( $decoded ) ) {
			// after_contentが空や不正でも、デフォルトでサイトマップ有効化を試みる
			$decoded = array( 'enable_sitemap' => true, 'lastmod_enabled' => true );
		}

		$enable_sitemap  = ! empty( $decoded['enable_sitemap'] );
		$seo_plugin      = class_exists( 'Amplest_Structured_Data' )
			? Amplest_Structured_Data::detect_seo_plugin()
			: '';

		// 書き換える設定の変更前の状態を残す。1.7.x はスナップショットが空のまま
		// 作られ、復元が「戻しました」と返して何も戻していなかった。
		if ( '' !== $action_id ) {
			$options = array();
			if ( 'yoast' === $seo_plugin ) {
				$options = $this->capture_options( array( 'wpseo' ) );
			} elseif ( 'rank_math' === $seo_plugin ) {
				$options = $this->capture_options( array( 'rank-math-options-sitemap' ) );
			} elseif ( 'aioseo' === $seo_plugin ) {
				if ( function_exists( 'aioseo' ) && isset( aioseo()->options->sitemap->general ) ) {
					$options['aioseo:sitemap.general.enable'] = array(
						'exists' => true,
						'value'  => (bool) aioseo()->options->sitemap->general->enable,
					);
				}
			} else {
				$options = $this->capture_options( array( '_amplest_sitemap_enabled' ) );
			}
			$this->create_snapshot( array( 'type' => 'site' ), $action_id, 'fix_sitemap', array( 'options' => $options ) );
		}

		switch ( $seo_plugin ) {
			case 'yoast':
				// Yoast SEO: wpseo オプションの xml_sitemap_index を有効化
				$wpseo = get_option( 'wpseo', array() );
				if ( $enable_sitemap ) {
					$wpseo['enable_xml_sitemap'] = true;
				}
				update_option( 'wpseo', $wpseo );
				// サイトマップキャッシュをフラッシュ
				if ( function_exists( 'wpseo_invalidate_sitemap_cache' ) ) {
					wpseo_invalidate_sitemap_cache();
				} elseif ( class_exists( 'WPSEO_Sitemaps_Cache' ) ) {
					WPSEO_Sitemaps_Cache::clear();
				}
				return array( true, 'Yoast SEO sitemap enabled.' );

			case 'rank_math':
				// Rank Math: sitemap オプションを更新
				$rm_opts = get_option( 'rank-math-options-sitemap', array() );
				if ( $enable_sitemap ) {
					$rm_opts['items_per_page'] = isset( $rm_opts['items_per_page'] ) ? $rm_opts['items_per_page'] : 200;
				}
				update_option( 'rank-math-options-sitemap', $rm_opts );
				// Rank Math キャッシュクリア
				if ( class_exists( 'RankMath\Sitemap\Cache' ) ) {
					\RankMath\Sitemap\Cache::invalidate_storage();
				}
				return array( true, 'Rank Math sitemap settings updated.' );

			case 'aioseo':
				// AIOSEO: sitemap 有効化
				if ( function_exists( 'aioseo' ) && isset( aioseo()->options->sitemap->general ) ) {
					aioseo()->options->sitemap->general->enable = $enable_sitemap;
					aioseo()->options->save();
					return array( true, 'AIOSEO sitemap enabled.' );
				}
				return array( false, 'AIOSEO options not accessible.' );

			default:
				// SEOプラグインなし: WordPress 5.5+ 標準 wp_sitemaps API
				// デフォルトで有効のため、基本的に操作不要。
				// wp_sitemaps が無効化されている場合（DISABLE_WP_CRON等）は
				// _amplest_sitemap_enabled オプションでカスタム設定を記録。
				if ( function_exists( 'wp_sitemaps_get_server' ) ) {
					// WordPress コア sitemap は有効（デフォルト）
					update_option( '_amplest_sitemap_enabled', $enable_sitemap ? 1 : 0, false );
					return array( true, 'WordPress core sitemap confirmed active.' );
				}
				return array( false, 'No sitemap solution detected. Please install an SEO plugin.' );
		}
	}
}
