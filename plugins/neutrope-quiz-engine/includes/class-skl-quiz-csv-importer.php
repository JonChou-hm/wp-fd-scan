<?php
/**
 * CSV インポート機能
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

use WP_Error;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class CsvImporter
 *
 * Phase 3.2.1: 管理画面 + CSV パース + バリデーション + ドライラン表示（DB 不変）
 * Phase 3.2.2: 本実行（新規作成のみ）+ term 自動作成 + 一時ファイル token 管理
 * Phase 3.2.3: upsert 更新（既存 external_id を更新）+ 空欄カラム保持/上書きポリシー
 * Phase 3.3:   問題バンク（ntqengine_bank タクソノミー）対応。CSV に
 *              question_bank / question_bank_label の任意カラム追加（既存 CSV と互換）
 *
 * 設計:
 * - ntqengine_question CPT のサブメニューに「CSVインポート」を追加
 * - CSV をアップロード → パース → バリデーション → ドライラン結果表示
 * - エラー 0 件のときのみ「本実行する」ボタンを有効化
 * - 本実行で:
 *     - wp_insert_post で ntqengine_question 新規作成（create）
 *     - wp_update_post で既存 ntqengine_question を更新（update、Phase 3.2.3）
 *     - update_post_meta で ql_choices / ql_correct / ql_explanation / ql_difficulty / ql_external_id
 *     - wp_set_object_terms で ntqengine_cert / ntqengine_field
 *     - wp_insert_term で不足 term を自動作成（auto_create_terms ON 時のみ）
 * - **upsert 制御**: フォームの「既存 external_id を更新する」チェックボックス
 *     - OFF (デフォルト): 既存 external_id 行は skip（Phase 3.2.2 互換）
 *     - ON: 既存 external_id 行を update
 * - **空欄カラムポリシー**:
 *     - overwrite_empty OFF (デフォルト): CSV 空欄カラムは既存値を保持
 *     - overwrite_empty ON: CSV 空欄でも既存値を空欄で上書き
 *     - 必須カラム（external_id / certification / question_body / choice_1 / choice_2 / correct_choice）
 *       は空欄ならエラー扱い、policy 無関係
 *     - field 空欄上書きは安全のため行わない（既存 term を保持）
 * - エラー行はスキップして他行は処理続行
 *
 * 対応 CSV カラム（順序自由、BOM 付き UTF-8 対応）:
 *   external_id (必須), certification (必須), field, field_label,
 *   difficulty, title, question_body (必須),
 *   choice_1 (必須), choice_2 (必須), choice_3, choice_4,
 *   choice_1_image_url, choice_1_image_alt ... choice_4_image_url, choice_4_image_alt,
 *   choice_1_image_credit, choice_1_image_credit_url ... choice_4_image_credit_url,
 *   question_image_id, explanation_image_id, choice_1_image_id ... choice_4_image_id,
 *   question_image_credit, question_image_credit_url,
 *   explanation_image_credit, explanation_image_credit_url,
 *   correct_choice (必須, 1-indexed), explanation, status,
 *   question_image_url, question_image_alt,
 *   explanation_image_url, explanation_image_alt,
 *   question_bank (任意, Phase 3.3), question_bank_label (任意, Phase 3.3)
 *
 * 一時ファイル管理:
 * - ドライラン時: アップロードされた CSV を `wp-content/uploads/ntqengine-imports/` に
 *   UUID ファイル名で保管 + transient に { path, user_id } を格納 + token を hidden に持つ
 * - ntqengine-imports/ には .htaccess + index.php を設置して直アクセス防止
 * - 本実行時: token → transient → path を解決し、再パース後に処理
 * - 本実行完了後: ファイル + transient を削除
 * - 30 分超のファイルは ensure_import_dir() の lazy cleanup で削除
 *
 * セキュリティ:
 * - current_user_can('edit_others_posts') で権限チェック
 * - wp_nonce_field / check_admin_referer で CSRF 防止（dry-run / execute それぞれ別 nonce）
 * - token は wp_generate_password で 32 文字、transient で user_id binding
 * - realpath で ntqengine-imports/ 配下確認（パストラバーサル防止）
 * - wp_check_filetype_and_ext で MIME 検証
 * - wp_handle_upload で安全受領 → 専用ディレクトリへリネーム
 * - ファイルサイズ上限 5 MB
 */
class CsvImporter {

    /** @var self|null */
    private static $instance = null;

    /** 管理画面サブメニューのページスラッグ */
    const PAGE_SLUG = 'ntqengine-csv-import';

    /** nonce アクション名（ドライラン用） */
    const NONCE_ACTION = 'ntqengine_csv_import';

    /** nonce フィールド名（ドライラン用） */
    const NONCE_FIELD = '_ntqengine_csv_nonce';

    /** nonce アクション名（本実行用） */
    const NONCE_ACTION_EXECUTE = 'ntqengine_csv_execute';

    /** nonce フィールド名（本実行用） */
    const NONCE_FIELD_EXECUTE = '_ntqengine_csv_execute_nonce';

    /** ファイル input フィールド名 */
    const FORM_FIELD_FILE = 'ntqengine_csv_file';

    /** token hidden フィールド名（本実行で使用） */
    const TOKEN_FORM_FIELD = 'ntqengine_csv_token';

    /** transient キー prefix */
    const TOKEN_TRANSIENT_PREFIX = 'ntqengine_csv_token_';

    /** transient 有効期間（秒） — token はこの間有効 */
    const TOKEN_LIFETIME = 1800; // 30 分

    /** 一時ファイルの古いものを削除する閾値（秒） */
    const FILE_CLEANUP_AGE = 3600; // 1 時間

    /** wp-content/uploads/ 配下に作る専用サブディレクトリ名 */
    const IMPORT_DIR_NAME = 'ntqengine-imports';

    /** ファイルサイズ上限 (5 MB) */
    const MAX_FILE_SIZE = 5242880;

    /** ドライラン結果に出す行数の上限 */
    const ROW_DISPLAY_LIMIT = 100;

    /** 必須カラム */
    const REQUIRED_COLUMNS = array(
        'external_id',
        'certification',
        'question_body',
        'choice_1',
        'choice_2',
        'correct_choice',
    );

    /** 認識する全カラム（question_bank / question_bank_label は Phase 3.3 で追加、任意） */
    const ALL_COLUMNS = array(
        'external_id',
        'certification',
        'field',
        'field_label',
        'difficulty',
        'title',
        'question_body',
        'question_image_url',
        'question_image_alt',
        'choice_1',
        'choice_2',
        'choice_3',
        'choice_4',
        'choice_1_image_url',
        'choice_1_image_alt',
        'choice_2_image_url',
        'choice_2_image_alt',
        'choice_3_image_url',
        'choice_3_image_alt',
        'choice_4_image_url',
        'choice_4_image_alt',
        'choice_1_image_credit',
        'choice_1_image_credit_url',
        'choice_2_image_credit',
        'choice_2_image_credit_url',
        'choice_3_image_credit',
        'choice_3_image_credit_url',
        'choice_4_image_credit',
        'choice_4_image_credit_url',
        'question_image_id',
        'explanation_image_id',
        'choice_1_image_id',
        'choice_2_image_id',
        'choice_3_image_id',
        'choice_4_image_id',
        'question_image_credit',
        'question_image_credit_url',
        'explanation_image_credit',
        'explanation_image_credit_url',
        'correct_choice',
        'explanation',
        'explanation_image_url',
        'explanation_image_alt',
        'status',
        // Phase 3.3 — 問題バンク（任意カラム）
        'question_bank',
        'question_bank_label',
    );

    /** 許容する status 値 */
    const VALID_STATUSES = array( 'publish', 'draft', 'private' );

    /** 許容する difficulty 値 */
    const VALID_DIFFICULTIES = array( 'basic', 'standard', 'advanced' );

    /** wp_handle_upload に渡す MIME ホワイトリスト */
    const ALLOWED_MIME_TYPES = array(
        'csv'  => 'text/csv',
        'csv2' => 'application/csv',
        'csv3' => 'application/vnd.ms-excel',
        'csv4' => 'text/plain',
    );

