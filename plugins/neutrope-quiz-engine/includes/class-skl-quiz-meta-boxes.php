<?php
/**
 * メタボックス（問題・テストセット）
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class MetaBoxes
 *
 * - ntqengine_question : 選択肢4・正解・解説・難易度
 * - ntqengine_quiz_set : 出題モード・出題数・制限時間・合格判定・シャッフル・解説表示・CTA
 *
 * 重要な設計指針:
 * - 出題数 / 制限時間 / 合格ラインは固定候補ではなく「任意の数値」入力。
 *   0 を許容して「無制限」「全問」等の意味を持たせる。
 */
class MetaBoxes {

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * 難易度の許容値
     *
     * @var array
     */
    private $difficulty_options = array( 'basic', 'standard', 'advanced' );

    /**
     * 問題形式の許容値
     */
    private $question_type_options = array( 'choice', 'essay' );

    /**
     * テストセットモードの許容値
     */
    private $set_mode_options = array( 'practice', 'mock' );

    /**
     * 合格判定モードの許容値
     */
    private $pass_mode_options = array( 'percent', 'score', 'none' );

    /**
     * 解説表示タイミングの許容値
     */
    private $show_explanation_options = array( 'each', 'end', 'none' );

    /**
     * 表示形式（Phase 3.9）
     *
     * - step : 一問ずつ表示し、前後の問題へ移動できる（既存の挙動 + 前へ）
     * - list : 全問を1ページに一覧表示し、まとめて回答できる
     *
     * @var array
     */
    private $display_mode_options = array( 'step', 'list' );

    /**
     * 選択肢ラベルスタイルの許容値
     *
     * - alpha   : A / B / C / D ...
     * - kana    : ア / イ / ウ / エ ...
     * - numeric : 1 / 2 / 3 / 4 ...
     * - none    : ラベルなし（選択肢テキストのみ）
     * - custom  : 任意の文字列（ql_set_choice_label_custom にカンマ区切りで保持）
     *
     * @var array
     */
    private $choice_label_style_options = array( 'alpha', 'kana', 'numeric', 'none', 'custom' );

    /**
     * Phase 1 時点で UI に出す選択肢の最大数（4択前提）。
     * ただし保存処理・データ構造は将来 N択へ拡張できるよう、
     * choice_1 〜 choice_N の配列ループを前提にしている。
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
     * コンストラクタ
     */
    private function __construct() {
        add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
        add_action( 'save_post_ntqengine_question', array( $this, 'save_question' ), 10, 2 );
        add_action( 'save_post_ntqengine_quiz_set', array( $this, 'save_quiz_set' ), 10, 2 );
    }

    /**
     * メタボックスの登録
     */
    public function register_meta_boxes() {
        // 問題用
        add_meta_box(
            'ntqengine_question_meta',
            __( '問題設定', 'neutrope-quiz-engine' ),
            array( $this, 'render_question_meta_box' ),
            'ntqengine_question',
            'normal',
            'high'
        );

        // テストセット用
        add_meta_box(
            'ntqengine_quiz_set_meta',
            __( 'テストセット設定', 'neutrope-quiz-engine' ),
            array( $this, 'render_quiz_set_meta_box' ),
            'ntqengine_quiz_set',
            'normal',
            'high'
        );
    }

    /* ============================================================
     * 問題（ql_question）メタボックス
     * ============================================================ */

