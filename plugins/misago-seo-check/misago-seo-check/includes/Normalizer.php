<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 文字の正規化（5.9）。intl・mb_convert_kana に頼らない独自の変換表。版番号つき。
 */
final class Normalizer {

	const VERSION = 1;

	private static $kana = null;

	private static function kana_map() {
		if ( null !== self::$kana ) {
			return self::$kana;
		}
		$half = array( 'ｶﾞ', 'ｷﾞ', 'ｸﾞ', 'ｹﾞ', 'ｺﾞ', 'ｻﾞ', 'ｼﾞ', 'ｽﾞ', 'ｾﾞ', 'ｿﾞ', 'ﾀﾞ', 'ﾁﾞ', 'ﾂﾞ', 'ﾃﾞ', 'ﾄﾞ', 'ﾊﾞ', 'ﾋﾞ', 'ﾌﾞ', 'ﾍﾞ', 'ﾎﾞ', 'ﾊﾟ', 'ﾋﾟ', 'ﾌﾟ', 'ﾍﾟ', 'ﾎﾟ', 'ｳﾞ', 'ｱ', 'ｲ', 'ｳ', 'ｴ', 'ｵ', 'ｶ', 'ｷ', 'ｸ', 'ｹ', 'ｺ', 'ｻ', 'ｼ', 'ｽ', 'ｾ', 'ｿ', 'ﾀ', 'ﾁ', 'ﾂ', 'ﾃ', 'ﾄ', 'ﾅ', 'ﾆ', 'ﾇ', 'ﾈ', 'ﾉ', 'ﾊ', 'ﾋ', 'ﾌ', 'ﾍ', 'ﾎ', 'ﾏ', 'ﾐ', 'ﾑ', 'ﾒ', 'ﾓ', 'ﾔ', 'ﾕ', 'ﾖ', 'ﾗ', 'ﾘ', 'ﾙ', 'ﾚ', 'ﾛ', 'ﾜ', 'ｦ', 'ﾝ', 'ｧ', 'ｨ', 'ｩ', 'ｪ', 'ｫ', 'ｯ', 'ｬ', 'ｭ', 'ｮ', 'ｰ', '｡', '｢', '｣', '､', '･' );
		$full = array( 'ガ', 'ギ', 'グ', 'ゲ', 'ゴ', 'ザ', 'ジ', 'ズ', 'ゼ', 'ゾ', 'ダ', 'ヂ', 'ヅ', 'デ', 'ド', 'バ', 'ビ', 'ブ', 'ベ', 'ボ', 'パ', 'ピ', 'プ', 'ペ', 'ポ', 'ヴ', 'ア', 'イ', 'ウ', 'エ', 'オ', 'カ', 'キ', 'ク', 'ケ', 'コ', 'サ', 'シ', 'ス', 'セ', 'ソ', 'タ', 'チ', 'ツ', 'テ', 'ト', 'ナ', 'ニ', 'ヌ', 'ネ', 'ノ', 'ハ', 'ヒ', 'フ', 'ヘ', 'ホ', 'マ', 'ミ', 'ム', 'メ', 'モ', 'ヤ', 'ユ', 'ヨ', 'ラ', 'リ', 'ル', 'レ', 'ロ', 'ワ', 'ヲ', 'ン', 'ァ', 'ィ', 'ゥ', 'ェ', 'ォ', 'ッ', 'ャ', 'ュ', 'ョ', 'ー', '。', '「', '」', '、', '・' );
		return self::$kana = array_combine( $half, $full );
	}

	/** 全角英数字・記号（U+FF01〜FF5E）→ 半角の対応表（mbstring が無くても動くように、自前で作る）。 */
	private static $wide = null;

	private static function wide_map() {
		if ( null === self::$wide ) {
			self::$wide = array();
			for ( $i = 0x21; $i <= 0x7E; $i++ ) {
				self::$wide[ html_entity_decode( '&#' . ( 0xFEE0 + $i ) . ';', ENT_QUOTES, 'UTF-8' ) ] = chr( $i );
			}
		}
		return self::$wide;
	}

	public static function norm( $s ) {
		$s = (string) $s;
		// 全角英数字・記号（U+FF01〜FF5E）→ 半角
		$s = strtr( $s, self::wide_map() );
		$s = str_replace( "\u{3000}", ' ', $s );
		$s = strtr( $s, self::kana_map() );
		$s = strtolower( $s );
		$s = preg_replace( '/\s+/u', ' ', $s );
		return trim( $s );
	}

	/** 語順を並べ替えた管理用キー。 */
	public static function group_key( $s ) {
		$w = array_filter( explode( ' ', self::norm( $s ) ) );
		sort( $w, SORT_STRING );
		return implode( ' ', $w );
	}
}
