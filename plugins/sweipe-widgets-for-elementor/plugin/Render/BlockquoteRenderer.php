<?php
/**
 * Blockquote renderer.
 *
 * Markup moved out of BlockquoteWidget::render(), and the tweet URL helper moved with
 * it: the widget's private get_tweet_url() used only its two arguments, so it lives here
 * as tweet_url() and the widget calls the renderer.
 *
 * The widget's styling travels through Elementor `selectors`, which put direct CSS
 * properties on the box, the content, the mark and the author — blockquote.css reads no
 * custom property of its own. The block path therefore writes the same properties inline
 * through the slots inline_styles() returns: '' (root), box, content, mark, author,
 * author_name, author_title. Where the widget scopes a selector (the accent border only
 * exists on the `border` skin) inline_styles() keeps the same gate, or the block would
 * grow a border the widget never draws.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Class BlockquoteRenderer
 */
class BlockquoteRenderer {

	/**
	 * Render the quote.
	 *
	 * @param array<string,mixed>  $settings Widget settings or block attributes.
	 * @param array<string,string> $styles   Slot => inline declarations.
	 * @return string
	 */
	public static function render( array $settings, array $styles = array() ): string {
		$skin             = (string) ( $settings['skin'] ?? 'classic' );
		$show_tweet       = 'yes' === ( $settings['show_tweet_button'] ?? '' );
		$show_quote_marks = in_array( $skin, array( 'classic', 'quotation' ), true );

		$slot = static function ( string $name ) use ( $styles ): string {
			$declarations = (string) ( $styles[ $name ] ?? '' );

			return '' === $declarations ? '' : ' style="' . esc_attr( $declarations ) . '"';
		};

		$html  = '<div data-sweipe-widget="blockquote" data-blockquote-skin="' . esc_attr( $skin ) . '"' . $slot( '' ) . '>';
		$html .= '<div data-blockquote-box' . $slot( 'box' ) . '>';

		if ( $show_quote_marks ) {
			$html .= '<span data-blockquote-mark aria-hidden="true"' . $slot( 'mark' ) . '>"</span>';
		}

		if ( ! empty( $settings['quote_content'] ) ) {
			$html .= '<blockquote data-blockquote-content' . $slot( 'content' ) . '>' . esc_html( (string) $settings['quote_content'] ) . '</blockquote>';
		}

		if ( ! empty( $settings['author_name'] ) || ! empty( $settings['author_title'] ) ) {
			$html .= '<footer data-blockquote-author' . $slot( 'author' ) . '>';

			if ( ! empty( $settings['author_name'] ) ) {
				$html .= '<cite data-blockquote-author-name' . $slot( 'author_name' ) . '>' . esc_html( (string) $settings['author_name'] ) . '</cite>';
			}

			if ( ! empty( $settings['author_title'] ) ) {
				$html .= '<span data-blockquote-author-title' . $slot( 'author_title' ) . '>' . esc_html( (string) $settings['author_title'] ) . '</span>';
			}

			$html .= '</footer>';
		}

		if ( $show_tweet && ! empty( $settings['quote_content'] ) ) {
			$html .= '<a href="' . esc_url( self::tweet_url( (string) $settings['quote_content'], (string) ( $settings['author_name'] ?? '' ) ) ) . '" data-blockquote-tweet target="_blank" rel="noopener noreferrer">';
			$html .= '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>';
			$html .= esc_html( (string) ( $settings['tweet_button_text'] ?? 'Tweet' ) );
			$html .= '</a>';
		}

		return $html . '</div></div>';
	}

