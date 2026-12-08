<?php
/**
 * Contact-the-owner form and "Report this" on a listing page.
 *
 * Override by copying to yourtheme/ppclassifieds/listing-forms.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_id      = (int) $args['post_id'];
$ppclassifieds_uid     = wp_unique_id( 'ppd-lf-' );
$ppclassifieds_user    = wp_get_current_user();
$ppclassifieds_contact = PPClassifieds_Profiles::has_section( 'contact' ) && '' !== PPClassifieds_Engage::contact_email( $ppclassifieds_id )
	&& (int) get_post_field( 'post_author', $ppclassifieds_id ) !== get_current_user_id()
	&& (bool) apply_filters( 'ppclassifieds_show_contact', true, $ppclassifieds_id );
?>
<?php if ( $ppclassifieds_contact ) : ?>
	<section class="ppd-card-box" id="ppd-contact">
		<h2 class="ppd-card-box__title"><?php esc_html_e( 'Send a message', 'premiumpress-classifieds' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ppd-form ppd-form--compact">
			<input type="hidden" name="action" value="<?php echo esc_attr( PPClassifieds_Engage::A_CONTACT ); ?>">
			<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $ppclassifieds_id ); ?>">
			<?php wp_nonce_field( PPClassifieds_Engage::A_CONTACT . '_' . $ppclassifieds_id, '_ppd_nonce' ); ?>
			<?php echo PPClassifieds_Antispam::fields( PPClassifieds_Engage::A_CONTACT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-name"><?php esc_html_e( 'Your name', 'premiumpress-classifieds' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-name" name="ppd_name" required autocomplete="name" value="<?php echo esc_attr( $ppclassifieds_user->exists() ? $ppclassifieds_user->display_name : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-email"><?php esc_html_e( 'Your email', 'premiumpress-classifieds' ); ?></label>
				<input type="email" id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-email" name="ppd_email" required autocomplete="email" value="<?php echo esc_attr( $ppclassifieds_user->exists() ? $ppclassifieds_user->user_email : '' ); ?>">
			</p>
			<p class="ppd-form__field">
				<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-msg"><?php esc_html_e( 'Message', 'premiumpress-classifieds' ); ?></label>
				<textarea id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-msg" name="ppd_message" rows="4" required minlength="10" maxlength="3000"></textarea>
			</p>
			<p><button type="submit" class="ppd-button wp-element-button"><?php esc_html_e( 'Send', 'premiumpress-classifieds' ); ?></button></p>
			<p class="ppd-form__help"><?php echo wp_kses_post( PPClassifieds_Engage::privacy_note( __( 'Your message and email address go straight to the owner by email.', 'premiumpress-classifieds' ) ) ); ?></p>
		</form>
	</section>
<?php endif; ?>

<details class="ppd-disclosure ppd-report" id="ppd-report">
	<summary><?php esc_html_e( 'Report this', 'premiumpress-classifieds' ); ?></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ppd-form ppd-form--compact">
		<input type="hidden" name="action" value="<?php echo esc_attr( PPClassifieds_Engage::A_REPORT ); ?>">
		<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $ppclassifieds_id ); ?>">
		<?php wp_nonce_field( PPClassifieds_Engage::A_REPORT . '_' . $ppclassifieds_id, '_ppd_nonce' ); ?>
		<?php echo PPClassifieds_Antispam::fields( PPClassifieds_Engage::A_REPORT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields(). ?>
		<fieldset class="ppd-form__field">
			<legend><?php esc_html_e( 'What\'s wrong?', 'premiumpress-classifieds' ); ?></legend>
			<?php foreach ( PPClassifieds_Engage::report_reasons() as $ppclassifieds_key => $ppclassifieds_label ) : ?>
				<label class="ppd-form__radio"><input type="radio" name="ppd_reason" value="<?php echo esc_attr( $ppclassifieds_key ); ?>" required> <?php echo esc_html( $ppclassifieds_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<p class="ppd-form__field">
			<label for="<?php echo esc_attr( $ppclassifieds_uid ); ?>-note"><?php esc_html_e( 'Details (optional)', 'premiumpress-classifieds' ); ?></label>
			<textarea id="<?php echo esc_attr( $ppclassifieds_uid ); ?>-note" name="ppd_note" rows="3" maxlength="1000"></textarea>
		</p>
		<p><button type="submit" class="ppd-button ppd-button--ghost"><?php esc_html_e( 'Send report', 'premiumpress-classifieds' ); ?></button></p>
	</form>
</details>
