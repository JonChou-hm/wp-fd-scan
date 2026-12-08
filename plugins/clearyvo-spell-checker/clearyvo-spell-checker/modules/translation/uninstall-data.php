<?php
/**
 * Data removal of Translation Checker (called by the uninstall of the plugin that owns the data – Site Toolkit or the separate
 * plugin – once per site). Self-contained: the checker's classes are not loaded during uninstall.
 *
 * @package Clearyvo\SiteChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

delete_option( 'cvsc_translation' );
delete_option( 'cvtr_setup_version' );
delete_option( 'translationchecker_setup_version' );   // up to 1.0.3
