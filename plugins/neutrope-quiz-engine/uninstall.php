<?php
/**
 * Uninstall handler — Neutrope Quiz Engine (Phase N0)
 *
 * 方針（重要）:
 * - 本番データは絶対に消さない。CPT (ntqengine_question / ntqengine_quiz_set)、
 *   タクソノミー (ntqengine_*)、post meta (ql_* / ql_set_*)、問題・テストセットは保持する。
 * - ここで掃除するのは「再生成可能な作業データ」のみ:
 *     1. CSV インポート用 transient（prefix: ntqengine_csv_token_）
 *     2. wp-content/uploads/ntqengine-imports/ 作業ディレクトリ
 *
 * 上記 prefix / ディレクトリ名は class-skl-quiz-csv-importer.php の
 * TOKEN_TRANSIENT_PREFIX / IMPORT_DIR_NAME 定数と一致させること。
 *
 * @package Neutrope_Quiz_Engine
 */

// WordPress からの正規アンインストール経由でのみ実行を許可。
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * CSV インポート用 transient（ntqengine_csv_token_*）を削除する。
 *
 * set_transient() で保存された通常 transient のため、options テーブルの
 * _transient_ / _transient_timeout_ 行を直接削除する（外部オブジェクト
 * キャッシュ利用時の取りこぼしを避けるため delete_transient() も併用）。
 */
function neutrope_quiz_engine_delete_csv_transients() {
	global $wpdb;

	$prefix = 'ntqengine_csv_token_';
	$like   = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
	$like_t = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';

	// 対象 transient 名を収集してから個別に delete_transient() も呼ぶ。
	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like,
			$like_t
		)
	);

	if ( ! empty( $option_names ) ) {
		foreach ( $option_names as $option_name ) {
			if ( 0 === strpos( $option_name, '_transient_timeout_' ) ) {
				$key = substr( $option_name, strlen( '_transient_timeout_' ) );
			} else {
				$key = substr( $option_name, strlen( '_transient_' ) );
			}
			if ( '' !== $key ) {
				delete_transient( $key );
			}
		}
	}

	// 取りこぼし対策として options 行も直接削除。
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like,
			$like_t
		)
	);
}

/**
 * wp-content/uploads/ntqengine-imports/ 作業ディレクトリを再帰削除する。
 *
 * uploads ベース配下にあることを realpath で確認してから削除する
 * （パストラバーサル防止）。CPT / meta には一切触れない。
 */
function neutrope_quiz_engine_delete_import_dir() {
	$dir_name = 'ntqengine-imports';

	$uploads = wp_upload_dir();
	if ( empty( $uploads['basedir'] ) ) {
		return;
	}

	$base   = wp_normalize_path( trailingslashit( $uploads['basedir'] ) );
	$target = wp_normalize_path( $base . $dir_name );

	if ( ! is_dir( $target ) ) {
		return;
	}

	// 念のため uploads basedir 配下であることを確認。
	$real_base   = realpath( $uploads['basedir'] );
	$real_target = realpath( $target );
	if ( false === $real_base || false === $real_target ) {
		return;
	}
	$real_base   = wp_normalize_path( $real_base );
	$real_target = wp_normalize_path( $real_target );
	if ( 0 !== strpos( $real_target, trailingslashit( $real_base ) ) ) {
		return;
	}

	// WP_Filesystem で作業ディレクトリごと再帰削除する。
	// 直接の rmdir() 等は使わず WordPress のファイルシステム抽象に委ねる。
	// CPT (ntqengine_question / ntqengine_quiz_set) / タクソノミー / post meta には一切触れない。
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();

	global $wp_filesystem;
	if ( $wp_filesystem && method_exists( $wp_filesystem, 'delete' ) ) {
		$wp_filesystem->delete( $real_target, true );
	}
}

/**
 * アンインストール本体。
 *
 * マルチサイト / 単一サイトを問わず、各サイトの「再生成可能な作業データ」
 * （CSV import transient + 作業ディレクトリ）のみを掃除する。CPT / タクソノミー /
 * post meta には一切触れない（データ保持方針は不変）。
 *
 * 処理をプレフィックス付き関数内へ収めることで、$site_ids / $site_id を
 * ローカルスコープに閉じ込め、グローバル変数を増やさない。
 */
function neutrope_quiz_engine_uninstall() {
	if ( is_multisite() ) {
		// マルチサイト: 各サブサイトの transient / uploads を順に掃除。
		$site_ids = get_sites( array( 'fields' => 'ids' ) );
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			neutrope_quiz_engine_delete_csv_transients();
			neutrope_quiz_engine_delete_import_dir();
			restore_current_blog();
		}
	} else {
		neutrope_quiz_engine_delete_csv_transients();
		neutrope_quiz_engine_delete_import_dir();
	}
}

neutrope_quiz_engine_uninstall();
