<?php
/**
 * Página "Insignias" del panel del alumno de Tutor LMS.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cinsig-dashboard cinsig-dashboard-badges">
	<h3 class="tutor-fs-5 tutor-fw-medium tutor-color-black tutor-mb-16"><?php echo esc_html( CINSIG_Data::settings()['badges_menu_label'] ); ?></h3>
	<?php echo CINSIG_Badges::shortcode_grid(); // phpcs:ignore ?>
</div>
