<?php
/**
 * Plugin Name: Neutrope Quiz Engine
 * Plugin URI:  https://neutrope.biz/neutrope-quiz-engine/
 * Description: 検定・学習・メディアサイト向けのWordPressクイズエンジンです。練習問題、模擬テスト、雑学クイズなどを作成・表示できます。
 * Version:     0.9.0
 * Author:      Neutrope
 * Author URI:  https://neutrope.biz/
 * License:     GPLv2 or later
 * Text Domain: neutrope-quiz-engine
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

// 直接アクセス防止
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// プラグイン定数
define( 'NTQENGINE_VERSION', '0.9.0' );
define( 'NTQENGINE_PLUGIN_FILE', __FILE__ );
define( 'NTQENGINE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NTQENGINE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'NTQENGINE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * クラスファイルの読み込み
 */
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-post-types.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-external-id-order.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-choice-images.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-credits.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-attachments.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-group-minimums.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-attempt-selection.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-meta-boxes.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-shortcodes.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-assets.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-skl-quiz-csv-importer.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-ntqengine-upgrade.php';
require_once NTQENGINE_PLUGIN_DIR . 'includes/class-ntqengine-doctor.php';

/**
 * プラグイン本体クラス
 *
 * シングルトンとして、各機能クラスを束ねる。
 */
final class Plugin {

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * インスタンス取得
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
        $this->init_hooks();
        Doctor::register();

        $upgrade = new Upgrade();
        if ( ! $upgrade->maybe_upgrade() ) {
            $upgrade->register_error_notice();
            return;
        }

        $this->init_modules();
    }

    /**
     * フック登録
     */
    private function init_hooks() {
        /*
         * 翻訳ファイルは WordPress.org 配布版では自動読み込みされるため、
         * load_plugin_textdomain() は呼び出さない（WP 4.6 以降）。
         * Text Domain は 'neutrope-quiz-engine'、Domain Path は /languages。
         */

        // 有効化・無効化フック
        register_activation_hook( NTQENGINE_PLUGIN_FILE, array( $this, 'on_activate' ) );
        register_deactivation_hook( NTQENGINE_PLUGIN_FILE, array( $this, 'on_deactivate' ) );
    }

    /**
     * 各機能モジュールの初期化
     */
    private function init_modules() {
        PostTypes::instance();
        MetaBoxes::instance();
        Shortcodes::instance();
        Assets::instance();
        CsvImporter::instance();
    }

    /**
     * 有効化時の処理
     */
    public function on_activate() {
        // CPT/Taxonomy を1度登録してリライトルールを更新
        PostTypes::instance()->register_post_types();
        PostTypes::instance()->register_taxonomies();
        flush_rewrite_rules();
    }

    /**
     * 無効化時の処理
     */
    public function on_deactivate() {
        // リライトルールのみリセット（CPT/Termデータは保持）
        flush_rewrite_rules();
    }
}


// 起動
Plugin::instance();
