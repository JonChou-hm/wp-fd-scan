<?php
/**
 * フロントエンド用 JS / CSS の enqueue
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Assets
 *
 * [ntqengine_quiz] ショートコードが配置されているページでのみ
 * skl-quiz.js / skl-quiz.css を enqueue する。
 *
 * 判定方法:
 * - `wp` フックで現在のクエリされた投稿の post_content / 再帰的に
 *   shortcode 検出を行い、has_shortcode で確認。
 * - 判定が取れなかった場合のフォールバックとして、ショートコード本体側で
 *   wp_enqueue_script/style を発火させるためのフラグを利用。
 */
class Assets {

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * 現在のページに [ntqengine_quiz] が含まれているか
     *
     * @var bool
     */
    private $needs_assets = false;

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
        // 投稿が確定した段階で post_content にショートコードがあるか判定
        add_action( 'wp', array( $this, 'detect_shortcode_on_page' ) );

        // wp_enqueue_scripts で必要なら登録 + enqueue
        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
    }

    /**
     * 現在表示中の投稿本文に [ntqengine_quiz] が含まれているか検出。
     * 含まれていれば skl-quiz.css / skl-quiz.js / ntqengineQuizI18n を読み込む。
     */
    public function detect_shortcode_on_page() {
        if ( is_admin() ) {
            return;
        }

        $post = get_post();
        if ( ! $post instanceof WP_Post ) {
            return;
        }

        $content = (string) $post->post_content;
        if ( has_shortcode( $content, 'ntqengine_quiz' ) ) {
            $this->needs_assets = true;
        }
    }

    /**
     * 必要なページのみ JS / CSS を enqueue
     */
    public function maybe_enqueue_assets() {
        if ( ! $this->needs_assets ) {
            return;
        }

        $css_rel = 'assets/css/skl-quiz.css';
        $js_rel  = 'assets/js/skl-quiz.js';

        // プラグイン版を必ず含め、リリース更新時のキャッシュを確実に破棄する。
        // 開発中の同一版ファイル更新も反映できるよう更新時刻を併記する。
        $css_path = NTQENGINE_PLUGIN_DIR . $css_rel;
        $js_path  = NTQENGINE_PLUGIN_DIR . $js_rel;

        $css_ver = file_exists( $css_path ) ? NTQENGINE_VERSION . '-' . filemtime( $css_path ) : NTQENGINE_VERSION;
        $js_ver  = file_exists( $js_path ) ? NTQENGINE_VERSION . '-' . filemtime( $js_path ) : NTQENGINE_VERSION;

        wp_enqueue_style(
            'ntqengine-quiz',
            NTQENGINE_PLUGIN_URL . $css_rel,
            array(),
            $css_ver
        );

        wp_enqueue_script(
            'ntqengine-quiz',
            NTQENGINE_PLUGIN_URL . $js_rel,
            array(),
            $js_ver,
            true
        );

        // Phase N1: フロント JS の UI 文言を i18n バッグとして注入。
        // 既定値は現行ハードコード日本語と同一。翻訳ファイル未読込時は
        // __() がそのまま日本語を返すため、表示は従来と完全に一致する。
        // Text Domain は Neutrope Quiz Engine リブランド以降 'neutrope-quiz-engine'。
        $i18n = $this->get_i18n_strings();
        // Pro が有効な場合だけ、ログイン前の完走要約を同一ブラウザ内へ保存する。
        // 保存対象は採点数値・問題セット名・ページパスのみで、問題文や回答、個人情報は含めない。
        $i18n['anonymousProgress'] = array(
            'enabled'    => defined( 'NQEP_VERSION' ),
            'storageKey' => 'nqep_free_learning_records',
            'limit'      => 20,
        );
        wp_localize_script( 'ntqengine-quiz', 'ntqengineQuizI18n', $i18n );
    }

    /**
     * フロント JS へ渡す UI 文言の連想配列を返す。
     *
     * - キーは assets/js/skl-quiz.js の t( key, fallback ) と 1:1 対応。
     * - 値の既定（未翻訳）テキストは JS 側フォールバックとバイト一致させること
     *   （先頭空白を含む ' 分' / ' 点' / ' 問' / '分野: ' 等もそのまま）。
     * - Text Domain は N1 では 'neutrope-quiz-engine' のまま据置。
     *
     * @return array<string,string>
     */
    private function get_i18n_strings() {
        return array(
            // エラー / 初期化
            'errorInitDom'             => __( 'クイズの初期化に失敗しました（DOM要素が見つかりません）。', 'neutrope-quiz-engine' ),
            'errorJsonParse'           => __( 'クイズデータの読み込みに失敗しました（JSON parse error）。', 'neutrope-quiz-engine' ),
            'errorNoQuestions'         => __( '対象の問題が登録されていません。', 'neutrope-quiz-engine' ),
            'errorNoDisplayable'       => __( '表示可能な問題がありません。', 'neutrope-quiz-engine' ),
            // 開始画面
            'modePractice'             => __( '練習問題', 'neutrope-quiz-engine' ),
            'modeMock'                 => __( '模擬試験', 'neutrope-quiz-engine' ),
            'minutesSuffix'            => __( ' 分', 'neutrope-quiz-engine' ),
            'noTimeLimit'              => __( '制限なし', 'neutrope-quiz-engine' ),
            'correctAnswersSuffix'     => __( ' 問正解', 'neutrope-quiz-engine' ),
            'noPassJudgement'          => __( '判定なし', 'neutrope-quiz-engine' ),
            'explEach'                 => __( '1問ごとに表示', 'neutrope-quiz-engine' ),
            'explEnd'                  => __( '最後にまとめて表示', 'neutrope-quiz-engine' ),
            'explNone'                 => __( '表示しない', 'neutrope-quiz-engine' ),
            'mockNoteBase'             => __( '模擬試験モードでは、問題を順に解き、最後にまとめて採点・解説が表示されます。', 'neutrope-quiz-engine' ),
            'mockNoteTimed'            => __( '制限時間内に全問回答してください。', 'neutrope-quiz-engine' ),
            'mockNoteUntimed'          => __( '集中できる環境で取り組みましょう。', 'neutrope-quiz-engine' ),
            'practiceNote'             => __( '練習問題モードでは、1問ごとに正解と解説を確認できます。自分のペースで進めてください。', 'neutrope-quiz-engine' ),
            'essayIntroNote'            => __( '論述は自動採点しません。回答後に自己評価の観点を確認できますが、公式の採点・合否を示すものではありません。回答本文はサーバーへ送信されません。', 'neutrope-quiz-engine' ),
            'essayMixedIntroNote'       => __( ' 論述問題は自動採点・合否判定の対象外で、回答本文はサーバーへ送信されません。', 'neutrope-quiz-engine' ),
            'practiceNoExplanationWarn' => __( 'この練習問題は現在、解説なしで出題しています。解説付き問題は順次追加予定です。', 'neutrope-quiz-engine' ),
            'introQuestionCount'       => __( '出題数', 'neutrope-quiz-engine' ),
            'questionsSuffix'          => __( ' 問', 'neutrope-quiz-engine' ),
            'introTimeLimit'           => __( '制限時間', 'neutrope-quiz-engine' ),
            'introPassLine'            => __( '合格ライン', 'neutrope-quiz-engine' ),
            'introExplanationDisplay'  => __( '解説表示', 'neutrope-quiz-engine' ),
            'startButton'              => __( '開始する', 'neutrope-quiz-engine' ),
            // 出題 / ナビ
            'questionNumPrefix'        => __( '問', 'neutrope-quiz-engine' ),
            'viewResult'               => __( '結果を見る', 'neutrope-quiz-engine' ),
            'nextQuestion'             => __( '次の問題へ', 'neutrope-quiz-engine' ),
            'prevQuestion'             => __( '前の問題へ', 'neutrope-quiz-engine' ),
            'feedbackCorrect'          => __( '正解です', 'neutrope-quiz-engine' ),
            'feedbackWrong'            => __( '不正解です', 'neutrope-quiz-engine' ),
            'explanationLabel'         => __( '解説', 'neutrope-quiz-engine' ),
            'creditsLabel'             => __( '出典', 'neutrope-quiz-engine' ),
            'essayResponseLabel'       => __( '回答を書く', 'neutrope-quiz-engine' ),
            'essayPrivacyNote'         => __( 'この回答は自動採点されず、サーバーにも送信されません。画面を離れる前に必要なら手元へコピーしてください。', 'neutrope-quiz-engine' ),
            'essayRevealRubric'        => __( '自己評価の観点を見る', 'neutrope-quiz-engine' ),
            'essayRubricNotice'        => __( '自己評価用です。公式の採点・合否を示すものではありません。', 'neutrope-quiz-engine' ),
            // 分野ラベル / タブ
            'fieldLabelPrefix'         => __( '分野: ', 'neutrope-quiz-engine' ),
            'fieldFilterAriaLabel'     => __( '分野フィルタ', 'neutrope-quiz-engine' ),
            'allTabLabel'              => __( 'すべて', 'neutrope-quiz-engine' ),
            // 結果
            'verdictPass'              => __( '合格', 'neutrope-quiz-engine' ),
            'verdictFail'              => __( '不合格', 'neutrope-quiz-engine' ),
            'restartButton'            => __( 'もう一度挑戦する', 'neutrope-quiz-engine' ),
            'timeoutNotice'            => __( '時間切れで終了しました。', 'neutrope-quiz-engine' ),
            'resultTitle'              => __( '結果', 'neutrope-quiz-engine' ),
            'scoreCorrectCount'        => __( '正答数', 'neutrope-quiz-engine' ),
            'scoreAccuracy'            => __( '正答率', 'neutrope-quiz-engine' ),
            'elapsedTime'              => __( '所要時間', 'neutrope-quiz-engine' ),
            'essayMixedResultNotice'   => __( '論述問題は採点対象に含めていません。自己評価と公式採点は異なります。', 'neutrope-quiz-engine' ),
            'essayOnlyResultNotice'    => __( 'この論述は自動採点していません。点数・正誤・合否は表示せず、自己評価と公式採点は分けて扱ってください。', 'neutrope-quiz-engine' ),
            'groupMinimumTitle'        => __( 'グループ別の合格条件', 'neutrope-quiz-engine' ),
            'groupMinimumMet'          => __( '達成', 'neutrope-quiz-engine' ),
            'groupMinimumUnmet'        => __( '未達', 'neutrope-quiz-engine' ),
            // 間違えた問題一覧 / 解説まとめ
            'statusUnanswered'         => __( '未回答', 'neutrope-quiz-engine' ),
            'statusWrong'              => __( '不正解', 'neutrope-quiz-engine' ),
            'statusCorrect'            => __( '正解', 'neutrope-quiz-engine' ),
            'wrongListTitlePrefix'     => __( '間違えた問題 ', 'neutrope-quiz-engine' ),
            'reviewYourAnswer'         => __( 'あなたの回答', 'neutrope-quiz-engine' ),
            'reviewCorrectAnswer'      => __( '正解', 'neutrope-quiz-engine' ),
            'reviewTitle'              => __( '解説まとめ', 'neutrope-quiz-engine' ),
            // 分野別正答率
            'fieldNoteGood'            => __( '良好', 'neutrope-quiz-engine' ),
            'fieldNoteReview'          => __( '要復習', 'neutrope-quiz-engine' ),
            'fieldIdPrefix'            => __( '分野ID ', 'neutrope-quiz-engine' ),
            'fieldAccuracyAriaSuffix'  => __( ' の正答率', 'neutrope-quiz-engine' ),
            'fieldBreakdownTitle'      => __( '分野別正答率', 'neutrope-quiz-engine' ),
            // タイマー
            'timerLabel'               => __( '残り時間', 'neutrope-quiz-engine' ),
        );
    }
}
