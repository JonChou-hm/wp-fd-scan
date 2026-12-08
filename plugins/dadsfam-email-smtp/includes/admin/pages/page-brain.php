<?php
/**
 * DadsFam AI screen (2.2.0; first look 2.3.0).
 *
 * One question answered first, in plain English: is this site's email
 * working? Then Ask, what needs you, the fixes, the Doctor's findings, what
 * the site sends, the diary (every change undoable) and what you have
 * taught it.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'dadsfam-email-smtp' ) );
}

$dfsmtp_ask = isset( $_GET['ask'] ) ? sanitize_text_field( wp_unslash( $_GET['ask'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a question to pre-fill, nothing is changed.

DFSMTP_Admin::page_header( __( 'DadsFam AI', 'dadsfam-email-smtp' ), __( 'your email, watched and fixed', 'dadsfam-email-smtp' ) );
?>
<div class="dfsb" id="dfsb" data-ask="<?php echo esc_attr( $dfsmtp_ask ); ?>"<?php echo DFSMTP_Brain::needs_first_look() ? ' data-first-look="1"' : ''; ?>>

	<?php DFSMTP_Brain_Admin::panel( 'hero' ); ?>

	<section class="dfsb-card dfsb-ask" aria-labelledby="dfsb-ask-h">
		<div class="dfsb-card-head">
			<h2 id="dfsb-ask-h"><?php DFSMTP_Brain_Admin::the_icon( 'chat' ); ?><?php esc_html_e( 'Ask me anything about your email', 'dadsfam-email-smtp' ); ?></h2>
			<span class="dfsb-badge"><?php DFSMTP_Brain_Admin::the_icon( 'shield' ); ?><?php esc_html_e( 'Runs on your own server · no outside AI · nothing sent anywhere', 'dadsfam-email-smtp' ); ?></span>
		</div>
		<div class="dfsb-chat" role="log" aria-live="polite" aria-relevant="additions"></div>
		<form class="dfsb-askbar" autocomplete="off">
			<label class="screen-reader-text" for="dfsb-q"><?php esc_html_e( 'Your question', 'dadsfam-email-smtp' ); ?></label>
			<span class="dfsb-askbar-ico" aria-hidden="true"><?php DFSMTP_Brain_Admin::the_icon( 'sparkle' ); ?></span>
			<input type="text" id="dfsb-q" maxlength="500" placeholder="<?php esc_attr_e( 'Did sarah@example.com get her receipt? Why did emails fail? What does 535 mean?', 'dadsfam-email-smtp' ); ?>" />
			<button type="submit" class="dfsb-btn dfsb-btn-glow"><?php DFSMTP_Brain_Admin::the_icon( 'send' ); ?><?php esc_html_e( 'Ask', 'dadsfam-email-smtp' ); ?></button>
		</form>
		<div class="dfsb-chips" aria-label="<?php esc_attr_e( 'Questions to try', 'dadsfam-email-smtp' ); ?>">
			<?php foreach ( DFSMTP_Brain_Ask::starters() as $dfsmtp_s ) : ?>
				<button type="button" class="dfsb-chip" data-ask="<?php echo esc_attr( $dfsmtp_s['q'] ); ?>"><?php echo esc_html( $dfsmtp_s['q'] ); ?></button>
			<?php endforeach; ?>
		</div>
	</section>

	<?php
	DFSMTP_Brain_Admin::panel( 'needs' );
	DFSMTP_Brain_Admin::panel( 'fixes' );
	DFSMTP_Brain_Admin::panel( 'doctor' );
	?>

	<div class="dfsb-grid">
		<?php DFSMTP_Brain_Admin::panel( 'streams' ); ?>
		<?php DFSMTP_Brain_Admin::panel( 'diary' ); ?>
	</div>

	<div class="dfsb-grid">
		<?php DFSMTP_Brain_Admin::panel( 'lessons' ); ?>
		<div class="dfsb-stack">
			<?php DFSMTP_Brain_Admin::panel( 'letter' ); ?>
			<?php DFSMTP_Brain_Admin::panel( 'inbox' ); ?>
		</div>
	</div>

	<p class="dfsb-foot">
		<?php DFSMTP_Brain_Admin::the_icon( 'shield' ); ?>
		<?php esc_html_e( 'DadsFam AI runs inside your WordPress. It reads your own email log and settings, talks only to your own mail server (without sending anything) and public DNS, and never sends your data anywhere. Switch it off completely with define( \'DFSMTP_BRAIN_OFF\', true ); in wp-config.php.', 'dadsfam-email-smtp' ); ?>
	</p>

	<div class="dfsb-toast" role="status" hidden></div>
</div>
<?php
DFSMTP_Admin::page_footer();
