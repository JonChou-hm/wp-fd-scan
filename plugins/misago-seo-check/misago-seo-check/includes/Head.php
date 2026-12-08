<?php
namespace CIH\AiBlogAgent;

defined( 'ABSPATH' ) || exit;

/**
 * SEOプラグイン（Rank Math・Yoast など）が無いサイトに、検索結果の説明文（meta description）と
 * SNS で共有したときの表示（OGP）を出す（0.9.6）。SEOプラグインがあれば何もしない（二重に出さない）。
 *
 * 説明文：AIが作った説明文 → 抜粋 → 本文の初め（約110文字）の順。トップページはキャッチフレーズ → サイトの強み。
 */
final class Head {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output' ), 1 );
	}

	/** 説明文などを出しているSEOプラグインの名前（なければ空）。 */
	public static function seo_plugin() {
		$checks = array(
			'Rank Math'         => defined( 'RANK_MATH_VERSION' ) || class_exists( '\RankMath' ),
			'Yoast SEO'         => defined( 'WPSEO_VERSION' ),
			'All in One SEO'    => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
			'SEOPress'          => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework' => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'SEO SIMPLE PACK'   => defined( 'SSP_VERSION' ) || class_exists( '\SEO_SIMPLE_PACK' ),
		);
		foreach ( $checks as $name => $on ) {
			if ( $on ) {
				return $name;
			}
		}
		return (string) apply_filters( 'aiag_head_seo_plugin', '' );
	}

	/** 出すか（設定がオン・SEOプラグインが無い）。 */
	public static function enabled() {
		return 'off' !== Settings::get( 'head_meta' ) && '' === self::seo_plugin();
	}

	/** 文を説明文の長さにそろえる。 */
	private static function clip( $text, $len = 110 ) {
		$t = html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $text ) ), ENT_QUOTES, 'UTF-8' );
		$t = trim( (string) preg_replace( '/\s+/u', ' ', $t ) );
		return mb_strlen( $t ) > $len ? mb_substr( $t, 0, $len ) . '…' : $t;
	}

	/** 記事・ページの説明文。 */
	public static function description( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$d = trim( (string) get_post_meta( $post->ID, '_aiag_meta_description', true ) );
		if ( '' !== $d ) {
			return $d;
		}
		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			return self::clip( $post->post_excerpt );
		}
		// 先頭の「18歳未満…」のような短い注意書きだけの段落は飛ばす
		$text = (string) preg_replace( '#<p[^>]*>\s*(<strong>)?[^<]{0,30}(</strong>)?\s*</p>#u', '', (string) $post->post_content );
		return self::clip( $text );
	}

	/** 今のページの説明文（出さないページは空）。 */
	public static function current_description() {
		if ( is_singular() ) {
			return self::description( get_queried_object_id() );
		}
		if ( is_front_page() || is_home() ) {
			$tag = trim( (string) get_bloginfo( 'description' ) );
			if ( '' !== $tag ) {
				return self::clip( $tag );
			}
			$p = (array) Settings::get( 'site_profile' );
			return self::clip( (string) ( $p['strengths'] ?? '' ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			return self::clip( (string) term_description() );
		}
		return '';
	}

	public static function output() {
		if ( ! self::enabled() || is_feed() || is_404() || is_search() ) {
			return;
		}
		$desc = self::current_description();
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		// SNS 用の表示（Jetpack などが出しているときは出さない）
		if ( ! apply_filters( 'aiag_head_ogp', ! class_exists( '\Jetpack' ) ) ) {
			return;
		}
		$og = array(
			'og:locale'    => str_replace( '-', '_', get_bloginfo( 'language' ) ),
			'og:site_name' => get_bloginfo( 'name' ),
		);
		$img = '';
		if ( is_singular() ) {
			$id                = get_queried_object_id();
			$og['og:type']     = 'article';
			$og['og:title']    = html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
			$og['og:url']      = get_permalink( $id );
			$img               = (string) get_the_post_thumbnail_url( $id, 'large' );
		} elseif ( is_front_page() || is_home() ) {
			$og['og:type']  = 'website';
			$og['og:title'] = get_bloginfo( 'name' );
			$og['og:url']   = home_url( '/' );
		} else {
			return;
		}
		if ( '' !== $desc ) {
			$og['og:description'] = $desc;
		}
		if ( '' === $img ) {
			$img = (string) get_site_icon_url( 512 );
		}
		if ( '' !== $img ) {
			$og['og:image'] = $img;
		}
		foreach ( $og as $k => $v ) {
			if ( '' !== (string) $v ) {
				echo '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '" />' . "\n";
			}
		}
		$big = is_singular() && has_post_thumbnail( get_queried_object_id() );
		echo '<meta name="twitter:card" content="' . ( $big ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
	}
}
