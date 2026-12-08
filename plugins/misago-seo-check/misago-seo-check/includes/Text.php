<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * 文字の小道具（無料版・直販版の両方が使う）。
 */
final class Text {

	/** 本文の文字数（タグと空白を除く）。 */
	public static function length( $html ) {
		return mb_strlen( preg_replace( '/\s+/u', '', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** 「よくある質問」の見出しか。 */
	public static function is_faq_heading( $text ) {
		// 0.9.9：ベトナム語・インドネシア語・英語の「よくある質問」も見分ける
		return (bool) preg_match( '/よくある(ご)?質問|よくあるQ|FAQ|Q\s*&\s*A|Ｑ＆Ａ|c[aâ]u h[oỏ]i th[uư][oờ]ng g[aặ]p|pertanyaan (yang )?(sering|umum)|frequently asked/ui', (string) $text );
	}

	/** 比べるために小文字にして、ベトナム語などの記号を外し、空白をそろえる（0.9.9）。 */
	public static function fold( $s ) {
		$s = mb_strtolower( trim( (string) preg_replace( '/[\s　]+/u', ' ', (string) $s ) ) );
		if ( function_exists( 'remove_accents' ) ) {
			$s = remove_accents( $s );
		} elseif ( class_exists( '\Normalizer' ) ) {
			$s = (string) preg_replace( '/\p{Mn}+/u', '', (string) \Normalizer::normalize( $s, \Normalizer::FORM_D ) );
		}
		return str_replace( 'đ', 'd', $s );
	}

	/**
	 * タイトルに、キーワードの語がすべて入っているか（0.9.9）。
	 * 「ベトナム人 採用 日本語」は、「ベトナム人を採用する前に…日本語の準備」に入っているとみなす（語の順と間の言葉は問わない）。
	 */
	public static function kw_in_title( $title, $kw ) {
		$t = self::fold( $title );
		$k = self::fold( $kw );
		if ( '' === $k ) {
			return false;
		}
		foreach ( explode( ' ', $k ) as $w ) {
			if ( '' !== $w && false === mb_strpos( $t, $w ) ) {
				return false;
			}
		}
		return true;
	}

	/** 記事の言語ごとの、プラグインが記事に足す文字（0.9.9）。 */
	public static function labels( $lang ) {
		$m = array(
			'ja' => array( 'cta' => 'お問い合わせ・ご相談はこちら', 'related' => '関連記事', 'points' => 'ポイント', 'locale' => 'ja_JP' ),
			'vi' => array( 'cta' => 'Liên hệ và đăng ký tại đây', 'related' => 'Bài viết liên quan', 'points' => 'Điểm chính', 'locale' => 'vi_VN' ),
			'id' => array( 'cta' => 'Hubungi kami dan daftar di sini', 'related' => 'Artikel terkait', 'points' => 'Poin penting', 'locale' => 'id_ID' ),
			'en' => array( 'cta' => 'Contact us here', 'related' => 'Related articles', 'points' => 'Key points', 'locale' => 'en_US' ),
		);
		$m = (array) apply_filters( 'aiag_lang_labels', $m );
		return $m[ $lang ] ?? $m['ja'];
	}

	/** 使える記事の言語。 */
	const LANGS = array( 'ja', 'vi', 'id', 'en' );
}
