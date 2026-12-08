<?php
namespace CIH\AiBlogAgent\Rest;

use CIH\AiBlogAgent\Errors;
use CIH\AiBlogAgent\Store;
use CIH\AiBlogAgent\StoreFront;

defined( 'ABSPATH' ) || exit;

/**
 * 1.0.2：お店への来店対策（Google マップ）の入口。
 *
 * - 管理者用（Cookie＋X-WP-Nonce）：お店の形・登録の状態・お店の情報・地図・アクセスのページ・メニュー・点検。
 *   どれも管理者がボタンを押したときだけ変わる。エージェント用API（接続用パスワード・ブラウザ方式の /browser/call）からは呼べない。
 * - エージェント用（読むだけ）：GET /store。住所を出さない形では住所を渡さない。
 *   AI の案（POST /store/proposal・POST /store/text）は直販版が足す。
 */
final class StoreController {

	public static function register() {
		$r = array( AdminController::class, 'route' );
		$r( '/admin/store', 'GET', array( __CLASS__, 'state' ) );
		$r( '/admin/store/shape', 'POST', array( __CLASS__, 'shape' ) );
		$r( '/admin/store/state', 'POST', array( __CLASS__, 'reg_state' ) );
		$r( '/admin/store/info', 'POST', array( __CLASS__, 'info' ) );
		$r( '/admin/store/map-check', 'POST', array( __CLASS__, 'map_check' ) );
		$r( '/admin/store/proposal/clear', 'POST', array( __CLASS__, 'proposal_clear' ) );
		$r( '/admin/store/reset', 'POST', array( __CLASS__, 'reset' ) );
		$r( '/admin/store/page', 'POST', array( __CLASS__, 'page' ) );
		$r( '/admin/store/menu', 'POST', array( __CLASS__, 'menu' ) );
		$r( '/admin/store/option', 'POST', array( __CLASS__, 'option' ) );
		$r( '/admin/store/check', 'POST', array( __CLASS__, 'check' ) );
		$r( '/admin/store/snooze', 'POST', array( __CLASS__, 'snooze' ) );
		AgentController::route( '/store', 'GET', array( Store::class, 'for_agent' ), AgentController::CAP_READ );
	}

	public static function state() {
		return Store::admin_state();
	}

	/*
	 * 0.9.36（11/9 夜 森さんが決め直した）：AI のアプリの中のブラウザでも、管理者が押した保存は受け付ける。
	 * （0.9.35.1〜0.9.35.3 は断っていた。初めての人が内蔵ブラウザのまま設定できないため、やめた）
	 * AI には、管理画面の保存・公開のボタンを押さないよう、AI への指示（prompts・GET /store の hint）で伝える。
	 */

	public static function shape( \WP_REST_Request $req ) {
		return Store::set_shape( (string) $req->get_param( 'shape' ), get_current_user_id() );
	}

	public static function reg_state( \WP_REST_Request $req ) {
		if ( ! Store::eligible() ) {
			return Errors::make( 'aiag_invalid', 'お店の形が「ネットだけ」なので、Google マップの登録の状態はありません。', 422 );
		}
		return Store::set_state( (string) $req->get_param( 'state' ), (string) $req->get_param( 'note' ), get_current_user_id() );
	}

	public static function info( \WP_REST_Request $req ) {
		$in  = (array) $req->get_param( 'info' );
		$ver = $req->get_param( 'ver' ); // 必須（画面を開いたときの版。違えば 409）
		$shp = $req->get_param( 'shape' ); // 画面を開いたときのお店の形（画面は必ず送る）
		return Store::save_info( $in, get_current_user_id(), is_numeric( $ver ) ? (int) $ver : null, null === $shp ? null : sanitize_key( (string) $shp ) );
	}

	public static function map_check( \WP_REST_Request $req ) {
		$src = Store::map_src( (string) $req->get_param( 'code' ) );
		if ( '' === $src ) {
			return Errors::make( 'aiag_invalid', 'Google マップの［共有］→［地図を埋め込む］のコードではありません。', 422, '［地図を埋め込む］の［HTML をコピー］で出たコードを、そのまま貼ってください。' );
		}
		return array( 'src' => $src );
	}

	/** お店の情報をすべて消す（画面で［本当に消す］を押したときだけ。confirm に「消す」が要る）。 */
	public static function reset( \WP_REST_Request $req ) {
		if ( '消す' !== (string) $req->get_param( 'confirm' ) ) {
			return Errors::make( 'aiag_invalid', '消すときは、［本当に消す］を押してください。', 422 );
		}
		return Store::reset_all();
	}

	public static function proposal_clear() {
		return Store::clear_proposal();
	}

	public static function page( \WP_REST_Request $req ) {
		$id = absint( $req->get_param( 'page_id' ) );
		return $id ? StoreFront::use_page( $id ) : StoreFront::create_page();
	}

	public static function menu( \WP_REST_Request $req ) {
		return StoreFront::add_to_menu( absint( $req->get_param( 'menu_id' ) ) );
	}

	public static function option( \WP_REST_Request $req ) {
		$key = sanitize_key( (string) $req->get_param( 'key' ) );
		$val = $req->get_param( 'value' );
		return Store::set_option( $key, is_array( $val ) ? $val : sanitize_key( (string) $val ) );
	}

	public static function check( \WP_REST_Request $req ) {
		return Store::save_check( (array) $req->get_param( 'items' ), get_current_user_id() );
	}

	public static function snooze( \WP_REST_Request $req ) {
		return Store::snooze( (string) $req->get_param( 'code' ), 7 );
	}
}
