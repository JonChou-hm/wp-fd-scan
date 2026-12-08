<?php
/**
 * School Kit: front-end templates for events and staff.
 *
 * Templates live in inc/school-kit/templates/. A child theme can override any
 * of them by adding a file with the same name to its root folder.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swap in School Kit templates.
 *
 * @param string $template Template path.
 * @return string
 */
function academica_school_kit_template_include( $template ) {
	$file = '';
	if ( is_singular( 'academica_event' ) ) {
		$file = 'single-academica_event.php';
	} elseif ( is_post_type_archive( 'academica_event' ) || is_tax( 'academica_event_category' ) ) {
		$file = 'archive-academica_event.php';
	} elseif ( is_singular( 'academica_person' ) ) {
		$file = 'single-academica_person.php';
	} elseif ( is_post_type_archive( 'academica_person' ) || academica_school_kit_is_department_archive() ) {
		$file = 'archive-academica_person.php';
	}

	if ( ! $file ) {
		return $template;
	}

	$override = locate_template( $file );
	if ( $override ) {
		return $override;
	}
	return ACADEMICA_SCHOOL_KIT_DIR . '/templates/' . $file;
}
add_filter( 'template_include', 'academica_school_kit_template_include', 20 );
