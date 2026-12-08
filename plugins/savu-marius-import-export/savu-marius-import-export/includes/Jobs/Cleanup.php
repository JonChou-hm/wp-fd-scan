<?php
/**
 * Curățarea automată, o dată pe zi prin Action Scheduler (PRD §8, M5):
 * - fișierele încărcate și listele importurilor mai vechi de N zile (Setări → „Păstrează fișierele”);
 * - importurile nepornite (draft / previewed) mai vechi de N zile: fișierul lor nu mai există, nu pot fi continuate;
 * - mesajele din jurnal mai vechi de M zile (Setări → „Păstrează jurnalele”). Rândul din Istoric rămâne, cu sumarul.
 *
 * Nu atinge niciodată produsele și nici meta `_smie_job`: „Anulează importul” funcționează și după curățare.
 * Importurile în curs (în coadă, în lucru, în pauză) nu se ating.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Export\Exporter;
use SavuMarius\ImportExport\Files\FileStore;
use SavuMarius\ImportExport\Install\Schema;
use SavuMarius\ImportExport\Log;
use SavuMarius\ImportExport\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Acțiunea zilnică.
 */
class Cleanup {

	/**
	 * Acțiunea Action Scheduler.
	 */
	const HOOK = 'smie_daily_cleanup';

	/**
	 * Importurile care nu se ating.
	 */
	const PROTECTED_STATUSES = array( 'queued', 'running', 'paused' );

	/**
	 * Importurile nepornite.
	 */
	const UNSTARTED_STATUSES = array( 'draft', 'previewed' );

	/**
	 * Înregistrează acțiunea și programarea ei.
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Programează acțiunea zilnică, dacă nu e deja programată.
	 */
	public static function schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( self::HOOK, array(), Processor::GROUP ) ) {
			return;
		}
		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), Processor::GROUP );
	}

	/**
	 * Oprește programarea (la dezactivarea plugin-ului).
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), Processor::GROUP );
		}
	}

	/**
	 * Rulează curățarea.
	 *
	 * @param int|null $now Momentul curent (pentru teste).
	 * @return array{files: int, drafts: int, log: int}
	 */
	public static function run( $now = null ) {
		$now      = null === $now ? time() : (int) $now;
		$settings = Settings::get();
		$result   = array(
			'files'  => 0,
			'drafts' => 0,
			'log'    => 0,
		);
		if ( $settings['file_days'] > 0 ) {
			$result['files']  = FileStore::cleanup( $settings['file_days'], self::protected_files(), $now );
			$result['drafts'] = self::delete_unstarted( $now - $settings['file_days'] * DAY_IN_SECONDS );
		}
		if ( $settings['log_days'] > 0 ) {
			$result['log'] = self::delete_log( $now - $settings['log_days'] * DAY_IN_SECONDS );
		}
		Log::debug( 'Cleanup', $result );
		return $result;
	}

	/**
	 * Fișierele importurilor în curs: fișierul încărcat și lista de produse.
	 *
	 * @return string[]
	 */
	private static function protected_files() {
		global $wpdb;
		$table = Schema::tables()['jobs'];
		$in    = implode( ', ', array_fill( 0, count( self::PROTECTED_STATUSES ), '%s' ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT uuid, kind, file_path FROM %i WHERE status IN ({$in})", array_merge( array( $table ), self::PROTECTED_STATUSES ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders %s generați pentru IN().
		$keep  = array();
		foreach ( $rows as $row ) {
			$keep[] = (string) $row['file_path'];
			$keep[] = Queue::path( (string) $row['uuid'] );
			if ( 'export' === $row['kind'] ) {
				$keep = array_merge( $keep, Exporter::temp_files( $row ) );
			}
		}
		return array_values( array_filter( $keep ) );
	}

	/**
	 * Șterge importurile nepornite mai vechi de o dată (rândul, jurnalul și fișierul). Nu au scris nimic în produse.
	 *
	 * @param int $before Timestamp-ul limită.
	 * @return int Numărul de importuri șterse.
	 */
	private static function delete_unstarted( $before ) {
		global $wpdb;
		$t     = Schema::tables();
		$in    = implode( ', ', array_fill( 0, count( self::UNSTARTED_STATUSES ), '%s' ) );
		$args  = array_merge( array( $t['jobs'] ), self::UNSTARTED_STATUSES, array( gmdate( 'Y-m-d H:i:s', $before ) ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, file_path FROM %i WHERE status IN ({$in}) AND created_at < %s", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders %s generați pentru IN().
		$count = 0;
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			// Statusul se verifică din nou la ștergere: un import pornit între timp nu se atinge.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d AND status IN ({$in})", array_merge( array( $t['jobs'], $id ), self::UNSTARTED_STATUSES ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders %s generați pentru IN().
			if ( ! $deleted ) {
				continue;
			}
			$wpdb->delete( $t['log'], array( 'job_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			FileStore::delete( (string) $row['file_path'] );
			++$count;
		}
		return $count;
	}

	/**
	 * Șterge mesajele din jurnal mai vechi de o dată, în afara celor ale importurilor în curs.
	 *
	 * @param int $before Timestamp-ul limită.
	 * @return int Numărul de mesaje șterse.
	 */
	private static function delete_log( $before ) {
		global $wpdb;
		$t    = Schema::tables();
		$in   = implode( ', ', array_fill( 0, count( self::PROTECTED_STATUSES ), '%s' ) );
		$args = array_merge( array( $t['log'], gmdate( 'Y-m-d H:i:s', $before ), $t['jobs'] ), self::PROTECTED_STATUSES );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s AND job_id NOT IN (SELECT id FROM %i WHERE status IN ({$in}))", $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders %s generați pentru IN().
	}
}
