<?php
/**
 * Deterministic per-network formatter and bounded social-copy composer.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Content;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Formatter {
	/**
	 * Format a post using the configured network template.
	 *
	 * @param PostContext $context Post data.
	 * @param string      $network Network key.
	 * @return array
	 */
	public function format( PostContext $context, $network ) {
		$settings     = Settings::all();
		$template_key = $network . '_template';
		$defaults     = Settings::defaults();
		$template     = isset( $settings[ $template_key ] ) ? (string) $settings[ $template_key ] : ( isset( $defaults[ $template_key ] ) ? $defaults[ $template_key ] : '{title}' );
		$category     = $this->hashtags_from_terms( $context->categories );
		$tags         = $this->hashtags_from_terms( $context->tags );
		$hashtags     = $this->combined_hashtags( $context, (string) $settings['global_hashtags'] );
		$link         = $this->ai_link( $context, $network );

		$replace = array(
			'{title}'     => $context->title,
			'{excerpt}'   => $context->excerpt,
			'{content}'   => $context->content,
			'{paragraph}' => $context->paragraph,
			'{url}'       => ShareUrl::for_network( $context, $network ),
			'{site}'      => $context->site_name,
			'{domain}'    => $context->domain,
			'{category}'  => $category,
			'{tags}'      => $tags,
			'{hashtags}'  => $hashtags,
		);

		$text = trim( strtr( $template, $replace ) );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		return $this->constrain(
			array(
				'text'        => is_string( $text ) ? $text : '',
				'title'       => $context->title,
				'description' => $context->excerpt,
				'hashtags'    => $hashtags,
				'category'    => $category,
				'tags'        => $tags,
				'link'        => $link,
			),
			$network
		);
	}

	/**
	 * Build the deterministic footer used after AI output.
	 *
	 * @param PostContext $context Post data.
	 * @param string      $network Network key.
	 * @return string
	 */
	public function ai_footer( PostContext $context, $network ) {
		$hashtags = $this->taxonomy_hashtags( $context );
		$parts    = array_filter( array( trim( $this->ai_link( $context, $network ) ), trim( $hashtags ) ) );
		return implode( "\n\n", $parts );
	}

	/**
	 * Return the deterministic link/CTA used by AI copy.
	 *
	 * @param PostContext $context Post data.
	 * @param string      $network Network key.
	 * @return string
	 */
	public function ai_link( PostContext $context, $network ) {
		if ( in_array( $network, array( 'instagram', 'pinterest' ), true ) ) {
			return sprintf( /* translators: %s: website domain */ __( 'Leia a informação completa em %s', 'iara-native-ai-social-media-auto-poster' ), $context->domain );
		}

		return ShareUrl::for_network( $context, $network );
	}

	/**
	 * Networks whose AI-enabled copy must use the WordPress excerpt as the body.
	 *
	 * These are the short-form destinations in this plugin where the complete post
	 * budget is tight enough that an explanatory AI description should not be used.
	 *
	 * @param string $network Network key.
	 * @return bool
	 */
	public function uses_excerpt_for_ai( $network ) {
		return in_array( $network, array( 'bluesky', 'threads', 'pinterest', 'x' ), true );
	}

	/**
	 * Return the supported text limit for a network.
	 *
	 * @param string $network Network key.
	 * @return int
	 */
	public function text_limit( $network ) {
		$limits = array(
			'bluesky'   => 300,
			'x'         => 280,
			'threads'   => 500,
			'pinterest' => 500,
			'instagram' => 2200,
			'linkedin'  => 3000,
			'tumblr'    => 4096,
			'facebook'  => 60000,
		);

		return isset( $limits[ $network ] ) ? $limits[ $network ] : 3000;
	}

	/**
	 * Compose final social text with a real whole-post character budget.
	 *
	 * The primary body is used unchanged whenever the complete post fits. If it does
	 * not fit, the fallback body (normally the WordPress excerpt) is used instead.
	 * Link/CTA, separators and taxonomy hashtags are included in the budget. Hashtags
	 * are reduced from the end before prose is ever sacrificed. The method never
	 * publishes an arbitrary mid-sentence fragment: if no complete excerpt sentence
	 * fits, a complete title is preferred.
	 *
	 * @param string $primary_body  Shared AI body.
	 * @param string $fallback_body Excerpt/source fallback.
	 * @param string $title         Post title.
	 * @param string $link          Link or platform CTA.
	 * @param string $hashtags      Taxonomy hashtags.
	 * @param string $network       Network key.
	 * @return array{text:string,body:string,hashtags:string}
	 */
	public function compose_bounded( $primary_body, $fallback_body, $title, $link, $hashtags, $network ) {
		$primary_body  = $this->normalize_inline( $primary_body );
		$fallback_body = $this->normalize_inline( $fallback_body );
		$title         = $this->normalize_inline( $title );
		$link          = trim( (string) $link );
		$hashtags      = trim( (string) $hashtags );

		$full = $this->compose_parts( $primary_body, $link, $hashtags );
		if ( '' !== $primary_body && $this->fits( $full, $network ) ) {
			return array(
				'text'     => $full,
				'body'     => $primary_body,
				'hashtags' => $hashtags,
			);
		}

		$hashtag_items = '' === $hashtags ? array() : preg_split( '/\s+/u', $hashtags, -1, PREG_SPLIT_NO_EMPTY );
		$hashtag_items = is_array( $hashtag_items ) ? array_values( $hashtag_items ) : array();

		if ( '' !== $fallback_body ) {
			for ( $count = count( $hashtag_items ); $count >= 0; --$count ) {
				$current_hashtags = implode( ' ', array_slice( $hashtag_items, 0, $count ) );
				$text             = $this->compose_parts( $fallback_body, $link, $current_hashtags );
				if ( $this->fits( $text, $network ) ) {
					return array(
						'text'     => $text,
						'body'     => $fallback_body,
						'hashtags' => $current_hashtags,
					);
				}
			}
		}

		if ( '' !== $fallback_body ) {
			for ( $count = count( $hashtag_items ); $count >= 0; --$count ) {
				$current_hashtags = implode( ' ', array_slice( $hashtag_items, 0, $count ) );
				$footer           = $this->compose_parts( '', $link, $current_hashtags );
				$separator        = '' !== $footer ? "\n\n" : '';
				$body_limit       = $this->text_limit( $network ) - $this->measure( $footer, $network ) - $this->measure( $separator, $network );
				$candidate        = $this->complete_sentences_within( $fallback_body, $body_limit, $network );
				if ( '' === $candidate ) {
					continue;
				}
				$text = $this->compose_parts( $candidate, $link, $current_hashtags );
				if ( $this->fits( $text, $network ) ) {
					return array(
						'text'     => $text,
						'body'     => $candidate,
						'hashtags' => $current_hashtags,
					);
				}
			}
		}

		
		if ( '' !== $title ) {
			for ( $count = count( $hashtag_items ); $count >= 0; --$count ) {
				$current_hashtags = implode( ' ', array_slice( $hashtag_items, 0, $count ) );
				$text             = $this->compose_parts( $title, $link, $current_hashtags );
				if ( $this->fits( $text, $network ) ) {
					return array(
						'text'     => $text,
						'body'     => $title,
						'hashtags' => $current_hashtags,
					);
				}
			}
		}

		if ( '' !== $link && $this->fits( $link, $network ) ) {
			return array(
				'text'     => $link,
				'body'     => '',
				'hashtags' => '',
			);
		}

		return array();
	}

	/**
	 * Enforce platform text limits without producing chopped prose.
	 *
	 * @param array  $copy    Copy fields.
	 * @param string $network Network key.
	 * @return array
	 */
	public function constrain( $copy, $network ) {
		$text     = isset( $copy['text'] ) ? (string) $copy['text'] : '';
		$title    = isset( $copy['title'] ) ? (string) $copy['title'] : '';
		$body     = isset( $copy['description'] ) ? (string) $copy['description'] : '';
		$link     = isset( $copy['link'] ) ? (string) $copy['link'] : '';
		$hashtags = isset( $copy['hashtags'] ) ? trim( (string) $copy['hashtags'] ) : '';

		if ( ! $this->fits( $text, $network ) ) {
			$bounded = $this->compose_bounded( $body, $body, $title, $link, $hashtags, $network );
			if ( ! empty( $bounded['text'] ) ) {
				$text              = $bounded['text'];
				$body              = $bounded['body'];
				$hashtags          = $bounded['hashtags'];
			} else {
				throw new RuntimeException( __( 'The prepared social copy cannot fit this network without cutting meaningful text. Shorten the URL, excerpt, title, or taxonomy terms.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
			}
		}

		$copy['text']        = trim( $text );
		$copy['title']       = $this->truncate( $title, 200 );
		$copy['description'] = $this->truncate( $body, 500 );
		$copy['hashtags']    = $hashtags;
		$copy['link']        = $link;
		return $copy;
	}

	/**
	 * Build taxonomy-only hashtags for AI output.
	 *
	 * @param PostContext $context Post context.
	 * @return string
	 */
	public function taxonomy_hashtags( PostContext $context ) {
		return $this->hashtags_from_terms( array_merge( $context->categories, $context->tags ) );
	}

	/** @param PostContext $context Context. @param string $global Global tags. @return string */
	public function combined_hashtags( PostContext $context, $global = '' ) {
		$all = array_merge( $context->categories, $context->tags );
		$global_items = preg_split( '/[,\n]+/', $global );
		if ( is_array( $global_items ) ) {
			$all = array_merge( $all, $global_items );
		}
		return $this->hashtags_from_terms( $all );
	}

	/**
	 * Normalize taxonomy labels into compact hashtags. "Two Words" becomes "#TwoWords".
	 *
	 * @param array $terms Terms.
	 * @param int   $limit Max count.
	 * @return string
	 */
	public function hashtags_from_terms( $terms, $limit = 0 ) {
		$tags = array();
		foreach ( (array) $terms as $term ) {
			$term = trim( remove_accents( wp_strip_all_tags( (string) $term ) ) );
			if ( '' === $term ) {
				continue;
			}
			$words = preg_split( '/[^A-Za-z0-9]+/', ltrim( $term, '#' ) );
			$words = is_array( $words ) ? array_filter( $words, 'strlen' ) : array();
			$slug  = '';
			foreach ( $words as $word ) {
				$slug .= ucfirst( strtolower( $word ) );
			}
			if ( '' !== $slug ) {
				$tags[] = '#' . $slug;
			}
		}
		$tags = array_values( array_unique( $tags ) );
		if ( $limit > 0 ) {
			$tags = array_slice( $tags, 0, $limit );
		}
		return implode( ' ', $tags );
	}

	/** @param string $body Body. @param string $link Link/CTA. @param string $hashtags Hashtags. @return string */
	private function compose_parts( $body, $link, $hashtags ) {
		$parts = array();
		foreach ( array( $body, $link, $hashtags ) as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Keep only complete sentences that fit a body budget.
	 *
	 * @param string $value   Source text.
	 * @param int    $max     Available body characters/graphemes.
	 * @param string $network Network key.
	 * @return string
	 */
	private function complete_sentences_within( $value, $max, $network ) {
		$value = $this->normalize_inline( $value );
		if ( $max < 24 || '' === $value ) {
			return '';
		}
		if ( $this->measure( $value, $network ) <= $max ) {
			return $value;
		}

		$sentences = preg_split( '/(?<=[.!?])\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY );
		$kept      = '';
		foreach ( (array) $sentences as $sentence ) {
			$sentence  = trim( (string) $sentence );
			$candidate = '' === $kept ? $sentence : $kept . ' ' . $sentence;
			if ( $this->measure( $candidate, $network ) > $max ) {
				break;
			}
			$kept = $candidate;
		}
		if ( '' !== $kept ) {
			return $kept;
		}

		

		

		return '';
	}

	/** @param string $value Value. @return string */
	private function normalize_inline( $value ) {
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return trim( is_string( $value ) ? $value : '' );
	}

	/** @param string $text Text. @param string $network Network key. @return bool */
	private function fits( $text, $network ) {
		if ( $this->measure( $text, $network ) > $this->text_limit( $network ) ) {
			return false;
		}

		if ( 'bluesky' === $network && strlen( (string) $text ) > 3000 ) {
			return false;
		}
		return true;
	}

	/**
	 * Measure user-visible text. Bluesky enforces grapheme clusters, not PHP bytes.
	 *
	 * @param string $value   Value.
	 * @param string $network Network key.
	 * @return int
	 */
	private function measure( $value, $network ) {
		$value = (string) $value;
		if ( 'x' === $network ) {
			return \IaraNativeAISocialMediaAutoPoster\Support\XText::weighted_length( $value );
		}
		if ( 'bluesky' === $network ) {
			if ( function_exists( 'grapheme_strlen' ) ) {
				$length = grapheme_strlen( $value );
				if ( false !== $length ) {
					return (int) $length;
				}
			}
			if ( preg_match_all( '/\X/u', $value, $matches ) ) {
				return count( $matches[0] );
			}
		}
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
	}

	/** @param string $value Value. @param int $max Max chars. @return string */
	private function truncate( $value, $max ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $value ) > $max ) {
			return rtrim( mb_substr( $value, 0, max( 1, $max - 1 ) ) ) . '…';
		}
		if ( ! function_exists( 'mb_strlen' ) && strlen( $value ) > $max ) {
			return rtrim( substr( $value, 0, max( 1, $max - 3 ) ) ) . '...';
		}
		return $value;
	}
}
