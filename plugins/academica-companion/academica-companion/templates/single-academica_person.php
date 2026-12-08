<?php
/**
 * Single person profile.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header(); ?>

<div id="content" class="clearfix ask-school-content">

	<div class="column column-title">
		<?php academica_school_kit_breadcrumbs(); ?>
	</div><!-- end .column-title -->

	<div class="column column-content column-last ask-full">

		<?php
		while ( have_posts() ) :
			the_post();
			$academica_role  = get_post_meta( get_the_ID(), '_academica_staff_role', true );
			$academica_email = get_post_meta( get_the_ID(), '_academica_staff_email', true );
			$academica_phone = get_post_meta( get_the_ID(), '_academica_staff_phone', true );
			$academica_hours = get_post_meta( get_the_ID(), '_academica_staff_office_hours', true );
			$academica_depts = get_the_terms( get_the_ID(), 'academica_department' );
			?>

			<article id="post-<?php the_ID(); ?>" <?php post_class( 'ask-staff-profile' ); ?>>
				<div class="ask-staff-profile__card">
					<?php echo academica_school_kit_staff_avatar( get_the_ID(), 'medium_large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function. ?>
					<ul class="ask-staff-card__contact">
						<?php if ( $academica_email && is_email( $academica_email ) ) : ?>
							<li><?php echo academica_school_kit_icon( 'email-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><a href="<?php echo esc_url( 'mailto:' . antispambot( $academica_email ) ); ?>"><?php echo esc_html( antispambot( $academica_email ) ); ?></a></li>
						<?php endif; ?>
						<?php if ( $academica_phone ) : ?>
							<li><?php echo academica_school_kit_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $academica_phone ) ); ?>"><?php echo esc_html( $academica_phone ); ?></a></li>
						<?php endif; ?>
						<?php if ( $academica_hours ) : ?>
							<li><?php echo academica_school_kit_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span><strong><?php esc_html_e( 'Office hours', 'academica-companion' ); ?></strong><br /><?php echo esc_html( $academica_hours ); ?></span></li>
						<?php endif; ?>
					</ul>
				</div>

				<div class="ask-staff-profile__main">
					<?php the_title( '<h1 class="title-header">', '</h1>' ); ?>
					<?php if ( $academica_role ) : ?>
						<p class="ask-staff-profile__role"><?php echo esc_html( $academica_role ); ?></p>
					<?php endif; ?>
					<?php if ( $academica_depts && ! is_wp_error( $academica_depts ) ) : ?>
						<ul class="ask-chips ask-chips--small">
							<?php foreach ( $academica_depts as $academica_dept ) : ?>
								<li><a href="<?php echo esc_url( get_term_link( $academica_dept ) ); ?>"><?php echo esc_html( $academica_dept->name ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<div class="entry-content clearfix">
						<?php
						the_content();
						edit_post_link( __( 'Edit profile', 'academica-companion' ), '<p class="edit-link">', '</p>' );
						?>
					</div>
				</div>
			</article>

			<p class="ask-back-link"><a href="<?php echo esc_url( get_post_type_archive_link( 'academica_person' ) ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'People directory', 'academica-companion' ); ?></a></p>

		<?php endwhile; ?>

	</div><!-- end .column-content -->

</div><!-- end #content -->

<?php
get_footer();
