<?php
/**
 * 护栏：确定性后处理。
 *
 * 这是 alt-text-core/guardrails.py 的 PHP 移植，生产实现。
 * 设计原则：凡是代码能 100% 保证的事情，就不交给模型。
 *
 * 两边行为必须一致，靠同一份 guardrail_cases.json 验证：
 *     php tests/test-guardrails.php
 * Python 参考实现：python3 ../alt-text-core/test_guardrails.py
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Guardrails {

	/** 硬上限：抓失控输出（朴素提示词下平均 924 字符），不是"稍微长了一点"。 */
	const HARD_LIMIT = 200;

	/** 装饰性判定允许的最大输出长度；正常就是 "DECORATIVE" 一个词。 */
	const DECORATIVE_LIMIT = 40;

	/** 通用到没有任何信息量的 alt。 */
	private const GENERIC_ALT = array(
		'image', 'photo', 'picture', 'img', 'pic', 'graphic', 'banner', 'icon',
		'untitled', 'screenshot', 'logo', 'cover', 'thumbnail', 'slide', 'hero',
	);

	/**
	 * 标记的人话解释。措辞要能让人立刻知道该看什么。
	 *
	 * 这里的英文是**源字符串**，中文等其它语言走 .po 翻译。
	 * JS 侧（编辑器侧栏）有一份对应的副本，措辞必须保持一致。
	 */
	public static function flag_label( $flag ) {
		$map = array(
			'missing'             => __( 'This image has no alt text yet.', 'altmend' ),
			'filename_alt'        => __( 'The current alt text is a file name.', 'altmend' ),
			'generic_alt'         => __( 'The current alt text is too generic.', 'altmend' ),
			'would_be_cleaned'    => __( 'The current alt text needs cleaning up.', 'altmend' ),
			'keyword_stuffed'     => __( 'The current alt text looks like keyword stuffing.', 'altmend' ),
			'quoted_text'         => __( 'The suggestion quotes text from the image. Please confirm that text is clearly readable.', 'altmend' ),
			'uncertain_wording'   => __( 'The suggestion uses uncertain wording such as "likely". The model was not sure.', 'altmend' ),
			'too_long'            => __( 'The suggestion is too long for a screen reader.', 'altmend' ),
			'redundant_prefix'    => __( 'The suggestion starts with "This is an image of", which is redundant.', 'altmend' ),
			'decorative_mismatch' => __( 'The model called this decorative but also wrote a description.', 'altmend' ),
		);
		return $map[ $flag ] ?? $flag;
	}

	private const LABEL_RE = '/^\s*(?:alt(?:\s*text)?\s*[:\x{FF1A}\-]\s*)?'
		. '(?:photo|text|chart|image|picture|functional|decorative|graphic)\s*[:\x{FF1A}\-]\s*/iu';

	private const REDUNDANT_RE = '/^(?:this is an image of|this image (?:shows|is|displays|features)|'
		. 'image of|picture of|photo of|a photo (?:showing|of|that shows)|'
		. 'an image of|the image (?:shows|is|displays)|this (?:is a|is an) (?:photo|image|picture))\s*/iu';

	private const HEDGE_RE = '/\b(?:likely|probably|possibly|perhaps|appears to be|seems to be|might be|'
		. 'most likely|presumably|apparently)\b/iu';

	private const MARKDOWN_RE = '/(?:\*\*|__|^#{1,6}\s|^\s*[-*]\s)/mu';

	private const FILENAME_RE = '/\.(?:jpe?g|png|gif|webp|svg|bmp|tiff?)\b/iu';

	private const CAMERA_NAME_RE = '/^(?:dsc|dscf|img|mvimg|p|dji|gopr|screenshot|photo|image)[\s_\-]?\d{3,}$/iu';

	/**
	 * 清洗并检查一段模型输出。
	 *
	 * @param string $text       模型原始输出。
	 * @param string $image_type DECORATIVE 或 CONTENT。
	 * @return array {alt, raw, type, applied, flags, needs_human}
	 */
	public static function clean( $text, $image_type = 'CONTENT' ) {
		$raw     = trim( (string) $text );
		$alt     = $raw;
		$applied = array();
		$flags   = array();

		list( $alt, $changed ) = self::strip_label( $alt );
		if ( $changed ) {
			$applied[] = 'strip_label';
		}

		list( $alt, $changed ) = self::strip_outer_quotes( $alt );
		if ( $changed ) {
			$applied[] = 'strip_outer_quotes';
		}

		list( $alt, $changed ) = self::strip_redundant_prefix( $alt );
		if ( $changed ) {
			$applied[] = 'strip_redundant_prefix';
		} elseif ( preg_match( self::REDUNDANT_RE, $alt ) ) {
			$flags[] = 'redundant_prefix';
		}

		list( $alt, $changed ) = self::strip_markdown( $alt );
		if ( $changed ) {
			$applied[] = 'strip_markdown';
		}

		$alt = trim( (string) preg_replace( '/\s{2,}/u', ' ', $alt ) );

		// ---- 长度：只抓失控输出，不按软预算报假警 ----
		if ( 'DECORATIVE' === $image_type ) {
			if ( mb_strlen( $alt ) > self::DECORATIVE_LIMIT ) {
				$flags[] = 'decorative_mismatch';
			}
		} elseif ( mb_strlen( $alt ) > self::HARD_LIMIT ) {
			$flags[] = 'too_long';
		}

		// ---- 引号引用：一律交人工确认，不做启发式过滤 ----
		// v1 把画面上看不清的招牌读成 "G-H"、"道頓堀" 并加引号引用。
		// 试过按关键词区分（alt 里有 sign / poster 就算合法），但那一句本身就带 "signs"，
		// 关键词法在关键案例上直接失效。宁可过度标记。
		if ( self::quoted_spans( $alt ) ) {
			$flags[] = 'quoted_text';
		}

		if ( preg_match( self::HEDGE_RE, $alt ) ) {
			$flags[] = 'uncertain_wording';
		}

		if ( 'DECORATIVE' === $image_type && ! in_array( strtoupper( trim( $alt ) ), array( '', 'DECORATIVE' ), true ) ) {
			$flags[] = 'decorative_mismatch';
		}

		$flags = array_values( array_unique( $flags ) );

		$needs_human = (
			'DECORATIVE' === $image_type
			|| in_array( 'quoted_text', $flags, true )
			|| in_array( 'uncertain_wording', $flags, true )
			|| in_array( 'too_long', $flags, true )
			|| in_array( 'decorative_mismatch', $flags, true )
			|| in_array( 'redundant_prefix', $flags, true )
		);

		return array(
			'alt'         => ( 'DECORATIVE' === strtoupper( $alt ) ) ? '' : $alt,
			'raw'         => $raw,
			'type'        => $image_type,
			'applied'     => $applied,
			'flags'       => $flags,
			'needs_human' => $needs_human,
		);
	}

	/**
	 * 零成本检查一段**已有的** alt：不修改内容、不调用模型。
	 *
	 * 这是免费版的核心钩子——大多数站点的 alt 早就有，只是很糟。
	 *
	 * @param string $text 已有的 alt。
	 * @return string[] 标记列表。
	 */
	public static function audit( $text ) {
		$t = trim( (string) $text );
		if ( '' === $t ) {
			return array( 'missing' );
		}

		$flags = array();

		if ( preg_match( self::FILENAME_RE, $t ) || preg_match( self::CAMERA_NAME_RE, $t ) ) {
			$flags[] = 'filename_alt';
		}

		if ( in_array( strtolower( rtrim( trim( $t ), '.' ) ), self::GENERIC_ALT, true ) ) {
			$flags[] = 'generic_alt';
		}

		$cleaned = self::clean( $t, 'CONTENT' );
		$flags   = array_merge( $flags, $cleaned['flags'] );
		if ( ! empty( $cleaned['applied'] ) ) {
			$flags[] = 'would_be_cleaned';
		}

		$parts = preg_split( '/[,;\x{FF0C}\x{FF1B}]/u', $t );
		$parts = array_values( array_filter( $parts, static fn( $p ) => '' !== trim( $p ) ) );
		if ( count( $parts ) >= 6 ) {
			$total = 0;
			foreach ( $parts as $p ) {
				$total += mb_strlen( trim( $p ) );
			}
			if ( $total / count( $parts ) < 24 ) {
				$flags[] = 'keyword_stuffed';
			}
		}

		return array_values( array_unique( $flags ) );
	}

	// ------------------------------------------------------------------ 内部

	private static function strip_label( $text ) {
		$new = preg_replace( self::LABEL_RE, '', $text );
		return array( $new, $new !== $text );
	}

	private static function strip_outer_quotes( $text ) {
		$s     = trim( $text );
		$pairs = array(
			array( '"', '"' ),
			array( "'", "'" ),
			array( "\u{201C}", "\u{201D}" ),
			array( "\u{300C}", "\u{300D}" ),
			array( "\u{2018}", "\u{2019}" ),
		);
		foreach ( $pairs as $pair ) {
			list( $a, $b ) = $pair;
			$len = mb_strlen( $s );
			if ( $len >= 2 && mb_substr( $s, 0, 1 ) === $a && mb_substr( $s, -1 ) === $b ) {
				$inner = trim( mb_substr( $s, 1, $len - 2 ) );
				if ( '' !== $inner && false === mb_strpos( $inner, $a ) && false === mb_strpos( $inner, $b ) ) {
					return array( $inner, true );
				}
			}
		}
		return array( $text, false );
	}

	private static function strip_redundant_prefix( $text ) {
		$s = trim( $text );
		if ( ! preg_match( self::REDUNDANT_RE, $s, $m ) ) {
			return array( $text, false );
		}
		$rest = trim( mb_substr( $s, mb_strlen( $m[0] ) ) );
		if ( mb_strlen( $rest ) < 8 ) {
			return array( $text, false );
		}
		$first = mb_strtoupper( mb_substr( $rest, 0, 1 ) );
		return array( $first . mb_substr( $rest, 1 ), true );
	}

	private static function strip_markdown( $text ) {
		$new = preg_replace( self::MARKDOWN_RE, '', $text );
		$new = str_replace( array( '**', '__' ), '', $new );
		$new = trim( (string) preg_replace( '/\s{2,}/u', ' ', $new ) );
		return array( $new, $new !== $text );
	}

	/** 找出被引号引用的片段。 */
	private static function quoted_spans( $text ) {
		$spans = array();
		$pats  = array(
			'/"([^"\n]{1,80})"/u',
			'/\x{201C}([^\x{201D}\n]{1,80})\x{201D}/u',
			'/\x{300C}([^\x{300D}\n]{1,80})\x{300D}/u',
		);
		foreach ( $pats as $p ) {
			if ( preg_match_all( $p, $text, $m ) ) {
				foreach ( $m[1] as $s ) {
					$s = trim( $s );
					if ( '' !== $s ) {
						$spans[] = $s;
					}
				}
			}
		}
		return $spans;
	}
}
