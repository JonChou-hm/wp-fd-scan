<?php
/**
 * ショートコード（Phase 1: 実出題MVP）
 *
 * Phase 0 では設定値の確認用 仮UI を出力していたが、
 * Phase 1 では実出題UI（DOMの骨組み + 問題データJSON）を出力し、
 * クライアント側 skl-quiz.js が問題提示・採点・結果表示を担う。
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

use WP_Post;
use WP_Query;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Shortcodes
 *
 * - [ntqengine_quiz set="<ID>"]
 * - 対象テストセットの ntqengine_cert と一致する公開済み ntqengine_question を取得
 * - 出題数 / シャッフル / ラベルスタイル / 合格判定 / 解説タイミング / CTA を JSON 化
 * - 各 .skl-quiz は独立インスタンス（同一ページ複数配置に対応）
 */
class Shortcodes {

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * 表示済みの set ID
     *
     * @var int[]
     */
    public $rendered_set_ids = array();

    /**
     * このページに本ショートコードがあるか（assets enqueue 用フォールバック）
     *
     * @var bool
     */
    public $present_on_page = false;

    /**
     * Phase 1 で対応する選択肢の最大数（保存・表示の上限）。
     * Phase 0.2 の choice_max_count と整合させる。N 択化時はここを増やす。
     *
     * @var int
     */
    private $choice_max_count = 4;

    /**
     * @return self
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Questions the site dropped while building the current payload.
     *
     * @var int
     */
    private $skipped_questions = 0;

    /**
     * Image size the current set serves attachment-backed images at.
     *
     * @var string
     */
    private $image_size = Attachments::DEFAULT_SIZE;

    /**
     * コンストラクタ
     */
    private function __construct() {
        // Neutrope Quiz Engine の正式ショートコード。
        // WordPress.org 提出にあたり、短く汎用的だった旧 [ql_quiz] / [nqe_quiz] /
        // [wpqe_quiz] のエイリアス登録は廃止し、固有 prefix の1つに統一する。
        add_shortcode( 'ntqengine_quiz', array( $this, 'render_quiz_shortcode' ) );
    }

    /**
     * [ntqengine_quiz set="<ID>"] のレンダリング
     *
     * @param array $atts
     * @return string
     */
    public function render_quiz_shortcode( $atts ) {
        $atts = shortcode_atts(
            array(
                'set' => '',
            ),
            $atts,
            'ntqengine_quiz'
        );

        // assets enqueue 対象としてフラグ立て
        $this->present_on_page = true;

        $set_id = $this->normalize_set_id_attribute( $atts['set'] );

        // 不正な値は投稿を問い合わせる前に停止する。
        if ( is_wp_error( $set_id ) ) {
            return $this->render_notice(
                __( 'テストセットIDの形式が正しくありません。正の整数を指定してください。', 'neutrope-quiz-engine' )
            );
        }

        $set_post = get_post( $set_id );

        // set ID が存在しない / 別投稿タイプ / 非publish
        if ( ! $set_post || 'ntqengine_quiz_set' !== $set_post->post_type || 'publish' !== $set_post->post_status ) {
            return $this->render_notice(
                sprintf(
                    /* translators: %d: テストセットID */
                    esc_html__( 'テストセット（ID: %d）が見つかりません。', 'neutrope-quiz-engine' ),
                    $set_id
                )
            );
        }

        $this->rendered_set_ids[] = $set_id;

        return $this->render_quiz_app( $set_post );
    }

    /**
     * Normalize and strictly validate the shortcode set attribute.
     *
     * WordPress removes ASCII quotes while parsing shortcode attributes, but
     * typographic quotes remain part of the value. Accept balanced smart quote
     * families around decimal digits and reject every partial numeric value.
     *
     * @param mixed $raw Raw shortcode attribute.
     * @return int|\WP_Error Positive post ID or a validation error.
     */
    private function normalize_set_id_attribute( $raw ) {
        if ( ! is_scalar( $raw ) || is_bool( $raw ) ) {
            return new \WP_Error( 'invalid_quiz_set_id' );
        }

        $value = trim( (string) $raw );
        if ( '' === $value ) {
            return new \WP_Error( 'invalid_quiz_set_id' );
        }

        $matches = array();
        if (
            1 === preg_match( '/\A“([0-9]+)”\z/u', $value, $matches )
            || 1 === preg_match( '/\A”([0-9]+)”\z/u', $value, $matches )
            || 1 === preg_match( '/\A‘([0-9]+)’\z/u', $value, $matches )
            || 1 === preg_match( '/\A’([0-9]+)’\z/u', $value, $matches )
        ) {
            $value = (string) $matches[1];
        }

        if ( 1 !== preg_match( '/\A[0-9]+\z/D', $value ) ) {
            return new \WP_Error( 'invalid_quiz_set_id' );
        }

        $normalized = ltrim( $value, '0' );
        if ( '' === $normalized ) {
            return new \WP_Error( 'invalid_quiz_set_id' );
        }

        $set_id = (int) $normalized;
        if ( $set_id <= 0 || (string) $set_id !== $normalized ) {
            return new \WP_Error( 'invalid_quiz_set_id' );
        }

        return $set_id;
    }

