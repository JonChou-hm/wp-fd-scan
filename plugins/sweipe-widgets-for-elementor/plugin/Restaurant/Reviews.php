<?php
/**
 * Reviews as comments (3f): a designated page collects them, each with a rating, a headline
 * and the visit as comment meta; an owner reply is a child comment by someone who can
 * moderate. The Reviews widget's `comments` source reads them, the summary card carries the
 * average and a five-row `<meter>` distribution, and "Write a review" is a sheet holding a
 * plain comment form — the browser posts it to wp-comments-post.php like any other comment,
 * so moderation, notifications and spam plugins all apply.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Restaurant;

/**
 * Reviews.
 */
final class Reviews {

	public const META_RATING   = 'rating';
	public const META_HEADLINE = 'sweipe_headline';
	public const META_VISIT    = 'sweipe_visit';
	public const META_VERIFIED = 'sweipe_verified';
	public const PAGE_OPTION   = 'sweipe_reviews_page';
	public const NONCE         = 'sweipe_review';
	public const FLAG          = 'sweipe_review';

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'preprocess_comment', array( self::class, 'preprocess' ) );
		add_action( 'comment_post', array( self::class, 'save_meta' ), 10, 3 );
		add_filter( 'comments_template', array( self::class, 'comments_template' ) );
		add_filter( 'comment_text', array( self::class, 'comment_text' ), 5, 2 );
		add_shortcode( 'sweipe_reviews', array( self::class, 'shortcode' ) );
	}

	/**
	 * Styles + the sheet close hook (the sheet API has no declarative close).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! wp_style_is( 'sweipe-fulfilment', 'registered' ) ) {
			wp_register_style( 'sweipe-fulfilment', SWEIPE_WIDGETS_URL . 'assets/css/restaurant/fulfilment.css', array(), SWEIPE_WIDGETS_VERSION );
		}

		wp_enqueue_style( 'sweipe-fulfilment' );
		wp_enqueue_style( 'sweipe-elementor-reviews' );

		self::close_script();
	}

	/**
	 * `[data-sweipe-sheet-close]` inside a sheet closes it (the theme sheet has no declarative
	 * close). The handler rides on its own inline-script handle: the sheet script can be
	 * registered later than this call, and the handler only looks at window.sweipeSheet when a
	 * click happens, so it needs no dependency on it.
	 *
	 * @return void
	 */
	public static function close_script(): void {
		$handle = 'sweipe-sheet-close';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, '', array(), SWEIPE_WIDGETS_VERSION, true );
			wp_add_inline_script( $handle, "document.addEventListener('click',function(e){if(e.target.closest('[data-sweipe-sheet-close]')&&window.sweipeSheet){e.preventDefault();window.sweipeSheet.close();}});" );
		}
		wp_enqueue_script( $handle );
	}

	/**
	 * The reviews page: the argument, the option, or the page being viewed.
	 *
	 * @param int $page Page id (0 = resolve).
	 * @return int
	 */
	public static function page_id( int $page = 0 ): int {
		if ( $page > 0 ) {
			return $page;
		}

		$option = (int) get_option( self::PAGE_OPTION, 0 );

		if ( $option > 0 && 'publish' === get_post_status( $option ) ) {
			return $option;
		}

		return is_page() ? (int) get_queried_object_id() : 0;
	}

	/**
	 * A posted review: the rating must be there and in range.
	 *
	 * @param array<string, mixed> $data Comment data.
	 * @return array<string, mixed>
	 */
	public static function preprocess( $data ) {
		if ( ! self::posted_review() ) {
			return $data;
		}

		$rating = intval( $_POST[ self::META_RATING ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in posted_review().

		if ( $rating < 1 || $rating > 5 ) {
			wp_die( esc_html__( 'Please choose a rating from one to five stars.', 'sweipe-widgets-for-elementor' ), esc_html__( 'Review', 'sweipe-widgets-for-elementor' ), array( 'back_link' => true, 'response' => 400 ) );
		}

		if ( '' === sanitize_text_field( wp_unslash( (string) ( $_POST[ self::META_HEADLINE ] ?? '' ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_die( esc_html__( 'Please sum the review up in a line.', 'sweipe-widgets-for-elementor' ), esc_html__( 'Review', 'sweipe-widgets-for-elementor' ), array( 'back_link' => true, 'response' => 400 ) );
		}

		$data['comment_type'] = 'comment';

		return $data;
	}

	/**
	 * Whether this request is a review submission (flag + nonce).
	 *
	 * @return bool
	 */
	private static function posted_review(): bool {
		return isset( $_POST[ self::FLAG ], $_POST['_sweipe_review_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_sweipe_review_nonce'] ) ), self::NONCE );
	}

	/**
	 * Store the rating, headline and visit.
	 *
	 * @param int        $comment_id Comment id.
	 * @param int|string $approved   Approval.
	 * @param array      $data       Comment data.
	 * @return void
	 */
	public static function save_meta( $comment_id, $approved, $data ): void {
		if ( ! self::posted_review() ) {
			return;
		}

		$rating = max( 1, min( 5, intval( $_POST[ self::META_RATING ] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		update_comment_meta( (int) $comment_id, self::META_RATING, $rating );
		update_comment_meta( (int) $comment_id, self::META_HEADLINE, sanitize_text_field( wp_unslash( (string) ( $_POST[ self::META_HEADLINE ] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_comment_meta( (int) $comment_id, self::META_VISIT, sanitize_text_field( wp_unslash( (string) ( $_POST[ self::META_VISIT ] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * The reviews page never prints the theme's comment list: the widget is the list.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public static function comments_template( $template ): string {
		$page = (int) get_option( self::PAGE_OPTION, 0 );

		if ( $page > 0 && is_page( $page ) ) {
			return SWEIPE_WIDGETS_DIR . '/templates/empty-comments.php';
		}

		return (string) $template;
	}

	/**
	 * In the admin list a review shows its headline and stars above the text.
	 *
	 * @param string           $text    Comment text.
	 * @param \WP_Comment|null $comment Comment.
	 * @return string
	 */
	public static function comment_text( $text, $comment = null ): string {
		if ( ! is_admin() || ! $comment instanceof \WP_Comment ) {
			return (string) $text;
		}

		$rating = (int) get_comment_meta( (int) $comment->comment_ID, self::META_RATING, true );

		if ( $rating <= 0 ) {
			return (string) $text;
		}

		$headline = (string) get_comment_meta( (int) $comment->comment_ID, self::META_HEADLINE, true );

		return '<p><strong>' . str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) . ( '' !== $headline ? ' ' . esc_html( $headline ) : '' ) . '</strong></p>' . $text;
	}

	/**
	 * Approved reviews on a page, newest first.
	 *
	 * @param int $page  Page id (0 = resolve).
	 * @param int $limit Limit (0 = all).
	 * @return array<int, array<string, mixed>>
	 */
	public static function items( int $page = 0, int $limit = 0 ): array {
		$page = self::page_id( $page );

		if ( $page <= 0 ) {
			return array();
		}

		$comments = get_comments(
			array(
				'post_id'    => $page,
				'status'     => 'approve',
				'parent'     => 0,
				'type'       => 'comment',
				'meta_key'   => self::META_RATING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'number'     => $limit > 0 ? $limit : 0,
				'orderby'    => 'comment_date_gmt',
				'order'      => 'DESC',
			)
		);

		$items = array();

		foreach ( $comments as $c ) {
			$id    = (int) $c->comment_ID;
			$reply = null;

			foreach ( get_comments( array( 'parent' => $id, 'status' => 'approve', 'number' => 3, 'orderby' => 'comment_date_gmt', 'order' => 'ASC' ) ) as $r ) {
				if ( (int) $r->user_id > 0 && user_can( (int) $r->user_id, 'moderate_comments' ) ) {
					$reply = array( 'author' => (string) $r->comment_author, 'text' => wp_strip_all_tags( (string) $r->comment_content ) );
					break;
				}
			}

			$items[] = array(
				'id'       => $id,
				'author'   => (string) $c->comment_author,
				'avatar'   => (string) get_avatar_url( $c, array( 'size' => 96 ) ),
				'rating'   => max( 1, min( 5, (int) get_comment_meta( $id, self::META_RATING, true ) ) ),
				'title'    => (string) get_comment_meta( $id, self::META_HEADLINE, true ),
				'text'     => wp_strip_all_tags( (string) $c->comment_content ),
				'date'     => (string) $c->comment_date_gmt,
				'date_label' => wp_date( get_option( 'date_format' ), (int) get_comment_time( 'U', true, false, $c ) ),
				'visit'    => (string) get_comment_meta( $id, self::META_VISIT, true ),
				'verified' => (bool) get_comment_meta( $id, self::META_VERIFIED, true ),
				'reply'    => $reply,
			);
		}

		return $items;
	}

	/**
	 * Average, count and the five-row distribution (5★ first).
	 *
	 * @param int $page Page id (0 = resolve).
	 * @return array{value: string, count: int, distribution: array<int, int>}
	 */
	public static function summary( int $page = 0 ): array {
		$dist  = array( 0, 0, 0, 0, 0 );
		$sum   = 0;
		$count = 0;

		foreach ( self::items( $page ) as $item ) {
			$dist[ 5 - $item['rating'] ]++;
			$sum += $item['rating'];
			$count++;
		}

		return array(
			'value'        => $count > 0 ? number_format_i18n( $sum / $count, 1 ) : '0',
			'raw'          => $count > 0 ? round( $sum / $count, 2 ) : 0,
			'count'        => $count,
			'distribution' => $dist,
		);
	}

	/**
	 * The summary card: score, stars, count, meter rows, external sources, the button.
	 *
	 * @param array<string, mixed> $args { page, sources: [[name, value, count, url]], labels: [...], form: bool }.
	 * @return string
	 */
	public static function summary_markup( array $args = array() ): string {
		self::enqueue();
		$args    = array_merge( array( 'page' => 0, 'sources' => array(), 'form' => true, 'labels' => array() ), $args );
		$l       = array_merge( self::labels(), self::sources_labels( ! empty( $args['sources'] ) ), (array) $args['labels'] );
		$page    = self::page_id( (int) $args['page'] );
		$s       = self::summary( $page );
		$total   = max( 1, $s['count'] );
		$out     = '<div class="sweipe-reviews__summary" data-reviews-summary data-reviews-count="' . (int) $s['count'] . '">';
		$out    .= '<p class="sweipe-reviews__score"><bdi>' . esc_html( $s['value'] ) . '</bdi></p>';
		$out    .= self::stars( (float) $s['raw'] );
		$out    .= '<p class="sweipe-reviews__count">' . esc_html( sprintf( $l['count'], $s['count'] ) ) . '</p>';
		$out    .= '<ul class="sweipe-meter-list" aria-label="' . esc_attr( $l['distribution'] ) . '">';

		foreach ( $s['distribution'] as $i => $n ) {
			$star = 5 - $i;
			$pct  = $s['count'] > 0 ? (int) round( 100 * $n / $s['count'] ) : 0;
			$out .= '<li><span class="sweipe-meter-star"><bdi>' . $star . '</bdi>' . self::star_icon() . '</span>'
				. '<meter class="sweipe-meter" min="0" max="' . (int) $total . '" value="' . (int) $n . '" aria-label="' . esc_attr( sprintf( $l['stars'], $star ) ) . '"><bdi>' . (int) $n . '</bdi></meter>'
				. '<span class="sweipe-meter-pct"><bdi>' . $pct . '%</bdi></span></li>';
		}

		$out .= '</ul>';

		if ( ! empty( $args['sources'] ) ) {
			$out .= '<h3 class="sweipe-reviews__sources-title">' . esc_html( $l['sources'] ) . '</h3><ul class="sweipe-reviews__sources">';

			foreach ( (array) $args['sources'] as $src ) {
				$name = esc_html( (string) ( $src['name'] ?? '' ) );
				$url  = (string) ( $src['url'] ?? '' );
				$out .= '<li><span>' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '" rel="noopener">' . $name . '</a>' : $name ) . '</span><span class="sweipe-reviews__source-meta"><bdi>' . esc_html( (string) ( $src['value'] ?? '' ) ) . '</bdi> · <bdi>' . esc_html( (string) ( $src['count'] ?? '' ) ) . '</bdi> ' . esc_html( $l['reviews'] ) . '</span></li>';
			}

			$out .= '</ul>';
		}

		if ( $args['form'] && $page > 0 && comments_open( $page ) ) {
			$out .= '<button type="button" class="button sweipe-reviews__open" data-sweipe-sheet="#sweipe-review-form" data-sheet-title="' . esc_attr( $l['form_title'] ) . '" data-sheet-size="min(92dvh, 720px)">' . self::pencil_icon() . esc_html( $l['open'] ) . '</button>';
		}

		return $out . '</div>';
	}

	/**
	 * The hidden review form (the sheet body). Printed once per page.
	 *
	 * @param int                  $page   Page id (0 = resolve).
	 * @param array<string, mixed> $labels Label overrides.
	 * @return string
	 */
	public static function form( int $page = 0, array $labels = array() ): string {
		self::enqueue();
		static $printed = false;

		$page = self::page_id( $page );

		if ( $printed || $page <= 0 || ! comments_open( $page ) ) {
			return '';
		}

		$printed = true;
		$l       = array_merge( self::labels(), $labels );
		$user    = wp_get_current_user();
		$req     = (bool) get_option( 'require_name_email' );
		$out     = '<div id="sweipe-review-form" class="sweipe-review-form" hidden>';
		$out    .= '<form class="sweipe-review-form__form" method="post" action="' . esc_url( site_url( '/wp-comments-post.php' ) ) . '" novalidate>';
		$out    .= '<p class="sweipe-review-form__text">' . esc_html( $l['form_text'] ) . '</p>';
		$out    .= '<fieldset class="sweipe-review-form__rating"><legend class="sweipe-review-form__label">' . esc_html( $l['rating'] ) . '</legend><div class="sweipe-chip-group sweipe-review-form__chips">';

		for ( $n = 5; $n >= 1; $n-- ) {
			$out .= '<label class="sweipe-chip sweipe-chip--outline sweipe-review-form__chip"><input type="radio" name="' . self::META_RATING . '" value="' . $n . '" required' . ( 5 === $n ? '' : '' ) . '><span class="sweipe-chip__label"><bdi>' . $n . '</bdi>' . self::star_icon() . '</span></label>';
		}

		$out .= '</div><p class="sweipe-review-form__hint">' . esc_html( $l['rating_hint'] ) . '</p></fieldset>';

		if ( ! $user->exists() ) {
			$out .= '<div class="sweipe-review-form__field"><label class="sweipe-review-form__label" for="sweipe-review-author">' . esc_html( $l['name'] ) . '</label><input class="sweipe-fulfilment__input" id="sweipe-review-author" name="author" type="text" autocomplete="name" maxlength="120"' . ( $req ? ' required' : '' ) . '></div>';
			$out .= '<div class="sweipe-review-form__field"><label class="sweipe-review-form__label" for="sweipe-review-email">' . esc_html( $l['email'] ) . '</label><input class="sweipe-fulfilment__input" id="sweipe-review-email" name="email" type="email" autocomplete="email" inputmode="email" dir="ltr" spellcheck="false"' . ( $req ? ' required' : '' ) . ' aria-describedby="sweipe-review-email-hint"><p class="sweipe-review-form__hint" id="sweipe-review-email-hint">' . esc_html( $l['email_hint'] ) . '</p></div>';
		}

		$out .= '<div class="sweipe-review-form__field"><label class="sweipe-review-form__label" for="sweipe-review-headline">' . esc_html( $l['headline'] ) . '</label><input class="sweipe-fulfilment__input" id="sweipe-review-headline" name="' . self::META_HEADLINE . '" type="text" maxlength="70" required></div>';
		$out .= '<div class="sweipe-review-form__field"><label class="sweipe-review-form__label" for="sweipe-review-body">' . esc_html( $l['body'] ) . '</label><textarea class="sweipe-fulfilment__input" id="sweipe-review-body" name="comment" rows="4" required placeholder="' . esc_attr( $l['body_placeholder'] ) . '"></textarea></div>';
		$out .= '<div class="sweipe-review-form__field"><label class="sweipe-review-form__label" for="sweipe-review-visit">' . esc_html( $l['visit_field'] ) . '</label><input class="sweipe-fulfilment__input" id="sweipe-review-visit" name="' . self::META_VISIT . '" type="text" maxlength="80" placeholder="' . esc_attr( $l['visit_placeholder'] ) . '"></div>';
		$out .= '<p class="sweipe-review-form__note">' . esc_html( $l['note'] ) . '</p>';
		$out .= '<input type="hidden" name="comment_post_ID" value="' . (int) $page . '"><input type="hidden" name="comment_parent" value="0"><input type="hidden" name="' . self::FLAG . '" value="1">' . wp_nonce_field( self::NONCE, '_sweipe_review_nonce', true, false );
		$out .= '<div class="sweipe-review-form__foot"><button type="button" class="button sweipe-review-form__cancel" data-sweipe-sheet-close>' . esc_html( $l['cancel'] ) . '</button><button type="submit" class="button sweipe-review-form__submit" name="submit">' . esc_html( $l['submit'] ) . '</button></div>';
		$out .= '</form></div>';

		return $out;
	}

	/**
	 * A "thank you" line after the redirect back from wp-comments-post.php (an unapproved
	 * comment lands on `?unapproved=…`; an approved one on `#comment-…`).
	 *
	 * @param array<string, mixed> $labels Label overrides.
	 * @return string
	 */
	public static function thanks( array $labels = array() ): string {
		if ( ! isset( $_GET['unapproved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$l = array_merge( self::labels(), $labels );

		return '<p class="sweipe-reviews__thanks" role="status" data-reviews-thanks>' . self::check_icon() . ' <strong>' . esc_html( $l['thanks_title'] ) . '</strong> ' . esc_html( $l['thanks_text'] ) . '</p>';
	}

	/**
	 * Star row for a value out of five.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	public static function stars( float $value ): string {
		$out = '<span class="sweipe-stars" aria-hidden="true">';

		for ( $i = 1; $i <= 5; $i++ ) {
			$fill = max( 0, min( 1, $value - ( $i - 1 ) ) );
			$out .= '<span class="sweipe-stars__star" style="--sweipe-star-fill:' . round( $fill * 100 ) . '%">' . self::star_icon() . '</span>';
		}

		/* translators: %s: rating */
		return $out . '</span><span class="screen-reader-text">' . esc_html( sprintf( __( '%s out of 5', 'sweipe-widgets-for-elementor' ), number_format_i18n( $value, 1 ) ) ) . '</span>';
	}

	/**
	 * The count label when the card lists other sites.
	 *
	 * The score and count are this site's reviews; the sources are other sites' own numbers.
	 * Under "Where these come from", "4.7 · 6 reviews" above "Google 4.8 · 412 reviews" read as
	 * one number contradicting another (rs-bakery); the sources heading is "Also rated on".
	 *
	 * @param bool $has_sources Whether the card lists sources.
	 * @return array<string, string>
	 */
	private static function sources_labels( bool $has_sources ): array {
		if ( ! $has_sources ) {
			return array();
		}

		return array(
			/* translators: %d: count */
			'count' => __( '%d reviews here', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Default labels.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			/* translators: %d: count */
			'count'             => __( '%d reviews', 'sweipe-widgets-for-elementor' ),
			'distribution'      => __( 'How the ratings break down', 'sweipe-widgets-for-elementor' ),
			/* translators: %d: stars */
			'stars'             => __( '%d stars', 'sweipe-widgets-for-elementor' ),
			'sources'           => __( 'Also rated on', 'sweipe-widgets-for-elementor' ),
			'reviews'           => __( 'reviews', 'sweipe-widgets-for-elementor' ),
			'open'              => __( 'Write a review', 'sweipe-widgets-for-elementor' ),
			'form_title'        => __( 'Tell us how it went', 'sweipe-widgets-for-elementor' ),
			'form_text'         => __( 'We publish everything, including the reviews we would rather not read.', 'sweipe-widgets-for-elementor' ),
			'rating'            => __( 'Your rating', 'sweipe-widgets-for-elementor' ),
			'rating_hint'       => __( 'Five is the best.', 'sweipe-widgets-for-elementor' ),
			'name'              => __( 'Your name', 'sweipe-widgets-for-elementor' ),
			'email'             => __( 'Email', 'sweipe-widgets-for-elementor' ),
			'email_hint'        => __( 'Not published — only used if we need to reply to you.', 'sweipe-widgets-for-elementor' ),
			'headline'          => __( 'Sum it up in a line', 'sweipe-widgets-for-elementor' ),
			'body'              => __( 'What happened', 'sweipe-widgets-for-elementor' ),
			'body_placeholder'  => __( 'What you ate, who you came with, what we should do differently.', 'sweipe-widgets-for-elementor' ),
			'visit_field'       => __( 'Your visit', 'sweipe-widgets-for-elementor' ),
			'visit_placeholder' => __( 'Dinner, party of three', 'sweipe-widgets-for-elementor' ),
			'note'              => __( 'Reviews are read before they are published.', 'sweipe-widgets-for-elementor' ),
			'submit'            => __( 'Post the review', 'sweipe-widgets-for-elementor' ),
			'cancel'            => __( 'Cancel', 'sweipe-widgets-for-elementor' ),
			'thanks_title'      => __( 'Thank you.', 'sweipe-widgets-for-elementor' ),
			'thanks_text'       => __( 'Your review is with us and will be published once we have checked it is from a real visit.', 'sweipe-widgets-for-elementor' ),
			'verified'          => __( 'Verified visit', 'sweipe-widgets-for-elementor' ),
			'visit'             => __( 'Visit', 'sweipe-widgets-for-elementor' ),
			'reply'             => __( 'From the kitchen', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Shortcode `[sweipe_reviews page="12" limit="6"]` — summary + list + form.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ): string {
		$a     = shortcode_atts( array( 'page' => '0', 'limit' => '0', 'form' => 'yes', 'summary' => 'yes' ), (array) $atts, 'sweipe_reviews' );
		$page  = self::page_id( (int) $a['page'] );
		$items = self::items( $page, (int) $a['limit'] );
		$l     = self::labels();
		$out   = '<div class="sweipe-reviews" data-sweipe-component="reviews" data-source="comments">' . self::thanks() . '<div class="sweipe-reviews__layout">' . ( 'no' !== $a['summary'] ? '<aside class="sweipe-reviews__aside">' . self::summary_markup( array( 'page' => $page, 'form' => 'yes' === $a['form'] ) ) . '</aside>' : '' ) . '<ul class="sweipe-reviews__list">';

		foreach ( $items as $r ) {
			$out .= '<li class="sweipe-review" data-review-id="' . (int) $r['id'] . '" data-rating="' . (int) $r['rating'] . '"><div class="sweipe-review__head">' . self::stars( (float) $r['rating'] ) . '<span class="sweipe-review__author">' . esc_html( $r['author'] ) . '</span>' . ( $r['verified'] ? '<span class="sweipe-chip sweipe-chip--tonal sweipe-chip--xs sweipe-review__verified">' . self::check_icon() . '<span class="sweipe-chip__label">' . esc_html( $l['verified'] ) . '</span></span>' : '' ) . '<time class="sweipe-review__date" datetime="' . esc_attr( $r['date'] ) . '"><bdi>' . esc_html( $r['date_label'] ) . '</bdi></time></div>'
				. ( '' !== $r['title'] ? '<h3 class="sweipe-review__title">' . esc_html( $r['title'] ) . '</h3>' : '' )
				. '<p class="sweipe-review__text">' . esc_html( $r['text'] ) . '</p>'
				. ( '' !== $r['visit'] ? '<p class="sweipe-review__visit">' . esc_html( $l['visit'] ) . ': ' . esc_html( $r['visit'] ) . '</p>' : '' )
				. ( $r['reply'] ? '<div class="sweipe-review__reply"><p class="sweipe-review__reply-label">' . esc_html( $l['reply'] ) . '</p><p class="sweipe-review__reply-text">' . esc_html( $r['reply']['text'] ) . '</p></div>' : '' )
				. '</li>';
		}

		return $out . '</ul></div>' . ( 'yes' === $a['form'] ? self::form( $page ) : '' ) . '</div>';
	}

	/**
	 * Icons.
	 *
	 * @return string
	 */
	public static function star_icon(): string {
		return '<svg class="sweipe-star-icon" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/></svg>';
	}

	/**
	 * Check icon.
	 *
	 * @return string
	 */
	public static function check_icon(): string {
		return '<svg class="sweipe-fulfilment__icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
	}

	/**
	 * Pencil icon.
	 *
	 * @return string
	 */
	private static function pencil_icon(): string {
		return '<svg class="sweipe-fulfilment__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>';
	}
}
