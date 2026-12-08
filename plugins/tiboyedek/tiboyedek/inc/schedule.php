<?php
/**
 * Zamanlanmış yedekler (WP-Cron). Uzun yedekler birkaç cron çalışmasına bölünür.
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sıklık seçenekleri: WordPress'in kendi WP-Cron aralıkları.
 *
 * @return array değer => ad
 */
function tiboyedek_frequencies() {
	return (array) apply_filters(
		'tiboyedek_frequencies',
		array(
			'off'        => __( 'Off', 'tiboyedek' ),
			'hourly'     => __( 'Hourly', 'tiboyedek' ),
			'twicedaily' => __( 'Twice daily', 'tiboyedek' ),
			'daily'      => __( 'Daily', 'tiboyedek' ),
			'weekly'     => __( 'Weekly', 'tiboyedek' ),
		)
	);
}

/**
 * Zamanlamayı ayarlara göre yeniden kur.
 */
function tiboyedek_reschedule() {
	wp_clear_scheduled_hook( 'tiboyedek_scheduled' );
	$f = (string) tiboyedek_get( 'schedule' );
	if ( 'off' === $f || ! isset( tiboyedek_frequencies()[ $f ] ) ) {
		return;
	}
	$first = (int) apply_filters( 'tiboyedek_schedule_first', time() + HOUR_IN_SECONDS, $f, tiboyedek_settings() );
	$rec   = (string) apply_filters( 'tiboyedek_schedule_recurrence', $f, tiboyedek_settings() );
	wp_schedule_event( $first, $rec, 'tiboyedek_scheduled' );
}

/**
 * Zamanlanmış yedeği başlat.
 */
function tiboyedek_run_scheduled() {
	$s    = tiboyedek_settings();
	$opts = array();
	foreach ( array( 'no_media', 'no_themes', 'no_plugins', 'no_spam', 'no_revisions', 'no_cache' ) as $k ) {
		$opts[ $k ] = empty( $s[ 'sch_' . $k ] ) ? 0 : 1;
	}
	$opts = apply_filters( 'tiboyedek_scheduled_opts', tiboyedek_export_opts( $opts ), $s );
	$job  = tiboyedek_job_create( 'export', $opts, array( 'auto' => true ) );
	tiboyedek_cron_continue( $job['id'] );
}
add_action( 'tiboyedek_scheduled', 'tiboyedek_run_scheduled' );

/**
 * Zamanlanmış yedeği ilerlet; bitmediyse kısa süre sonra devam et.
 *
 * @param string $id İş.
 */
function tiboyedek_cron_continue( $id ) {
	if ( ! tiboyedek_job_id_ok( $id ) ) {
		return;
	}
	$st = tiboyedek_job_run( $id );
	if ( empty( $st['done'] ) && empty( $st['error'] ) ) {
		wp_schedule_single_event( time() + 5, 'tiboyedek_cron_continue', array( $id ) );
	} elseif ( ! empty( $st['done'] ) ) {
		wp_delete_file( tiboyedek_job_file( $id ) );
	}
	update_option(
		'tiboyedek_last_auto',
		array(
			'time'  => time(),
			'error' => isset( $st['error'] ) ? (string) $st['error'] : '',
			'done'  => ! empty( $st['done'] ),
			'name'  => isset( $st['result']['name'] ) ? (string) $st['result']['name'] : '',
		),
		false
	);
}
add_action( 'tiboyedek_cron_continue', 'tiboyedek_cron_continue' );
