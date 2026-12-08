<?php
/**
 * カスタム投稿タイプ・タクソノミー登録
 *
 * @package Neutrope_Quiz_Engine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class PostTypes
 *
 * - ntqengine_question : 問題（1問単位）
 * - ntqengine_quiz_set : テストセット（出題セット）
 * - ntqengine_cert : 資格種別（タクソノミー）
 * - ntqengine_field : 分野（タクソノミー）
 * - ntqengine_bank : 問題バンク（タクソノミー、Phase 3.3 で追加）
 *     practice / mock / 過去問など、出題対象を分けて管理するためのグルーピング。
 *     例: it-passport-practice, it-passport-mock, g-kentei-practice, g-kentei-mock
 */
class PostTypes {

    /**
     * @var self|null
     */
    private static $instance = null;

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
        add_action( 'init', array( $this, 'register_post_types' ) );
        add_action( 'init', array( $this, 'register_taxonomies' ) );
    }

    /**
     * カスタム投稿タイプの登録
     */
    public function register_post_types() {
        // ntqengine_question : 問題
        register_post_type(
            'ntqengine_question',
            array(
                'labels' => array(
                    'name'               => __( '問題', 'neutrope-quiz-engine' ),
                    'singular_name'      => __( '問題', 'neutrope-quiz-engine' ),
                    'menu_name'          => __( '問題', 'neutrope-quiz-engine' ),
                    'add_new'            => __( '新規問題を追加', 'neutrope-quiz-engine' ),
                    'add_new_item'       => __( '新規問題を追加', 'neutrope-quiz-engine' ),
                    'edit_item'          => __( '問題を編集', 'neutrope-quiz-engine' ),
                    'new_item'           => __( '新規問題', 'neutrope-quiz-engine' ),
                    'view_item'          => __( '問題を表示', 'neutrope-quiz-engine' ),
                    'search_items'       => __( '問題を検索', 'neutrope-quiz-engine' ),
                    'not_found'          => __( '問題が見つかりません', 'neutrope-quiz-engine' ),
                    'not_found_in_trash' => __( 'ゴミ箱に問題はありません', 'neutrope-quiz-engine' ),
                ),
                'public'             => false,
                'show_ui'            => true,
                'show_in_menu'       => true,
                'show_in_rest'       => false,
                'menu_position'      => 26,
                'menu_icon'          => 'dashicons-editor-help',
                'capability_type'    => 'post',
                'has_archive'        => false,
                'rewrite'            => false,
                'query_var'          => false,
                'supports'           => array( 'title', 'editor' ),
                'taxonomies'         => array( 'ntqengine_cert', 'ntqengine_field', 'ntqengine_bank' ),
            )
        );

        // ntqengine_quiz_set : テストセット
        register_post_type(
            'ntqengine_quiz_set',
            array(
                'labels' => array(
                    'name'               => __( 'テストセット', 'neutrope-quiz-engine' ),
                    'singular_name'      => __( 'テストセット', 'neutrope-quiz-engine' ),
                    'menu_name'          => __( 'テストセット', 'neutrope-quiz-engine' ),
                    'add_new'            => __( '新規テストセットを追加', 'neutrope-quiz-engine' ),
                    'add_new_item'       => __( '新規テストセットを追加', 'neutrope-quiz-engine' ),
                    'edit_item'          => __( 'テストセットを編集', 'neutrope-quiz-engine' ),
                    'new_item'           => __( '新規テストセット', 'neutrope-quiz-engine' ),
                    'view_item'          => __( 'テストセットを表示', 'neutrope-quiz-engine' ),
                    'search_items'       => __( 'テストセットを検索', 'neutrope-quiz-engine' ),
                    'not_found'          => __( 'テストセットが見つかりません', 'neutrope-quiz-engine' ),
                    'not_found_in_trash' => __( 'ゴミ箱にテストセットはありません', 'neutrope-quiz-engine' ),
                ),
                'public'             => false,
                'show_ui'            => true,
                'show_in_menu'       => true,
                'show_in_rest'       => false,
                'menu_position'      => 27,
                'menu_icon'          => 'dashicons-clipboard',
                'capability_type'    => 'post',
                'has_archive'        => false,
                'rewrite'            => false,
                'query_var'          => false,
                'supports'           => array( 'title', 'editor' ),
                'taxonomies'         => array( 'ntqengine_cert' ),
            )
        );
    }

    /**
     * タクソノミーの登録
     */
    public function register_taxonomies() {
        // ntqengine_cert : 資格種別
        register_taxonomy(
            'ntqengine_cert',
            array( 'ntqengine_question', 'ntqengine_quiz_set' ),
            array(
                'labels' => array(
                    'name'              => __( '資格種別', 'neutrope-quiz-engine' ),
                    'singular_name'     => __( '資格種別', 'neutrope-quiz-engine' ),
                    'menu_name'         => __( '資格種別', 'neutrope-quiz-engine' ),
                    'all_items'         => __( 'すべての資格種別', 'neutrope-quiz-engine' ),
                    'edit_item'         => __( '資格種別を編集', 'neutrope-quiz-engine' ),
                    'view_item'         => __( '資格種別を表示', 'neutrope-quiz-engine' ),
                    'update_item'       => __( '資格種別を更新', 'neutrope-quiz-engine' ),
                    'add_new_item'      => __( '新規資格種別を追加', 'neutrope-quiz-engine' ),
                    'new_item_name'     => __( '新規資格種別名', 'neutrope-quiz-engine' ),
                    'search_items'      => __( '資格種別を検索', 'neutrope-quiz-engine' ),
                    'not_found'         => __( '資格種別が見つかりません', 'neutrope-quiz-engine' ),
                ),
                'public'             => false,
                'hierarchical'       => true,
                'show_ui'            => true,
                'show_admin_column'  => true,
                'show_in_rest'       => false,
                'rewrite'            => false,
                'query_var'          => false,
            )
        );

        // ntqengine_field : 分野
        register_taxonomy(
            'ntqengine_field',
            array( 'ntqengine_question' ),
            array(
                'labels' => array(
                    'name'              => __( '分野', 'neutrope-quiz-engine' ),
                    'singular_name'     => __( '分野', 'neutrope-quiz-engine' ),
                    'menu_name'         => __( '分野', 'neutrope-quiz-engine' ),
                    'all_items'         => __( 'すべての分野', 'neutrope-quiz-engine' ),
                    'edit_item'         => __( '分野を編集', 'neutrope-quiz-engine' ),
                    'view_item'         => __( '分野を表示', 'neutrope-quiz-engine' ),
                    'update_item'       => __( '分野を更新', 'neutrope-quiz-engine' ),
                    'add_new_item'      => __( '新規分野を追加', 'neutrope-quiz-engine' ),
                    'new_item_name'     => __( '新規分野名', 'neutrope-quiz-engine' ),
                    'search_items'      => __( '分野を検索', 'neutrope-quiz-engine' ),
                    'not_found'         => __( '分野が見つかりません', 'neutrope-quiz-engine' ),
                ),
                'public'             => false,
                'hierarchical'       => true,
                'show_ui'            => true,
                'show_admin_column'  => true,
                'show_in_rest'       => false,
                'rewrite'            => false,
                'query_var'          => false,
            )
        );

        // ntqengine_bank : 問題バンク（Phase 3.3）
        // practice / mock / 過去問など、出題対象を分けて管理するためのグルーピング。
        // ntqengine_quiz_set 側で問題バンク slug を選び、ショートコード出題時に絞り込みに使う。
        register_taxonomy(
            'ntqengine_bank',
            array( 'ntqengine_question' ),
            array(
                'labels' => array(
                    'name'              => __( '問題バンク', 'neutrope-quiz-engine' ),
                    'singular_name'     => __( '問題バンク', 'neutrope-quiz-engine' ),
                    'menu_name'         => __( '問題バンク', 'neutrope-quiz-engine' ),
                    'all_items'         => __( 'すべての問題バンク', 'neutrope-quiz-engine' ),
                    'edit_item'         => __( '問題バンクを編集', 'neutrope-quiz-engine' ),
                    'view_item'         => __( '問題バンクを表示', 'neutrope-quiz-engine' ),
                    'update_item'       => __( '問題バンクを更新', 'neutrope-quiz-engine' ),
                    'add_new_item'      => __( '新規問題バンクを追加', 'neutrope-quiz-engine' ),
                    'new_item_name'     => __( '新規問題バンク名', 'neutrope-quiz-engine' ),
                    'search_items'      => __( '問題バンクを検索', 'neutrope-quiz-engine' ),
                    'not_found'         => __( '問題バンクが見つかりません', 'neutrope-quiz-engine' ),
                ),
                'public'             => false,
                'hierarchical'       => true,
                'show_ui'            => true,
                'show_admin_column'  => true,
                'show_in_rest'       => false,
                'rewrite'            => false,
                'query_var'          => false,
            )
        );
    }
}