    /**
     * 案内 / エラーメッセージ用の枠を描画
     *
     * @param string $message
     * @return string
     */
    private function render_notice( $message ) {
        return sprintf(
            '<div class="skl-quiz skl-quiz--notice"><p class="skl-quiz__notice">%s</p></div>',
            esc_html( $message )
        );
    }

    /**
     * Phase 1 実出題UI を出力
     *
     * - DOM 骨組み（header / stage / result）
     * - <script type="application/json"> で問題データと設定を埋め込み
     *
     * @param WP_Post $set_post
     * @return string
     */
    private function render_quiz_app( $set_post ) {
        $set_id = (int) $set_post->ID;

        // 設定値の読み取り
        $mode                = (string) get_post_meta( $set_id, 'ql_set_mode', true );
        $question_count      = (int) get_post_meta( $set_id, 'ql_set_question_count', true );
        $time_limit_min      = (int) get_post_meta( $set_id, 'ql_set_time_limit_min', true );
        $pass_mode           = (string) get_post_meta( $set_id, 'ql_set_pass_mode', true );
        $pass_value          = (int) get_post_meta( $set_id, 'ql_set_pass_value', true );
        $shuffle_questions   = '1' === (string) get_post_meta( $set_id, 'ql_set_shuffle_questions', true );
        $shuffle_choices     = '1' === (string) get_post_meta( $set_id, 'ql_set_shuffle_choices', true );
        $show_explanation    = (string) get_post_meta( $set_id, 'ql_set_show_explanation', true );
        $cta_label           = (string) get_post_meta( $set_id, 'ql_set_cta_label', true );
        $cta_url             = (string) get_post_meta( $set_id, 'ql_set_cta_url', true );
        $choice_label_style  = (string) get_post_meta( $set_id, 'ql_set_choice_label_style', true );
        $choice_label_custom = (string) get_post_meta( $set_id, 'ql_set_choice_label_custom', true );
        // Phase 3.9: 表示形式（step / list、デフォルト step）
        $display_mode        = (string) get_post_meta( $set_id, 'ql_set_display_mode', true );
        // Phase 4.0: 分野タブ表示（'1' のとき有効、デフォルト OFF）
        $enable_field_tabs   = '1' === (string) get_post_meta( $set_id, 'ql_set_enable_field_tabs', true );
        // Phase 4.0: 問題上の分野ラベル表示（'1' のとき有効、デフォルト OFF）
        $show_field_label    = '1' === (string) get_post_meta( $set_id, 'ql_set_show_field_label', true );
        $group_minimums      = GroupMinimums::normalize( get_post_meta( $set_id, 'ql_set_group_minimums', true ) );
        // 添付IDから画像を出すときのサイズ。添付IDを使っていない問題には関係しない。
        $this->image_size    = Attachments::image_size( get_post_meta( $set_id, Attachments::SIZE_META, true ) );

        // 既定値補正（Phase 0.2 の許容値と整合）
        if ( ! in_array( $mode, array( 'practice', 'mock' ), true ) ) {
            $mode = 'practice';
        }
        if ( ! in_array( $pass_mode, array( 'percent', 'score', 'none' ), true ) ) {
            $pass_mode = 'none';
        }
        if ( ! in_array( $show_explanation, array( 'each', 'end', 'none' ), true ) ) {
            $show_explanation = 'each';
        }
        if ( ! in_array( $choice_label_style, array( 'alpha', 'kana', 'numeric', 'none', 'custom' ), true ) ) {
            $choice_label_style = 'alpha';
        }
        // Phase 3.9: display_mode のフォールバック（既存 quiz_set が meta 未設定でも step 動作）
        if ( ! in_array( $display_mode, array( 'step', 'list' ), true ) ) {
            $display_mode = 'step';
        }

        // 問題取得（resolved_count = 実際にJSONに載る問題数）
        $questions = $this->get_questions_for_set( $set_post, $question_count );

        if ( empty( $questions ) ) {
            return $this->render_notice(
                __( 'このテストセットに対応する問題がまだ登録されていません。資格種別が一致する公開済みの問題を作成してから再度お試しください。', 'neutrope-quiz-engine' )
            );
        }

        // 論述だけのセットでは、保存値にかかわらず自動の点数・合否を出さない。
        $scorable_count = count(
            array_filter(
                $questions,
                static function ( $question ) {
                    return 'essay' !== (string) ( $question['type'] ?? 'choice' );
                }
            )
        );
        if ( 0 === $scorable_count ) {
            $pass_mode      = 'none';
            $group_minimums = array();
        }
        $attempt_selection_token = AttemptSelection::issue( $set_id, $questions );

        // クライアントへ渡すデータ
        $data = array(
            'version'   => '1.0',
            'set_id'    => $set_id,
            'set_title' => get_the_title( $set_post ),
            'questions' => $questions,
            'settings'  => array(
                'mode'                  => $mode,
                'display_mode'          => $display_mode, // Phase 3.9: step | list
                'question_count_target' => $question_count,
                'question_count_actual' => count( $questions ),
                'time_limit_min'        => $time_limit_min,
                'pass_mode'             => $pass_mode,
                'pass_value'            => $pass_value,
                'shuffle_questions'     => (bool) $shuffle_questions,
                'shuffle_choices'       => (bool) $shuffle_choices,
                'show_explanation'      => $show_explanation,
                'choice_label_style'    => $choice_label_style,
                'choice_label_custom'   => $choice_label_custom,
                'cta_label'             => $cta_label,
                'cta_url'               => $cta_url,
                // Phase 4.0: 分野タブ機能・問題上の分野ラベル
                'enable_field_tabs'     => (bool) $enable_field_tabs,
                'show_field_label'      => (bool) $show_field_label,
                'group_minimums'        => $group_minimums,
                'attempt_selection_token' => $attempt_selection_token,
            ),
        );

        // サイト側が問題を外したときだけ、その数を添える。
        // 外していないセットの出題データは、この機能が入る前と同じ形に保つ。
        // 出題数が目標に届かなくなった場合は、従来どおり少ないまま出す
        // （question_count_target と question_count_actual の差で読める）。
        if ( $this->skipped_questions > 0 ) {
            $data['settings']['skipped_questions'] = (int) $this->skipped_questions;
        }

        // 出典の出し方。**出典を1件も入れていないセットには、このキーを足さない。**
        // 出典を使っていないサイトの出題データを、この機能が入る前と同じ形に保つ。
        $has_credit = false;
        foreach ( $questions as $question ) {
            if ( isset( $question['question_image_credit'] ) || isset( $question['explanation_image_credit'] ) ) {
                $has_credit = true;
                break;
            }
            foreach ( (array) ( $question['choice_images'] ?? array() ) as $choice_image ) {
                if ( '' !== trim( (string) ( $choice_image['credit'] ?? '' ) ) ) {
                    $has_credit = true;
                    break 2;
                }
            }
        }
        if ( $has_credit ) {
            $data['settings']['credit_display'] = Credits::display_mode(
                get_post_meta( $set_id, Credits::DISPLAY_META, true )
            );
        }

        // JSON_HEX_TAG: 文字列中の山括弧を Unicode エスケープ（\uXXXX 形式）に変換し、
        // 「</script>」による script タグ破壊を防ぐ。旧来の str_replace と同じ目的だが
        // wp_json_encode 単独で完結し、JSON.parse 後の値は従来と完全に一致する。
        $json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
        $json       = wp_json_encode( $data, $json_flags );
        if ( false === $json ) {
            return $this->render_notice(
                __( 'クイズデータのエンコードに失敗しました。', 'neutrope-quiz-engine' )
            );
        }

        // インスタンスIDで複数配置の衝突回避
        $instance_id = 'skl-quiz-' . $set_id . '-' . wp_generate_uuid4();

        // メタ表示部の組み立て
        $meta_parts = array();
        $meta_parts[] = sprintf(
            /* translators: %d: 出題数 */
            esc_html__( '出題数 %d 問', 'neutrope-quiz-engine' ),
            count( $questions )
        );
        if ( $time_limit_min > 0 ) {
            $meta_parts[] = sprintf(
                /* translators: %d: 制限時間（分） */
                esc_html__( '制限時間 %d 分', 'neutrope-quiz-engine' ),
                $time_limit_min
            );
        }
        if ( 'percent' === $pass_mode ) {
            $meta_parts[] = sprintf(
                /* translators: %d: 合格ライン（%） */
                esc_html__( '合格ライン %d%%', 'neutrope-quiz-engine' ),
                $pass_value
            );
        } elseif ( 'score' === $pass_mode ) {
            $meta_parts[] = sprintf(
                /* translators: %d: 合格に必要な正答数 */
                esc_html__( '合格ライン %d 問正解', 'neutrope-quiz-engine' ),
                $pass_value
            );
        }

        ob_start();
        ?>
        <div class="skl-quiz" id="<?php echo esc_attr( $instance_id ); ?>" data-skl-quiz-set="<?php echo esc_attr( $set_id ); ?>" data-skl-quiz-display-mode="<?php echo esc_attr( $display_mode ); ?>">
            <header class="skl-quiz__header">
                <p class="skl-quiz__phase-badge"><?php echo esc_html( 'practice' === $mode ? __( '練習問題', 'neutrope-quiz-engine' ) : __( '模擬試験', 'neutrope-quiz-engine' ) ); ?></p>
                <h3 class="skl-quiz__title"><?php echo esc_html( get_the_title( $set_post ) ); ?></h3>
                <p class="skl-quiz__meta"><?php echo esc_html( implode( ' / ', $meta_parts ) ); ?></p>
            </header>

            <!-- Phase 2.2: タイマーバー（time_limit_min > 0 かつ playing 中のみ JS が表示） -->
            <div class="skl-quiz__timer-bar" data-skl-quiz-timer hidden></div>

            <!-- Phase 2.1: 開始画面コンテナ（JS が renderIntro() で内容を埋める） -->
            <div class="skl-quiz__intro" data-skl-quiz-intro hidden></div>

            <div class="skl-quiz__stage" data-skl-quiz-stage>
                <noscript>
                    <p class="skl-quiz__notice"><?php esc_html_e( 'このクイズはJavaScriptを有効にしてご利用ください。', 'neutrope-quiz-engine' ); ?></p>
                </noscript>
            </div>

            <div class="skl-quiz__result" data-skl-quiz-result hidden></div>

            <script type="application/json" class="skl-quiz__data"><?php
                // 出力直前に wp_json_encode を直接 echo（EscapeOutput 対応）。
                // $json_flags の JSON_HEX_TAG で </script> 破壊を防止済み。
                echo wp_json_encode( $data, $json_flags );
            ?></script>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * 対象テストセットと同じ ntqengine_cert を持つ公開済み ntqengine_question を取得
     *
     * - 出題数 0 → 全問
     * - 出題数 N → 最大 N 問
     * - 不正データ（選択肢2未満、正解番号レンジ外）は除外
     * - 並び順は ql_set_shuffle_questions に従う:
     *     - '1' → 有効問題の正規化後にサーバー側でランダム化
     *     - '0' その他 → 空でない ql_external_id ASC、次に未設定／空を投稿ID ASC
     *       で安定ソート（既存CSV問題の順序を保ち、手作成問題も除外しない）。
     *       外部IDの比較は ExternalIdOrder::compare（数字以外が同じIDは
     *       数字を数として比べる。それ以外は従来どおりの文字列比較）
     *
     * @param WP_Post $set_post
     * @param int     $question_count
     * @return array  問題データ配列（JS で扱いやすい形に正規化済み）
     */
    private function get_questions_for_set( $set_post, $question_count ) {
        // サイト側が外した問題の数。1回の描画ごとに数え直す。
        $this->skipped_questions = 0;

        $cert_term_ids = wp_get_object_terms( $set_post->ID, 'ntqengine_cert', array( 'fields' => 'ids' ) );
        if ( is_wp_error( $cert_term_ids ) || empty( $cert_term_ids ) ) {
            return array();
        }

        // Phase 3.3: 問題バンク絞り込み（ql_set_question_bank が空欄なら従来どおり）
        $tax_query = array(
            array(
                'taxonomy' => 'ntqengine_cert',
                'field'    => 'term_id',
                'terms'    => $cert_term_ids,
            ),
        );

        $bank_slug = (string) get_post_meta( $set_post->ID, 'ql_set_question_bank', true );
        if ( '' !== $bank_slug ) {
            // term の存在確認（保険）— 削除済み slug が残っていても落ちないように
            $bank_term = get_term_by( 'slug', $bank_slug, 'ntqengine_bank' );
            if ( $bank_term && ! is_wp_error( $bank_term ) ) {
                $tax_query[] = array(
                    'taxonomy' => 'ntqengine_bank',
                    'field'    => 'slug',
                    'terms'    => array( $bank_slug ),
                );
                // 既存の cert / 新規 bank を AND 条件で組み合わせ
                $tax_query['relation'] = 'AND';
            }
        }

        // Phase FE-4: shuffle_questions=1 のときだけサーバー側でランダム化する。
        // 件数制限は有効問題の正規化後に適用し、無効問題が候補に含まれても
        // 有効母集団が十分なら指定数を必ず返す。
        $shuffle_questions = '1' === (string) get_post_meta( $set_post->ID, 'ql_set_shuffle_questions', true );
        $group_minimums     = GroupMinimums::normalize( get_post_meta( $set_post->ID, 'ql_set_group_minimums', true ) );
        $uses_position_group = (bool) array_filter(
            $group_minimums,
            static function ( $condition ) {
                return 'position' === $condition['source'];
            }
        );

        $args = array(
            'post_type'      => 'ntqengine_question',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'tax_query'      => $tax_query,
            'no_found_rows'  => true,
        );

        if ( ! $shuffle_questions ) {
            // meta_key を指定すると INNER JOIN になり、管理画面で手作成した
            // ql_external_id 未設定の問題が候補から消える。まず全件を取得し、
            // 下で既存の外部ID順を保ったまま安定ソートする。
            $args['orderby'] = 'ID';
            $args['order']   = 'ASC';
        }

        $query     = new WP_Query( $args );
        $questions = array();

        if ( ( ! $shuffle_questions || $uses_position_group ) && count( $query->posts ) > 1 ) {
            usort( $query->posts, array( $this, 'compare_questions_by_external_id' ) );
        }

        foreach ( $query->posts as $post ) {
            $normalized = $this->normalize_question( $post );
            if ( null === $normalized ) {
                continue;
            }
            if ( $uses_position_group ) {
                // Position groups refer to the canonical valid-question order,
                // even when the displayed subset/order is randomized later.
                $normalized['position'] = count( $questions ) + 1;
            }
            $questions[] = $normalized;
        }

        if ( $shuffle_questions && count( $questions ) > 1 ) {
            shuffle( $questions );
        }

        if ( $question_count > 0 ) {
            $questions = array_slice( $questions, 0, $question_count );
        }

        // 足切りの「問題位置」は表示シャッフル前の確定順。再表示やPro保存でも同じ値を使う。
        foreach ( $questions as $position => &$question ) {
            if ( ! isset( $question['position'] ) ) {
                $question['position'] = $position + 1;
            }
        }
        unset( $question );

        return $questions;
    }

    /**
     * シャッフルOFF時の問題順を安定化する。
     *
     * 既存のCSV問題（空でない ql_external_id）は外部ID昇順を保つ。
     * 比較は ExternalIdOrder::compare で、**2つのIDが数字以外は同じときだけ**
     * 数字を数として比べる（`item-2` が `item-10` より前になる）。
     * それ以外は従来どおりの大文字小文字を区別しない文字列比較なので、
     * 文字が違うID同士の並びは変わらない。
     * 管理画面で作成した未設定問題と空文字の問題は、その後ろへ投稿ID順で並べる。
     * 同じ外部IDが重複した場合も投稿IDをタイブレーカーにして順序を固定する。
     *
     * @param WP_Post $left  比較する問題投稿。
     * @param WP_Post $right 比較する問題投稿。
     * @return int
     */
    private function compare_questions_by_external_id( $left, $right ) {
        $left_external_id  = (string) get_post_meta( $left->ID, 'ql_external_id', true );
        $right_external_id = (string) get_post_meta( $right->ID, 'ql_external_id', true );
        $left_has_id       = '' !== $left_external_id;
        $right_has_id      = '' !== $right_external_id;

        if ( $left_has_id !== $right_has_id ) {
            return $left_has_id ? -1 : 1;
        }

        if ( $left_has_id ) {
            // 数字の並びは数として比べる。文字列として比べると
            // `item-10` が `item-2` より前に来て、作者が付けた番号と
            // 並びが食い違う（位置を使う足切りも同じ並びに乗る）。
            $external_id_order = ExternalIdOrder::compare(
                $left_external_id,
                $right_external_id
            );
            if ( 0 !== $external_id_order ) {
                return $external_id_order;
            }
        }

        return (int) $left->ID <=> (int) $right->ID;
    }

    /**
     * 1問分のデータを正規化
     *
     * - choice_1 〜 choice_N が存在すれば正規形式として優先
     * - 正規形式が存在しない場合だけ、数値キーを数値順で集めて配列化
     * - 空文字選択肢はスキップ
     * - 選択肢が 2 未満 / 正解 index がレンジ外なら null（呼び出し側で除外）
     * - body / explanation は wp_kses_post で許容HTMLのみ通す
     *
     * @param WP_Post $post
     * @return array|null
     */
    private function normalize_question( $post ) {
        $question_type = sanitize_key( (string) get_post_meta( $post->ID, 'ql_question_type', true ) );
        if ( 'essay' === $question_type ) {
            return $this->normalize_essay_question( $post );
        }

        $choices_meta = get_post_meta( $post->ID, 'ql_choices', true );
        $choices_meta = is_array( $choices_meta ) ? $choices_meta : array();

        // choice_1 〜 choice_N の順で空でない選択肢を集める。
        // 1件でも正規キーがあれば数値キーとは混ぜず、正規形式を優先する。
        // （N は将来 N 択化を見越して max を choice_max_count + α に拡張可能だが、
        //   Phase 1 は choice_max_count = 4 が前提）
        $max_check         = max( 10, (int) $this->choice_max_count );
        $choice_list       = array();
        $has_named_choices = false;
        foreach ( array_keys( $choices_meta ) as $choice_key ) {
            if ( is_string( $choice_key ) && 1 === preg_match( '/\Achoice_[1-9][0-9]*\z/D', $choice_key ) ) {
                $has_named_choices = true;
                break;
            }
        }

        // 選択肢の画像は、選択肢の文字列とは別に持つ。
        // 文字列は記録と復習シートにそのまま流れるので、そこへ img を入れない。
        //
        // **数値キーだけの旧形式では collect() を呼ばない。** 画像メタだけが
        // choice_1 に残っている問題で、文字の無い選択肢が先頭に1つ増えてしまい、
        // 正解の位置がずれる。
        $image_urls    = get_post_meta( $post->ID, ChoiceImages::URL_META, true );
        $image_alts    = get_post_meta( $post->ID, ChoiceImages::ALT_META, true );
        // 添付IDだけで画像を付けた選択肢も、画像のある選択肢として数える。
        // collect() は URL を見るので、ここで添付IDぶんを補って渡す。
        $image_urls_for_collect = is_array( $image_urls ) ? $image_urls : array();
        if ( $has_named_choices ) {
            foreach ( Attachments::choice_ids( (int) $post->ID ) as $choice_key => $attachment_id ) {
                if ( $attachment_id > 0 && '' === trim( (string) ( $image_urls_for_collect[ $choice_key ] ?? '' ) ) ) {
                    $image_urls_for_collect[ $choice_key ] = '#ntqengine-attachment';
                }
            }
        }
        $collected     = $has_named_choices
            ? ChoiceImages::collect( $choices_meta, $image_urls_for_collect, $image_alts, $max_check )
            : array();
        $choice_images = array();

        // 選択肢画像の出典。collect() と同じ並びで取り、1件も無ければ
        // choice_images の形を 0.7.0 のままにしておく。
        $choice_credits = $has_named_choices
            ? array_values(
                Credits::for_choices(
                    $choices_meta,
                    get_post_meta( $post->ID, Credits::CHOICE_TEXT, true ),
                    get_post_meta( $post->ID, Credits::CHOICE_URL, true ),
                    $max_check
                )
            )
            : array();
        $any_choice_credit = Credits::has_any( $choice_credits );

        $choice_attachment_ids = $has_named_choices ? Attachments::choice_ids( (int) $post->ID ) : array();
        $unavailable_slots     = array();

        foreach ( $collected as $position => $choice ) {
            $choice_list[] = wp_kses_post( $choice['text'] );
            $choice_key    = 'choice_' . ( $position + 1 );
            $resolved      = Attachments::resolve(
                $choice_attachment_ids[ $choice_key ] ?? 0,
                $choice['image_url'],
                $this->image_size,
                $choice_key,
                (int) $post->ID
            );
            if ( $resolved['unavailable'] ) {
                $unavailable_slots[] = $choice_key;
            }
            $entry = array(
                // JSON の値なので HTML entity 化しない。img の属性は JS 側で
                // escHtml() を通す（問題画像・解説画像と同じ扱い）。
                'url' => esc_url_raw( $resolved['url'] ),
                'alt' => sanitize_text_field( $choice['image_alt'] ),
            );
            if ( $any_choice_credit ) {
                $credit                = $choice_credits[ $position ] ?? null;
                $entry['credit']       = is_array( $credit ) ? $credit['text'] : '';
                $entry['credit_url']   = is_array( $credit ) ? $credit['url'] : '';
            }
            $choice_images[] = $entry;
        }

        // 旧形式は 0 始まり / 1 始まりの数値キーを許容する。
        // ql_correct はキー値ではなく、数値順に並べた選択肢の1始まり位置として扱う。
        if ( ! $has_named_choices ) {
            $numeric_choices = array();
            foreach ( $choices_meta as $key => $val ) {
                if ( is_int( $key ) || ( is_string( $key ) && 1 === preg_match( '/\A[0-9]+\z/D', $key ) ) ) {
                    $numeric_choices[ (int) $key ] = $val;
                }
            }
            ksort( $numeric_choices, SORT_NUMERIC );

            // **旧形式の数値キーには画像を付けない。**
            // 画像は choice_1..N の正規キーに紐づくので、数値キーと混ぜると
            // どの選択肢の画像か決められない。文字列だけを従来どおり集める。
            $any_choice_credit = false;
            foreach ( $numeric_choices as $val ) {
                $val = (string) $val;
                if ( '' !== trim( $val ) ) {
                    $choice_list[]   = wp_kses_post( $val );
                    $choice_images[] = array( 'url' => '', 'alt' => '' );
                }
            }
        }

        if ( count( $choice_list ) < 2 ) {
            return null;
        }

        $correct_1based = (int) get_post_meta( $post->ID, 'ql_correct', true );
        $correct_index  = $correct_1based - 1; // 0-indexed for JS
        if ( $correct_index < 0 || $correct_index >= count( $choice_list ) ) {
            return null;
        }

        $explanation = (string) get_post_meta( $post->ID, 'ql_explanation', true );
        $difficulty  = (string) get_post_meta( $post->ID, 'ql_difficulty', true );

        // 問題本文: 短文の改行を <br> 化（wpautop は <p> も付与するが、
        // 問題本文に複数段落入れる前提でないので扱いは控えめに）
        $body_html = wp_kses_post( wpautop( $post->post_content ) );

        // 問題画像・解説画像も、添付IDがあればそちらで解決する。
        $question_image = Attachments::resolve(
            (int) get_post_meta( $post->ID, Attachments::QUESTION_ID, true ),
            (string) get_post_meta( $post->ID, 'ql_question_image_url', true ),
            $this->image_size,
            'question',
            (int) $post->ID
        );
        $explanation_image = Attachments::resolve(
            (int) get_post_meta( $post->ID, Attachments::EXPLANATION_ID, true ),
            (string) get_post_meta( $post->ID, 'ql_explanation_image_url', true ),
            $this->image_size,
            'explanation',
            (int) $post->ID
        );
        if ( $question_image['unavailable'] ) {
            array_unshift( $unavailable_slots, 'question' );
        }
        if ( $explanation_image['unavailable'] ) {
            $unavailable_slots[] = 'explanation';
        }

        // Phase 2.4: ntqengine_field タクソノミー term を fields[] として埋め込み、
        //           クライアント側の分野別正答率集計に使う。
        $question_data = array(
            'id'                  => (int) $post->ID,
            'type'                => 'choice',
            'title'               => get_the_title( $post ),
            'body'                => $body_html,
            'choices'             => array_values( $choice_list ),
            'correct'             => (int) $correct_index, // 0-indexed
            'explanation'         => wp_kses_post( wpautop( $explanation ) ),
            'difficulty'          => sanitize_text_field( $difficulty ),
            // Phase 2.4: 分野別正答率集計用
            'fields'              => $this->get_question_fields( (int) $post->ID ),
            // JSON の値なので HTML entity 化しない。実際の img 属性は JS 側で
            // escHtml() を通す（esc_url() だと & が二重エスケープされる）。
            'question_image_url'  => esc_url_raw( $question_image['url'] ),
            'question_image_alt'  => sanitize_text_field( (string) get_post_meta( $post->ID, 'ql_question_image_alt', true ) ),
            'question_audio_url'  => '',
            'explanation_image_url' => esc_url_raw( $explanation_image['url'] ),
            'explanation_image_alt' => sanitize_text_field( (string) get_post_meta( $post->ID, 'ql_explanation_image_alt', true ) ),
            'explanation_audio_url' => '',
            'essay_rubric'        => '',
        );

        // **画像を1枚も置いていない問題では、このキーを足さない。**
        // 画像を使っていないサイトの出題データを、この機能が入る前と同じ形に保つ。
        if ( ChoiceImages::has_any_image( $collected ) ) {
            $question_data['choice_images'] = array_values( $choice_images );
        }

        // **使えない添付を指している枠があるときだけ、このキーを足す。**
        // サイトはこれを見て、ntqengine_skip_question でその問題ごと外せる
        // （写真が無いと答えようがない問題を、画像なしで出題しないため）。
        if ( $unavailable_slots ) {
            $question_data['images_unavailable'] = array_values( $unavailable_slots );
        }

        // **出典も、入れていない問題にはキーを足さない。**（同じ理由）
        $question_credit    = Credits::question( (int) $post->ID );
        $explanation_credit = Credits::explanation( (int) $post->ID );
        if ( is_array( $question_credit ) ) {
            $question_data['question_image_credit']     = $question_credit['text'];
            $question_data['question_image_credit_url'] = $question_credit['url'];
        }
        if ( is_array( $explanation_credit ) ) {
            $question_data['explanation_image_credit']     = $explanation_credit['text'];
            $question_data['explanation_image_credit_url'] = $explanation_credit['url'];
        }

        /**
         * Filter one normalized question before it is encoded into the public JSON payload.
         *
         * Sites can use this hook to enforce publishing or rights policies for media fields.
         * Returning a non-array value is ignored to preserve the payload contract.
         *
         * @param array<string,mixed> $question_data Normalized question data.
         * @param int                 $post_id       Question post ID.
         */
        $filtered = apply_filters( 'ntqengine_question_data', $question_data, (int) $post->ID );
        $filtered = is_array( $filtered ) ? $filtered : $question_data;

        return $this->maybe_skip_question( $filtered, (int) $post->ID );
    }

    /**
     * Let the site drop one question from this attempt.
     *
     * A site that refuses an image on rights grounds must be able to keep the
     * question out of the quiz, rather than have it asked without the picture
     * it depends on and marked wrong.
     *
     * **This is a hook of its own, not a return value of
     * `ntqengine_question_data`.** That filter keeps the question whenever it
     * is handed anything that is not an array, including null, so a filter
     * that forgets to return cannot start dropping questions on upgrade.
     *
     * A dropped question is absent from everything that follows: the question
     * count, the scoring, the per-field accuracy, the group minimums and the
     * canonical positions. **Positions are numbered over the questions that
     * remain**, so dropping one moves the later ones up, the same way an
     * unpublished question does.
     *
     * @param array $question_data Normalized question data, after the data filter.
     * @param int   $post_id       Question post ID.
     * @return array|null Null when the site dropped the question.
     */
    private function maybe_skip_question( $question_data, $post_id ) {
        /**
         * Filter whether one question is dropped from this attempt.
         *
         * @param bool  $skip          Whether to drop the question. Default false.
         * @param array $question_data Normalized question data.
         * @param int   $post_id       Question post ID.
         */
        $skip = apply_filters( 'ntqengine_skip_question', false, $question_data, $post_id );
        if ( ! $skip ) {
            return $question_data;
        }

        ++$this->skipped_questions;

        return null;
    }

    /**
     * Normalize an unscored essay question.
     *
     * The learner response is created only in the browser. It is never part of
     * this public source payload, the completion event, or Pro persistence.
     *
     * @param WP_Post $post Question post.
     * @return array
     */
    private function normalize_essay_question( $post ) {
        $difficulty = (string) get_post_meta( $post->ID, 'ql_difficulty', true );
        $rubric     = (string) get_post_meta( $post->ID, 'ql_essay_rubric', true );
        $essay_image = Attachments::resolve(
            (int) get_post_meta( $post->ID, Attachments::QUESTION_ID, true ),
            (string) get_post_meta( $post->ID, 'ql_question_image_url', true ),
            $this->image_size,
            'question',
            (int) $post->ID
        );

        $question_data = array(
            'id'                    => (int) $post->ID,
            'type'                  => 'essay',
            'title'                 => get_the_title( $post ),
            'body'                  => wp_kses_post( wpautop( $post->post_content ) ),
            'choices'               => array(),
            'correct'               => null,
            'explanation'           => '',
            'difficulty'            => sanitize_text_field( $difficulty ),
            'fields'                => $this->get_question_fields( (int) $post->ID ),
            'question_image_url'    => esc_url_raw( $essay_image['url'] ),
            'question_image_alt'    => sanitize_text_field( (string) get_post_meta( $post->ID, 'ql_question_image_alt', true ) ),
            'question_audio_url'    => '',
            'explanation_image_url' => '',
            'explanation_image_alt' => '',
            'explanation_audio_url' => '',
            'essay_rubric'          => wp_kses_post( wpautop( $rubric ) ),
        );

        $filtered = apply_filters( 'ntqengine_question_data', $question_data, (int) $post->ID );
        $filtered = is_array( $filtered ) ? $filtered : $question_data;

        return $this->maybe_skip_question( $filtered, (int) $post->ID );
    }

    /**
     * 問題に紐づく ntqengine_field タクソノミーの term を取得し、
     * クライアントへ渡せる軽量な配列に整形する。
     *
     * - term_id 昇順で並ぶ
     * - 取得失敗 / WP_Error / 空 の場合は空配列を返す（落ちない）
     * - name / slug は sanitize して安全な文字列のみ通す
     *
     * @param int $post_id
     * @return array<int, array{id:int, name:string, slug:string}>
     */
    private function get_question_fields( $post_id ) {
        $terms = wp_get_object_terms(
            $post_id,
            'ntqengine_field',
            array(
                'orderby' => 'term_id',
                'order'   => 'ASC',
            )
        );

        if ( is_wp_error( $terms ) || empty( $terms ) || ! is_array( $terms ) ) {
            return array();
        }

        $out = array();
        foreach ( $terms as $term ) {
            if ( ! ( $term instanceof WP_Term ) ) {
                continue;
            }
            $out[] = array(
                'id'   => (int) $term->term_id,
                'name' => sanitize_text_field( (string) $term->name ),
                'slug' => sanitize_title( (string) $term->slug ),
            );
        }

        return $out;
    }
}
