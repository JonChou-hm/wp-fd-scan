<?php
/**
 * People directory archive (and department archives).
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wp_query;

$academica_term  = is_tax( 'academica_department' ) ? get_queried_object() : null;
$academica_title = $academica_term ? $academica_term->name : __( 'People Directory', 'academica-companion' );

get_header(); ?>

<div id="content" class="clearfix ask-school-content">

	<div class="column column-title">
		<?php academica_school_kit_breadcrumbs(); ?>
		<header class="ask-archive-header">
			<h1 class="title-header"><?php echo esc_html( $academica_title ); ?></h1>
			<?php if ( $academica_term && $academica_term->description ) : ?>
				<div class="ask-archive-intro"><?php echo wp_kses_post( wpautop( $academica_term->description ) ); ?></div>
			<?php elseif ( ! $academica_term ) : ?>
				<p class="ask-archive-intro"><?php esc_html_e( 'Find the right person to talk to. Search by name, role or department.', 'academica-companion' ); ?></p>
			<?php else : ?>
				<p class="ask-archive-intro"><a href="<?php echo esc_url( get_post_type_archive_link( 'academica_person' ) ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'All people', 'academica-companion' ); ?></a></p>
			<?php endif; ?>
		</header>
	</div><!-- end .column-title -->

	<div id="column-content" class="column column-content column-last ask-full">
		<?php
		echo academica_school_kit_render_staff_directory( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
			array(
				'department' => $academica_term ? $academica_term->slug : '',
				'columns'    => 3,
			),
			$wp_query->posts
		);
		?>
	</div><!-- end .column-content -->

</div><!-- end #content -->

<?php
get_footer();