    /**
     * Describes one attachment for the editor.
     *
     * The alternative text and the caption are **shown, not used**: a line
     * written for the media library often names the subject, which in a quiz
     * can be the answer. The editor decides what to copy into the question's
     * own fields.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    private function describe_attachment( $attachment_id ) {
        $attachment_id = max( 0, (int) $attachment_id );
        if ( 0 === $attachment_id ) {
            return '';
        }

        if ( ! Attachments::is_usable( $attachment_id ) ) {
            return __( 'この添付は見つからないか、いま公開されていません。このままでは画像は表示されず、保存済みのURLにも戻りません。', 'neutrope-quiz-engine' );
        }

        $alt     = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
        $caption = (string) wp_get_attachment_caption( $attachment_id );
        $parts   = array();
        if ( '' !== trim( $alt ) ) {
            /* translators: %s: alternative text stored on the attachment */
            $parts[] = sprintf( __( 'この添付の代替テキスト: %s', 'neutrope-quiz-engine' ), $alt );
        }
        if ( '' !== trim( $caption ) ) {
            /* translators: %s: caption stored on the attachment */
            $parts[] = sprintf( __( 'キャプション: %s', 'neutrope-quiz-engine' ), $caption );
        }
        if ( ! $parts ) {
            return __( 'この添付には代替テキストもキャプションもありません。', 'neutrope-quiz-engine' );
        }

        return implode( ' / ', $parts ) . __( '（参考表示です。出題に使う文字は上の欄へ自分で入れてください。答えが分かってしまう文をそのまま写さないでください。）', 'neutrope-quiz-engine' );
    }

    /**
     * 問題メタボックスのレンダリング
     *
     * @param WP_Post $post
     */
    public function render_question_meta_box( $post ) {
        wp_nonce_field( 'ntqengine_question_save', 'ntqengine_question_nonce' );

        $choices     = get_post_meta( $post->ID, 'ql_choices', true );
        $choices     = is_array( $choices ) ? $choices : array();
        $correct     = (int) get_post_meta( $post->ID, 'ql_correct', true );
        $explanation = (string) get_post_meta( $post->ID, 'ql_explanation', true );
        $question_type = (string) get_post_meta( $post->ID, 'ql_question_type', true );
        $essay_rubric  = (string) get_post_meta( $post->ID, 'ql_essay_rubric', true );
        $difficulty  = (string) get_post_meta( $post->ID, 'ql_difficulty', true );
        $choice_image_urls = get_post_meta( $post->ID, ChoiceImages::URL_META, true );
        $choice_image_urls = is_array( $choice_image_urls ) ? $choice_image_urls : array();
        $choice_image_alts = get_post_meta( $post->ID, ChoiceImages::ALT_META, true );
        $choice_image_alts = is_array( $choice_image_alts ) ? $choice_image_alts : array();
        $choice_credits = get_post_meta( $post->ID, Credits::CHOICE_TEXT, true );
        $choice_credits = is_array( $choice_credits ) ? $choice_credits : array();
        $choice_credit_urls = get_post_meta( $post->ID, Credits::CHOICE_URL, true );
        $choice_credit_urls = is_array( $choice_credit_urls ) ? $choice_credit_urls : array();
        $question_image_id     = max( 0, (int) get_post_meta( $post->ID, Attachments::QUESTION_ID, true ) );
        $explanation_image_id  = max( 0, (int) get_post_meta( $post->ID, Attachments::EXPLANATION_ID, true ) );
        $choice_image_ids      = Attachments::choice_ids( $post->ID );
        $question_image_credit        = (string) get_post_meta( $post->ID, Credits::QUESTION_TEXT, true );
        $question_image_credit_url    = (string) get_post_meta( $post->ID, Credits::QUESTION_URL, true );
        $explanation_image_credit     = (string) get_post_meta( $post->ID, Credits::EXPLANATION_TEXT, true );
        $explanation_image_credit_url = (string) get_post_meta( $post->ID, Credits::EXPLANATION_URL, true );
        $question_image_url    = (string) get_post_meta( $post->ID, 'ql_question_image_url', true );
        $question_image_alt    = (string) get_post_meta( $post->ID, 'ql_question_image_alt', true );
        $explanation_image_url = (string) get_post_meta( $post->ID, 'ql_explanation_image_url', true );
        $explanation_image_alt = (string) get_post_meta( $post->ID, 'ql_explanation_image_alt', true );

        if ( ! in_array( $difficulty, $this->difficulty_options, true ) ) {
            $difficulty = 'standard';
        }
        if ( ! in_array( $question_type, $this->question_type_options, true ) ) {
            $question_type = 'choice';
        }

        // 正解の範囲は「1 〜 choice_max_count」で動的に判定。
        // 将来 N 択化したときも choice_max_count を増やせばそのまま動く。
        $max = (int) $this->choice_max_count;
        if ( $correct < 1 || $correct > $max ) {
            $correct = 1;
        }

        ?>
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row"><label for="ntqengine_question_type"><?php esc_html_e( '問題形式', 'neutrope-quiz-engine' ); ?></label></th>
                    <td>
                        <select id="ntqengine_question_type" name="ql_question_type">
                            <option value="choice" <?php selected( $question_type, 'choice' ); ?>><?php esc_html_e( '選択式（自動採点）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="essay" <?php selected( $question_type, 'essay' ); ?>><?php esc_html_e( '論述（自己評価・採点なし）', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( '論述は回答欄と自己評価用の観点を表示します。正誤・点数・合否は計算せず、回答本文もサーバーへ送信しません。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>
                <?php
                /*
                 * 選択肢入力 UI
                 * - Phase 1 時点では choice_max_count = 4（4択前提）
                 * - データ保存は choice_1 〜 choice_N のキー付き連想配列
                 * - 表示・保存ともに for ループで処理しており、N択化した時に
                 *   choice_max_count を増やすだけで UI / 保存ともに追従する。
                 * - ラベル「選択肢 N」は管理画面用のラベル。フロント表示の
                 *   選択肢ラベル（A/B/C/D・ア/イ/ウ/エ等）はテストセット側の
                 *   ql_set_choice_label_style で別途指定する。
                 */
                for ( $i = 1; $i <= $max; $i++ ) :
                    $key = 'choice_' . $i;
                ?>
                    <tr>
                        <th scope="row">
                            <label for="ntqengine_choice_<?php echo (int) $i; ?>">
                                <?php
                                /* translators: %d: 選択肢番号 */
                                printf( esc_html__( '選択肢 %d', 'neutrope-quiz-engine' ), (int) $i );
                                ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="ntqengine_choice_<?php echo (int) $i; ?>"
                                name="ql_choices[<?php echo esc_attr( $key ); ?>]"
                                value="<?php echo esc_attr( isset( $choices[ $key ] ) ? $choices[ $key ] : '' ); ?>"
                                class="large-text"
                            />
                            <p class="description">
                                <label for="ntqengine_choice_image_url_<?php echo (int) $i; ?>"><?php esc_html_e( '画像URL', 'neutrope-quiz-engine' ); ?></label>
                                <input
                                    type="url"
                                    id="ntqengine_choice_image_url_<?php echo (int) $i; ?>"
                                    name="ql_choice_image_urls[<?php echo esc_attr( $key ); ?>]"
                                    value="<?php echo esc_attr( isset( $choice_image_urls[ $key ] ) ? $choice_image_urls[ $key ] : '' ); ?>"
                                    class="large-text"
                                />
                                <label for="ntqengine_choice_image_alt_<?php echo (int) $i; ?>"><?php esc_html_e( '画像の代替テキスト', 'neutrope-quiz-engine' ); ?></label>
                                <input
                                    type="text"
                                    id="ntqengine_choice_image_alt_<?php echo (int) $i; ?>"
                                    name="ql_choice_image_alts[<?php echo esc_attr( $key ); ?>]"
                                    value="<?php echo esc_attr( isset( $choice_image_alts[ $key ] ) ? $choice_image_alts[ $key ] : '' ); ?>"
                                    class="large-text"
                                />
                                <label for="ntqengine_choice_image_id_<?php echo (int) $i; ?>"><?php esc_html_e( '画像の添付ID', 'neutrope-quiz-engine' ); ?></label>
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    id="ntqengine_choice_image_id_<?php echo (int) $i; ?>"
                                    name="ql_choice_image_ids[<?php echo esc_attr( $key ); ?>]"
                                    value="<?php echo esc_attr( isset( $choice_image_ids[ $key ] ) && $choice_image_ids[ $key ] > 0 ? $choice_image_ids[ $key ] : '' ); ?>"
                                    class="small-text"
                                />
                                <?php
                                $choice_hint = $this->describe_attachment( isset( $choice_image_ids[ $key ] ) ? $choice_image_ids[ $key ] : 0 );
                                if ( '' !== $choice_hint ) {
                                    echo '<span class="description" style="display:block;">' . esc_html( $choice_hint ) . '</span>';
                                }
                                ?>
                                <label for="ntqengine_choice_image_credit_<?php echo (int) $i; ?>"><?php esc_html_e( '画像の出典', 'neutrope-quiz-engine' ); ?></label>
                                <input
                                    type="text"
                                    id="ntqengine_choice_image_credit_<?php echo (int) $i; ?>"
                                    name="ql_choice_image_credits[<?php echo esc_attr( $key ); ?>]"
                                    value="<?php echo esc_attr( isset( $choice_credits[ $key ] ) ? $choice_credits[ $key ] : '' ); ?>"
                                    class="large-text"
                                />
                                <label for="ntqengine_choice_image_credit_url_<?php echo (int) $i; ?>"><?php esc_html_e( '出典のリンク先', 'neutrope-quiz-engine' ); ?></label>
                                <input
                                    type="url"
                                    id="ntqengine_choice_image_credit_url_<?php echo (int) $i; ?>"
                                    name="ql_choice_image_credit_urls[<?php echo esc_attr( $key ); ?>]"
                                    value="<?php echo esc_attr( isset( $choice_credit_urls[ $key ] ) ? $choice_credit_urls[ $key ] : '' ); ?>"
                                    class="large-text"
                                />
                                <?php esc_html_e( '画像URLを入れると、選択肢に画像が出ます。文字を空にすると画像だけの選択肢になり、代替テキストが記録と復習シートに使われます。出典は入れたときだけ表示され、どこに出すかはテストセットの「出典の表示」で選びます。', 'neutrope-quiz-engine' ); ?>
                            </p>
                        </td>
                    </tr>
                <?php endfor; ?>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_correct">
                            <?php
                            /* translators: %d: 選択肢の最大数 */
                            printf( esc_html__( '正解（1〜%d）', 'neutrope-quiz-engine' ), (int) $max );
                            ?>
                        </label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ntqengine_correct"
                            name="ql_correct"
                            value="<?php echo esc_attr( $correct ); ?>"
                            min="1"
                            max="<?php echo esc_attr( $max ); ?>"
                            step="1"
                            class="small-text"
                        />
                        <p class="description">
                            <?php
                            /* translators: %d: 選択肢の最大数 */
                            printf( esc_html__( '正解の選択肢番号（1〜%d）を入力します。', 'neutrope-quiz-engine' ), (int) $max );
                            ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation"><?php esc_html_e( '解説', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <textarea
                            id="ntqengine_explanation"
                            name="ql_explanation"
                            rows="6"
                            class="large-text"
                        ><?php echo esc_textarea( $explanation ); ?></textarea>
                        <p class="description"><?php esc_html_e( '解説文を入力します。簡単なHTMLは許可されます。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_essay_rubric"><?php esc_html_e( '論述の自己評価観点', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <textarea id="ntqengine_essay_rubric" name="ql_essay_rubric" rows="8" class="large-text"><?php echo esc_textarea( $essay_rubric ); ?></textarea>
                        <p class="description"><?php esc_html_e( '論述で、受検者が操作した後にだけ表示するルーブリック／論点整理です。公式採点や配点を示す欄ではありません。簡単なHTMLを使用できます。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_question_image_id"><?php esc_html_e( '問題画像の添付ID', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="number" min="0" step="1" id="ntqengine_question_image_id" name="ql_question_image_id" value="<?php echo esc_attr( $question_image_id > 0 ? $question_image_id : '' ); ?>" class="small-text" />
                        <p class="description"><?php esc_html_e( 'メディアライブラリの添付IDです。入れるとこちらが使われ、下のURLは使いません。添付が見つからない・公開されていないときは、URLへは戻らず画像を出しません。', 'neutrope-quiz-engine' ); ?></p>
                        <?php
                        $question_hint = $this->describe_attachment( $question_image_id );
                        if ( '' !== $question_hint ) {
                            echo '<p class="description">' . esc_html( $question_hint ) . '</p>';
                        }
                        ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_question_image_url"><?php esc_html_e( '問題画像URL', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="url" id="ntqengine_question_image_url" name="ql_question_image_url" value="<?php echo esc_attr( $question_image_url ); ?>" class="large-text" />
                        <p class="description"><?php esc_html_e( '問題本文の後、選択肢の前に表示する画像URLです。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_question_image_alt"><?php esc_html_e( '問題画像の代替テキスト', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="ntqengine_question_image_alt" name="ql_question_image_alt" value="<?php echo esc_attr( $question_image_alt ); ?>" class="large-text" />
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_question_image_credit"><?php esc_html_e( '問題画像の出典', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="ntqengine_question_image_credit" name="ql_question_image_credit" value="<?php echo esc_attr( $question_image_credit ); ?>" class="large-text" />
                        <p class="description"><?php esc_html_e( '表示する文字をそのまま入れます（例: 撮影: 山田太郎 / CC BY-SA 4.0 / 上下トリミング）。入れたときだけ表示されます。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_question_image_credit_url"><?php esc_html_e( '問題画像の出典リンク先', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="url" id="ntqengine_question_image_credit_url" name="ql_question_image_credit_url" value="<?php echo esc_attr( $question_image_credit_url ); ?>" class="large-text" />
                        <p class="description"><?php esc_html_e( 'ライセンス本文または出典ページのURLです。リンクはこちらで組み、別タブで開きます。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation_image_id"><?php esc_html_e( '解説画像の添付ID', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="number" min="0" step="1" id="ntqengine_explanation_image_id" name="ql_explanation_image_id" value="<?php echo esc_attr( $explanation_image_id > 0 ? $explanation_image_id : '' ); ?>" class="small-text" />
                        <?php
                        $explanation_hint = $this->describe_attachment( $explanation_image_id );
                        if ( '' !== $explanation_hint ) {
                            echo '<p class="description">' . esc_html( $explanation_hint ) . '</p>';
                        }
                        ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation_image_url"><?php esc_html_e( '解説画像URL', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="url" id="ntqengine_explanation_image_url" name="ql_explanation_image_url" value="<?php echo esc_attr( $explanation_image_url ); ?>" class="large-text" />
                        <p class="description"><?php esc_html_e( '解説文の後に表示する画像URLです。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation_image_alt"><?php esc_html_e( '解説画像の代替テキスト', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="ntqengine_explanation_image_alt" name="ql_explanation_image_alt" value="<?php echo esc_attr( $explanation_image_alt ); ?>" class="large-text" />
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation_image_credit"><?php esc_html_e( '解説画像の出典', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="ntqengine_explanation_image_credit" name="ql_explanation_image_credit" value="<?php echo esc_attr( $explanation_image_credit ); ?>" class="large-text" />
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_explanation_image_credit_url"><?php esc_html_e( '解説画像の出典リンク先', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input type="url" id="ntqengine_explanation_image_credit_url" name="ql_explanation_image_credit_url" value="<?php echo esc_attr( $explanation_image_credit_url ); ?>" class="large-text" />
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_difficulty"><?php esc_html_e( '難易度', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_difficulty" name="ql_difficulty">
                            <option value="basic"    <?php selected( $difficulty, 'basic' ); ?>><?php esc_html_e( '基礎', 'neutrope-quiz-engine' ); ?></option>
                            <option value="standard" <?php selected( $difficulty, 'standard' ); ?>><?php esc_html_e( '標準', 'neutrope-quiz-engine' ); ?></option>
                            <option value="advanced" <?php selected( $difficulty, 'advanced' ); ?>><?php esc_html_e( '応用', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php
    }

    /**
     * 問題メタの保存
     *
     * @param int     $post_id
     * @param WP_Post $post
     */
    public function save_question( $post_id, $post ) {
        // nonce チェック
        if ( ! isset( $_POST['ntqengine_question_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['ntqengine_question_nonce'] ) ),
            'ntqengine_question_save'
        ) ) {
            return;
        }

        // 自動保存はスキップ
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // capability チェック
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // 投稿タイプチェック
        if ( 'ntqengine_question' !== $post->post_type ) {
            return;
        }

        // 選択肢（Phase 1 時点では choice_max_count 個 = 4択前提だが、
        //  保存処理は配列ループで実装。将来 N 択化したときは
        //  choice_max_count を増やすだけでそのまま動く構造）
        // 入力直後に要素ごと sanitize（下のループの sanitize_text_field と同値・冪等。
        // PHPCS が追跡できる形にするだけで、保存される値は従来と完全一致する）。
        $raw_choices = isset( $_POST['ql_choices'] ) && is_array( $_POST['ql_choices'] )
            ? array_map( 'sanitize_text_field', wp_unslash( $_POST['ql_choices'] ) )
            : array();

        $max     = (int) $this->choice_max_count;
        $choices = array();
        for ( $i = 1; $i <= $max; $i++ ) {
            $key             = 'choice_' . $i;
            $choices[ $key ] = isset( $raw_choices[ $key ] )
                ? sanitize_text_field( $raw_choices[ $key ] )
                : '';
        }
        update_post_meta( $post_id, 'ql_choices', $choices );

        // 選択肢の画像。**選択肢の文字列には入れない。**
        // URL と代替テキストを別のキーで、choice_1..N に揃えて持つ。
        $raw_urls = isset( $_POST['ql_choice_image_urls'] ) && is_array( $_POST['ql_choice_image_urls'] )
            ? wp_unslash( $_POST['ql_choice_image_urls'] )
            : array();
        $raw_alts = isset( $_POST['ql_choice_image_alts'] ) && is_array( $_POST['ql_choice_image_alts'] )
            ? wp_unslash( $_POST['ql_choice_image_alts'] )
            : array();

        $choice_image_urls = array();
        $choice_image_alts = array();
        for ( $i = 1; $i <= $max; $i++ ) {
            $key                       = 'choice_' . $i;
            $choice_image_urls[ $key ] = isset( $raw_urls[ $key ] )
                ? esc_url_raw( trim( (string) $raw_urls[ $key ] ) )
                : '';
            $choice_image_alts[ $key ] = isset( $raw_alts[ $key ] )
                ? sanitize_text_field( $raw_alts[ $key ] )
                : '';
        }
        update_post_meta( $post_id, ChoiceImages::URL_META, $choice_image_urls );
        update_post_meta( $post_id, ChoiceImages::ALT_META, $choice_image_alts );

        // 選択肢画像の出典。画像と同じ choice_1..N のキーで持つ。
        $raw_credits     = isset( $_POST['ql_choice_image_credits'] ) && is_array( $_POST['ql_choice_image_credits'] )
            ? wp_unslash( $_POST['ql_choice_image_credits'] )
            : array();
        $raw_credit_urls = isset( $_POST['ql_choice_image_credit_urls'] ) && is_array( $_POST['ql_choice_image_credit_urls'] )
            ? wp_unslash( $_POST['ql_choice_image_credit_urls'] )
            : array();

        $choice_credits     = array();
        $choice_credit_urls = array();
        for ( $i = 1; $i <= $max; $i++ ) {
            $key                        = 'choice_' . $i;
            $choice_credits[ $key ]     = isset( $raw_credits[ $key ] )
                ? sanitize_text_field( $raw_credits[ $key ] )
                : '';
            $choice_credit_urls[ $key ] = isset( $raw_credit_urls[ $key ] )
                ? esc_url_raw( trim( (string) $raw_credit_urls[ $key ] ) )
                : '';
        }
        $raw_choice_ids = isset( $_POST['ql_choice_image_ids'] ) && is_array( $_POST['ql_choice_image_ids'] )
            ? wp_unslash( $_POST['ql_choice_image_ids'] )
            : array();
        $choice_image_ids = array();
        for ( $i = 1; $i <= $max; $i++ ) {
            $key                      = 'choice_' . $i;
            $choice_image_ids[ $key ] = isset( $raw_choice_ids[ $key ] ) ? max( 0, (int) $raw_choice_ids[ $key ] ) : 0;
        }
        update_post_meta( $post_id, Attachments::CHOICE_IDS, $choice_image_ids );

        update_post_meta( $post_id, Credits::CHOICE_TEXT, $choice_credits );
        update_post_meta( $post_id, Credits::CHOICE_URL, $choice_credit_urls );

        // 正解（1 〜 choice_max_count）
        $correct = isset( $_POST['ql_correct'] ) ? (int) $_POST['ql_correct'] : 0;
        if ( $correct < 1 || $correct > $max ) {
            $correct = 1;
        }
        update_post_meta( $post_id, 'ql_correct', $correct );

        // 問題形式（未設定の既存問題は選択式）。
        $question_type = isset( $_POST['ql_question_type'] )
            ? sanitize_key( wp_unslash( $_POST['ql_question_type'] ) )
            : 'choice';
        if ( ! in_array( $question_type, $this->question_type_options, true ) ) {
            $question_type = 'choice';
        }
        update_post_meta( $post_id, 'ql_question_type', $question_type );

        // 解説（限定HTML許容）
        $explanation = isset( $_POST['ql_explanation'] )
            ? wp_kses_post( wp_unslash( $_POST['ql_explanation'] ) )
            : '';
        update_post_meta( $post_id, 'ql_explanation', $explanation );

        // 論述の自己評価観点。回答本文とは別で、教材作成者が管理する公開情報。
        $essay_rubric = isset( $_POST['ql_essay_rubric'] )
            ? wp_kses_post( wp_unslash( $_POST['ql_essay_rubric'] ) )
            : '';
        update_post_meta( $post_id, 'ql_essay_rubric', $essay_rubric );

        // 問題・解説画像（URL と代替テキスト）。
        $image_fields = array(
            'ql_question_image_url'    => 'url',
            'ql_question_image_alt'    => 'text',
            'ql_explanation_image_url' => 'url',
            'ql_explanation_image_alt' => 'text',
            // 出典は表示のためのもの。文字とリンクを分けて持つ。
            Credits::QUESTION_TEXT     => 'text',
            Credits::QUESTION_URL      => 'url',
            Credits::EXPLANATION_TEXT  => 'text',
            Credits::EXPLANATION_URL   => 'url',
        );
        // 添付ID。0 以下は「指定なし」として 0 を保存する。
        foreach ( array( 'ql_question_image_id' => Attachments::QUESTION_ID, 'ql_explanation_image_id' => Attachments::EXPLANATION_ID ) as $field => $meta_key ) {
            $raw_id = isset( $_POST[ $field ] ) ? (int) $_POST[ $field ] : 0;
            update_post_meta( $post_id, $meta_key, max( 0, $raw_id ) );
        }

        foreach ( $image_fields as $meta_key => $field_type ) {
            $raw_value = isset( $_POST[ $meta_key ] ) ? wp_unslash( $_POST[ $meta_key ] ) : '';
            $value     = 'url' === $field_type
                ? esc_url_raw( $raw_value )
                : sanitize_text_field( $raw_value );
            update_post_meta( $post_id, $meta_key, $value );
        }

        // 難易度
        $difficulty = isset( $_POST['ql_difficulty'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_difficulty'] ) )
            : 'standard';
        if ( ! in_array( $difficulty, $this->difficulty_options, true ) ) {
            $difficulty = 'standard';
        }
        update_post_meta( $post_id, 'ql_difficulty', $difficulty );
    }

    /* ============================================================
     * テストセット（ql_quiz_set）メタボックス
     * ============================================================ */

    /**
     * テストセットメタボックスのレンダリング
     *
     * @param WP_Post $post
     */
    public function render_quiz_set_meta_box( $post ) {
        wp_nonce_field( 'ntqengine_quiz_set_save', 'ntqengine_quiz_set_nonce' );

        $mode               = (string) get_post_meta( $post->ID, 'ql_set_mode', true );
        $question_count     = (int) get_post_meta( $post->ID, 'ql_set_question_count', true );
        $time_limit_min     = (int) get_post_meta( $post->ID, 'ql_set_time_limit_min', true );
        $pass_mode          = (string) get_post_meta( $post->ID, 'ql_set_pass_mode', true );
        $pass_value         = (int) get_post_meta( $post->ID, 'ql_set_pass_value', true );
        $shuffle_questions  = (string) get_post_meta( $post->ID, 'ql_set_shuffle_questions', true );
        $shuffle_choices    = (string) get_post_meta( $post->ID, 'ql_set_shuffle_choices', true );
        $show_explanation   = (string) get_post_meta( $post->ID, 'ql_set_show_explanation', true );
        $credit_display     = Credits::display_mode( get_post_meta( $post->ID, Credits::DISPLAY_META, true ) );
        $image_size         = Attachments::image_size( get_post_meta( $post->ID, Attachments::SIZE_META, true ) );
        $cta_label          = (string) get_post_meta( $post->ID, 'ql_set_cta_label', true );
        $cta_url            = (string) get_post_meta( $post->ID, 'ql_set_cta_url', true );
        $choice_label_style = (string) get_post_meta( $post->ID, 'ql_set_choice_label_style', true );
        $choice_label_custom = (string) get_post_meta( $post->ID, 'ql_set_choice_label_custom', true );
        $question_bank      = (string) get_post_meta( $post->ID, 'ql_set_question_bank', true );
        // Phase 3.9: 表示形式（step / list、デフォルト step）
        $display_mode       = (string) get_post_meta( $post->ID, 'ql_set_display_mode', true );
        // Phase 4.0: 分野タブ表示（'1' で ON、デフォルト OFF）
        $enable_field_tabs  = (string) get_post_meta( $post->ID, 'ql_set_enable_field_tabs', true );
        // Phase 4.0: 問題上の分野ラベル表示（'1' で ON、デフォルト OFF）
        $show_field_label   = (string) get_post_meta( $post->ID, 'ql_set_show_field_label', true );
        $group_minimums     = GroupMinimums::normalize( get_post_meta( $post->ID, 'ql_set_group_minimums', true ) );
        $group_rows         = $group_minimums;
        $group_rows[]       = array( 'label' => '', 'source' => 'field', 'selector' => '', 'mode' => 'score', 'value' => 0 );

        // Phase 3.3: 問題バンク term の一覧を取得（select 用）
        $bank_terms = get_terms( array(
            'taxonomy'   => 'ntqengine_bank',
            'hide_empty' => false,
        ) );
        if ( is_wp_error( $bank_terms ) ) {
            $bank_terms = array();
        }

        if ( ! in_array( $mode, $this->set_mode_options, true ) ) {
            $mode = 'practice';
        }
        if ( ! in_array( $pass_mode, $this->pass_mode_options, true ) ) {
            $pass_mode = 'none';
        }
        if ( ! in_array( $show_explanation, $this->show_explanation_options, true ) ) {
            $show_explanation = 'each';
        }
        if ( ! in_array( $choice_label_style, $this->choice_label_style_options, true ) ) {
            $choice_label_style = 'alpha';
        }
        // Phase 3.9: display_mode 既定補正
        if ( ! in_array( $display_mode, $this->display_mode_options, true ) ) {
            $display_mode = 'step';
        }

        ?>
        <table class="form-table" role="presentation">
            <tbody>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_mode"><?php esc_html_e( 'モード', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_mode" name="ql_set_mode">
                            <option value="practice" <?php selected( $mode, 'practice' ); ?>><?php esc_html_e( '練習問題', 'neutrope-quiz-engine' ); ?></option>
                            <option value="mock"     <?php selected( $mode, 'mock' ); ?>><?php esc_html_e( '模擬試験', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_display_mode"><?php esc_html_e( '表示形式', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_display_mode" name="ql_set_display_mode">
                            <option value="step" <?php selected( $display_mode, 'step' ); ?>><?php esc_html_e( '一問ずつ表示', 'neutrope-quiz-engine' ); ?></option>
                            <option value="list" <?php selected( $display_mode, 'list' ); ?>><?php esc_html_e( '全問一覧表示', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                        <p class="description">
                            <?php esc_html_e( '一問ずつ表示: 1問ずつ表示し、前後の問題へ移動できます。', 'neutrope-quiz-engine' ); ?><br>
                            <?php esc_html_e( '全問一覧表示: すべての問題を1ページに表示し、まとめて回答できます。', 'neutrope-quiz-engine' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( '分野タブを表示する', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                name="ql_set_enable_field_tabs"
                                value="1"
                                <?php checked( $enable_field_tabs, '1' ); ?>
                            />
                            <?php esc_html_e( '全問一覧表示モードのとき、各問題の分野（ql_field）でフィルタするタブを表示する', 'neutrope-quiz-engine' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( '表示形式が「全問一覧表示」のときのみ効果があります。タブ切替は JavaScript のみで完結し、回答状態・採点には影響しません。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( '問題上に分野名を表示する', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                name="ql_set_show_field_label"
                                value="1"
                                <?php checked( $show_field_label, '1' ); ?>
                            />
                            <?php esc_html_e( '各問題の上に、その問題の分野（ql_field）名を表示する', 'neutrope-quiz-engine' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( '一問ずつ表示・全問一覧表示の両方で有効。複数分野が紐づく問題はカンマ区切りで表示します。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_question_count"><?php esc_html_e( '出題数', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ntqengine_set_question_count"
                            name="ql_set_question_count"
                            value="<?php echo esc_attr( $question_count ); ?>"
                            min="0"
                            step="1"
                            class="small-text"
                        />
                        <p class="description"><?php esc_html_e( '任意の数値を指定。0 で「条件に合う全問」を出題します。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_time_limit_min"><?php esc_html_e( '制限時間（分）', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ntqengine_set_time_limit_min"
                            name="ql_set_time_limit_min"
                            value="<?php echo esc_attr( $time_limit_min ); ?>"
                            min="0"
                            step="1"
                            class="small-text"
                        />
                        <p class="description"><?php esc_html_e( '任意の数値（分単位）。0 で「制限時間なし」になります。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_question_bank"><?php esc_html_e( '問題バンク', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_question_bank" name="ql_set_question_bank">
                            <option value="" <?php selected( $question_bank, '' ); ?>>
                                <?php esc_html_e( '— 未選択（問題バンクで絞り込まない）—', 'neutrope-quiz-engine' ); ?>
                            </option>
                            <?php foreach ( $bank_terms as $bt ) : ?>
                                <option value="<?php echo esc_attr( $bt->slug ); ?>" <?php selected( $question_bank, $bt->slug ); ?>>
                                    <?php echo esc_html( $bt->name . ' (' . $bt->slug . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            <?php esc_html_e( '練習問題用・模擬テスト用など、出題対象の問題グループを絞り込めます。未選択の場合は従来どおり資格・分野条件のみで出題します。', 'neutrope-quiz-engine' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_pass_mode"><?php esc_html_e( '合格判定モード', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_pass_mode" name="ql_set_pass_mode">
                            <option value="percent" <?php selected( $pass_mode, 'percent' ); ?>><?php esc_html_e( '正答率（%）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="score"   <?php selected( $pass_mode, 'score' ); ?>><?php esc_html_e( '正答数（1問1点）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="none"    <?php selected( $pass_mode, 'none' ); ?>><?php esc_html_e( '合格判定なし', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_pass_value"><?php esc_html_e( '合格ライン（任意の数値）', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ntqengine_set_pass_value"
                            name="ql_set_pass_value"
                            value="<?php echo esc_attr( $pass_value ); ?>"
                            min="0"
                            step="1"
                            class="small-text"
                        />
                        <p class="description"><?php esc_html_e( '正答率では「%」、正答数では「何問正解したか」と比較します。問題ごとの配点や100点換算は行いません。合格判定なしの場合は無視されます。', 'neutrope-quiz-engine' ); ?></p>
                        <?php
                        // 「100点満点中60点」のつもりで 60 を入れると「60問正解」になる。
                        // 設定画面では見えないまま合否に出るので、保存済みの値が
                        // その形になっていたらここで知らせる（判定は変えない）。
                        if ( 'score' === $pass_mode && $question_count > 0 && $pass_value > 0 ) :
                            if ( $pass_value > $question_count ) :
                                ?>
                                <p class="description" style="color:#b32d2e;">
                                    <?php
                                    printf(
                                        /* translators: 1: saved threshold, 2: question count */
                                        esc_html__( '合格ラインが %1$d 問正解ですが、出題数は %2$d 問です。この設定では合格できません。', 'neutrope-quiz-engine' ),
                                        (int) $pass_value,
                                        (int) $question_count
                                    );
                                    ?>
                                </p>
                            <?php elseif ( $pass_value === $question_count ) : ?>
                                <p class="description" style="color:#b32d2e;">
                                    <?php
                                    printf(
                                        /* translators: 1: saved threshold */
                                        esc_html__( '合格ラインが出題数と同じ %1$d 問正解です。全問正解しないと合格になりません。得点（100点満点など）のつもりで入れていないか確認してください。', 'neutrope-quiz-engine' ),
                                        (int) $pass_value
                                    );
                                    ?>
                                </p>
                                <?php
                            endif;
                        endif;
                        ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'グループ別の下限（足切り）', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <p class="description"><?php esc_html_e( '全体の合格ラインに加えるAND条件です。未設定なら従来どおりです。正答数は1問1点で、配点・重み付けや論述採点は行いません。', 'neutrope-quiz-engine' ); ?></p>
                        <table class="widefat striped" style="max-width:1100px;margin-top:8px;">
                            <thead><tr>
                                <th><?php esc_html_e( '表示名', 'neutrope-quiz-engine' ); ?></th>
                                <th><?php esc_html_e( '区切り方', 'neutrope-quiz-engine' ); ?></th>
                                <th><?php esc_html_e( '対象', 'neutrope-quiz-engine' ); ?></th>
                                <th><?php esc_html_e( '下限', 'neutrope-quiz-engine' ); ?></th>
                                <th><span class="screen-reader-text"><?php esc_html_e( '操作', 'neutrope-quiz-engine' ); ?></span></th>
                            </tr></thead>
                            <tbody data-ntqengine-group-rows>
                                <?php foreach ( $group_rows as $group_index => $group ) : ?>
                                    <tr data-ntqengine-group-row>
                                        <td><input type="text" name="ql_set_group_minimums[<?php echo (int) $group_index; ?>][label]" value="<?php echo esc_attr( $group['label'] ); ?>" placeholder="<?php esc_attr_e( '例: 問1・2', 'neutrope-quiz-engine' ); ?>" /></td>
                                        <td><select name="ql_set_group_minimums[<?php echo (int) $group_index; ?>][source]">
                                            <option value="field" <?php selected( $group['source'], 'field' ); ?>><?php esc_html_e( '分野', 'neutrope-quiz-engine' ); ?></option>
                                            <option value="position" <?php selected( $group['source'], 'position' ); ?>><?php esc_html_e( '問題位置', 'neutrope-quiz-engine' ); ?></option>
                                        </select></td>
                                        <td><input type="text" name="ql_set_group_minimums[<?php echo (int) $group_index; ?>][selector]" value="<?php echo esc_attr( $group['selector'] ); ?>" placeholder="history または 1-2,5" /></td>
                                        <td><select name="ql_set_group_minimums[<?php echo (int) $group_index; ?>][mode]">
                                            <option value="score" <?php selected( $group['mode'], 'score' ); ?>><?php esc_html_e( '正答数', 'neutrope-quiz-engine' ); ?></option>
                                            <option value="percent" <?php selected( $group['mode'], 'percent' ); ?>><?php esc_html_e( '正答率（%）', 'neutrope-quiz-engine' ); ?></option>
                                        </select> <input type="number" min="0" max="10000" step="1" class="small-text" name="ql_set_group_minimums[<?php echo (int) $group_index; ?>][value]" value="<?php echo esc_attr( $group['value'] ); ?>" /></td>
                                        <td><button type="button" class="button-link-delete" data-ntqengine-group-remove><?php esc_html_e( '削除', 'neutrope-quiz-engine' ); ?></button></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p><button type="button" class="button" data-ntqengine-group-add><?php esc_html_e( '条件を追加', 'neutrope-quiz-engine' ); ?></button></p>
                        <p class="description"><?php esc_html_e( '分野はタームslug（複数はカンマ区切り）、問題位置はセットの確定順を 1-2,5 のように指定します。表示シャッフル後もこの確定位置は変わりません。対象問題が0件の条件は未達になります。', 'neutrope-quiz-engine' ); ?></p>
                        <template data-ntqengine-group-template>
                            <tr data-ntqengine-group-row>
                                <td><input type="text" name="ql_set_group_minimums[__INDEX__][label]" value="" placeholder="<?php esc_attr_e( '例: 問1・2', 'neutrope-quiz-engine' ); ?>" /></td>
                                <td><select name="ql_set_group_minimums[__INDEX__][source]"><option value="field"><?php esc_html_e( '分野', 'neutrope-quiz-engine' ); ?></option><option value="position"><?php esc_html_e( '問題位置', 'neutrope-quiz-engine' ); ?></option></select></td>
                                <td><input type="text" name="ql_set_group_minimums[__INDEX__][selector]" value="" placeholder="history または 1-2,5" /></td>
                                <td><select name="ql_set_group_minimums[__INDEX__][mode]"><option value="score"><?php esc_html_e( '正答数', 'neutrope-quiz-engine' ); ?></option><option value="percent"><?php esc_html_e( '正答率（%）', 'neutrope-quiz-engine' ); ?></option></select> <input type="number" min="0" max="10000" step="1" class="small-text" name="ql_set_group_minimums[__INDEX__][value]" value="0" /></td>
                                <td><button type="button" class="button-link-delete" data-ntqengine-group-remove><?php esc_html_e( '削除', 'neutrope-quiz-engine' ); ?></button></td>
                            </tr>
                        </template>
                        <script>
                        (function () {
                            var box = document.currentScript.parentNode;
                            var rows = box.querySelector('[data-ntqengine-group-rows]');
                            var template = box.querySelector('[data-ntqengine-group-template]');
                            var add = box.querySelector('[data-ntqengine-group-add]');
                            function bindRemove(scope) {
                                var buttons = scope.querySelectorAll('[data-ntqengine-group-remove]');
                                for (var i = 0; i < buttons.length; i++) {
                                    buttons[i].onclick = function () { this.closest('tr').remove(); };
                                }
                            }
                            bindRemove(box);
                            add.addEventListener('click', function () {
                                var index = rows.querySelectorAll('tr').length + Date.now();
                                rows.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, index));
                                bindRemove(rows.lastElementChild);
                            });
                        })();
                        </script>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( '出題順シャッフル', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                name="ql_set_shuffle_questions"
                                value="1"
                                <?php checked( $shuffle_questions, '1' ); ?>
                            />
                            <?php esc_html_e( '問題の出題順をランダムにする', 'neutrope-quiz-engine' ); ?>
                        </label>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( '選択肢シャッフル', 'neutrope-quiz-engine' ); ?></th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                name="ql_set_shuffle_choices"
                                value="1"
                                <?php checked( $shuffle_choices, '1' ); ?>
                            />
                            <?php esc_html_e( '各問の選択肢順をランダムにする', 'neutrope-quiz-engine' ); ?>
                        </label>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_choice_label_style"><?php esc_html_e( '選択肢ラベル', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_choice_label_style" name="ql_set_choice_label_style">
                            <option value="alpha"   <?php selected( $choice_label_style, 'alpha' ); ?>><?php esc_html_e( 'A / B / C / D（英字）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="kana"    <?php selected( $choice_label_style, 'kana' ); ?>><?php esc_html_e( 'ア / イ / ウ / エ（カタカナ）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="numeric" <?php selected( $choice_label_style, 'numeric' ); ?>><?php esc_html_e( '1 / 2 / 3 / 4（数字）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="none"    <?php selected( $choice_label_style, 'none' ); ?>><?php esc_html_e( 'ラベルなし（選択肢テキストのみ）', 'neutrope-quiz-engine' ); ?></option>
                            <option value="custom"  <?php selected( $choice_label_style, 'custom' ); ?>><?php esc_html_e( 'カスタム（下に入力）', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( '選択肢の先頭に表示するラベル形式を選択します。資格試験の慣例に合わせて変更できます。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_choice_label_custom"><?php esc_html_e( 'カスタムラベル（カンマ区切り）', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="text"
                            id="ntqengine_set_choice_label_custom"
                            name="ql_set_choice_label_custom"
                            value="<?php echo esc_attr( $choice_label_custom ); ?>"
                            class="regular-text"
                            placeholder="①,②,③,④"
                        />
                        <p class="description"><?php esc_html_e( '選択肢ラベルで「カスタム」を選んだ場合のみ使用。選択肢の数だけカンマ区切りで入力します（例: ①,②,③,④）。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_show_explanation"><?php esc_html_e( '解説表示', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_show_explanation" name="ql_set_show_explanation">
                            <option value="each" <?php selected( $show_explanation, 'each' ); ?>><?php esc_html_e( '1問ごとに表示', 'neutrope-quiz-engine' ); ?></option>
                            <option value="end"  <?php selected( $show_explanation, 'end' ); ?>><?php esc_html_e( '最後にまとめて表示', 'neutrope-quiz-engine' ); ?></option>
                            <option value="none" <?php selected( $show_explanation, 'none' ); ?>><?php esc_html_e( '表示しない', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_image_size"><?php esc_html_e( '画像サイズ（添付IDのとき）', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_image_size" name="ql_set_image_size">
                            <?php foreach ( Attachments::size_choices() as $size_choice ) : ?>
                                <option value="<?php echo esc_attr( $size_choice ); ?>" <?php selected( $image_size, $size_choice ); ?>><?php echo esc_html( $size_choice ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( '添付IDで指定した画像を、どのサイズで表示するかです。URLで指定した画像には関係しません。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_credit_display"><?php esc_html_e( '出典の表示', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <select id="ntqengine_set_credit_display" name="ql_set_credit_display">
                            <option value="figure" <?php selected( $credit_display, 'figure' ); ?>><?php esc_html_e( '画像のすぐ下に出す', 'neutrope-quiz-engine' ); ?></option>
                            <option value="after_answer" <?php selected( $credit_display, 'after_answer' ); ?>><?php esc_html_e( '回答後に解説とまとめて出す', 'neutrope-quiz-engine' ); ?></option>
                            <option value="off" <?php selected( $credit_display, 'off' ); ?>><?php esc_html_e( 'クイズ内には出さない', 'neutrope-quiz-engine' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( '出典を入れた画像をどこに出すかを選びます。撮影者名や出典ページ名から答えが割れる場合は「回答後に解説とまとめて出す」を選びます。「クイズ内には出さない」は、サイト側が別の場所にまとめて出す場合に使います（出典を1件も入れていないセットでは、どれを選んでも表示は変わりません）。', 'neutrope-quiz-engine' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_cta_label"><?php esc_html_e( '結果画面 CTA テキスト', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="text"
                            id="ntqengine_set_cta_label"
                            name="ql_set_cta_label"
                            value="<?php echo esc_attr( $cta_label ); ?>"
                            class="regular-text"
                        />
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ntqengine_set_cta_url"><?php esc_html_e( '結果画面 CTA URL', 'neutrope-quiz-engine' ); ?></label>
                    </th>
                    <td>
                        <input
                            type="text"
                            id="ntqengine_set_cta_url"
                            name="ql_set_cta_url"
                            value="<?php echo esc_attr( $cta_url ); ?>"
                            class="regular-text code"
                            placeholder="/your-landing-page/  または  https://example.com/page/"
                        />
                        <p class="description">
                            <?php esc_html_e( '相対URL（例: /your-landing-page/）と絶対URL（例: https://example.com/page/）の両方を入力できます。javascript: / data: などの危険なスキームや protocol-relative URL（//... ）は保存時に拒否されます。', 'neutrope-quiz-engine' ); ?>
                        </p>
                    </td>
                </tr>

            </tbody>
        </table>
        <?php
    }

    /**
     * テストセットメタの保存
     *
     * @param int     $post_id
     * @param WP_Post $post
     */
    public function save_quiz_set( $post_id, $post ) {
        // nonce チェック
        if ( ! isset( $_POST['ntqengine_quiz_set_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['ntqengine_quiz_set_nonce'] ) ),
            'ntqengine_quiz_set_save'
        ) ) {
            return;
        }

        // 自動保存スキップ
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // capability チェック
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // 投稿タイプチェック
        if ( 'ntqengine_quiz_set' !== $post->post_type ) {
            return;
        }

        // モード
        $mode = isset( $_POST['ql_set_mode'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_mode'] ) )
            : 'practice';
        if ( ! in_array( $mode, $this->set_mode_options, true ) ) {
            $mode = 'practice';
        }
        update_post_meta( $post_id, 'ql_set_mode', $mode );

        // Phase 3.9: 表示形式（step / list、step がデフォルト・後方互換）
        $display_mode = isset( $_POST['ql_set_display_mode'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_display_mode'] ) )
            : 'step';
        if ( ! in_array( $display_mode, $this->display_mode_options, true ) ) {
            $display_mode = 'step';
        }
        update_post_meta( $post_id, 'ql_set_display_mode', $display_mode );

        // Phase 4.0: 分野タブ表示（1=表示 / 0=非表示）
        $enable_field_tabs = ! empty( $_POST['ql_set_enable_field_tabs'] ) ? '1' : '0';
        update_post_meta( $post_id, 'ql_set_enable_field_tabs', $enable_field_tabs );

        // Phase 4.0: 問題上の分野ラベル表示（1=表示 / 0=非表示）
        $show_field_label = ! empty( $_POST['ql_set_show_field_label'] ) ? '1' : '0';
        update_post_meta( $post_id, 'ql_set_show_field_label', $show_field_label );

        // 出題数（任意の数値、0=全問）
        $question_count = isset( $_POST['ql_set_question_count'] ) ? (int) $_POST['ql_set_question_count'] : 0;
        if ( $question_count < 0 ) {
            $question_count = 0;
        }
        update_post_meta( $post_id, 'ql_set_question_count', $question_count );

        // 制限時間（任意の分、0=無制限）
        $time_limit_min = isset( $_POST['ql_set_time_limit_min'] ) ? (int) $_POST['ql_set_time_limit_min'] : 0;
        if ( $time_limit_min < 0 ) {
            $time_limit_min = 0;
        }
        update_post_meta( $post_id, 'ql_set_time_limit_min', $time_limit_min );

        // Phase 3.3: 問題バンク（slug 保存、空欄なら絞り込みなし）
        $question_bank = isset( $_POST['ql_set_question_bank'] )
            ? sanitize_title( wp_unslash( (string) $_POST['ql_set_question_bank'] ) )
            : '';
        // 念のため、実在する term slug 以外は空欄にフォールバック
        if ( '' !== $question_bank ) {
            $bank_term = get_term_by( 'slug', $question_bank, 'ntqengine_bank' );
            if ( ! $bank_term || is_wp_error( $bank_term ) ) {
                $question_bank = '';
            }
        }
        update_post_meta( $post_id, 'ql_set_question_bank', $question_bank );

        // 合格判定モード
        $pass_mode = isset( $_POST['ql_set_pass_mode'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_pass_mode'] ) )
            : 'none';
        if ( ! in_array( $pass_mode, $this->pass_mode_options, true ) ) {
            $pass_mode = 'none';
        }
        update_post_meta( $post_id, 'ql_set_pass_mode', $pass_mode );

        // 合格ライン（任意の数値）
        $pass_value = isset( $_POST['ql_set_pass_value'] ) ? (int) $_POST['ql_set_pass_value'] : 0;
        if ( $pass_value < 0 ) {
            $pass_value = 0;
        }
        update_post_meta( $post_id, 'ql_set_pass_value', $pass_value );

        // グループ別の下限。空行や不正な条件は正規化時に除外する。
        $group_minimums = isset( $_POST['ql_set_group_minimums'] ) && is_array( $_POST['ql_set_group_minimums'] )
            ? GroupMinimums::normalize( wp_unslash( $_POST['ql_set_group_minimums'] ) )
            : array();
        update_post_meta( $post_id, 'ql_set_group_minimums', $group_minimums );

        // 出題順シャッフル
        $shuffle_questions = ! empty( $_POST['ql_set_shuffle_questions'] ) ? '1' : '0';
        update_post_meta( $post_id, 'ql_set_shuffle_questions', $shuffle_questions );

        // 選択肢シャッフル
        $shuffle_choices = ! empty( $_POST['ql_set_shuffle_choices'] ) ? '1' : '0';
        update_post_meta( $post_id, 'ql_set_shuffle_choices', $shuffle_choices );

        // 選択肢ラベルスタイル
        $choice_label_style = isset( $_POST['ql_set_choice_label_style'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_choice_label_style'] ) )
            : 'alpha';
        if ( ! in_array( $choice_label_style, $this->choice_label_style_options, true ) ) {
            $choice_label_style = 'alpha';
        }
        update_post_meta( $post_id, 'ql_set_choice_label_style', $choice_label_style );

        // カスタムラベル（カンマ区切り、custom 選択時のみ意味を持つ）
        $choice_label_custom = isset( $_POST['ql_set_choice_label_custom'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_choice_label_custom'] ) )
            : '';
        update_post_meta( $post_id, 'ql_set_choice_label_custom', $choice_label_custom );

        // 解説表示
        $show_explanation = isset( $_POST['ql_set_show_explanation'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_show_explanation'] ) )
            : 'each';
        if ( ! in_array( $show_explanation, $this->show_explanation_options, true ) ) {
            $show_explanation = 'each';
        }
        update_post_meta( $post_id, 'ql_set_show_explanation', $show_explanation );

        // 出典の表示位置。知らない値は既定（画像の下）に寄せる。
        $credit_display = Credits::display_mode(
            isset( $_POST[ Credits::DISPLAY_META ] )
                ? sanitize_text_field( wp_unslash( $_POST[ Credits::DISPLAY_META ] ) )
                : ''
        );
        update_post_meta( $post_id, Credits::DISPLAY_META, $credit_display );

        // 画像サイズ。登録されていないサイズ名は既定へ寄せる。
        $image_size = Attachments::image_size(
            isset( $_POST[ Attachments::SIZE_META ] )
                ? sanitize_text_field( wp_unslash( $_POST[ Attachments::SIZE_META ] ) )
                : ''
        );
        update_post_meta( $post_id, Attachments::SIZE_META, $image_size );

        // CTA ラベル
        $cta_label = isset( $_POST['ql_set_cta_label'] )
            ? sanitize_text_field( wp_unslash( $_POST['ql_set_cta_label'] ) )
            : '';
        update_post_meta( $post_id, 'ql_set_cta_label', $cta_label );

        // CTA URL（相対URLと http/https 絶対URLを許可、危険スキームは拒否）。
        // 実際の sanitize は直後の sanitize_cta_url_input()（内部で危険スキーム拒否 +
        // esc_url_raw）が担う。これを inline の組込み sanitizer に置き換えると
        // タグ入り入力で保存値が変わり得るため、ここは unslash のみ行い、
        // ValidatedSanitizedInput はピンポイントで抑制する（保存値は完全に従来どおり）。
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- value is validated/escaped by sanitize_cta_url_input() (esc_url_raw) on the next line.
        $cta_url_raw = isset( $_POST['ql_set_cta_url'] ) ? wp_unslash( $_POST['ql_set_cta_url'] ) : '';
        $cta_url     = $this->sanitize_cta_url_input( (string) $cta_url_raw );
        update_post_meta( $post_id, 'ql_set_cta_url', $cta_url );
    }

    /**
     * CTA URL 入力の sanitization
     *
     * 許可:
     *   - 相対URL（例: /path/, /path/to/page/）
     *   - フラグメント（例: #section）
     *   - 絶対URL（http:// または https:// のみ）
     *
     * 拒否:
     *   - 空白のみの文字列 → 空文字
     *   - javascript: / data: / vbscript: / file: 等の危険なスキーム
     *   - protocol-relative URL（//evil.com/... 形式の外部誘導リスク）
     *   - http / https 以外の絶対URL（ftp://、mailto: 等）
     *
     * 最終的に esc_url_raw を allowed_protocols=['http','https'] で通すことで、
     * WordPress 標準の URL sanitize にも委ねる。
     *
     * @param string $raw 生入力（wp_unslash 済みであること）
     * @return string sanitize 後の URL（不正な場合は空文字）
     */
    private function sanitize_cta_url_input( $raw ) {
        $url = trim( (string) $raw );
        if ( '' === $url ) {
            return '';
        }

        // 1. 危険なスキームを早期拒否（大文字小文字無視 / 先頭空白除去済み）
        if ( preg_match( '#^(javascript|data|vbscript|file)\s*:#i', $url ) ) {
            return '';
        }

        // 2. protocol-relative URL（//foo.com/...）は外部誘導の温床なので拒否
        if ( 0 === strpos( $url, '//' ) ) {
            return '';
        }

        // 3. スキーム付きの場合は http/https のみ許可
        //    （ftp:// / mailto: / tel: などはこのフィールドの用途外）
        if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) ) {
            if ( ! preg_match( '#^https?://#i', $url ) ) {
                return '';
            }
        }
        // それ以外（/path/ で始まる相対URL、#anchor、path/だけ等）は通過

        // 4. WordPress 標準の URL sanitize（http/https のみホワイトリスト）
        //    相対URLは esc_url_raw でも保持される。
        $safe = esc_url_raw( $url, array( 'http', 'https' ) );

        return (string) $safe;
    }
}
