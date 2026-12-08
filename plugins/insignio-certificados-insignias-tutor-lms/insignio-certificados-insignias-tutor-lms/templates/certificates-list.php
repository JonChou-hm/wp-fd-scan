<?php
/**
 * Lista de certificados del alumno conectado (panel y shortcode).
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

$cinsig_items = array();
foreach ( CINSIG_Data::get_user_completions( get_current_user_id() ) as $cinsig_c ) {
	if ( '' === $cinsig_c->hash || ! in_array( get_post_status( $cinsig_c->course_id ), array( 'publish', 'private' ), true ) ) {
		continue;
	}
	$cinsig_items[] = $cinsig_c;
}
$cinsig_date_format = get_option( 'date_format' );
?>
<div class="cinsig-list">
	<?php if ( ! $cinsig_items ) : ?>
		<div class="cinsig-list-empty">
			<p><strong><?php esc_html_e( 'You don’t have any certificates yet.', 'insignio-certificados-insignias-tutor-lms' ); ?></strong></p>
			<p><?php esc_html_e( 'When you complete a course, your certificate will appear here so you can view and download it.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
		</div>
	<?php else : ?>
		<?php
		foreach ( $cinsig_items as $cinsig_c ) :
			$cinsig_has_tpl = (bool) CINSIG_Data::template_for_course( $cinsig_c->course_id );
			$cinsig_thumb   = get_the_post_thumbnail_url( $cinsig_c->course_id, 'medium' );
			?>
			<article class="cinsig-card">
				<div class="cinsig-card__thumb" <?php echo $cinsig_thumb ? 'style="background-image:url(' . esc_url( $cinsig_thumb ) . ')"' : ''; ?>></div>
				<div class="cinsig-card__body">
					<h3 class="cinsig-card__title"><?php echo esc_html( get_the_title( $cinsig_c->course_id ) ); ?></h3>
					<p class="cinsig-card__meta">
						<?php
						/* translators: %s: completion date */
						echo esc_html( sprintf( __( 'Completed on %s', 'insignio-certificados-insignias-tutor-lms' ), date_i18n( $cinsig_date_format, strtotime( $cinsig_c->date ) ) ) );
						?>
						<span aria-hidden="true">·</span> <?php esc_html_e( 'ID', 'insignio-certificados-insignias-tutor-lms' ); ?> <code><?php echo esc_html( strtoupper( $cinsig_c->hash ) ); ?></code>
					</p>
				</div>
				<div class="cinsig-card__actions">
					<?php if ( $cinsig_has_tpl ) : ?>
						<?php echo CINSIG_Frontend::button_html( CINSIG_Data::certificate_url( $cinsig_c->hash ), 'cinsig-cert-btn--solid' ); // phpcs:ignore ?>
						<?php echo CINSIG_LinkedIn::button( $cinsig_c, 'cinsig-li-btn--small', 'LinkedIn' ); // phpcs:ignore ?>
					<?php else : ?>
						<span class="cinsig-card__na"><?php esc_html_e( 'Certificate not available', 'insignio-certificados-insignias-tutor-lms' ); ?></span>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