    /**
     * シングルトン
     *
     * @return self
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * コンストラクタ
     */
    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
    }

    /**
     * ntqengine_question CPT サブメニューに「CSVインポート」を登録
     */
    public function register_admin_page() {
        add_submenu_page(
            'edit.php?post_type=ntqengine_question',
            __( 'CSVインポート', 'neutrope-quiz-engine' ),
            __( 'CSVインポート', 'neutrope-quiz-engine' ),
            'edit_others_posts',
            self::PAGE_SLUG,
            array( $this, 'render_admin_page' )
        );
    }

    /**
     * 管理画面ページ本体（フォーム + ドライラン結果 + 本実行結果）
     */
    public function render_admin_page() {
        if ( ! current_user_can( 'edit_others_posts' ) ) {
            wp_die( esc_html__( '権限がありません。', 'neutrope-quiz-engine' ) );
        }

        $dry_run_result = null;
        $execute_result = null;
        $error_message  = null;

        $options = array(
            'auto_create_terms' => true,
            'update_existing'   => false,  // Phase 3.2.3: デフォルト OFF
            'preserve_empty'    => true,
            'overwrite_empty'   => false,
        );

        if ( isset( $_POST['ntqengine_csv_execute'] ) ) {
            // 本実行（Phase 3.2.2 + 3.2.3）
            check_admin_referer( self::NONCE_ACTION_EXECUTE, self::NONCE_FIELD_EXECUTE );

            $options['auto_create_terms'] = ! empty( $_POST['auto_create_terms'] );
            $options['update_existing']   = ! empty( $_POST['update_existing'] );
            $options['preserve_empty']    = ! empty( $_POST['preserve_empty'] );
            $options['overwrite_empty']   = ! empty( $_POST['overwrite_empty'] );

            $token = isset( $_POST[ self::TOKEN_FORM_FIELD ] )
                ? sanitize_text_field( wp_unslash( (string) $_POST[ self::TOKEN_FORM_FIELD ] ) )
                : '';

            $result = $this->handle_execute( $token, $options );
            if ( is_wp_error( $result ) ) {
                $error_message = $result->get_error_message();
            } else {
                $execute_result = $result;
            }
        } elseif ( isset( $_POST['ntqengine_csv_dry_run'] ) ) {
            check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

            $options['auto_create_terms'] = ! empty( $_POST['auto_create_terms'] );
            $options['update_existing']   = ! empty( $_POST['update_existing'] );
            $options['preserve_empty']    = ! empty( $_POST['preserve_empty'] );
            $options['overwrite_empty']   = ! empty( $_POST['overwrite_empty'] );

            $result = $this->handle_dry_run( $options );
            if ( is_wp_error( $result ) ) {
                $error_message = $result->get_error_message();
            } else {
                $dry_run_result = $result;
            }
        }

        $this->render_html( $dry_run_result, $execute_result, $error_message, $options );
    }

    /**
     * ドライラン処理: ファイル検証 → CSVパース → 行ごとバリデーション → 集計
     *
     * 副作用: アップロードされた CSV を ntqengine-imports/ に保管し token を発行する。
     *         DB 更新は一切行わない。
     *
     * @param array $options { auto_create_terms, update_existing, preserve_empty, overwrite_empty }
     * @return array|WP_Error
     */
    private function handle_dry_run( $options = array() ) {
        // nonce は render_admin_page() で検証済みだが、$_FILES を読むこの関数内でも
        // ドライラン用フォームと完全一致の action/field で再確認する（PHPCS が追跡
        // できる位置に置く）。同一リクエスト・同一 nonce のため正しい送信は落ちない。
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        if ( empty( $_FILES[ self::FORM_FIELD_FILE ] ) || empty( $_FILES[ self::FORM_FIELD_FILE ]['name'] ) ) {
            return new WP_Error( 'no_file', __( 'CSVファイルが選択されていません。', 'neutrope-quiz-engine' ) );
        }

        // $_FILES を要素ごとに unslash + sanitize したローカル配列へ詰め替える。
        // - name     : sanitize_file_name（wp_handle_upload も内部で同等処理を行うため挙動不変。
        //              かつ保存ファイルは後段で UUID 名へ rename するため最終パスに影響しない）
        // - type     : sanitize_mime_type
        // - tmp_name : サーバ生成の一時パス。Linux 実行環境では wp_unslash / sanitize_text_field とも
        //              実質 no-op で値は不変（wp_check_filetype_and_ext / wp_handle_upload にそのまま渡る）
        // - error/size : 整数化（既存の (int) キャスト・empty() 判定と同値）
        $file = array(
            'name'     => isset( $_FILES[ self::FORM_FIELD_FILE ]['name'] )
                ? sanitize_file_name( wp_unslash( $_FILES[ self::FORM_FIELD_FILE ]['name'] ) )
                : '',
            'type'     => isset( $_FILES[ self::FORM_FIELD_FILE ]['type'] )
                ? sanitize_mime_type( wp_unslash( $_FILES[ self::FORM_FIELD_FILE ]['type'] ) )
                : '',
            'tmp_name' => isset( $_FILES[ self::FORM_FIELD_FILE ]['tmp_name'] )
                ? sanitize_text_field( wp_unslash( $_FILES[ self::FORM_FIELD_FILE ]['tmp_name'] ) )
                : '',
            'error'    => isset( $_FILES[ self::FORM_FIELD_FILE ]['error'] )
                ? (int) $_FILES[ self::FORM_FIELD_FILE ]['error']
                : 0,
            'size'     => isset( $_FILES[ self::FORM_FIELD_FILE ]['size'] )
                ? (int) $_FILES[ self::FORM_FIELD_FILE ]['size']
                : 0,
        );

        if ( ! empty( $file['error'] ) ) {
            return new WP_Error(
                'upload_error',
                /* translators: %d: PHP upload error code */
                sprintf( __( 'アップロードに失敗しました（PHP error: %d）。', 'neutrope-quiz-engine' ), (int) $file['error'] )
            );
        }

        if ( (int) $file['size'] <= 0 ) {
            return new WP_Error( 'empty_file', __( 'アップロードファイルが空です。', 'neutrope-quiz-engine' ) );
        }

        if ( (int) $file['size'] > self::MAX_FILE_SIZE ) {
            return new WP_Error(
                'too_large',
                /* translators: %s: max size */
                sprintf( __( 'ファイルが大きすぎます（最大 %s）。', 'neutrope-quiz-engine' ), size_format( self::MAX_FILE_SIZE ) )
            );
        }

        // 拡張子チェック (.csv のみ)
        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( 'csv' !== $ext ) {
            return new WP_Error( 'bad_ext', __( '拡張子が .csv のファイルのみ受け付けます。', 'neutrope-quiz-engine' ) );
        }

        // MIME 検証
        $check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::ALLOWED_MIME_TYPES );
        if ( empty( $check['ext'] ) || 'csv' !== $check['ext'] ) {
            return new WP_Error( 'bad_mime', __( 'CSVとして認識できないファイル形式です。', 'neutrope-quiz-engine' ) );
        }

        // wp_handle_upload で安全に受領（uploads/yyyy/mm/ に保存）
        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $movefile = wp_handle_upload(
            $file,
            array(
                'test_form' => false, // nonce は呼び出し側で確認済み
                'mimes'     => self::ALLOWED_MIME_TYPES,
            )
        );

        if ( ! is_array( $movefile ) || ! empty( $movefile['error'] ) || empty( $movefile['file'] ) ) {
            $msg = ( is_array( $movefile ) && isset( $movefile['error'] ) )
                ? $movefile['error']
                : __( 'アップロードファイルの保存に失敗しました。', 'neutrope-quiz-engine' );
            return new WP_Error( 'move_error', $msg );
        }

        $saved_path = $movefile['file'];

        // Phase 3.2.2: 本実行で再利用するため、専用ディレクトリへ移動して token を発行
        $stored = $this->store_uploaded_file( $saved_path );
        if ( is_wp_error( $stored ) ) {
            wp_delete_file( $saved_path );
            return $stored;
        }
        $stored_path = $stored['path'];
        $token       = $stored['token'];

        // CSV パース
        $parsed = $this->parse_csv( $stored_path );

        if ( is_wp_error( $parsed ) ) {
            // パース失敗 → ファイル + transient 削除
            $this->cleanup_token( $token, $stored_path );
            return $parsed;
        }

        $rows = $parsed['rows'];

        // 行から external_id / certification slug / field slug / question_bank slug の一覧を集める
        $eid_set        = array();
        $cert_slug_set  = array();
        $field_slug_set = array();
        $bank_slug_set  = array(); // Phase 3.3
        foreach ( $rows as $row ) {
            $eid = isset( $row['external_id'] ) ? trim( (string) $row['external_id'] ) : '';
            if ( '' !== $eid ) {
                $eid_set[ $eid ] = true;
            }
            $cs = isset( $row['certification'] ) ? trim( (string) $row['certification'] ) : '';
            if ( '' !== $cs ) {
                $cert_slug_set[ $cs ] = true;
            }
            $fs = isset( $row['field'] ) ? trim( (string) $row['field'] ) : '';
            if ( '' !== $fs ) {
                foreach ( array_filter( array_map( 'trim', explode( ',', $fs ) ) ) as $f ) {
                    $field_slug_set[ $f ] = true;
                }
            }
            // Phase 3.3: question_bank（任意カラム、空欄や列無しはスキップ）
            $bs = isset( $row['question_bank'] ) ? trim( (string) $row['question_bank'] ) : '';
            if ( '' !== $bs ) {
                $bank_slug_set[ $bs ] = true;
            }
        }

        // 既存 external_id を一括取得（READ ONLY）
        $existing_eids = $this->fetch_existing_external_ids( array_keys( $eid_set ) );

        // term 存在確認（READ ONLY）
        $cert_existing  = $this->check_terms_exist( array_keys( $cert_slug_set ), 'ntqengine_cert' );
        $field_existing = $this->check_terms_exist( array_keys( $field_slug_set ), 'ntqengine_field' );
        $bank_existing  = $this->check_terms_exist( array_keys( $bank_slug_set ), 'ntqengine_bank' );

        // 各行のバリデーション
        $row_results = array();
        $count = array(
            'total'                  => count( $rows ),
            'create'                 => 0,
            'update'                 => 0,
            'error'                  => 0,
            'warning'                => 0,
            'skip'                   => 0,
            'empty_explanation'      => 0,
            'correct_choice_invalid' => 0,
            'choice_insufficient'    => 0,
        );

        $update_existing = ! empty( $options['update_existing'] );

        foreach ( $rows as $idx => $row ) {
            $line_no = $idx + 2; // ヘッダー行を 1 として、データ行は 2 から
            $r = $this->validate_row( $row, $line_no, $existing_eids, $update_existing );
            $row_results[] = $r;

            switch ( $r['action'] ) {
                case 'create':
                    $count['create']++;
                    break;
                case 'update':
                    $count['update']++;
                    break;
                case 'error':
                    $count['error']++;
                    break;
                case 'skip':
                    $count['skip']++;
                    break;
            }
            if ( ! empty( $r['warnings'] ) ) {
                $count['warning']++;
            }
            if ( ! empty( $r['flags']['empty_explanation'] ) ) {
                $count['empty_explanation']++;
            }
            if ( ! empty( $r['flags']['correct_choice_invalid'] ) ) {
                $count['correct_choice_invalid']++;
            }
            if ( ! empty( $r['flags']['choice_insufficient'] ) ) {
                $count['choice_insufficient']++;
            }
        }

        // term 自動作成予定の集計
        $field_label_map = $this->build_field_label_map( $rows );
        $bank_label_map  = $this->build_question_bank_label_map( $rows ); // Phase 3.3

        $terms_to_create = array(
            'ntqengine_cert'  => array(),
            'ntqengine_field'          => array(),
            'ntqengine_bank'  => array(), // Phase 3.3
        );
        foreach ( array_keys( $cert_slug_set ) as $slug ) {
            if ( empty( $cert_existing[ $slug ] ) ) {
                $terms_to_create['ntqengine_cert'][] = array(
                    'slug' => $slug,
                    'name' => $slug, // certification は CSV にラベル列がないので slug をそのまま name とする想定
                );
            }
        }
        foreach ( array_keys( $field_slug_set ) as $slug ) {
            if ( empty( $field_existing[ $slug ] ) ) {
                $terms_to_create['ntqengine_field'][] = array(
                    'slug' => $slug,
                    'name' => isset( $field_label_map[ $slug ] ) && '' !== $field_label_map[ $slug ]
                        ? $field_label_map[ $slug ]
                        : $slug,
                );
            }
        }
        // Phase 3.3
        foreach ( array_keys( $bank_slug_set ) as $slug ) {
            if ( empty( $bank_existing[ $slug ] ) ) {
                $terms_to_create['ntqengine_bank'][] = array(
                    'slug' => $slug,
                    'name' => isset( $bank_label_map[ $slug ] ) && '' !== $bank_label_map[ $slug ]
                        ? $bank_label_map[ $slug ]
                        : $slug,
                );
            }
        }

        return array(
            'header'           => $parsed['header'],
            'count'            => $count,
            'row_results'      => $row_results,
            'terms_to_create'  => $terms_to_create,
            'cert_existing'    => $cert_existing,
            'field_existing'   => $field_existing,
            'bank_existing'    => $bank_existing, // Phase 3.3
            'existing_eids'    => $existing_eids,
            'token'            => $token, // Phase 3.2.2: 本実行に渡す
        );
    }

    /**
     * CSV ファイルをパース。BOM 付き UTF-8 対応。
     *
     * @param string $path
     * @return array|WP_Error  array{ header: string[], rows: array<int, array<string,string>> }
     */
    private function parse_csv( $path ) {
        // SplFileObject を使用（fgetcsv の挙動はファイルハンドル版と同一。
        // BOM 除去・引用フィールド内の改行/カンマ・CRLF・末尾空行スキップを含め
        // 従来の fopen/fgetcsv 実装とバイト一致することを確認済み）。
        // 直接の fopen/fread/fclose を避けることで WP_Filesystem 方針にも適合する。
        try {
            $file = new \SplFileObject( $path, 'rb' );
        } catch ( \Exception $e ) {
            return new WP_Error( 'fopen', __( 'CSVファイルを開けませんでした。', 'neutrope-quiz-engine' ) );
        }

        // BOM 検出 → 取り除く
        $bom = $file->fread( 3 );
        if ( "\xEF\xBB\xBF" !== $bom ) {
            $file->rewind();
        }

        $header_raw = $file->fgetcsv();
        if ( ! is_array( $header_raw ) ) {
            return new WP_Error( 'no_header', __( 'CSVヘッダー行が読み取れません。', 'neutrope-quiz-engine' ) );
        }
        $header = array_map( 'trim', $header_raw );

        // 必須カラム検証
        foreach ( self::REQUIRED_COLUMNS as $col ) {
            if ( ! in_array( $col, $header, true ) ) {
                return new WP_Error(
                    'missing_col',
                    /* translators: %s: column name */
                    sprintf( __( '必須カラム「%s」がCSVヘッダーに見つかりません。', 'neutrope-quiz-engine' ), $col )
                );
            }
        }

        $rows = array();
        while ( false !== ( $line = $file->fgetcsv() ) ) {
            // 完全な空行はスキップ（空行は [null] で返るため (string) で '' 化して判定）
            if ( count( $line ) === 1 && '' === trim( (string) $line[0] ) ) {
                continue;
            }
            $assoc = array();
            foreach ( $header as $i => $col_name ) {
                $assoc[ $col_name ] = isset( $line[ $i ] ) ? (string) $line[ $i ] : '';
            }
            $rows[] = $assoc;
        }
        // SplFileObject はスコープ離脱時に自動でクローズされる。
        $file = null;

        return array(
            'header' => $header,
            'rows'   => $rows,
        );
    }

    /**
     * 1 行を検証して action / errors / warnings / flags を返す
     *
     * 副作用なし。DB 更新なし。
     *
     * action 判定（Phase 3.2.3 で update_existing を導入）:
     *   - errors 有り                                                   → 'error'
     *   - external_id が既存 + update_existing === true                 → 'update'
     *   - external_id が既存 + update_existing === false （デフォルト） → 'skip'
     *   - それ以外                                                       → 'create'
     *
     * @param array<string,string> $row
     * @param int                  $line_no         CSV行番号（ヘッダーを 1 とする）
     * @param array<string,int>    $existing_eids   既存 [eid => post_id]
     * @param bool                 $update_existing Phase 3.2.3: 既存 external_id を更新するか
     * @return array{
     *     line_no:int, external_id:string, action:string, errors:array, warnings:array, flags:array
     * }
     */
    private function validate_row( $row, $line_no, $existing_eids, $update_existing = false ) {
        $errors   = array();
        $warnings = array();
        $flags    = array();

        $eid     = isset( $row['external_id'] )    ? trim( (string) $row['external_id'] )    : '';
        $cert    = isset( $row['certification'] )  ? trim( (string) $row['certification'] )  : '';
        $qbody   = isset( $row['question_body'] )  ? trim( (string) $row['question_body'] )  : '';
        $c1      = isset( $row['choice_1'] )       ? trim( (string) $row['choice_1'] )       : '';
        $c2      = isset( $row['choice_2'] )       ? trim( (string) $row['choice_2'] )       : '';
        $c3      = isset( $row['choice_3'] )       ? trim( (string) $row['choice_3'] )       : '';
        $c4      = isset( $row['choice_4'] )       ? trim( (string) $row['choice_4'] )       : '';
        $cc_raw  = isset( $row['correct_choice'] ) ? trim( (string) $row['correct_choice'] ) : '';
        $exp     = isset( $row['explanation'] )    ? trim( (string) $row['explanation'] )    : '';
        $status  = isset( $row['status'] )         ? trim( (string) $row['status'] )         : '';
        $diff    = isset( $row['difficulty'] )     ? trim( (string) $row['difficulty'] )     : '';
        $field   = isset( $row['field'] )          ? trim( (string) $row['field'] )          : '';
        $f_label = isset( $row['field_label'] )    ? trim( (string) $row['field_label'] )    : '';

        // 必須カラム検証
        if ( '' === $eid ) {
            $errors[] = __( 'external_id が空', 'neutrope-quiz-engine' );
        }
        if ( '' === $cert ) {
            $errors[] = __( 'certification が空', 'neutrope-quiz-engine' );
        }
        if ( '' === $qbody ) {
            $errors[] = __( 'question_body が空', 'neutrope-quiz-engine' );
        }
        if ( '' === $c1 ) {
            $errors[] = __( 'choice_1 が空', 'neutrope-quiz-engine' );
        }
        if ( '' === $c2 ) {
            $errors[] = __( 'choice_2 が空', 'neutrope-quiz-engine' );
        }

        // 入力された choice 数
        $choice_count = 0;
        foreach ( array( $c1, $c2, $c3, $c4 ) as $c ) {
            if ( '' !== $c ) {
                $choice_count++;
            }
        }
        if ( $choice_count < 2 ) {
            $flags['choice_insufficient'] = true;
            // choice_1 / choice_2 空のエラーで既に補足済み
        }

        // correct_choice 整数 + 範囲チェック
        if ( '' === $cc_raw ) {
            $errors[] = __( 'correct_choice が空', 'neutrope-quiz-engine' );
        } elseif ( ! ctype_digit( $cc_raw ) ) {
            $errors[] = __( 'correct_choice が整数ではない', 'neutrope-quiz-engine' );
            $flags['correct_choice_invalid'] = true;
        } else {
            $cc_int = (int) $cc_raw;
            if ( $cc_int < 1 ) {
                $errors[] = __( 'correct_choice < 1', 'neutrope-quiz-engine' );
                $flags['correct_choice_invalid'] = true;
            } elseif ( $choice_count >= 1 && $cc_int > $choice_count ) {
                $errors[] = sprintf(
                    /* translators: %1$d: correct_choice value, %2$d: choice count */
                    __( 'correct_choice=%1$d が選択肢数 %2$d を超える', 'neutrope-quiz-engine' ),
                    $cc_int,
                    $choice_count
                );
                $flags['correct_choice_invalid'] = true;
            }
        }

        // status
        if ( '' === $status ) {
            // 空欄は publish 扱い
            $status = 'publish';
        } elseif ( ! in_array( $status, self::VALID_STATUSES, true ) ) {
            $errors[] = sprintf(
                /* translators: %s: status value */
                __( 'status="%s" が許容外（publish/draft/private のいずれか）', 'neutrope-quiz-engine' ),
                $status
            );
        }

        // difficulty (任意、空ならOK)
        if ( '' !== $diff && ! in_array( $diff, self::VALID_DIFFICULTIES, true ) ) {
            $errors[] = sprintf(
                /* translators: %s: difficulty value */
                __( 'difficulty="%s" が許容外（basic/standard/advanced のいずれか）', 'neutrope-quiz-engine' ),
                $diff
            );
        }

        // field と field_label のカンマ数チェック (警告のみ)
        if ( '' !== $field ) {
            $f_count  = count( array_filter( array_map( 'trim', explode( ',', $field ) ) ) );
            $fl_count = '' === $f_label ? 0 : count( array_filter( array_map( 'trim', explode( ',', $f_label ) ) ) );
            if ( $fl_count > 0 && $fl_count !== $f_count ) {
                $warnings[] = sprintf(
                    /* translators: %1$d: field count, %2$d: field_label count */
                    __( 'field 数 %1$d と field_label 数 %2$d が不一致', 'neutrope-quiz-engine' ),
                    $f_count,
                    $fl_count
                );
            }
        }

        // 空 explanation → 警告フラグ
        if ( '' === $exp ) {
            $flags['empty_explanation'] = true;
        }

        // 動作判定
        $action = 'create';
        if ( ! empty( $errors ) ) {
            $action = 'error';
        } elseif ( '' !== $eid && isset( $existing_eids[ $eid ] ) ) {
            // Phase 3.2.3: update_existing OFF → skip / ON → update
            $action = $update_existing ? 'update' : 'skip';
        }

        return array(
            'line_no'     => $line_no,
            'external_id' => $eid,
            'action'      => $action,
            'errors'      => $errors,
            'warnings'    => $warnings,
            'flags'       => $flags,
        );
    }

    /**
     * 既存の ql_external_id → post_id マップを取得（READ ONLY）
     *
     * @param string[] $eids
     * @return array<string, int>
     */
    private function fetch_existing_external_ids( $eids ) {
        if ( empty( $eids ) ) {
            return array();
        }

        $q = new WP_Query(
            array(
                'post_type'      => 'ntqengine_question',
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_query'     => array(
                    array(
                        'key'     => 'ql_external_id',
                        'value'   => $eids,
                        'compare' => 'IN',
                    ),
                ),
            )
        );

        $map = array();
        foreach ( $q->posts as $pid ) {
            $eid = get_post_meta( (int) $pid, 'ql_external_id', true );
            if ( is_string( $eid ) && '' !== $eid ) {
                $map[ $eid ] = (int) $pid;
            }
        }
        return $map;
    }

    /**
     * 指定 slug 群について term の存在を確認する（READ ONLY）
     *
     * @param string[] $slugs
     * @param string   $taxonomy
     * @return array<string, int>  存在する slug => term_id のマップ
     */
    private function check_terms_exist( $slugs, $taxonomy ) {
        $map = array();
        foreach ( $slugs as $slug ) {
            $term = get_term_by( 'slug', $slug, $taxonomy );
            if ( $term && ! is_wp_error( $term ) ) {
                $map[ $slug ] = (int) $term->term_id;
            }
        }
        return $map;
    }

    /* ============================================================
     * Phase 3.2.2 — 一時ファイル管理 + 本実行
     * ============================================================ */

    /**
     * 専用一時ディレクトリを確保（必要なら作成）+ 古いファイル lazy cleanup
     *
     * @return string 絶対パス（ディレクトリ）
     */
    private function ensure_import_dir() {
        $upload = wp_upload_dir();
        $dir    = trailingslashit( $upload['basedir'] ) . self::IMPORT_DIR_NAME;

        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
        }

        // 直アクセス防止 (.htaccess + index.php)
        $htaccess_path = $dir . '/.htaccess';
        if ( ! file_exists( $htaccess_path ) ) {
            $htaccess = "<IfModule mod_authz_core.c>\n"
                      . "    Require all denied\n"
                      . "</IfModule>\n"
                      . "<IfModule !mod_authz_core.c>\n"
                      . "    Order deny,allow\n"
                      . "    Deny from all\n"
                      . "</IfModule>\n";
            @file_put_contents( $htaccess_path, $htaccess );
        }
        $index_path = $dir . '/index.php';
        if ( ! file_exists( $index_path ) ) {
            @file_put_contents( $index_path, "<?php\n// Silence is golden.\n" );
        }

        // Lazy cleanup: FILE_CLEANUP_AGE 秒より古いファイルを削除
        $cutoff = time() - self::FILE_CLEANUP_AGE;
        $files  = glob( $dir . '/csv-*.csv' );
        if ( is_array( $files ) ) {
            foreach ( $files as $f ) {
                if ( @filemtime( $f ) < $cutoff ) {
                    wp_delete_file( $f );
                }
            }
        }

        return $dir;
    }

    /**
     * wp_handle_upload で受領したファイルを ntqengine-imports/ に移動 + token 発行
     *
     * @param string $source_path 元ファイルの絶対パス（uploads/yyyy/mm/）
     * @return array|WP_Error { path: string, token: string }
     */
    private function store_uploaded_file( $source_path ) {
        $dir = $this->ensure_import_dir();

        // UUID ベースのファイル名にリネーム（元ファイル名は保持しない）
        $filename  = 'csv-' . time() . '-' . wp_generate_uuid4() . '.csv';
        $dest_path = $dir . '/' . $filename;

        // 直接の rename() ではなく WP_Filesystem::move() を使用（WP 推奨方針）。
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();
        global $wp_filesystem;
        if ( ! $wp_filesystem || ! $wp_filesystem->move( $source_path, $dest_path, true ) ) {
            return new WP_Error( 'rename_failed', __( '一時ファイルの保存に失敗しました。', 'neutrope-quiz-engine' ) );
        }

        // token 発行 + transient に保存（user_id にバインド）
        $token = wp_generate_password( 32, false, false );
        set_transient(
            self::TOKEN_TRANSIENT_PREFIX . $token,
            array(
                'path'    => $dest_path,
                'user_id' => (int) get_current_user_id(),
                'created' => time(),
            ),
            self::TOKEN_LIFETIME
        );

        return array(
            'path'  => $dest_path,
            'token' => $token,
        );
    }

    /**
     * token から file path を解決（読み取り + 検証）
     *
     * - transient 存在チェック
     * - user_id 一致チェック
     * - realpath が ntqengine-imports/ 配下にあるかチェック（パストラバーサル防止）
     *
     * @param string $token
     * @return array|WP_Error { path: string }
     */
    private function resolve_token( $token ) {
        if ( ! is_string( $token ) || '' === $token ) {
            return new WP_Error( 'bad_token', __( 'トークンが不正です。', 'neutrope-quiz-engine' ) );
        }
        // token は wp_generate_password 由来の英数字のみであるはず
        if ( ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $token ) ) {
            return new WP_Error( 'bad_token_format', __( 'トークン形式が不正です。', 'neutrope-quiz-engine' ) );
        }

        $data = get_transient( self::TOKEN_TRANSIENT_PREFIX . $token );
        if ( ! is_array( $data ) || empty( $data['path'] ) ) {
            return new WP_Error( 'expired_token', __( 'トークンが無効または期限切れです。再度ドライランしてください。', 'neutrope-quiz-engine' ) );
        }
        if ( (int) ( $data['user_id'] ?? 0 ) !== (int) get_current_user_id() ) {
            return new WP_Error( 'user_mismatch', __( 'トークンのユーザーが一致しません。', 'neutrope-quiz-engine' ) );
        }

        // パス検証
        $upload      = wp_upload_dir();
        $allowed_dir = realpath( trailingslashit( $upload['basedir'] ) . self::IMPORT_DIR_NAME );
        $real_path   = realpath( (string) $data['path'] );
        if ( ! $allowed_dir || ! $real_path || strpos( $real_path, $allowed_dir ) !== 0 ) {
            return new WP_Error( 'bad_path', __( 'ファイルパスが専用ディレクトリ外です。', 'neutrope-quiz-engine' ) );
        }
        if ( ! file_exists( $real_path ) || ! is_readable( $real_path ) ) {
            return new WP_Error( 'not_found', __( '一時ファイルが見つかりません。', 'neutrope-quiz-engine' ) );
        }

        return array( 'path' => $real_path );
    }

    /**
     * token と一時ファイルをクリーンアップ
     *
     * @param string $token
     * @param string $path
     */
    private function cleanup_token( $token, $path ) {
        if ( is_string( $token ) && '' !== $token ) {
            delete_transient( self::TOKEN_TRANSIENT_PREFIX . $token );
        }
        if ( is_string( $path ) && '' !== $path && file_exists( $path ) ) {
            wp_delete_file( $path );
        }
    }

    /**
     * 既知 certification slug → 既定 term name のマッピング
     *
     * field_label のような CSV 列が無い certification 用に、人間に読める name を出すヒント。
     * 辞書に無い slug は slug をそのまま name として使用。
     *
     * @param string $slug
     * @return string
     */
    private function get_default_certification_name( $slug ) {
        $dict = array(
            'it-passport' => 'IT パスポート',
            'fe'          => '基本情報技術者試験',
            'fe-a'        => '基本情報技術者試験（科目A）',
            'fe-b'        => '基本情報技術者試験（科目B）',
            'g-kentei'    => 'G検定',
            'gk'          => 'G検定',
        );

        /**
         * 既知 certification slug → 既定 term name のマップを差し替える。
         *
         * 既定値は据置（資格ラボ向け辞書）。サイト固有の資格名は本フィルタで
         * 上書き/追加できる。戻り値が配列でない場合は既定辞書にフォールバック
         * するため、誤ったフィルタ実装でも従来挙動を壊さない。
         *
         * @param array  $dict slug => name の連想配列。
         * @param string $slug 解決対象の slug。
         */
        $filtered = apply_filters( 'ntqengine_default_certification_names', $dict, $slug );
        if ( is_array( $filtered ) ) {
            $dict = $filtered;
        }

        return isset( $dict[ $slug ] ) ? $dict[ $slug ] : $slug;
    }

    /**
     * 既知 field slug → 既定 term name のフォールバック辞書
     *
     * field_label が CSV にあればそれを優先、無い場合のフォールバック。
     *
     * @param string $slug
     * @return string
     */
    private function get_default_field_name( $slug ) {
        $dict = array(
            'strategy'   => 'ストラテジ系',
            'management' => 'マネジメント系',
            'technology' => 'テクノロジ系',
        );

        /**
         * 既知 field slug → 既定 term name のマップを差し替える。
         *
         * 既定値は据置（IT パスポート 3 分野）。他ジャンルの分野名は本フィルタで
         * 上書き/追加できる。戻り値が配列でない場合は既定辞書にフォールバック。
         *
         * @param array  $dict slug => name の連想配列。
         * @param string $slug 解決対象の slug。
         */
        $filtered = apply_filters( 'ntqengine_default_field_names', $dict, $slug );
        if ( is_array( $filtered ) ) {
            $dict = $filtered;
        }

        return isset( $dict[ $slug ] ) ? $dict[ $slug ] : $slug;
    }

    /**
     * 本実行（Phase 3.2.2: 新規作成のみ、既存 external_id は skip）
     *
     * - token から path 解決 → CSV 再パース → existing_eids 取得 → term map 構築
     *   （auto_create_terms ON なら不足 term を wp_insert_term で作成）
     * - 各行を処理:
     *   - エラーあり: error 記録、行スキップ
     *   - 既存 external_id: skipped 記録、行スキップ
     *   - それ以外: wp_insert_post + meta + term 紐付け
     * - 完了後: 一時ファイル + transient 削除
     *
     * @param string $token
     * @param array  $options
     * @return array|WP_Error
     */
    private function handle_execute( $token, $options ) {
        $resolved = $this->resolve_token( $token );
        if ( is_wp_error( $resolved ) ) {
            return $resolved;
        }
        $path = $resolved['path'];

        $parsed = $this->parse_csv( $path );
        if ( is_wp_error( $parsed ) ) {
            $this->cleanup_token( $token, $path );
            return $parsed;
        }
        $rows = $parsed['rows'];

        // ユニーク slug 集計
        $eid_set        = array();
        $cert_slug_set  = array();
        $field_slug_set = array();
        $bank_slug_set  = array(); // Phase 3.3
        foreach ( $rows as $row ) {
            $eid = isset( $row['external_id'] ) ? trim( (string) $row['external_id'] ) : '';
            if ( '' !== $eid ) {
                $eid_set[ $eid ] = true;
            }
            $cs = isset( $row['certification'] ) ? trim( (string) $row['certification'] ) : '';
            if ( '' !== $cs ) {
                $cert_slug_set[ $cs ] = true;
            }
            $fs = isset( $row['field'] ) ? trim( (string) $row['field'] ) : '';
            if ( '' !== $fs ) {
                foreach ( array_filter( array_map( 'trim', explode( ',', $fs ) ) ) as $f ) {
                    $field_slug_set[ $f ] = true;
                }
            }
            // Phase 3.3
            $bs = isset( $row['question_bank'] ) ? trim( (string) $row['question_bank'] ) : '';
            if ( '' !== $bs ) {
                $bank_slug_set[ $bs ] = true;
            }
        }

        $existing_eids   = $this->fetch_existing_external_ids( array_keys( $eid_set ) );
        $cert_existing   = $this->check_terms_exist( array_keys( $cert_slug_set ), 'ntqengine_cert' );
        $field_existing  = $this->check_terms_exist( array_keys( $field_slug_set ), 'ntqengine_field' );
        $bank_existing   = $this->check_terms_exist( array_keys( $bank_slug_set ), 'ntqengine_bank' ); // Phase 3.3
        $field_label_map = $this->build_field_label_map( $rows );
        $bank_label_map  = $this->build_question_bank_label_map( $rows ); // Phase 3.3

        // term マップ（既存 + 必要なら新規作成）を構築
        $cert_term_map  = $cert_existing;
        $field_term_map = $field_existing;
        $bank_term_map  = $bank_existing; // Phase 3.3
        $created_terms  = array(
            'ntqengine_cert'  => array(),
            'ntqengine_field'          => array(),
            'ntqengine_bank'  => array(), // Phase 3.3
        );
        $term_errors    = array();

        if ( ! empty( $options['auto_create_terms'] ) ) {
            foreach ( array_keys( $cert_slug_set ) as $slug ) {
                if ( ! empty( $cert_term_map[ $slug ] ) ) {
                    continue;
                }
                $name = $this->get_default_certification_name( $slug );
                $r    = wp_insert_term( $name, 'ntqengine_cert', array( 'slug' => sanitize_title( $slug ) ) );
                if ( is_wp_error( $r ) ) {
                    $term_errors[ 'cert:' . $slug ] = $r->get_error_message();
                    continue;
                }
                $cert_term_map[ $slug ] = (int) $r['term_id'];
                $created_terms['ntqengine_cert'][] = array(
                    'slug'    => $slug,
                    'name'    => $name,
                    'term_id' => (int) $r['term_id'],
                );
            }
            foreach ( array_keys( $field_slug_set ) as $slug ) {
                if ( ! empty( $field_term_map[ $slug ] ) ) {
                    continue;
                }
                $name = isset( $field_label_map[ $slug ] ) && '' !== $field_label_map[ $slug ]
                    ? $field_label_map[ $slug ]
                    : $this->get_default_field_name( $slug );
                $r = wp_insert_term( $name, 'ntqengine_field', array( 'slug' => sanitize_title( $slug ) ) );
                if ( is_wp_error( $r ) ) {
                    $term_errors[ 'field:' . $slug ] = $r->get_error_message();
                    continue;
                }
                $field_term_map[ $slug ] = (int) $r['term_id'];
                $created_terms['ntqengine_field'][] = array(
                    'slug'    => $slug,
                    'name'    => $name,
                    'term_id' => (int) $r['term_id'],
                );
            }
            // Phase 3.3: question_bank の自動作成
            foreach ( array_keys( $bank_slug_set ) as $slug ) {
                if ( ! empty( $bank_term_map[ $slug ] ) ) {
                    continue;
                }
                $name = isset( $bank_label_map[ $slug ] ) && '' !== $bank_label_map[ $slug ]
                    ? $bank_label_map[ $slug ]
                    : $this->get_default_question_bank_name( $slug );
                $r = wp_insert_term( $name, 'ntqengine_bank', array( 'slug' => sanitize_title( $slug ) ) );
                if ( is_wp_error( $r ) ) {
                    $term_errors[ 'bank:' . $slug ] = $r->get_error_message();
                    continue;
                }
                $bank_term_map[ $slug ] = (int) $r['term_id'];
                $created_terms['ntqengine_bank'][] = array(
                    'slug'    => $slug,
                    'name'    => $name,
                    'term_id' => (int) $r['term_id'],
                );
            }
        }

        // 各行を処理
        $row_results = array();
        $count = array(
            'total'   => count( $rows ),
            'created' => 0,
            'updated' => 0,    // Phase 3.2.3
            'skipped' => 0,
            'error'   => 0,
        );

        $update_existing = ! empty( $options['update_existing'] );
        $overwrite_empty = ! empty( $options['overwrite_empty'] );

        foreach ( $rows as $idx => $row ) {
            $line_no = $idx + 2;
            $r = $this->validate_row( $row, $line_no, $existing_eids, $update_existing );
            $eid = $r['external_id'];

            // バリデーションエラー
            if ( 'error' === $r['action'] ) {
                $count['error']++;
                $row_results[] = array(
                    'line_no'     => $line_no,
                    'external_id' => $eid,
                    'action'      => 'error',
                    'post_id'     => 0,
                    'message'     => implode( ' / ', $r['errors'] ),
                );
                continue;
            }

            // skip（既存 external_id + update_existing OFF）
            if ( 'skip' === $r['action'] ) {
                $count['skipped']++;
                $row_results[] = array(
                    'line_no'     => $line_no,
                    'external_id' => $eid,
                    'action'      => 'skipped',
                    'post_id'     => (int) ( $existing_eids[ $eid ] ?? 0 ),
                    'message'     => __( 'external_id 既存のため skip（update_existing が OFF）', 'neutrope-quiz-engine' ),
                );
                continue;
            }

            // certification term 取得（create / update 共通で必須）
            $cert_slug    = trim( (string) ( $row['certification'] ?? '' ) );
            $cert_term_id = isset( $cert_term_map[ $cert_slug ] ) ? (int) $cert_term_map[ $cert_slug ] : 0;
            if ( $cert_term_id <= 0 ) {
                $count['error']++;
                $row_results[] = array(
                    'line_no'     => $line_no,
                    'external_id' => $eid,
                    'action'      => 'error',
                    'post_id'     => (int) ( $existing_eids[ $eid ] ?? 0 ),
                    'message'     => sprintf(
                        /* translators: %s: cert slug */
                        __( 'certification term が見つかりません: %s（auto_create_terms OFF か term 作成失敗）', 'neutrope-quiz-engine' ),
                        $cert_slug
                    ),
                );
                continue;
            }

            // field term ids 取得（任意、複数対応）
            $field_term_ids = array();
            $field_raw      = trim( (string) ( $row['field'] ?? '' ) );
            if ( '' !== $field_raw ) {
                foreach ( array_filter( array_map( 'trim', explode( ',', $field_raw ) ) ) as $fs ) {
                    if ( ! empty( $field_term_map[ $fs ] ) ) {
                        $field_term_ids[] = (int) $field_term_map[ $fs ];
                    }
                }
                $field_term_ids = array_values( array_unique( $field_term_ids ) );
            }

            // 共通: CSV 値をローカル変数に取り出し
            $title      = trim( (string) ( $row['title'] ?? '' ) );
            $body       = trim( (string) ( $row['question_body'] ?? '' ) );
            $status_raw = trim( (string) ( $row['status'] ?? '' ) );
            $cc         = (int) trim( (string) ( $row['correct_choice'] ?? '0' ) );
            $exp        = trim( (string) ( $row['explanation'] ?? '' ) );
            $diff       = trim( (string) ( $row['difficulty'] ?? '' ) );
            $question_image_url    = trim( (string) ( $row['question_image_url'] ?? '' ) );
            $question_image_alt    = trim( (string) ( $row['question_image_alt'] ?? '' ) );
            $explanation_image_url = trim( (string) ( $row['explanation_image_url'] ?? '' ) );
            $explanation_image_alt = trim( (string) ( $row['explanation_image_alt'] ?? '' ) );

            // ===========================================
            // create (新規作成)
            // ===========================================
            if ( 'create' === $r['action'] ) {
                $status = '' !== $status_raw ? $status_raw : 'publish';
                if ( '' === $title ) {
                    $plain = wp_strip_all_tags( $body );
                    $title = function_exists( 'mb_strimwidth' )
                        ? mb_strimwidth( $plain, 0, 50, '…', 'UTF-8' )
                        : substr( $plain, 0, 50 );
                }

                $post_args = array(
                    'post_type'    => 'ntqengine_question',
                    'post_status'  => $status,
                    'post_title'   => sanitize_text_field( $title ),
                    'post_content' => wp_kses_post( $body ),
                );

                $pid = wp_insert_post( $post_args, true );
                if ( is_wp_error( $pid ) || ! $pid ) {
                    $count['error']++;
                    $msg = is_wp_error( $pid ) ? $pid->get_error_message() : 'unknown error';
                    $row_results[] = array(
                        'line_no'     => $line_no,
                        'external_id' => $eid,
                        'action'      => 'error',
                        'post_id'     => 0,
                        'message'     => 'wp_insert_post failed: ' . $msg,
                    );
                    continue;
                }
                $pid = (int) $pid;

                // メタ保存（既存メタボックス保存仕様と整合）
                update_post_meta( $pid, 'ql_external_id', sanitize_text_field( $eid ) );
                update_post_meta(
                    $pid,
                    'ql_choices',
                    array(
                        'choice_1' => sanitize_text_field( (string) ( $row['choice_1'] ?? '' ) ),
                        'choice_2' => sanitize_text_field( (string) ( $row['choice_2'] ?? '' ) ),
                        'choice_3' => sanitize_text_field( (string) ( $row['choice_3'] ?? '' ) ),
                        'choice_4' => sanitize_text_field( (string) ( $row['choice_4'] ?? '' ) ),
                    )
                );
                update_post_meta( $pid, 'ql_correct', $cc );
                update_post_meta( $pid, 'ql_explanation', wp_kses_post( $exp ) );
                update_post_meta( $pid, 'ql_difficulty', sanitize_text_field( $diff ) );
                update_post_meta( $pid, 'ql_question_image_url', esc_url_raw( $question_image_url ) );
                update_post_meta( $pid, 'ql_question_image_alt', sanitize_text_field( $question_image_alt ) );
                update_post_meta( $pid, 'ql_explanation_image_url', esc_url_raw( $explanation_image_url ) );
                update_post_meta( $pid, 'ql_explanation_image_alt', sanitize_text_field( $explanation_image_alt ) );

                // 選択肢の画像。**8列のどれも無い CSV では meta 行を作らない。**
                // この機能を使っていないサイトの取り込み結果を、以前と同じにしておく。
                $new_choice_urls  = array();
                $new_choice_alts  = array();
                $has_image_column = false;
                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey                     = 'choice_' . $ci;
                    $new_choice_urls[ $ckey ] = esc_url_raw( trim( (string) ( $row[ $ckey . '_image_url' ] ?? '' ) ) );
                    $new_choice_alts[ $ckey ] = sanitize_text_field( (string) ( $row[ $ckey . '_image_alt' ] ?? '' ) );
                    if ( array_key_exists( $ckey . '_image_url', $row ) || array_key_exists( $ckey . '_image_alt', $row ) ) {
                        $has_image_column = true;
                    }
                }
                if ( $has_image_column ) {
                    update_post_meta( $pid, ChoiceImages::URL_META, $new_choice_urls );
                    update_post_meta( $pid, ChoiceImages::ALT_META, $new_choice_alts );
                }

                // 画像の添付ID。**列が1つも無い CSV では meta 行を作らない。**
                foreach ( array( 'question_image_id' => Attachments::QUESTION_ID, 'explanation_image_id' => Attachments::EXPLANATION_ID ) as $column => $meta_key ) {
                    if ( array_key_exists( $column, $row ) ) {
                        update_post_meta( $pid, $meta_key, max( 0, (int) $row[ $column ] ) );
                    }
                }

                $new_choice_ids   = array();
                $has_id_column    = false;
                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey                   = 'choice_' . $ci;
                    $new_choice_ids[ $ckey ] = max( 0, (int) ( $row[ $ckey . '_image_id' ] ?? 0 ) );
                    if ( array_key_exists( $ckey . '_image_id', $row ) ) {
                        $has_id_column = true;
                    }
                }
                if ( $has_id_column ) {
                    update_post_meta( $pid, Attachments::CHOICE_IDS, $new_choice_ids );
                }

                // 画像の出典。**列が1つも無い CSV では meta 行を作らない。**
                $question_credit     = trim( (string) ( $row['question_image_credit'] ?? '' ) );
                $question_credit_url = trim( (string) ( $row['question_image_credit_url'] ?? '' ) );
                $explain_credit      = trim( (string) ( $row['explanation_image_credit'] ?? '' ) );
                $explain_credit_url  = trim( (string) ( $row['explanation_image_credit_url'] ?? '' ) );
                if ( array_key_exists( 'question_image_credit', $row ) || array_key_exists( 'question_image_credit_url', $row ) ) {
                    update_post_meta( $pid, Credits::QUESTION_TEXT, sanitize_text_field( $question_credit ) );
                    update_post_meta( $pid, Credits::QUESTION_URL, esc_url_raw( $question_credit_url ) );
                }
                if ( array_key_exists( 'explanation_image_credit', $row ) || array_key_exists( 'explanation_image_credit_url', $row ) ) {
                    update_post_meta( $pid, Credits::EXPLANATION_TEXT, sanitize_text_field( $explain_credit ) );
                    update_post_meta( $pid, Credits::EXPLANATION_URL, esc_url_raw( $explain_credit_url ) );
                }

                $new_credit_texts  = array();
                $new_credit_urls   = array();
                $has_credit_column = false;
                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey                      = 'choice_' . $ci;
                    $new_credit_texts[ $ckey ] = sanitize_text_field( (string) ( $row[ $ckey . '_image_credit' ] ?? '' ) );
                    $new_credit_urls[ $ckey ]  = esc_url_raw( trim( (string) ( $row[ $ckey . '_image_credit_url' ] ?? '' ) ) );
                    if ( array_key_exists( $ckey . '_image_credit', $row ) || array_key_exists( $ckey . '_image_credit_url', $row ) ) {
                        $has_credit_column = true;
                    }
                }
                if ( $has_credit_column ) {
                    update_post_meta( $pid, Credits::CHOICE_TEXT, $new_credit_texts );
                    update_post_meta( $pid, Credits::CHOICE_URL, $new_credit_urls );
                }

                // taxonomy 紐付け
                wp_set_object_terms( $pid, array( $cert_term_id ), 'ntqengine_cert', false );
                if ( ! empty( $field_term_ids ) ) {
                    wp_set_object_terms( $pid, $field_term_ids, 'ntqengine_field', false );
                }

                // Phase 3.3: question_bank 紐付け（任意、CSV にあるときのみ）
                $bank_slug = trim( (string) ( $row['question_bank'] ?? '' ) );
                if ( '' !== $bank_slug && ! empty( $bank_term_map[ $bank_slug ] ) ) {
                    wp_set_object_terms( $pid, array( (int) $bank_term_map[ $bank_slug ] ), 'ntqengine_bank', false );
                }

                $count['created']++;
                $row_results[] = array(
                    'line_no'     => $line_no,
                    'external_id' => $eid,
                    'action'      => 'created',
                    'post_id'     => $pid,
                    'message'     => '',
                );
                continue;
            }

            // ===========================================
            // update (Phase 3.2.3: 既存 external_id を更新)
            // ===========================================
            if ( 'update' === $r['action'] ) {
                $existing_pid = isset( $existing_eids[ $eid ] ) ? (int) $existing_eids[ $eid ] : 0;
                if ( $existing_pid <= 0 ) {
                    $count['error']++;
                    $row_results[] = array(
                        'line_no'     => $line_no,
                        'external_id' => $eid,
                        'action'      => 'error',
                        'post_id'     => 0,
                        'message'     => __( '既存 post_id が解決できません', 'neutrope-quiz-engine' ),
                    );
                    continue;
                }

                // post_type を必ず ntqengine_question に限定（誤更新防止）
                $existing_post = get_post( $existing_pid );
                if ( ! $existing_post || 'ntqengine_question' !== $existing_post->post_type ) {
                    $count['error']++;
                    $row_results[] = array(
                        'line_no'     => $line_no,
                        'external_id' => $eid,
                        'action'      => 'error',
                        'post_id'     => $existing_pid,
                        'message'     => __( '既存 post が ntqengine_question ではない、または見つからない', 'neutrope-quiz-engine' ),
                    );
                    continue;
                }

                // post 更新項目を組み立て（preserve_empty / overwrite_empty に従う）
                $post_args = array( 'ID' => $existing_pid );

                // post_content (question_body)
                if ( '' !== $body ) {
                    $post_args['post_content'] = wp_kses_post( $body );
                } elseif ( $overwrite_empty ) {
                    // 必須カラムなのでvalidate_rowで弾かれているはず（保険）
                    $post_args['post_content'] = '';
                }

                // post_title
                if ( '' !== $title ) {
                    $post_args['post_title'] = sanitize_text_field( $title );
                } elseif ( $overwrite_empty ) {
                    // body から自動生成（既存の post_content または更新後の内容を参照）
                    $base = isset( $post_args['post_content'] )
                        ? $post_args['post_content']
                        : (string) $existing_post->post_content;
                    $plain = wp_strip_all_tags( $base );
                    $auto_title = function_exists( 'mb_strimwidth' )
                        ? mb_strimwidth( $plain, 0, 50, '…', 'UTF-8' )
                        : substr( $plain, 0, 50 );
                    $post_args['post_title'] = sanitize_text_field( $auto_title );
                }

                // post_status
                if ( '' !== $status_raw ) {
                    $post_args['post_status'] = $status_raw;
                } elseif ( $overwrite_empty ) {
                    $post_args['post_status'] = 'publish';
                }

                // wp_update_post（ID 以外の項目があるときのみ呼ぶ）
                if ( count( $post_args ) > 1 ) {
                    $upd = wp_update_post( $post_args, true );
                    if ( is_wp_error( $upd ) ) {
                        $count['error']++;
                        $row_results[] = array(
                            'line_no'     => $line_no,
                            'external_id' => $eid,
                            'action'      => 'error',
                            'post_id'     => $existing_pid,
                            'message'     => 'wp_update_post failed: ' . $upd->get_error_message(),
                        );
                        continue;
                    }
                }

                // ql_external_id は保険的に常に更新（同値再書き込み）
                update_post_meta( $existing_pid, 'ql_external_id', sanitize_text_field( $eid ) );

                // ql_choices: 既存ベースに、CSV 値で書き換え or 保持
                $existing_choices = get_post_meta( $existing_pid, 'ql_choices', true );
                $existing_choices = is_array( $existing_choices ) ? $existing_choices : array();
                $new_choices = array(
                    'choice_1' => isset( $existing_choices['choice_1'] ) ? (string) $existing_choices['choice_1'] : '',
                    'choice_2' => isset( $existing_choices['choice_2'] ) ? (string) $existing_choices['choice_2'] : '',
                    'choice_3' => isset( $existing_choices['choice_3'] ) ? (string) $existing_choices['choice_3'] : '',
                    'choice_4' => isset( $existing_choices['choice_4'] ) ? (string) $existing_choices['choice_4'] : '',
                );
                foreach ( array( 'choice_1', 'choice_2', 'choice_3', 'choice_4' ) as $ck ) {
                    $csv_v = trim( (string) ( $row[ $ck ] ?? '' ) );
                    if ( '' !== $csv_v ) {
                        $new_choices[ $ck ] = sanitize_text_field( $csv_v );
                    } elseif ( $overwrite_empty ) {
                        $new_choices[ $ck ] = '';
                    }
                    // 空欄保持: 何もしない（既存値を維持）
                }
                update_post_meta( $existing_pid, 'ql_choices', $new_choices );

                // ql_correct は必須（validate_row で空欄禁止）。常に保存
                update_post_meta( $existing_pid, 'ql_correct', $cc );

                // ql_explanation: 空欄保持 or 上書き
                if ( '' !== $exp ) {
                    update_post_meta( $existing_pid, 'ql_explanation', wp_kses_post( $exp ) );
                } elseif ( $overwrite_empty ) {
                    update_post_meta( $existing_pid, 'ql_explanation', '' );
                }
                // 空欄保持: 何もしない

                // ql_difficulty: 同上
                if ( '' !== $diff ) {
                    update_post_meta( $existing_pid, 'ql_difficulty', sanitize_text_field( $diff ) );
                } elseif ( $overwrite_empty ) {
                    update_post_meta( $existing_pid, 'ql_difficulty', '' );
                }

                // 画像URL・代替テキスト:
                // - CSV に列自体が無い場合は、overwrite_empty の値にかかわらず既存値を保持。
                // - CSV に列があり空欄の場合だけ、overwrite_empty ON で空欄に上書き。
                $image_fields = array(
                    'ql_question_image_url'    => array( 'question_image_url', $question_image_url, 'url' ),
                    'ql_question_image_alt'    => array( 'question_image_alt', $question_image_alt, 'text' ),
                    'ql_explanation_image_url' => array( 'explanation_image_url', $explanation_image_url, 'url' ),
                    'ql_explanation_image_alt' => array( 'explanation_image_alt', $explanation_image_alt, 'text' ),
                );
                foreach ( $image_fields as $meta_key => $image_field ) {
                    list( $csv_column, $image_value, $image_type ) = $image_field;
                    if ( ! array_key_exists( $csv_column, $row ) ) {
                        continue;
                    }
                    if ( '' !== $image_value ) {
                        update_post_meta(
                            $existing_pid,
                            $meta_key,
                            'url' === $image_type ? esc_url_raw( $image_value ) : sanitize_text_field( $image_value )
                        );
                    } elseif ( $overwrite_empty ) {
                        update_post_meta( $existing_pid, $meta_key, '' );
                    }
                }

                // 選択肢の画像も同じ3通り。**配列なので、1列ずつ当てて書き戻す。**
                // 列ごとに update_post_meta すると、ほかの選択肢の画像が消える。
                $existing_urls = get_post_meta( $existing_pid, ChoiceImages::URL_META, true );
                $existing_urls = is_array( $existing_urls ) ? $existing_urls : array();
                $existing_alts = get_post_meta( $existing_pid, ChoiceImages::ALT_META, true );
                $existing_alts = is_array( $existing_alts ) ? $existing_alts : array();
                $touched       = false;

                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey = 'choice_' . $ci;
                    foreach ( array( 'url', 'alt' ) as $kind ) {
                        $column = $ckey . '_image_' . $kind;
                        if ( ! array_key_exists( $column, $row ) ) {
                            continue;
                        }
                        $raw   = trim( (string) $row[ $column ] );
                        $store = 'url' === $kind ? esc_url_raw( $raw ) : sanitize_text_field( $raw );
                        if ( '' === $raw && ! $overwrite_empty ) {
                            continue;
                        }
                        if ( 'url' === $kind ) {
                            $existing_urls[ $ckey ] = $store;
                        } else {
                            $existing_alts[ $ckey ] = $store;
                        }
                        $touched = true;
                    }
                }
                if ( $touched ) {
                    update_post_meta( $existing_pid, ChoiceImages::URL_META, $existing_urls );
                    update_post_meta( $existing_pid, ChoiceImages::ALT_META, $existing_alts );
                }

                // 添付IDも同じ3通り。空欄は「指定なし（0）」として扱う。
                foreach ( array( 'question_image_id' => Attachments::QUESTION_ID, 'explanation_image_id' => Attachments::EXPLANATION_ID ) as $column => $meta_key ) {
                    if ( ! array_key_exists( $column, $row ) ) {
                        continue;
                    }
                    $raw = trim( (string) $row[ $column ] );
                    if ( '' === $raw && ! $overwrite_empty ) {
                        continue;
                    }
                    update_post_meta( $existing_pid, $meta_key, max( 0, (int) $raw ) );
                }

                $existing_choice_ids = Attachments::choice_ids( $existing_pid );
                $ids_touched         = false;
                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey   = 'choice_' . $ci;
                    $column = $ckey . '_image_id';
                    if ( ! array_key_exists( $column, $row ) ) {
                        continue;
                    }
                    $raw = trim( (string) $row[ $column ] );
                    if ( '' === $raw && ! $overwrite_empty ) {
                        continue;
                    }
                    $existing_choice_ids[ $ckey ] = max( 0, (int) $raw );
                    $ids_touched                  = true;
                }
                if ( $ids_touched ) {
                    update_post_meta( $existing_pid, Attachments::CHOICE_IDS, $existing_choice_ids );
                }

                // 出典も同じ3通り。問題・解説ぶんは単独の meta なので列ごとに扱う。
                $credit_columns = array(
                    'question_image_credit'        => array( Credits::QUESTION_TEXT, 'text' ),
                    'question_image_credit_url'    => array( Credits::QUESTION_URL, 'url' ),
                    'explanation_image_credit'     => array( Credits::EXPLANATION_TEXT, 'text' ),
                    'explanation_image_credit_url' => array( Credits::EXPLANATION_URL, 'url' ),
                );
                foreach ( $credit_columns as $column => $target ) {
                    if ( ! array_key_exists( $column, $row ) ) {
                        continue;
                    }
                    $raw = trim( (string) $row[ $column ] );
                    if ( '' === $raw && ! $overwrite_empty ) {
                        continue;
                    }
                    $value = 'url' === $target[1] ? esc_url_raw( $raw ) : sanitize_text_field( $raw );
                    update_post_meta( $existing_pid, $target[0], $value );
                }

                // 選択肢ぶんは配列なので、1列ずつ当てて書き戻す。
                $existing_credit_texts = get_post_meta( $existing_pid, Credits::CHOICE_TEXT, true );
                $existing_credit_texts = is_array( $existing_credit_texts ) ? $existing_credit_texts : array();
                $existing_credit_urls  = get_post_meta( $existing_pid, Credits::CHOICE_URL, true );
                $existing_credit_urls  = is_array( $existing_credit_urls ) ? $existing_credit_urls : array();
                $credit_touched        = false;

                for ( $ci = 1; $ci <= 4; $ci++ ) {
                    $ckey = 'choice_' . $ci;
                    foreach ( array( 'credit', 'credit_url' ) as $kind ) {
                        $column = $ckey . '_image_' . $kind;
                        if ( ! array_key_exists( $column, $row ) ) {
                            continue;
                        }
                        $raw = trim( (string) $row[ $column ] );
                        if ( '' === $raw && ! $overwrite_empty ) {
                            continue;
                        }
                        if ( 'credit_url' === $kind ) {
                            $existing_credit_urls[ $ckey ] = esc_url_raw( $raw );
                        } else {
                            $existing_credit_texts[ $ckey ] = sanitize_text_field( $raw );
                        }
                        $credit_touched = true;
                    }
                }
                if ( $credit_touched ) {
                    update_post_meta( $existing_pid, Credits::CHOICE_TEXT, $existing_credit_texts );
                    update_post_meta( $existing_pid, Credits::CHOICE_URL, $existing_credit_urls );
                }

                // taxonomy: certification は CSV 必須カラムなので常に上書き
                wp_set_object_terms( $existing_pid, array( $cert_term_id ), 'ntqengine_cert', false );

                // ntqengine_field: CSV にあれば上書き、空欄なら **既存保持**（overwrite_empty ON でも同じ — 安全のため）
                if ( ! empty( $field_term_ids ) ) {
                    wp_set_object_terms( $existing_pid, $field_term_ids, 'ntqengine_field', false );
                }

                // Phase 3.3: question_bank: CSV にあれば上書き、空欄なら **既存保持**（overwrite_empty でも同じ）
                $bank_slug_u = trim( (string) ( $row['question_bank'] ?? '' ) );
                if ( '' !== $bank_slug_u && ! empty( $bank_term_map[ $bank_slug_u ] ) ) {
                    wp_set_object_terms( $existing_pid, array( (int) $bank_term_map[ $bank_slug_u ] ), 'ntqengine_bank', false );
                }

                $count['updated']++;
                $row_results[] = array(
                    'line_no'     => $line_no,
                    'external_id' => $eid,
                    'action'      => 'updated',
                    'post_id'     => $existing_pid,
                    'message'     => '',
                );
                continue;
            }

            // 想定外の action（保険）
            $count['skipped']++;
            $row_results[] = array(
                'line_no'     => $line_no,
                'external_id' => $eid,
                'action'      => 'skipped',
                'post_id'     => (int) ( $existing_eids[ $eid ] ?? 0 ),
                'message'     => sprintf(
                    /* translators: %s: 不明な action 名 */
                    __( '不明な action: %s', 'neutrope-quiz-engine' ),
                    (string) $r['action']
                ),
            );
        }

        // 完了後、必ず一時ファイル + transient を削除
        $this->cleanup_token( $token, $path );

        return array(
            'count'         => $count,
            'row_results'   => $row_results,
            'created_terms' => $created_terms,
            'term_errors'   => $term_errors,
        );
    }

    /**
     * 各 field slug について「最初に出現した非空の field_label」をマップに集める
     *
     * term 自動作成予定の表示で、slug → name の決定に使う。
     *
     * @param array<int, array<string,string>> $rows
     * @return array<string, string>
     */
    private function build_field_label_map( $rows ) {
        $map = array();
        foreach ( $rows as $row ) {
            $fs_raw = isset( $row['field'] ) ? trim( (string) $row['field'] ) : '';
            $fl_raw = isset( $row['field_label'] ) ? trim( (string) $row['field_label'] ) : '';
            if ( '' === $fs_raw ) {
                continue;
            }
            $slugs  = array_values( array_filter( array_map( 'trim', explode( ',', $fs_raw ) ) ) );
            $labels = '' === $fl_raw ? array() : array_values( array_filter( array_map( 'trim', explode( ',', $fl_raw ) ) ) );
            foreach ( $slugs as $i => $slug ) {
                if ( ! isset( $map[ $slug ] ) || '' === $map[ $slug ] ) {
                    $map[ $slug ] = isset( $labels[ $i ] ) ? $labels[ $i ] : '';
                }
            }
        }
        return $map;
    }

    /**
     * Phase 3.3: question_bank slug → 最初に出現した非空 question_bank_label のマップ
     *
     * @param array<int, array<string,string>> $rows
     * @return array<string, string>
     */
    private function build_question_bank_label_map( $rows ) {
        $map = array();
        foreach ( $rows as $row ) {
            $bs = isset( $row['question_bank'] ) ? trim( (string) $row['question_bank'] ) : '';
            $bl = isset( $row['question_bank_label'] ) ? trim( (string) $row['question_bank_label'] ) : '';
            if ( '' === $bs ) {
                continue;
            }
            if ( ! isset( $map[ $bs ] ) || '' === $map[ $bs ] ) {
                $map[ $bs ] = $bl;
            }
        }
        return $map;
    }

    /**
     * 既知 question_bank slug → 既定 term name のフォールバック辞書
     *
     * @param string $slug
     * @return string
     */
    private function get_default_question_bank_name( $slug ) {
        $dict = array(
            'it-passport-practice' => 'IT パスポート 練習問題',
            'it-passport-mock'     => 'IT パスポート 模擬テスト',
            'g-kentei-practice'    => 'G検定 練習問題',
            'g-kentei-mock'        => 'G検定 模擬テスト',
            'fe-a-practice'        => '基本情報技術者試験 科目A 練習問題',
            'fe-a-mock'            => '基本情報技術者試験 科目A 模擬テスト',
            'fe-b-practice'        => '基本情報技術者試験 科目B 練習問題',
            'fe-b-mock'            => '基本情報技術者試験 科目B 模擬テスト',
        );

        /**
         * 既知 question_bank slug → 既定 term name のマップを差し替える。
         *
         * 既定値は据置（資格ラボ向け辞書）。サイト固有の問題バンク名は本フィルタで
         * 上書き/追加できる。戻り値が配列でない場合は既定辞書にフォールバック。
         *
         * @param array  $dict slug => name の連想配列。
         * @param string $slug 解決対象の slug。
         */
        $filtered = apply_filters( 'ntqengine_default_question_bank_names', $dict, $slug );
        if ( is_array( $filtered ) ) {
            $dict = $filtered;
        }

        return isset( $dict[ $slug ] ) ? $dict[ $slug ] : $slug;
    }

    /* ============================================================
     * レンダリング
     * ============================================================ */

    /**
     * 管理画面 HTML を出力（フォーム + ドライラン結果 + 本実行結果）
     *
     * @param array|null  $dry_run_result ドライラン結果（成功時）
     * @param array|null  $execute_result 本実行結果（成功時）
     * @param string|null $error_message  エラーメッセージ
     * @param array       $options        フォームオプション初期値
     */
    private function render_html( $dry_run_result, $execute_result, $error_message, $options ) {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'CSVインポート', 'neutrope-quiz-engine' ); ?></h1>

            <p>
                <?php esc_html_e( '既存の問題（ql_question）に CSV から一括登録できます。external_id を一意キーとして既存問題を識別します。', 'neutrope-quiz-engine' ); ?>
            </p>
            <p>
                <strong>
                    <?php esc_html_e( 'Phase 3.2.2: ドライラン + 本実行（新規作成のみ）に対応。既存 external_id は skip されます。upsert 更新は Phase 3.2.3 で実装予定です。', 'neutrope-quiz-engine' ); ?>
                </strong>
            </p>

            <div class="notice notice-warning inline">
                <p>
                    <?php esc_html_e( '本実行ボタンを押すと DB に問題（ql_question）と term が新規登録されます。事前にドライランで確認してください。', 'neutrope-quiz-engine' ); ?>
                </p>
                <p>
                    <?php
                    printf(
                        /* translators: %s: max file size */
                        esc_html__( 'ファイル: UTF-8 (BOM 付き対応)、カンマ区切り、ヘッダー行必須。最大 %s、.csv のみ。', 'neutrope-quiz-engine' ),
                        esc_html( size_format( self::MAX_FILE_SIZE ) )
                    );
                    ?>
                </p>
            </div>

            <?php if ( null !== $error_message && '' !== $error_message ) : ?>
                <div class="notice notice-error">
                    <p><?php echo esc_html( $error_message ); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" action="">
                <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr( self::FORM_FIELD_FILE ); ?>">
                                    <?php esc_html_e( 'CSVファイル', 'neutrope-quiz-engine' ); ?>
                                </label>
                            </th>
                            <td>
                                <input type="file"
                                    name="<?php echo esc_attr( self::FORM_FIELD_FILE ); ?>"
                                    id="<?php echo esc_attr( self::FORM_FIELD_FILE ); ?>"
                                    accept=".csv,text/csv"
                                    required>
                                <p class="description">
                                    <?php esc_html_e( 'tools/quiz-migration/output/ 配下のサンプル CSV と同形式。', 'neutrope-quiz-engine' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'オプション', 'neutrope-quiz-engine' ); ?></th>
                            <td>
                                <fieldset>
                                    <label>
                                        <input type="checkbox" name="auto_create_terms" value="1"
                                            <?php checked( ! empty( $options['auto_create_terms'] ) ); ?>>
                                        <?php esc_html_e( '不足 term を自動作成する', 'neutrope-quiz-engine' ); ?>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="checkbox" name="update_existing" value="1"
                                            <?php checked( ! empty( $options['update_existing'] ) ); ?>>
                                        <?php esc_html_e( '既存 external_id を更新する', 'neutrope-quiz-engine' ); ?>
                                    </label>
                                    <p class="description" style="margin-left: 24px;">
                                        <?php esc_html_e( 'OFF の場合、既存 external_id は skip されます。ON の場合、既存問題を CSV 内容で更新します（Phase 3.2.3 で導入）。', 'neutrope-quiz-engine' ); ?>
                                    </p>
                                    <label>
                                        <input type="checkbox" name="preserve_empty" value="1"
                                            <?php checked( ! empty( $options['preserve_empty'] ) ); ?>>
                                        <?php esc_html_e( '空欄カラムは既存値を保持する（推奨）', 'neutrope-quiz-engine' ); ?>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="checkbox" name="overwrite_empty" value="1"
                                            <?php checked( ! empty( $options['overwrite_empty'] ) ); ?>>
                                        <?php esc_html_e( '空欄カラムでも上書きする', 'neutrope-quiz-engine' ); ?>
                                    </label>
                                    <p class="description" style="margin-left: 24px;">
                                        <?php esc_html_e( '※ 必須カラム（external_id / certification / question_body / choice_1 / choice_2 / correct_choice）は空欄ならエラー扱いで policy 無関係。field 空欄上書きは安全のため行いません（既存 term を保持）。', 'neutrope-quiz-engine' ); ?>
                                    </p>
                                </fieldset>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p class="submit">
                    <button type="submit" name="ntqengine_csv_dry_run" class="button button-primary">
                        <?php esc_html_e( 'ドライランで確認', 'neutrope-quiz-engine' ); ?>
                    </button>
                </p>
            </form>

            <?php if ( null !== $execute_result ) : ?>
                <?php $this->render_execute_result( $execute_result ); ?>
            <?php elseif ( null !== $dry_run_result ) : ?>
                <?php $this->render_dry_run_result( $dry_run_result, $options ); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * ドライラン結果を表示 + 本実行フォーム
     *
     * @param array $result  ドライラン結果（'token' を含む）
     * @param array $options フォームオプション初期値
     */
    private function render_dry_run_result( $result, $options ) {
        $count = $result['count'];
        ?>
        <hr>
        <h2><?php esc_html_e( 'ドライラン結果', 'neutrope-quiz-engine' ); ?></h2>

        <h3><?php esc_html_e( '集計', 'neutrope-quiz-engine' ); ?></h3>
        <table class="widefat striped" style="max-width: 520px;">
            <tbody>
                <tr>
                    <th><?php esc_html_e( '総行数', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['total'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '新規作成予定', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['create'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '更新予定', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['update'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'エラー', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <?php if ( $count['error'] > 0 ) : ?>
                            <strong style="color:#c81e1e;"><?php echo esc_html( (string) $count['error'] ); ?></strong>
                        <?php else : ?>
                            <?php echo esc_html( (string) $count['error'] ); ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '警告（情報のみ）', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['warning'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'スキップ', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['skip'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '空欄 explanation', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['empty_explanation'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'correct_choice 範囲外', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['correct_choice_invalid'] ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '選択肢不足（2未満）', 'neutrope-quiz-engine' ); ?></th>
                    <td><?php echo esc_html( (string) $count['choice_insufficient'] ); ?></td>
                </tr>
            </tbody>
        </table>

        <h3><?php esc_html_e( 'term 自動作成予定', 'neutrope-quiz-engine' ); ?></h3>
        <?php
        $tt_cert  = $result['terms_to_create']['ntqengine_cert'];
        $tt_field = $result['terms_to_create']['ntqengine_field'];
        $tt_bank  = isset( $result['terms_to_create']['ntqengine_bank'] )
            ? $result['terms_to_create']['ntqengine_bank']
            : array(); // Phase 3.3
        if ( empty( $tt_cert ) && empty( $tt_field ) && empty( $tt_bank ) ) {
            echo '<p>' . esc_html__( '不足 term はありません（CSVに登場するすべての certification / field / question_bank slug が既に存在）。', 'neutrope-quiz-engine' ) . '</p>';
        } else {
            ?>
            <table class="widefat striped" style="max-width: 600px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'taxonomy', 'neutrope-quiz-engine' ); ?></th>
                        <th><?php esc_html_e( 'slug', 'neutrope-quiz-engine' ); ?></th>
                        <th><?php esc_html_e( '作成予定 name', 'neutrope-quiz-engine' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $tt_cert as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_cert</code></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $tt_field as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_field</code></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $tt_bank as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_bank</code></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description">
                <?php esc_html_e( '⚠️ ドライランの段階では term は実際には作成されません。本実行時に auto_create_terms ON のときのみ作成されます。', 'neutrope-quiz-engine' ); ?>
            </p>
            <?php
        }
        ?>

        <h3>
            <?php
            printf(
                /* translators: %d: row display limit */
                esc_html__( '行ごとの結果（最大 %d 行表示）', 'neutrope-quiz-engine' ),
                (int) self::ROW_DISPLAY_LIMIT
            );
            ?>
        </h3>
        <?php
        $rows  = $result['row_results'];
        $shown = array_slice( $rows, 0, self::ROW_DISPLAY_LIMIT );
        $rest  = max( 0, count( $rows ) - self::ROW_DISPLAY_LIMIT );
        ?>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( '#', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'CSV行', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'external_id', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( '動作', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'エラー / 警告', 'neutrope-quiz-engine' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $shown as $i => $r ) :
                    $action = $r['action'];
                    $color  = '#1f6feb';
                    if ( 'error' === $action ) {
                        $color = '#c81e1e';
                    } elseif ( 'update' === $action ) {
                        $color = '#16a34a';
                    } elseif ( 'skip' === $action ) {
                        $color = '#6b7280';
                    }
                    ?>
                    <tr>
                        <td><?php echo esc_html( (string) ( $i + 1 ) ); ?></td>
                        <td><?php echo esc_html( (string) $r['line_no'] ); ?></td>
                        <td><code><?php echo esc_html( $r['external_id'] ); ?></code></td>
                        <td>
                            <strong style="color:<?php echo esc_attr( $color ); ?>;">
                                <?php echo esc_html( $action ); ?>
                            </strong>
                        </td>
                        <td>
                            <?php if ( ! empty( $r['errors'] ) ) : ?>
                                <span style="color:#c81e1e;">
                                    <?php echo esc_html( implode( ' / ', $r['errors'] ) ); ?>
                                </span>
                                <?php if ( ! empty( $r['warnings'] ) ) : ?><br><?php endif; ?>
                            <?php endif; ?>
                            <?php if ( ! empty( $r['warnings'] ) ) : ?>
                                <span style="color:#b45309;">
                                    <?php echo esc_html( implode( ' / ', $r['warnings'] ) ); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ( $rest > 0 ) : ?>
            <p>
                <em>
                    <?php
                    printf(
                        /* translators: %d: number of additional rows */
                        esc_html__( '他 %d 件 (省略)', 'neutrope-quiz-engine' ),
                        (int) $rest
                    );
                    ?>
                </em>
            </p>
        <?php endif; ?>

        <?php
        // ===========================================
        // 本実行フォーム（Phase 3.2.2）
        // ===========================================
        $token        = isset( $result['token'] ) ? (string) $result['token'] : '';
        $error_count  = isset( $result['count']['error'] ) ? (int) $result['count']['error'] : 0;
        $can_execute  = ( $error_count === 0 && '' !== $token );
        ?>
        <hr>
        <h3><?php esc_html_e( '本実行', 'neutrope-quiz-engine' ); ?></h3>

        <?php
        $update_existing = ! empty( $options['update_existing'] );
        $overwrite_empty = ! empty( $options['overwrite_empty'] );
        ?>

        <div class="notice notice-warning inline">
            <p>
                <strong>
                    <?php esc_html_e( '本実行を押すと WordPress DB に問題（ql_question）と term（ntqengine_cert / ql_field）が新規登録または更新されます。', 'neutrope-quiz-engine' ); ?>
                </strong>
            </p>
            <p>
                <?php if ( $update_existing ) : ?>
                    <?php esc_html_e( '現在のオプション: 既存 external_id は更新（update）されます。空欄カラムの扱い:', 'neutrope-quiz-engine' ); ?>
                    <strong><?php echo $overwrite_empty ? esc_html__( '空欄でも上書き', 'neutrope-quiz-engine' ) : esc_html__( '既存値を保持', 'neutrope-quiz-engine' ); ?></strong>
                    <?php esc_html_e( '。', 'neutrope-quiz-engine' ); ?>
                <?php else : ?>
                    <?php esc_html_e( '現在のオプション: 既存 external_id は skip されます（update_existing OFF）。新規行のみ作成されます。', 'neutrope-quiz-engine' ); ?>
                <?php endif; ?>
            </p>
            <?php if ( $error_count > 0 ) : ?>
                <p style="color:#c81e1e;">
                    <strong>
                        <?php
                        printf(
                            /* translators: %d: error rows */
                            esc_html__( 'エラー行が %d 件あるため、本実行ボタンは無効化されています。CSVを修正して再アップロードしてください。', 'neutrope-quiz-engine' ),
                            (int) $error_count
                        );
                        ?>
                    </strong>
                </p>
            <?php endif; ?>
        </div>

        <form method="post" action="">
            <?php wp_nonce_field( self::NONCE_ACTION_EXECUTE, self::NONCE_FIELD_EXECUTE ); ?>
            <input type="hidden" name="<?php echo esc_attr( self::TOKEN_FORM_FIELD ); ?>" value="<?php echo esc_attr( $token ); ?>">
            <input type="hidden" name="auto_create_terms" value="<?php echo ! empty( $options['auto_create_terms'] ) ? '1' : '0'; ?>">
            <input type="hidden" name="update_existing"   value="<?php echo $update_existing ? '1' : '0'; ?>">
            <input type="hidden" name="preserve_empty"    value="<?php echo ! empty( $options['preserve_empty'] ) ? '1' : '0'; ?>">
            <input type="hidden" name="overwrite_empty"   value="<?php echo $overwrite_empty ? '1' : '0'; ?>">

            <p class="submit">
                <button type="submit" name="ntqengine_csv_execute" class="button button-primary"
                    <?php disabled( ! $can_execute ); ?>>
                    <?php
                    if ( $update_existing ) {
                        esc_html_e( '本実行する（新規作成 + 更新）', 'neutrope-quiz-engine' );
                    } else {
                        esc_html_e( '本実行する（新規作成のみ）', 'neutrope-quiz-engine' );
                    }
                    ?>
                </button>
                <span class="description" style="margin-left:12px;">
                    <?php esc_html_e( 'token は 30 分で期限切れになります。', 'neutrope-quiz-engine' ); ?>
                </span>
            </p>
        </form>
        <?php
    }

    /**
     * 本実行結果を表示
     *
     * @param array $result
     */
    private function render_execute_result( $result ) {
        $count         = $result['count'];
        $created_terms = $result['created_terms'];
        $term_errors   = isset( $result['term_errors'] ) ? (array) $result['term_errors'] : array();
        ?>
        <hr>
        <h2><?php esc_html_e( '本実行結果', 'neutrope-quiz-engine' ); ?></h2>

        <?php $updated_count = isset( $count['updated'] ) ? (int) $count['updated'] : 0; ?>

        <div class="notice notice-success inline">
            <p>
                <?php
                printf(
                    /* translators: 1: total, 2: created, 3: updated, 4: skipped, 5: error */
                    esc_html__( '完了しました。総行数 %1$d / 新規作成 %2$d / 更新 %3$d / skip %4$d / エラー %5$d', 'neutrope-quiz-engine' ),
                    (int) $count['total'],
                    (int) $count['created'],
                    (int) $updated_count,
                    (int) $count['skipped'],
                    (int) $count['error']
                );
                ?>
            </p>
        </div>

        <h3><?php esc_html_e( '集計', 'neutrope-quiz-engine' ); ?></h3>
        <table class="widefat striped" style="max-width: 460px;">
            <tbody>
                <tr><th><?php esc_html_e( '総行数', 'neutrope-quiz-engine' ); ?></th><td><?php echo esc_html( (string) $count['total'] ); ?></td></tr>
                <tr><th><?php esc_html_e( '新規作成', 'neutrope-quiz-engine' ); ?></th><td><strong style="color:#16a34a;"><?php echo esc_html( (string) $count['created'] ); ?></strong></td></tr>
                <tr><th><?php esc_html_e( '更新', 'neutrope-quiz-engine' ); ?></th><td><strong style="color:#1f6feb;"><?php echo esc_html( (string) $updated_count ); ?></strong></td></tr>
                <tr><th><?php esc_html_e( 'skip', 'neutrope-quiz-engine' ); ?></th><td><?php echo esc_html( (string) $count['skipped'] ); ?></td></tr>
                <tr>
                    <th><?php esc_html_e( 'エラー', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <?php if ( $count['error'] > 0 ) : ?>
                            <strong style="color:#c81e1e;"><?php echo esc_html( (string) $count['error'] ); ?></strong>
                        <?php else : ?>
                            <?php echo esc_html( (string) $count['error'] ); ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( '作成した term 件数', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <?php
                        $cert_n  = count( $created_terms['ntqengine_cert'] );
                        $field_n = count( $created_terms['ntqengine_field'] );
                        $bank_n  = isset( $created_terms['ntqengine_bank'] )
                            ? count( $created_terms['ntqengine_bank'] )
                            : 0;
                        printf(
                            'ntqengine_cert: %d / ntqengine_field: %d / ntqengine_bank: %d',
                            (int) $cert_n,
                            (int) $field_n,
                            (int) $bank_n
                        );
                        ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php
        $created_bank = isset( $created_terms['ntqengine_bank'] )
            ? $created_terms['ntqengine_bank']
            : array();
        ?>
        <?php if ( ! empty( $created_terms['ntqengine_cert'] ) || ! empty( $created_terms['ntqengine_field'] ) || ! empty( $created_bank ) ) : ?>
            <h3><?php esc_html_e( '作成された term', 'neutrope-quiz-engine' ); ?></h3>
            <table class="widefat striped" style="max-width: 600px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'taxonomy', 'neutrope-quiz-engine' ); ?></th>
                        <th><?php esc_html_e( 'term_id', 'neutrope-quiz-engine' ); ?></th>
                        <th><?php esc_html_e( 'slug', 'neutrope-quiz-engine' ); ?></th>
                        <th><?php esc_html_e( 'name', 'neutrope-quiz-engine' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $created_terms['ntqengine_cert'] as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_cert</code></td>
                            <td><?php echo esc_html( (string) $t['term_id'] ); ?></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $created_terms['ntqengine_field'] as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_field</code></td>
                            <td><?php echo esc_html( (string) $t['term_id'] ); ?></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ( $created_bank as $t ) : ?>
                        <tr>
                            <td><code>ntqengine_bank</code></td>
                            <td><?php echo esc_html( (string) $t['term_id'] ); ?></td>
                            <td><code><?php echo esc_html( $t['slug'] ); ?></code></td>
                            <td><?php echo esc_html( $t['name'] ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ( ! empty( $term_errors ) ) : ?>
            <h3 style="color:#c81e1e;"><?php esc_html_e( 'term 作成エラー', 'neutrope-quiz-engine' ); ?></h3>
            <ul>
                <?php foreach ( $term_errors as $key => $msg ) : ?>
                    <li><code><?php echo esc_html( $key ); ?></code>: <?php echo esc_html( $msg ); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3>
            <?php
            printf(
                /* translators: %d: row display limit */
                esc_html__( '行ごとの結果（最大 %d 行表示）', 'neutrope-quiz-engine' ),
                (int) self::ROW_DISPLAY_LIMIT
            );
            ?>
        </h3>
        <?php
        $rows  = $result['row_results'];
        $shown = array_slice( $rows, 0, self::ROW_DISPLAY_LIMIT );
        $rest  = max( 0, count( $rows ) - self::ROW_DISPLAY_LIMIT );
        ?>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( '#', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'CSV行', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'external_id', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( '動作', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'post_id', 'neutrope-quiz-engine' ); ?></th>
                    <th><?php esc_html_e( 'メッセージ', 'neutrope-quiz-engine' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $shown as $i => $r ) :
                    $action = $r['action'];
                    $color  = '#1f6feb';
                    if ( 'error' === $action ) {
                        $color = '#c81e1e';
                    } elseif ( 'created' === $action ) {
                        $color = '#16a34a';
                    } elseif ( 'updated' === $action ) {
                        $color = '#1f6feb'; // 青系（Phase 3.2.3）
                    } elseif ( 'skipped' === $action ) {
                        $color = '#6b7280';
                    }
                    $pid = (int) ( $r['post_id'] ?? 0 );
                    ?>
                    <tr>
                        <td><?php echo esc_html( (string) ( $i + 1 ) ); ?></td>
                        <td><?php echo esc_html( (string) $r['line_no'] ); ?></td>
                        <td><code><?php echo esc_html( $r['external_id'] ); ?></code></td>
                        <td>
                            <strong style="color:<?php echo esc_attr( $color ); ?>;">
                                <?php echo esc_html( $action ); ?>
                            </strong>
                        </td>
                        <td>
                            <?php if ( $pid > 0 ) : ?>
                                <a href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>" target="_blank" rel="noopener">
                                    <?php echo esc_html( (string) $pid ); ?>
                                </a>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( (string) ( $r['message'] ?? '' ) ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ( $rest > 0 ) : ?>
            <p>
                <em>
                    <?php
                    printf(
                        /* translators: %d: number of additional rows */
                        esc_html__( '他 %d 件 (省略)', 'neutrope-quiz-engine' ),
                        (int) $rest
                    );
                    ?>
                </em>
            </p>
        <?php endif; ?>

        <p>
            <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=ntqengine_question' ) ); ?>">
                <?php esc_html_e( '問題一覧で確認する', 'neutrope-quiz-engine' ); ?>
            </a>
            <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=ntqengine_question&page=' . self::PAGE_SLUG ) ); ?>">
                <?php esc_html_e( '別のCSVをインポート', 'neutrope-quiz-engine' ); ?>
            </a>
        </p>

        <p class="description">
            <?php esc_html_e( 'Phase 3.2.3: 既存 external_id の更新（upsert）に対応しました。エラー UX 改善 / エラー行 CSV ダウンロードは Phase 3.2.4 予定です。', 'neutrope-quiz-engine' ); ?>
        </p>
        <?php
    }
}
