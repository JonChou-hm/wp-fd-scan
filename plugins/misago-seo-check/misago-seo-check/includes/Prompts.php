<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * AIへの説明（同梱プロンプト）。プラグインの prompts/ にある初期文を使い、管理者が編集した文があればそちらを使う。
 * {サイト名} {URL} {API} {作業画面} {管理画面} はプラグインが置き換える（install-helper の {アプリに貼る文} は browser-setup の全文）。
 *
 * 無料版の説明は「読む・提案する」だけ。直販版が入っていれば、直販版の説明（記事を書く手順など）に置き換わる。
 */
final class Prompts {

	const OPTION = 'aiag_prompts';

	/** 編集できるプロンプトの種類。 */
	public static function keys() {
		return (array) apply_filters( 'aiag_prompt_keys', array( 'install-guide', 'browser-guide', 'browser-request', 'browser-setup', 'install-helper', 'project', 'base', 'plan', 'troubleshoot' ) );
	}

	public static function bundled( $key ) {
		$file = AIAG_DIR . 'prompts/' . $key . '.md';
		$text = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		return (string) apply_filters( 'aiag_bundled_prompt', $text, $key );
	}

	public static function get( $key ) {
		if ( ! in_array( $key, self::keys(), true ) ) {
			return '';
		}
		$edited = get_option( self::OPTION, array() );
		$text   = isset( $edited[ $key ]['content'] ) && '' !== $edited[ $key ]['content'] ? $edited[ $key ]['content'] : self::bundled( $key );
		if ( 'install-helper' === $key ) {
			$text = str_replace( '{アプリに貼る文}', trim( self::get( 'browser-setup' ) ), $text );
		}
		return strtr(
			$text,
			array(
				'{管理画面}' => admin_url( '/' ),
				'{Agentのページ}' => (string) ( Onboarding::links()['agent_page'] ?? '' ),
				'{サイト名}' => get_bloginfo( 'name' ),
				'{URL}'   => home_url( '/' ),
				'{API}'   => rtrim( rest_url( 'aiag/v1' ), '/' ),
				'{作業画面}' => admin_url( 'admin.php?page=aiag&tab=work' ),
				'{ホーム}'   => admin_url( 'admin.php?page=aiag&tab=home' ),
				'{設定画面}' => admin_url( 'admin.php?page=aiag&tab=settings' ),
			)
		);
	}

	/** エージェントに渡す一式（/context）。 */
	public static function for_agent() {
		$out = array();
		foreach ( (array) apply_filters( 'aiag_agent_prompt_keys', array( 'project', 'base', 'plan', 'troubleshoot' ) ) as $k ) {
			$out[ $k ] = self::get( $k );
		}
		// このサイトの追加の指示（直販版の「プロンプト追加」）
		$out['additions'] = (string) apply_filters( 'aiag_prompt_additions_text', '' );
		return $out;
	}

	/** 管理者が編集した文を保存（空なら初期文に戻す）。直近10件の版を残す。 */
	public static function save( $key, $content ) {
		if ( ! in_array( $key, self::keys(), true ) ) {
			return Errors::make( 'aiag_invalid', 'プロンプトの種類が正しくありません。', 422 );
		}
		$all             = get_option( self::OPTION, array() );
		$history         = get_option( 'aiag_prompt_history', array() );
		$prev            = $all[ $key ]['content'] ?? '';
		$history[ $key ] = array_slice( array_merge( array( array( 'content' => $prev, 'saved_at' => Db::now() ) ), (array) ( $history[ $key ] ?? array() ) ), 0, 10 );
		$all[ $key ]     = array(
			'content'      => (string) $content,
			'version'      => (int) ( $all[ $key ]['version'] ?? 0 ) + 1,
			'default_hash' => md5( self::bundled( $key ) ),
			'edited'       => '' !== (string) $content,
		);
		update_option( self::OPTION, $all, false );
		update_option( 'aiag_prompt_history', $history, false );
		return $all[ $key ];
	}
}
