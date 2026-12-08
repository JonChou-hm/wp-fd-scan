<?php
/**
 * Reviews on a listing page: the average, the list and the "write a review" form.
 *
 * Override by copying to yourtheme/ppclassifieds/reviews.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, stats:array{avg:float, count:int}, reviews:array<int, WP_Comment>} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_id    = (int) $args['post_id'];
$ppclassifieds_stats = $args['stats'];
$ppclassifieds_user  = get_current_user_id();
$ppclassifieds_uid   = wp_unique_id( 'ppd-rv-' );
?>
<section class="ppd-reviews" id="ppd-reviews" aria-labelledby="<?php echo esc_attr( $ppclassifieds_uid ); ?>-h">
	<h2 id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-h" class="ppd-section-title"><?php esc_html_e( 'Reviews', 'premiumpress-classifieds' ); ?></h2>

	<?php if ( $ppclassifieds_stats['count'] ) : ?>
		<p class="ppd-reviews__summary">
			<span class="ppd-reviews__avg"><?php echo esc_html( number_format_i18n( $ppclassifieds_stats['avg'], 1 ) ); ?></span>
			<?php echo PPClassifieds_Engage::stars( $ppclassifieds_stats['avg'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars(). ?>
			<?php /* translators: %s: number of reviews */ ?>
			<span><?php echo esc_html( sprintf( _n( '%s review', '%s reviews', $ppclassifieds_stats['count'], 'premiumpress-classifieds' ), number_format_i18n( $ppclassifieds_stats['count'] ) ) ); ?></span>
		</p>
		<ol class="ppd-reviews__list">
			<?php foreach ( $args['reviews'] as $ppclassifieds_r ) : ?>
				<li class="ppd-review" id="ppd-review-<?php echo esc_attr( (string) $ppclassifieds_r->comment_ID ); ?>">
					<p class="ppd-review__head">
						<?php echo PPClassifieds_Engage::stars( (float) get_comment_meta( (int) $ppclassifieds_r->comment_ID, 'rating', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars(). ?>
						<strong><?php echo esc_html( $ppclassifieds_r->comment_author ); ?></strong>
						<time datetime="<?php echo esc_attr( mysql2date( 'c', $ppclassifieds_r->comment_date_gmt, false ) ); ?>"><?php echo esc_html( mysql2date( (string) get_option( 'date_format' ), $ppclassifieds_r->comment_date ) ); ?></time>
					</p>
					<?php if ( '' !== trim( $ppclassifieds_r->comment_content ) ) : ?>
						<p class="ppd-review__text"><?php echo nl2br( esc_html( $ppclassifieds_r->comment_content ) ); ?></p>
					<?php endif; ?>
					<?php echo PPClassifieds_Engage::reply_html( $ppclassifieds_r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in reply_html(). ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php else : ?>
		<p class="ppd-reviews__none"><?php esc_html_e( 'No reviews yet.', 'premiumpress-classifieds' ); ?></p>
	<?php endif; ?>

	<?php if ( ! $ppclassifieds_user ) : ?>
		<p><a href="<?php echo esc_url( wp_login_url( (string) get_permalink( $ppclassifieds_id ) . '#ppd-reviews' ) ); ?>"><?php esc_html_e( 'Log in to write a review', 'premiumpress-classifieds' ); ?></a></p>
	<?php elseif ( (int) get_post_field( 'post_author', $ppclassifieds_id ) === $ppclassifieds_user ) : ?>
		<?php // Owners can't review their own listing; nothing to show. ?>
	<?php elseif ( PPClassifieds_Engage::has_reviewed( $ppclassifieds_id, $ppclassifieds_user ) ) : ?>
		<p class="ppd-reviews__done"><?php esc_html_e( 'Thanks, you\'ve reviewed this.', 'premiumpress-classifieds' ); ?></p>
	<?php else : ?>
		<details class="ppd-disclosure">
			<summary><?php esc_html_e( 'Write a review', 'premiumpress-classifieds' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ppd-form ppd-review-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( PPClassifieds_Engage::A_REVIEW ); ?>">
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $ppclassifieds_id ); ?>">
				<?php wp_nonce_field( PPClassifieds_Engage::A_REVIEW . '_' . $ppclassifieds_id, '_ppd_nonce' ); ?>
				<?php echo PPClassifieds_Antispam::fields( PPClassifieds_Engage::A_REVIEW ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>
				<fieldset class="ppd-rate">
					<legend><?php esc_html_e( 'Your rating', 'premiumpress-classifieds' ); ?></legend>
					<?php for ( $ppclassifieds_i = 5; $ppclassifieds_i >= 1; $ppclassifieds_i-- ) : ?>
						<input type="radio" id="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_i ); ?>" name="ppd_rating" value="<?php echo esc_attr( (string) $ppclassifieds_i ); ?>" required>
						<?php /* translators: %d: number of stars */ ?>
						<label for="<?php echo esc_attr( $ppclassifieds_uid . '-' . $ppclassifieds_i ); ?>" title="<?php echo esc_attr( sprintf( _n( '%d star', '%d stars', $ppclassifieds_i, 'premiumpress-classifieds' ), $ppclassifieds_i ) ); ?>"><span aria-hidden="true">&#9733;</span><span class="screen-reader-text"><?php echo esc_html( sprintf( _n( '%d star', '%d stars', $ppclassifieds_i, 'premiumpress-classifieds' ), $ppclassifieds_i ) ); ?></span></label>
					<?php endfor; ?>
				</fieldset>
				<p class="ppd-form__field">
					<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-text"><?php esc_html_e( 'Your review (optional)', 'premiumpress-classifieds' ); ?></label>
					<textarea id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-text" name="ppd_review" rows="4" maxlength="3000"></textarea>
				</p>
				<p><button type="submit" class="ppd-button wp-element-button"><?php esc_html_e( 'Post review', 'premiumpress-classifieds' ); ?></button></p>
				<p class="ppd-form__help"><?php echo wp_kses_post( PPClassifieds_Engage::privacy_note( __( 'Your name, rating and review are shown publicly on this page.', 'premiumpress-classifieds' ) ) ); ?></p>
			</form>
		</details>
	<?php endif; ?>
</section>
