<?php
/**
 * Rulează motorul pe o listă de grupuri: preview complet (dry-run) sau import pe loturi
 * (port din v1.1: SMIE_Admin::handle_preview / ajax_run).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Engine\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Preview și procesare pe loturi.
 */
class Runner {

	/**
	 * Motorul.
	 *
	 * @var Importer
	 */
	private $importer;

	/**
	 * Constructor.
	 *
	 * @param Importer $importer Motorul.
	 */
	public function __construct( Importer $importer ) {
		$this->importer = $importer;
	}

	/**
	 * Preview: rulează motorul în modul dry pe toate grupurile. Nu scrie nimic în baza de date.
	 *
	 * @param array[] $groups Grupurile.
	 * @return array{reports: array[], summary: array, todo: array[], new_terms: string[], new_roots: string[]}
	 */
	public function preview( array $groups ) {
		$reports = array();
		$todo    = array();
		$summary = array(
			'new'      => 0,
			'update'   => 0,
			'skip'     => 0,
			'error'    => 0,
			'vars'     => 0,
			'warnings' => 0,
			// Variațiile produselor existente: actualizate / noi.
			'vars_upd' => 0,
			'vars_new' => 0,
		);
		$new     = array();
		$roots   = array();
		foreach ( $groups as $g ) {
			$r         = $this->importer->process_group( $g, true );
			$reports[] = $r;
			++$summary[ $r['status'] ];
			$summary['warnings'] += count( $r['warnings'] );
			if ( in_array( $r['status'], array( 'new', 'update' ), true ) ) {
				$todo[]           = $g;
				$summary['vars'] += count( $g['variations'] );
			}
			if ( 'update' === $r['status'] ) {
				foreach ( $r['variations'] as $v ) {
					if ( 'update' === $v['state'] ) {
						++$summary['vars_upd'];
					} elseif ( 'new' === $v['state'] ) {
						++$summary['vars_new'];
					}
				}
			}
			$new   = array_merge( $new, $r['new'] );
			$roots = array_merge( $roots, $r['new_roots'] );
		}
		$new = array_values( array_unique( $new ) );
		sort( $new );
		$roots = array_values( array_unique( $roots ) );
		sort( $roots );

		return array(
			'reports'   => $reports,
			'summary'   => $summary,
			'todo'      => $todo,
			'new_terms' => $new,
			'new_roots' => $roots,
		);
	}

	/**
	 * Importă un lot. Fiecare grup e o unitate: o eroare pe un grup nu oprește restul.
	 *
	 * @param array[] $groups Grupurile de importat (cele „de creat / de actualizat” din preview).
	 * @param int     $from   Poziția de start.
	 * @param int     $size   Mărimea lotului.
	 * @return array{reports: array[], pos: int, total: int, done: bool}
	 */
	public function run_batch( array $groups, $from, $size ) {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		$total   = count( $groups );
		$from    = max( 0, (int) $from );
		$end     = min( $total, $from + max( 1, (int) $size ) );
		$reports = array();

		wp_defer_term_counting( true ); // Lecția 25.
		try {
			for ( $i = $from; $i < $end; $i++ ) {
				$reports[] = $this->importer->process_group( $groups[ $i ], false );
			}
		} finally {
			wp_defer_term_counting( false );
		}

		return array(
			'reports' => $reports,
			'pos'     => $end,
			'total'   => $total,
			'done'    => $end >= $total,
		);
	}

	/**
	 * Importă toate grupurile, lot cu lot.
	 *
	 * @param array[] $groups Grupurile.
	 * @param int     $size   Mărimea lotului.
	 * @return array[] Rapoartele.
	 */
	public function run_all( array $groups, $size = 5 ) {
		$reports = array();
		$pos     = 0;
		do {
			$batch   = $this->run_batch( $groups, $pos, $size );
			$reports = array_merge( $reports, $batch['reports'] );
			$pos     = $batch['pos'];
		} while ( ! $batch['done'] );
		return $reports;
	}
}
