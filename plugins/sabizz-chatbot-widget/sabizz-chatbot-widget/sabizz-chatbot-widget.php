<?php
/**
 * Plugin Name:       Sabizz Chatbot Widget
 * Plugin URI:        https://sabizz.link/
 * Description:       Official connector plugin to embed the Sabizz Link AI chatbot widget into your WordPress site. Requires a paid Sabizz Link plan.
 * Version:           1.2.2
 * Author:            株式会社サビッズ (Sabizz CO.,LTD.)
 * Author URI:        https://sabizz.jp/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       sabizz-chatbot-widget
 * Requires at least: 5.8
 * Requires PHP:      8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabizz_Chatbot_Widget {

	const OPTION_NAME = 'sabizz_chatbot_options';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_widget_script' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_action_links' ) );
		
		// 接続テスト用 Ajax エンドポイント
		add_action( 'wp_ajax_sabizz_test_connection', array( $this, 'ajax_test_connection' ) );
	}

	/**
	 * 【セキュリティ防御1】URLがサビッズ公式ドメイン（*.sabizz.link / sabizz.link）かつHTTPSか厳格検証
	 */
	public static function is_valid_sabizz_url( $url ) {
		if ( empty( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		// 1. HTTPSプロトコルのみ許可
		if ( strpos( $url, 'https://' ) !== 0 ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['host'] ) ) {
			return false;
		}

		$host = strtolower( $parsed['host'] );

		// 2. SSRF防止：localhost、プライベートIP、IP直打ちを完全遮断
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		// 3. ドメインホワイトリスト：sabizz.link または *.sabizz.link、sabizz.jp または *.sabizz.jp のみ許可
		if ( $host === 'sabizz.link' || preg_match( '/\.[a-z0-9-]+\.sabizz\.link$/', '.' . $host ) ||
		     $host === 'sabizz.jp'   || preg_match( '/\.[a-z0-9-]+\.sabizz\.jp$/', '.' . $host ) ) {
			return true;
		}

		return false;
	}

	/**
	 * 【セキュリティ防御2】Bot IDの厳格形式チェック（半角英数字・ハイフン・アンダースコアのみ）
	 */
	public static function is_valid_bot_id( $bot_id ) {
		return (bool) preg_match( '/^[a-zA-Z0-9_-]{16,128}$/', $bot_id );
	}

	public function add_admin_menu() {
		add_options_page(
			'サビッズ チャットボット設定',
			'サビッズ チャットボット',
			'manage_options',
			'sabizz-chatbot-widget',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'sabizz_chatbot_group',
			self::OPTION_NAME,
			array( $this, 'sanitize_options' )
		);
	}

	public function sanitize_options( $input ) {
		$old_options = get_option( self::OPTION_NAME, array() );
		$sanitized   = array();
		
		$sanitized['enabled']        = ! empty( $input['enabled'] ) ? 1 : 0;
		$endpoint_url                = isset( $input['endpoint_url'] ) ? esc_url_raw( trim( $input['endpoint_url'] ) ) : '';
		$bot_id                      = isset( $input['bot_id'] ) ? sanitize_text_field( trim( $input['bot_id'] ) ) : '';
		$sanitized['display_scope']  = isset( $input['display_scope'] ) && in_array( $input['display_scope'], array( 'all', 'front_only' ), true )
			? $input['display_scope'] : 'all';
		$sanitized['hide_for_admin'] = ! empty( $input['hide_for_admin'] ) ? 1 : 0;

		// セキュリティ検証
		if ( ! empty( $endpoint_url ) && self::is_valid_sabizz_url( $endpoint_url ) ) {
			$sanitized['endpoint_url'] = $endpoint_url;
		} else {
			$sanitized['endpoint_url'] = $old_options['endpoint_url'] ?? '';
			add_settings_error( self::OPTION_NAME, 'invalid_url', '【セキュリティ警告】サビッズ公式ドメイン（*.sabizz.link）以外のURLは登録できません。' );
		}

		if ( ! empty( $bot_id ) && self::is_valid_bot_id( $bot_id ) ) {
			$sanitized['bot_id'] = $bot_id;
		} else {
			$sanitized['bot_id'] = $old_options['bot_id'] ?? '';
			if ( ! empty( $bot_id ) ) {
				add_settings_error( self::OPTION_NAME, 'invalid_bot_id', '【入力エラー】Bot IDの形式が不正です（半角英数字のみ有効）。' );
			}
		}

		// 値が変わった場合は再検証フラグをリセット
		if ( ($old_options['endpoint_url'] ?? '') !== $sanitized['endpoint_url'] || ($old_options['bot_id'] ?? '') !== $sanitized['bot_id'] ) {
			$sanitized['is_verified'] = ! empty( $input['is_verified'] ) ? 1 : 0;
		} else {
			$sanitized['is_verified'] = $old_options['is_verified'] ?? 0;
		}

		return $sanitized;
	}

	public function add_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=sabizz-chatbot-widget' ) ) . '">設定</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * 接続テストのAjax処理（堅牢なセキュリティ防御付き）
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'sabizz_test_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '権限がありません。' ) );
		}

		// 【セキュリティ防御3】レートリミット（連打DoS防止: 3秒に1回）
		$rate_limit_key = 'sabizz_rate_limit_' . get_current_user_id();
		if ( get_transient( $rate_limit_key ) ) {
			wp_send_json_error( array( 'message' => 'リクエストが多すぎます。数秒置いてから再試行してください。' ) );
		}
		set_transient( $rate_limit_key, 1, 3 );

		$endpoint_url = isset( $_POST['endpoint_url'] ) ? esc_url_raw( wp_unslash( $_POST['endpoint_url'] ) ) : '';
		$bot_id       = isset( $_POST['bot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['bot_id'] ) ) : '';

		// 厳格なホワイトリスト検証
		if ( ! self::is_valid_sabizz_url( $endpoint_url ) ) {
			wp_send_json_error( array( 'message' => '【セキュリティ遮断】無効なURLです。サビッズ公式ドメイン（*.sabizz.link）のHTTPS URLのみ接続可能です。' ) );
		}

		// Bot ID形式検証
		if ( ! self::is_valid_bot_id( $bot_id ) ) {
			wp_send_json_error( array( 'message' => '【形式エラー】Bot IDの形式が正しくありません。半角英数字で入力してください。' ) );
		}

		// 安全にHTTP通信テスト（SSRF防止・安全なタイムアウト）
		// 1. スクリプトファイルの疎通確認
		$response_script = wp_remote_get( $endpoint_url, array(
			'timeout'     => 8,
			'sslverify'   => true,
		) );

		if ( is_wp_error( $response_script ) ) {
			wp_send_json_error( array( 'message' => '通信エラー（スクリプト取得失敗）: ' . $response_script->get_error_message() ) );
		}

		$status_code_script = wp_remote_retrieve_response_code( $response_script );
		if ( $status_code_script < 200 || $status_code_script >= 300 ) {
			wp_send_json_error( array(
				'message' => 'HTTPエラー (' . $status_code_script . '): 指定されたエンドポイントURL（' . esc_html( $endpoint_url ) . '）からスクリプトを取得できませんでした。'
			) );
		}

		// 2. Bot IDおよび所属テナントの厳格な検証（改ざん防止）
		$parsed_url = wp_parse_url( $endpoint_url );
		$origin = ( isset( $parsed_url['scheme'] ) ? $parsed_url['scheme'] : 'https' ) . '://' . ( isset( $parsed_url['host'] ) ? $parsed_url['host'] : '' );
		$bot_verify_url = $origin . '/chat_bot/' . rawurlencode( $bot_id );

		$response_bot = wp_remote_get( $bot_verify_url, array(
			'timeout'   => 8,
			'sslverify' => true,
			'headers'   => array(
				'Accept' => 'application/json',
			),
		) );

		if ( is_wp_error( $response_bot ) ) {
			wp_send_json_error( array( 'message' => '通信エラー（Bot検証失敗）: ' . $response_bot->get_error_message() ) );
		}

		$status_code_bot = (int) wp_remote_retrieve_response_code( $response_bot );
		$body_raw        = wp_remote_retrieve_body( $response_bot );
		$body_json       = json_decode( $body_raw, true );

		if ( $status_code_bot === 404 || ( is_array( $body_json ) && isset( $body_json['ok'] ) && ! $body_json['ok'] ) ) {
			wp_send_json_error( array(
				'message' => '【認証エラー (404)】指定されたBot ID（' . esc_html( $bot_id ) . '）はこのテナント（' . esc_html( $parsed_url['host'] ?? '' ) . '）に存在しないか、別のアカウントのBotです。エンドポイントURLとBot IDが正しく一致しているか確認してください。'
			) );
		}

		if ( $status_code_bot !== 200 || ! is_array( $body_json ) || empty( $body_json['ok'] ) ) {
			wp_send_json_error( array(
				'message' => 'HTTPエラー (' . $status_code_bot . '): Bot検証エンドポイントから正常な認証応答（JSON）が得られませんでした。エンドポイントURLが正しいか確認してください。'
			) );
		}

		// 検証成功: オプションを更新して「接続完了」フラグを付与
		$options = get_option( self::OPTION_NAME, array() );
		$options['endpoint_url'] = $endpoint_url;
		$options['bot_id']       = $bot_id;
		$options['is_verified']  = 1;
		update_option( self::OPTION_NAME, $options );

		wp_send_json_success( array(
			'message' => '✅ 認証成功！サビッズ公式テナント（' . esc_html( $parsed_url['host'] ?? '' ) . '）およびBot IDの正常な連携が確認されました。',
		) );
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = get_option( self::OPTION_NAME, array(
			'enabled'        => 1,
			'endpoint_url'   => '',
			'bot_id'         => '',
			'display_scope'  => 'all',
			'hide_for_admin' => 0,
			'is_verified'    => 0,
		) );

		$is_verified = ! empty( $options['is_verified'] );
		?>
		<div class="wrap">
			<h1>💬 サビッズ チャットボットウィジェット設定</h1>
			
			<div class="notice notice-info" style="margin-top: 15px; padding: 12px 16px; border-left-color: #2563eb;">
				<p style="margin: 0; font-size: 14px; font-weight: bold; color: #1e3a8a;">
					ℹ️ 本プラグインは「Sabizz Link」のユーザー限定のサービスになります。
				</p>
				<p style="margin: 4px 0 0; color: #475569; font-size: 13px;">
					サビッズAIチャットボットをWordPressサイトにワンタッチで埋め込み・管理できる公式プラグインです。
				</p>
			</div>

			<!-- 接続ステータスバッジ -->
			<div id="sabizz-status-card" style="margin: 20px 0; padding: 16px; border-radius: 8px; background: <?php echo $is_verified ? '#f0fdf4' : '#fffbeb'; ?>; border: 1px solid <?php echo $is_verified ? '#bbf7d0' : '#fde68a'; ?>;">
				<div style="display: flex; align-items: center; justify-content: space-between;">
					<div>
						<strong style="font-size: 14px; color: <?php echo $is_verified ? '#166534' : '#92400e'; ?>;">
							接続ステータス: 
							<span id="sabizz-status-badge"><?php echo $is_verified ? '🟢 接続完了（認証OK・安全稼働中）' : '🟡 未接続・未検証（テストを実行してください）'; ?></span>
						</strong>
						<p id="sabizz-status-desc" style="margin: 4px 0 0; font-size: 12px; color: #64748b;">
							<?php echo $is_verified ? 'サビッズ公式エンドポイントとの通信が安全に確認されています。' : 'URLとBot IDを入力し、「接続テスト」で認証されるとサイトに反映されます。'; ?>
						</p>
					</div>
					<div>
						<button type="button" id="sabizz-test-btn" class="button button-secondary" style="font-weight: bold;">
							🔌 接続テストを実行
						</button>
					</div>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'sabizz_chatbot_group' ); ?>
				<input type="hidden" id="sabizz_is_verified" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[is_verified]" value="<?php echo esc_attr( $is_verified ? 1 : 0 ); ?>" />
				
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">有効化ステータス</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( 1, $options['enabled'] ?? 0 ); ?> />
								チャットボットを表示する
							</label>
							<p class="description">※ 接続テストで認証成功している場合のみ安全に出力されます。</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sabizz_endpoint_url">エンドポイントURL <span style="color:red;">*</span></label></th>
						<td>
							<input type="url" id="sabizz_endpoint_url" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[endpoint_url]" value="<?php echo esc_attr( $options['endpoint_url'] ?? '' ); ?>" class="regular-text" placeholder="" style="width: 100%; max-width: 550px;" required />
							<p class="description">
								Sabizz Linkで支給されたURLを入力してください。
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sabizz_bot_id">Bot ID (data-bot-id) <span style="color:red;">*</span></label></th>
						<td>
							<input type="text" id="sabizz_bot_id" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[bot_id]" value="<?php echo esc_attr( $options['bot_id'] ?? '' ); ?>" class="regular-text" placeholder="例: b05e69e2f8e7303b35d4bbc5afd322a4d29a13184f1a2881ea9138e859a27859" style="width: 100%; max-width: 550px;" required />
							<p class="description">
								「<a href="https://sabizz.link/" target="_blank" rel="noopener noreferrer">Sabizz Link</a>」ユーザーマイページで発行された <strong>Bot ID（英数字）</strong> を入力してください。
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">表示対象ページ</th>
						<td>
							<fieldset>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[display_scope]" value="all" <?php checked( 'all', $options['display_scope'] ?? 'all' ); ?> />
									すべてのページに表示
								</label><br>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[display_scope]" value="front_only" <?php checked( 'front_only', $options['display_scope'] ?? 'all' ); ?> />
									トップページ（フロントページ）のみ表示
								</label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row">管理者表示</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[hide_for_admin]" value="1" <?php checked( 1, $options['hide_for_admin'] ?? 0 ); ?> />
								ログイン中の管理者ユーザーにはチャットボットを非表示にする
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button( '設定を保存' ); ?>
			</form>
		</div>

		<?php
	}

	/**
	 * 管理画面用スクリプトの正規エンキュー（WordPress.org ガイドライン完全準拠）
	 */
	public function enqueue_admin_scripts( $hook ) {
		// プラグイン設定画面（options-general.php?page=sabizz-chatbot-widget）のみで読み込み
		if ( 'settings_page_sabizz-chatbot-widget' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'sabizz-chatbot-admin-script',
			plugins_url( 'assets/js/admin.js', __FILE__ ),
			array(),
			'1.2.2',
			true
		);

		wp_localize_script(
			'sabizz-chatbot-admin-script',
			'sabizzChatbotAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sabizz_test_nonce' ),
			)
		);
	}

	/**
	 * 【セキュリティ防御4】フロントエンド出力時の二重安全チェック（wp_enqueue_script準拠）
	 */
	public function enqueue_widget_script() {
		if ( is_admin() ) {
			return;
		}

		$options = get_option( self::OPTION_NAME, array() );

		// 1. 有効フラグ ＆ 認証済みフラグチェック
		if ( empty( $options['enabled'] ) || empty( $options['is_verified'] ) ) {
			return;
		}

		// 2. URL と Bot ID のバリデーション（改ざん防止）
		$endpoint_url = trim( $options['endpoint_url'] ?? '' );
		$bot_id       = trim( $options['bot_id'] ?? '' );

		if ( ! self::is_valid_sabizz_url( $endpoint_url ) || ! self::is_valid_bot_id( $bot_id ) ) {
			return; // 不正な値は絶対に出力しない
		}

		// 3. 管理者非表示設定の判定
		if ( ! empty( $options['hide_for_admin'] ) && current_user_can( 'manage_options' ) ) {
			return;
		}

		// 4. 表示対象ページの判定
		$scope = $options['display_scope'] ?? 'all';
		if ( 'front_only' === $scope && ! is_front_page() && ! is_home() ) {
			return;
		}

		// wp_enqueue_script で安全に登録（WordPress 6.3+ strategy => defer 準拠）
		wp_enqueue_script(
			'sabizz-chatbot-widget-script',
			esc_url( $endpoint_url ),
			array(),
			'1.2.2',
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);

		// data-bot-id 属性の安全な付与
		add_filter( 'script_loader_tag', function( $tag, $handle ) use ( $bot_id ) {
			if ( 'sabizz-chatbot-widget-script' === $handle && false === strpos( $tag, 'data-bot-id' ) ) {
				return str_replace( ' src=', ' data-bot-id="' . esc_attr( $bot_id ) . '" src=', $tag );
			}
			return $tag;
		}, 10, 2 );
	}
}

new Sabizz_Chatbot_Widget();
