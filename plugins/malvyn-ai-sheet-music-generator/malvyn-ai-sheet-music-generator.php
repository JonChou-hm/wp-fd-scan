<?php
/**
 * Plugin Name:       Malvyn AI Sheet Music Generator
 * Plugin URI:        https://malvyn.ai/ai-sheet-music
 * Description:       Turn your own recordings into sheet music: our studio notation engine writes down the melody and chords, and you get a printable lead sheet (PDF), MusicXML and MIDI in your own Media Library. Failed jobs are refunded in full, automatically.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Malvyn
 * Author URI:        https://malvyn.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       malvyn-ai-sheet-music-generator
 * Domain Path:       /languages
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MASM_VERSION', '1.0.0' );
define( 'MASM_PLUGIN_FILE', __FILE__ );
define( 'MASM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MASM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MASM_OPTION_KEY', 'masm_options' );
define( 'MASM_DEFAULT_API_BASE', 'https://store.malvyn.ai/api/v1' );
define( 'MASM_CRON_HOOK', 'masm_poll_jobs' );
define( 'MASM_CRON_SCHEDULE', 'masm_every_two_minutes' );

/**
 * Product caps for one transcription job (contract v1.1): the flat
 * per-song rate covers a recording of up to 6 minutes and 10 MB,
 * and lyrics are capped at 10,000 characters. The plugin refuses
 * over-max input at the form, before any charge; the service
 * enforces the same limits again on its side.
 */
define( 'MASM_MAX_DURATION_S', 360 );
define( 'MASM_MAX_BYTES', 10 * 1024 * 1024 );
define( 'MASM_MAX_LYRICS_CHARS', 10000 );

require_once MASM_PLUGIN_DIR . 'includes/class-masm-api.php';
require_once MASM_PLUGIN_DIR . 'includes/class-masm-admin.php';
require_once MASM_PLUGIN_DIR . 'includes/class-masm-jobs.php';
require_once MASM_PLUGIN_DIR . 'includes/class-masm-widget.php';

/**
 * Add the two-minute cron schedule used for job polling.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function masm_add_cron_schedule( $schedules ) {
	if ( ! isset( $schedules[ MASM_CRON_SCHEDULE ] ) ) {
		$schedules[ MASM_CRON_SCHEDULE ] = array(
			'interval' => 120,
			'display'  => __( 'Every Two Minutes (Malvyn AI Sheet Music Generator)', 'malvyn-ai-sheet-music-generator' ),
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'masm_add_cron_schedule' );

/**
 * Allow the deliverable file types through WordPress's upload
 * checks while this plugin is active: MusicXML scores and MIDI
 * files are two of the three files a finished job delivers into
 * the Media Library, and MusicXML is not in WordPress's default
 * allowed list.
 *
 * @param array $mimes Allowed mime types, extension => mime.
 * @return array
 */
function masm_upload_mimes( $mimes ) {
	if ( ! isset( $mimes['musicxml'] ) ) {
		$mimes['musicxml'] = 'application/vnd.recordare.musicxml+xml';
	}
	if ( ! isset( $mimes['mid'] ) ) {
		$mimes['mid'] = 'audio/midi';
	}
	if ( ! isset( $mimes['midi'] ) ) {
		$mimes['midi'] = 'audio/midi';
	}
	return $mimes;
}
add_filter( 'upload_mimes', 'masm_upload_mimes' );

/**
 * Make the MusicXML check deterministic. WordPress sniffs the
 * uploaded file's real mime type and rejects the sideload when it
 * does not match the registered one — and a MusicXML score sniffs
 * as a generic XML type (application/xml / text/xml), never as the
 * registered MusicXML type, so without this the deliverable the
 * service produced would always be refused by the import. For
 * .musicxml file names the extension/type pair is asserted
 * directly; every other file passes through untouched.
 *
 * @param array  $data     Current ext/type verdict.
 * @param string $file     Path to the uploaded file.
 * @param string $filename The file's name.
 * @param array  $mimes    Allowed mime types.
 * @return array
 */
function masm_check_filetype_and_ext( $data, $file, $filename, $mimes ) {
	if ( 'musicxml' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ) {
		$data['ext']  = 'musicxml';
		$data['type'] = 'application/vnd.recordare.musicxml+xml';
	}
	return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'masm_check_filetype_and_ext', 10, 4 );

/**
 * Activation: seed default options and schedule the polling event.
 */
function masm_activate() {
	if ( false === get_option( MASM_OPTION_KEY ) ) {
		add_option( MASM_OPTION_KEY, Masm_Admin::default_options() );
	}
	// Make sure the custom post type exists before any flush.
	Masm_Jobs::register_post_type();
	flush_rewrite_rules();
	if ( ! wp_next_scheduled( MASM_CRON_HOOK ) ) {
		wp_schedule_event( time(), MASM_CRON_SCHEDULE, MASM_CRON_HOOK );
	}
}
register_activation_hook( __FILE__, 'masm_activate' );

/**
 * Deactivation: stop the polling event. Options and jobs are kept
 * (uninstall.php is responsible for full cleanup).
 */
function masm_deactivate() {
	$timestamp = wp_next_scheduled( MASM_CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, MASM_CRON_HOOK );
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'masm_deactivate' );

/**
 * Wire up the plugin's components.
 */
function masm_init() {
	Masm_Jobs::init();
	Masm_Widget::init();
	if ( is_admin() ) {
		Masm_Admin::init();
	}
}
add_action( 'plugins_loaded', 'masm_init' );