	/**
	 * Inline declarations for the block path, mirroring the widget's `selectors`.
	 *
	 * @param array<string,mixed> $settings Widget settings or block attributes.
	 * @return array<string,string> Slot => declarations.
	 */
	public static function inline_styles( array $settings ): array {
		$skin   = (string) ( $settings['skin'] ?? 'classic' );
		$styles = array();

		if ( in_array( ( $settings['alignment'] ?? '' ), array( 'left', 'center', 'right' ), true ) ) {
			$styles[''] = 'text-align:' . (string) $settings['alignment'];
		}

		$box = array(
			'background-color' => StyleHelper::color( $settings['box_background'] ?? '' ),
			'padding'          => self::dimensions( $settings['box_padding'] ?? null ),
			'border-radius'    => self::dimensions( $settings['box_border_radius'] ?? null ),
		);

		$border_width = self::dimensions( $settings['box_border_width'] ?? null );
		$border_style = (string) ( $settings['box_border_border'] ?? '' );
		$border_color = StyleHelper::color( $settings['box_border_color'] ?? '' );

		if ( '' !== $border_width || '' !== $border_color ) {
			$box['border-style'] = '' !== $border_style ? $border_style : 'solid';
		}

		if ( '' !== $border_width ) {
			$box['border-width'] = $border_width;
		}

		if ( '' !== $border_color ) {
			$box['border-color'] = $border_color;
		}

		if ( 'yes' === (string) ( $settings['box_shadow_box_shadow_type'] ?? '' ) ) {
			$box['box-shadow'] = self::shadow( $settings['box_shadow_box_shadow'] ?? null );
		}

		// The accent controls carry `condition => skin: border` and their selectors name
		// the skin, so they are emitted under the same gate; they come last so the left
		// edge wins over the full border shorthand above.
		if ( 'border' === $skin ) {
			$accent_color = StyleHelper::color( $settings['border_accent_color'] ?? '' );
			$accent_width = StyleHelper::length( $settings['border_accent_width'] ?? null );

			if ( '' !== $accent_color ) {
				$box['border-left-color'] = $accent_color;
			}

			if ( '' !== $accent_width ) {
				$box['border-left-width'] = $accent_width;
			}
		}

		$box_declarations = StyleHelper::declarations( $box );
		if ( '' !== $box_declarations ) {
			$styles['box'] = $box_declarations;
		}

		$content = array_merge(
			array(
				'color'         => StyleHelper::color( $settings['quote_color'] ?? '' ),
				'margin-bottom' => StyleHelper::length( $settings['quote_spacing'] ?? null ),
			),
			self::typography( $settings['quote_typography'] ?? null )
		);

		$content_declarations = StyleHelper::declarations( $content );
		if ( '' !== $content_declarations ) {
			$styles['content'] = $content_declarations;
		}

		$mark_declarations = StyleHelper::declarations(
			array(
				'color'     => StyleHelper::color( $settings['quote_mark_color'] ?? '' ),
				'font-size' => StyleHelper::length( $settings['quote_mark_size'] ?? null ),
			)
		);

		if ( '' !== $mark_declarations ) {
			$styles['mark'] = $mark_declarations;
		}

		$author_declarations = StyleHelper::declarations(
			array(
				'gap' => StyleHelper::length( $settings['author_gap'] ?? null ),
			)
		);

		if ( '' !== $author_declarations ) {
			$styles['author'] = $author_declarations;
		}

		$name = array_merge(
			array( 'color' => StyleHelper::color( $settings['author_name_color'] ?? '' ) ),
			self::typography( $settings['author_name_typography'] ?? null )
		);

		$name_declarations = StyleHelper::declarations( $name );
		if ( '' !== $name_declarations ) {
			$styles['author_name'] = $name_declarations;
		}

		$title = array_merge(
			array( 'color' => StyleHelper::color( $settings['author_title_color'] ?? '' ) ),
			self::typography( $settings['author_title_typography'] ?? null )
		);

		$title_declarations = StyleHelper::declarations( $title );
		if ( '' !== $title_declarations ) {
			$styles['author_title'] = $title_declarations;
		}

		return $styles;
	}

	/**
	 * X/Twitter intent URL — moved from BlockquoteWidget::get_tweet_url().
	 *
	 * @param string $quote  Quote text.
	 * @param string $author Author name.
	 * @return string
	 */
	public static function tweet_url( string $quote, string $author ): string {
		$text = $quote;
		if ( ! empty( $author ) ) {
			$text .= ' — ' . $author;
		}

		$url = get_permalink();

		return add_query_arg(
			array(
				'text' => rawurlencode( $text ),
				'url'  => rawurlencode( $url ),
			),
			'https://twitter.com/intent/tweet'
		);
	}

	/**
	 * Typography group value to declarations.
	 *
	 * The member set mirrors the group the editor schema exposes (the same four members
	 * the other twins use), so an inspector field and a CSS property are one and one.
	 *
	 * @param mixed $value Typography group array.
	 * @return array<string,string> Property => value.
	 */
	private static function typography( $value ): array {
		return StyleHelper::typography(
			$value,
			array(
				'font_size'      => 'font-size',
				'font_weight'    => 'font-weight',
				'letter_spacing' => 'letter-spacing',
				'text_transform' => 'text-transform',
			)
		);
	}

	/**
	 * Dimensions value for the box slots.
	 *
	 * The block's sides are independent numbers, and a side the author never touched is
	 * absent from the object — while StyleHelper::dimensions() is deliberately strict (a
	 * partial shorthand would be a lie). Filling the missing sides with 0 is what an
	 * untouched side of the Elementor control means, so the two paths agree.
	 *
	 * @param mixed $value Dimensions object or shorthand string.
	 * @return string
	 */
	private static function dimensions( $value ): string {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? trim( $value ) : '';
		}

		if ( empty( $value ) ) {
			return '';
		}

		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$value[ $side ] = $value[ $side ] ?? 0;
		}

		return StyleHelper::dimensions( $value );
	}

	/**
	 * Box shadow group value to the `box-shadow` shorthand.
	 *
	 * @param mixed $value Box shadow object.
	 * @return string
	 */
	private static function shadow( $value ): string {
		if ( ! is_array( $value ) ) {
			return '';
		}

		$parts = array(
			StyleHelper::length( $value['horizontal'] ?? 0 ),
			StyleHelper::length( $value['vertical'] ?? 0 ),
			StyleHelper::length( $value['blur'] ?? 0 ),
			StyleHelper::length( $value['spread'] ?? 0 ),
		);

		$color = StyleHelper::color( $value['color'] ?? '' );
		$inset = 'inset' === ( $value['position'] ?? '' ) ? ' inset' : '';

		return trim( implode( ' ', $parts ) . ( '' !== $color ? ' ' . $color : '' ) . $inset );
	}
}
