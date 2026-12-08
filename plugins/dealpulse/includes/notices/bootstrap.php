<?php
/**
 * Notices bootstrap.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPEXT_DEALPULSE_PATH . 'includes/notices/abstract-class-wpext-dealpulse-notice.php';
require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-wpext-dealpulse-notice-schedule.php';
require_once WPEXT_DEALPULSE_PATH . 'includes/tools/class-wpext-dealpulse-tools-service.php';
require_once WPEXT_DEALPULSE_PATH . 'includes/notices/class-wpext-dealpulse-notice-manager.php';

WPEXT_Dealpulse_Notice_Schedule::touch_activation_time();
WPEXT_Dealpulse_Notice_Manager::init();
