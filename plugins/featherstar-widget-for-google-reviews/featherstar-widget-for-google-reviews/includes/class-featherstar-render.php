<?php
/**
 * Server-side rendering: reviews are printed as real HTML (readable by search engines and AI assistants),
 * with the snapshot inlined as JSON so the bundled script (about 9 KB) can draw the styled widget without any
 * extra request.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Render {

	const LAYOUTS = array( 'list', 'grid', 'masonry', 'carousel', 'slider', 'badge', 'inline', 'button', 'popup' );

	/** Layouts that show no review list, so the HTML version shows only the summary line. */
	const COMPACT = array( 'badge', 'inline', 'button', 'popup' );
	const THEMES  = array( 'light', 'dark', 'auto' );
	/** What a placement can set in place of the widget's own settings: the settings of Look and reviews. */
	const PLACEMENT = array( 'layout', 'theme', 'accent', 'auto_lang', 'lang', 'min_stars', 'max', 'sort', 'only_with_text', 'show_reply', 'write_review', 'credit' );

	/** Layout choices for the classic widget and the Elementor widget, with the block's wording. */
	public static function layout_options() {
		return array(
			''         => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			'grid'     => __( 'Grid', 'featherstar-widget-for-google-reviews' ),
			'list'     => __( 'List', 'featherstar-widget-for-google-reviews' ),
			'masonry'  => __( 'Masonry wall', 'featherstar-widget-for-google-reviews' ),
			'carousel' => __( 'Carousel', 'featherstar-widget-for-google-reviews' ),
			'slider'   => __( 'Slider (one review at a time)', 'featherstar-widget-for-google-reviews' ),
			'badge'    => __( 'Badge', 'featherstar-widget-for-google-reviews' ),
			'inline'   => __( 'One line of stars', 'featherstar-widget-for-google-reviews' ),
			'button'   => __( '“Review us” button', 'featherstar-widget-for-google-reviews' ),
			'popup'    => __( 'Popup in a corner', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/** Theme choices for the classic widget and the Elementor widget. */
	public static function theme_options() {
		return array(
			''      => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			'light' => __( 'Light', 'featherstar-widget-for-google-reviews' ),
			'dark'  => __( 'Dark', 'featherstar-widget-for-google-reviews' ),
			'auto'  => __( 'Automatic', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/** Language choices of a placement: the page's, the visitor's, or one fixed language. */
	public static function lang_mode_options() {
		return array(
			''        => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			'page'    => __( 'The page’s language', 'featherstar-widget-for-google-reviews' ),
			'visitor' => __( 'The visitor’s language', 'featherstar-widget-for-google-reviews' ),
			'off'     => __( 'One fixed language', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/** The widget's languages by their own names, for "Fixed or fallback language". */
	public static function lang_options() {
		return array( '' => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ) ) + Featherstar_Admin::LANG_NAMES;
	}

	/** Lowest rating shown. The keys are not plain numbers: a browser would list those before "As set in Featherstar". */
	public static function stars_options() {
		return array(
			''   => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			's1' => __( 'All ratings', 'featherstar-widget-for-google-reviews' ),
			's2' => __( '2 stars and up', 'featherstar-widget-for-google-reviews' ),
			's3' => __( '3 stars and up', 'featherstar-widget-for-google-reviews' ),
			's4' => __( '4 stars and up', 'featherstar-widget-for-google-reviews' ),
			's5' => __( '5 stars only', 'featherstar-widget-for-google-reviews' ),
		);
	}

	public static function sort_options() {
		return array(
			''       => __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			'newest' => __( 'Newest first', 'featherstar-widget-for-google-reviews' ),
			'best'   => __( 'Best first', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/**
	 * Yes or no for a setting a placement can leave to the widget.
	 *
	 * @param bool $site True for the "by Featherstar" link, which is this site's setting and not Featherstar's.
	 */
	public static function yes_no_options( $site = false ) {
		return array(
			''    => $site ? __( 'As set for this site', 'featherstar-widget-for-google-reviews' ) : __( 'As set in Featherstar', 'featherstar-widget-for-google-reviews' ),
			'yes' => __( 'Yes', 'featherstar-widget-for-google-reviews' ),
			'no'  => __( 'No', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/** The yes or no settings of a placement, with the names Look and reviews gives them. */
	public static function yes_no_labels() {
		return array(
			'only_with_text' => __( 'Only reviews with text', 'featherstar-widget-for-google-reviews' ),
			'show_reply'     => __( 'Your replies, under the reviews', 'featherstar-widget-for-google-reviews' ),
			'write_review'   => __( 'A “Write a review” button', 'featherstar-widget-for-google-reviews' ),
			'credit'         => __( 'A small “by Featherstar” link', 'featherstar-widget-for-google-reviews' ),
		);
	}

	/**
	 * What one placement of a widget (a block, an Elementor widget, a sidebar widget, a shortcode) sets in place of
	 * the widget's own settings: the same settings as Look and reviews, each checked here. A setting that is empty or
	 * not valid is left out, which means "as set in Featherstar".
	 *
	 * @param array $in    layout, theme, accent, auto_lang (page, visitor, off), lang, min_stars, max, sort, and yes or
	 *                     no for only_with_text, show_reply, write_review and credit.
	 * @param bool  $fixed True for the shortcode, where a language alone has always meant that fixed language.
	 * @return array Only the settings that are set: strings, min_stars and max as numbers, the yes or no ones as booleans.
	 */
	public static function placement( $in, $fixed = false ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		$str = function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? trim( (string) $in[ $key ] ) : '';
		};
		if ( in_array( $str( 'layout' ), self::LAYOUTS, true ) ) {
			$out['layout'] = $str( 'layout' );
		}
		if ( in_array( $str( 'theme' ), self::THEMES, true ) ) {
			$out['theme'] = $str( 'theme' );
		}
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $str( 'accent' ) ) ) {
			$out['accent'] = strtolower( $str( 'accent' ) );
		}
		$mode = $str( 'auto_lang' );
		$lang = $str( 'lang' );
		// lang="auto" and lang="visitor" are the shortcode's older way to say this.
		if ( '' === $mode && in_array( $lang, array( 'auto', 'page', 'visitor' ), true ) ) {
			$mode = 'visitor' === $lang ? 'visitor' : 'page';
		}
		if ( isset( Featherstar_Admin::LANG_NAMES[ $lang ] ) ) {
			$out['lang'] = $lang;
			if ( '' === $mode && $fixed ) {
				$mode = 'off';
			}
		}
		if ( in_array( $mode, array( 'page', 'visitor', 'off' ), true ) ) {
			$out['auto_lang'] = $mode;
		}
		$stars = ltrim( $str( 'min_stars' ), 's' );
		if ( is_numeric( $stars ) && (int) $stars >= 1 && (int) $stars <= 5 ) {
			$out['min_stars'] = (int) $stars;
		}
		// 0 (a block's default) or nothing means "as set in Featherstar".
		if ( is_numeric( $str( 'max' ) ) && (int) $str( 'max' ) > 0 ) {
			$out['max'] = min( 50, (int) $str( 'max' ) );
		}
		if ( in_array( $str( 'sort' ), array( 'newest', 'best' ), true ) ) {
			$out['sort'] = $str( 'sort' );
		}
		foreach ( array( 'only_with_text', 'show_reply', 'write_review', 'credit' ) as $key ) {
			$v = strtolower( $str( $key ) );
			if ( in_array( $v, array( 'yes', '1', 'true', 'on' ), true ) ) {
				$out[ $key ] = true;
			} elseif ( in_array( $v, array( 'no', '0', 'false', 'off' ), true ) ) {
				$out[ $key ] = false;
			}
		}
		return $out;
	}

	/**
	 * @param string $id        Widget public id.
	 * @param array  $overrides What this placement sets in place of the widget's own settings (placement()); preview
	 *                          for the settings page; fixed_lang for the shortcode.
	 */
	public static function widget( $id, $overrides = array() ) {
		$snap = Featherstar_Snapshot::get( $id );
		if ( ! $snap ) {
			return current_user_can( 'edit_posts' )
				? '<p class="featherstar-notice">' . esc_html__( 'Featherstar: no reviews to show yet. Check the widget ID under Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' ) . '</p>'
				: '';
		}
		if ( 'active' !== ( isset( $snap['status'] ) ? $snap['status'] : '' ) ) {
			return ''; // Inactive widget: render nothing, never break the page.
		}

		$config = isset( $snap['config'] ) && is_array( $snap['config'] ) ? $snap['config'] : array();
		$set    = self::placement( $overrides, ! empty( $overrides['fixed_lang'] ) );
		// The credit link appears only if the site owner switched it on, in the settings or for this placement (and
		// the widget has one at all).
		$config['branding'] = self::credit_visible( $config, isset( $set['credit'] ) ? $set['credit'] : Featherstar_Plugin::show_credit() );
		// What this placement sets in place of the widget's own settings. A lower rating than the widget's own shows
		// nothing more: the reviews it leaves out are not downloaded.
		foreach ( array( 'accent', 'min_stars', 'sort', 'lang', 'only_with_text', 'show_reply', 'write_review' ) as $key ) {
			if ( isset( $set[ $key ] ) ) {
				$config[ $key ] = $set[ $key ];
			}
		}
		if ( isset( $set['auto_lang'] ) ) {
			$config['auto_lang'] = 'off' === $set['auto_lang'] ? false : $set['auto_lang'];
		}
		$snap['config'] = $config;
		$data   = array();
		if ( isset( $set['layout'] ) ) {
			$data['data-fs-layout'] = $set['layout'];
		}
		if ( isset( $set['theme'] ) ) {
			$data['data-fs-theme'] = $set['theme'];
		}
		$max = isset( $set['max'] ) ? $set['max'] : null;
		if ( $max ) {
			$data['data-fs-max'] = (string) $max;
		}
		// The preview on Featherstar → Reviews widget (the widget script's preview mode): a popup or a floating badge
		// stays in the preview box instead of floating over the admin screen. Not a shortcode or block option.
		if ( ! empty( $overrides['preview'] ) ) {
			$data['data-fs-preview'] = '';
		}

		wp_enqueue_script( 'featherstar' );
		wp_enqueue_style( 'featherstar-fallback' );

		$attrs = ' class="featherstar" data-featherstar="' . esc_attr( $id ) . '"';
		foreach ( $data as $k => $v ) {
			$attrs .= ' ' . $k . '="' . esc_attr( $v ) . '"';
		}
		// JSON_HEX_TAG etc. make the JSON safe inside a <script> element.
		$json = wp_json_encode( $snap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );

		return '<div' . $attrs . '>'
			. '<script type="application/json">' . $json . '</script>'
			. self::fallback_html( $snap, isset( $data['data-fs-layout'] ) ? array_merge( $config, array( 'layout' => $data['data-fs-layout'] ) ) : $config, $max )
			. '</div>';
	}

	/**
	 * The snapshot as widget() hands it to the widget script, as JSON for a <script type="application/json"> element:
	 * Featherstar → Reviews widget keeps a copy, so its preview can show settings that are not saved yet.
	 *
	 * @param string $id Widget public id.
	 * @return string JSON, or '' without an active snapshot.
	 */
	public static function preview_json( $id ) {
		$snap = Featherstar_Snapshot::get( $id );
		if ( ! $snap || 'active' !== ( isset( $snap['status'] ) ? $snap['status'] : '' ) ) {
			return '';
		}
		$config             = isset( $snap['config'] ) && is_array( $snap['config'] ) ? $snap['config'] : array();
		$config['branding'] = self::credit_visible( $config, Featherstar_Plugin::show_credit() );
		$snap['config']     = $config;
		return (string) wp_json_encode( $snap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Whether the "by Featherstar" link is shown: the widget must carry one, and the site owner must have opted in.
	 *
	 * @param array $config   Widget config from the snapshot.
	 * @param bool  $opted_in The "Credit link" setting.
	 */
	public static function credit_visible( $config, $opted_in ) {
		return (bool) $opted_in && ! empty( $config['branding'] );
	}

	/** Stars for filtering; a Facebook recommendation counts as 5, a non-recommendation as 1 (same as the widget). */
	private static function score( $r ) {
		if ( isset( $r['stars'] ) && null !== $r['stars'] ) {
			return (int) $r['stars'];
		}
		if ( array_key_exists( 'recommends', $r ) && null !== $r['recommends'] ) {
			return $r['recommends'] ? 5 : 1;
		}
		return 0;
	}

	/** Same filters the widget applies, so the HTML and the styled widget show the same reviews. */
	private static function select_reviews( $reviews, $config, $max ) {
		$min  = isset( $config['min_stars'] ) ? (int) $config['min_stars'] : 1;
		$text = ! empty( $config['only_with_text'] );
		$out  = array();
		foreach ( (array) $reviews as $r ) {
			if ( ! is_array( $r ) || self::score( $r ) < $min ) {
				continue;
			}
			if ( $text && '' === trim( (string) ( $r['text'] ?? '' ) ) ) {
				continue;
			}
			$out[] = $r;
		}
		$limit = $max ? $max : ( isset( $config['max'] ) ? (int) $config['max'] : 12 );
		return array_slice( $out, 0, max( 1, $limit ) );
	}

	/**
	 * Says which reviews are shown when the owner filters them or orders them by rating (same wording as the widget):
	 * an undisclosed selection of reviews can mislead visitors. Like the widget, only when the owner turns on
	 * "Say how the reviews are selected" (selection_note); the owner may disclose the selection elsewhere on the page.
	 */
	private static function selection_note( $config ) {
		if ( empty( $config['selection_note'] ) ) {
			return '';
		}
		$min  = isset( $config['min_stars'] ) ? (int) $config['min_stars'] : 1;
		$text = ! empty( $config['only_with_text'] );
		$best = isset( $config['sort'] ) && 'best' === $config['sort'];
		if ( $min <= 1 && ! $text && ! $best ) {
			return '';
		}
		$parts = array();
		if ( $min > 1 ) {
			/* translators: %d: minimum star rating */
			$parts[] = sprintf( __( '%d stars and up', 'featherstar-widget-for-google-reviews' ), min( 5, $min ) );
		}
		if ( $text ) {
			$parts[] = __( 'with text only', 'featherstar-widget-for-google-reviews' );
		}
		$parts[] = $best ? __( 'highest rated first', 'featherstar-widget-for-google-reviews' ) : __( 'newest first', 'featherstar-widget-for-google-reviews' );
		/* translators: %s: list of the filters and the order applied, for example "4 stars and up, newest first" */
		return sprintf( __( 'Selection: %s', 'featherstar-widget-for-google-reviews' ), implode( ', ', $parts ) );
	}

	private static function fallback_html( $snap, $config, $max ) {
		$src    = $snap['source'];
		$name   = (string) ( $src['name'] ?? '' );
		$rating = (float) ( $src['rating'] ?? 0 );
		$total  = (int) ( $src['total'] ?? 0 );
		$url    = (string) ( $src['url'] ?? '' );
		$show_reply = ! isset( $config['show_reply'] ) || $config['show_reply'];

		$platform = ( isset( $src['type'] ) && 'facebook' === $src['type'] ) ? 'Facebook' : 'Google';

		// No reviews yet: say so and ask for the first one, instead of "0.0 out of 5", which reads as a bad rating.
		if ( $total < 1 ) {
			$review_url = (string) ( $src['review_url'] ?? '' );
			$h          = '<div class="featherstar-fallback">';
			/* translators: %s: platform name (Google or Facebook) */
			$h .= '<p class="fs-summary"><strong>' . esc_html( $name ) . '</strong> – ' . esc_html( sprintf( __( 'No reviews on %s yet.', 'featherstar-widget-for-google-reviews' ), $platform ) ) . '</p>';
			if ( $review_url && 0 === strpos( $review_url, 'https://' ) ) {
				$h .= '<p class="fs-more"><a href="' . esc_url( $review_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Be the first to leave a review', 'featherstar-widget-for-google-reviews' ) . '</a></p>';
			}
			if ( ! empty( $config['branding'] ) ) {
				$h .= '<p class="fs-brand">by <a href="https://featherstar.app/" target="_blank" rel="nofollow noopener">Featherstar</a></p>';
			}
			return $h . '</div>';
		}

		$h  = '<div class="featherstar-fallback">';
		$h .= '<p class="fs-summary"><strong>' . esc_html( $name ) . '</strong> – ';
		/* translators: 1: average rating, 2: number of reviews, 3: platform name (Google or Facebook) */
		$h .= esc_html( sprintf( __( '%1$s out of 5, based on %2$s %3$s reviews', 'featherstar-widget-for-google-reviews' ), number_format_i18n( $rating, 1 ), number_format_i18n( $total ), $platform ) );
		$h .= '</p>';
		$note = self::selection_note( $config );
		if ( '' !== $note && ! in_array( $config['layout'] ?? '', self::COMPACT, true ) ) {
			$h .= '<p class="fs-note">' . esc_html( $note ) . '</p>';
		}

		if ( ! in_array( $config['layout'] ?? '', self::COMPACT, true ) ) {
			$h .= '<ul class="fs-reviews">';
			foreach ( self::select_reviews( $snap['reviews'], $config, $max ) as $r ) {
				$time = (string) ( $r['time'] ?? '' );
				$ts   = strtotime( $time );
				$h   .= '<li class="fs-review">';
				$h   .= '<p class="fs-meta"><strong>' . esc_html( (string) $r['author'] ) . '</strong> · ';
				if ( isset( $r['stars'] ) && null !== $r['stars'] ) {
					$stars = max( 1, min( 5, (int) $r['stars'] ) );
					$h    .= '<span class="fs-stars" aria-hidden="true">' . str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) . '</span>';
					/* translators: %d: star rating */
					$h .= '<span class="screen-reader-text"> ' . esc_html( sprintf( __( '%d out of 5 stars', 'featherstar-widget-for-google-reviews' ), $stars ) ) . '</span>';
				} elseif ( ! empty( $r['recommends'] ) ) {
					$h .= '<span class="fs-rec">' . esc_html__( 'Recommends', 'featherstar-widget-for-google-reviews' ) . '</span>';
				} else {
					$h .= '<span class="fs-rec no">' . esc_html__( 'Doesn\'t recommend', 'featherstar-widget-for-google-reviews' ) . '</span>';
				}
				if ( $ts ) {
					$h .= ' · <time datetime="' . esc_attr( gmdate( 'c', $ts ) ) . '">' . esc_html( date_i18n( get_option( 'date_format' ), $ts ) ) . '</time>';
				}
				$h .= '</p>';
				if ( ! empty( $r['text'] ) ) {
					$h .= '<blockquote class="fs-text">' . nl2br( esc_html( (string) $r['text'] ) ) . '</blockquote>';
				}
				if ( $show_reply && ! empty( $r['reply'] ) ) {
					$h .= '<p class="fs-reply"><em>' . esc_html__( 'Response from the owner:', 'featherstar-widget-for-google-reviews' ) . '</em> ' . esc_html( (string) $r['reply'] ) . '</p>';
				}
				$h .= '</li>';
			}
			$h .= '</ul>';
		}

		if ( $url && 0 === strpos( $url, 'https://' ) ) {
			/* translators: %s: platform name (Google or Facebook) */
			$h .= '<p class="fs-more"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( __( 'All reviews on %s', 'featherstar-widget-for-google-reviews' ), $platform ) ) . ' →</a></p>';
		}
		// The owner's note on how reviews are checked (EU rules; in Germany section 5b UWG), under the reviews.
		$trust = isset( $config['trust_note'] ) ? trim( (string) $config['trust_note'] ) : '';
		if ( '' !== $trust && ! in_array( $config['layout'] ?? '', self::COMPACT, true ) ) {
			$h .= '<p class="fs-trust">' . esc_html( mb_substr( $trust, 0, 300 ) ) . '</p>';
		}
		if ( ! empty( $config['branding'] ) ) {
			$h .= '<p class="fs-brand">by <a href="https://featherstar.app/" target="_blank" rel="nofollow noopener">Featherstar</a></p>';
		}
		return $h . '</div>';
	}
}
