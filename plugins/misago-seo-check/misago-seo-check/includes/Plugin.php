<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 無料版（MISAGO SEO Check）の起動。
 *
 * 直販版（MISAGO Pro）は、このプラグインが用意する次のフックで機能を足す：
 * - aiag_admin_tabs（管理画面のタブ）・aiag_admin_default_tab
 * - aiag_browser_allowed（ブラウザ方式で渡してよい入口）
 * - aiag_agent_context・aiag_agent_mode（GET /context）
 * - aiag_settings_defaults・aiag_settings_save（設定）
 * - aiag_improve_writer（改善の［反映する］［直して］を受け持つクラス）
 * - aiag_kill_changed・aiag_after_unkill（緊急停止）
 * - aiag_bundled_prompt・aiag_prompt_keys・aiag_prompts_for_agent（AIへの説明）
 * - aiag_agent_role_caps（AI用の役割の権限）
 */
final class Plugin {

	/** 直販版が動いているか（直販版が aiag_agent_loaded を出す）。 */
	public static function agent_active() {
		return (bool) did_action( 'aiag_agent_loaded' );
	}

	public static function boot() {
		add_action( 'rest_api_init', array( Rest\AgentController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\AdminController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\BrowserController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\PlanController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\StoreController::class, 'register' ) ); // 1.0.2：Google マップ
		add_filter( 'aiag_browser_allowed', array( Rest\PlanController::class, 'browser_allowed' ) );
		IndexNow::init();
		Store::init(); // 1.0.2：お店への来店対策（Google マップ）
		Head::init();
		Bing::init();
		Cleanup::init(); // 0.9.28：90日より古い作業の記録を消す
		add_action( 'shutdown', array( Lock::class, 'release_all' ) );
		add_action( 'init', array( __CLASS__, 'sync_role' ), 30 );
		if ( is_admin() ) {
			Admin::init();
		}
		if ( get_option( 'aiag_db_version' ) ) {
			add_action( 'init', array( Activator::class, 'maybe_upgrade' ), 1 );
		}
		do_action( 'aiag_free_loaded' );
	}

	/**
	 * AI用の役割の権限を、今のプラグインの組み合わせにそろえる（直販版を足した・外したときなど）。
	 * 変える必要があるときだけ書き込む。
	 */
	public static function sync_role() {
		$role = get_role( Activator::ROLE );
		if ( ! $role ) {
			return;
		}
		$want = Activator::role_caps();
		foreach ( $want as $cap => $on ) {
			if ( $on && empty( $role->capabilities[ $cap ] ) ) {
				$role->add_cap( $cap );
			}
		}
		foreach ( array_keys( (array) $role->capabilities ) as $cap ) {
			if ( empty( $want[ $cap ] ) ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * 強制終了試験用の停止点。試験環境（WP_ENVIRONMENT_TYPE＝local）で、
	 * 環境変数 AIAG_TEST_CRASH に同じ名前が入っているときだけ、その場でプロセスを強制終了する。
	 */
	public static function test_point( $name ) {
		if ( 'local' !== wp_get_environment_type() ) {
			return;
		}
		$sleep = (string) getenv( 'AIAG_TEST_SLEEP' ); // 例：simple_before_gate:3（その場で3秒待つ）
		if ( $sleep && 0 === strpos( $sleep, $name . ':' ) ) {
			sleep( min( 30, (int) substr( $sleep, strlen( $name ) + 1 ) ) );
		}
		$want = getenv( 'AIAG_TEST_CRASH' );
		if ( $want && $want === $name ) {
			if ( function_exists( 'posix_kill' ) ) {
				posix_kill( getmypid(), 9 );
			}
			exit( 137 );
		}
	}
}
