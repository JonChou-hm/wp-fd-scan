<?php
/**
 * Schedule tab sections (built from schedule type registry).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summary.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_deal_schedule_sections() {
	return WPEXT_Dealpulse_Schedule_Type_Registry::build_schedule_sections();
}
