<?php
/**
 * WP-CLI: wp llms-ledger status | print | rebuild | recheck.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the llms.txt file from the command line (useful for agencies running many sites).
 */
class LLMs_Ledger_CLI {

	/**
	 * Shows the file's address, who answers there, the connection and the last AI readiness score.
	 *
	 * ## EXAMPLES
	 *
	 *     wp llms-ledger status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function status( $args, $assoc_args ) {
		unset( $args, $assoc_args );
		$s      = LLMs_Ledger_Settings::get();
		$status = LLMs_Ledger_Connect::status();
		$score  = isset( $status['readiness']['score'] ) ? $status['readiness']['score'] . '/100 (' . $status['readiness']['band'] . ')' : '-';
		$rows   = array(
			array(
				'field' => 'file',
				'value' => LLMs_Ledger_Server::url(),
			),
			array(
				'field' => 'enabled',
				'value' => ! empty( $s['enabled'] ) ? 'yes' : 'no',
			),
			array(
				'field' => 'served_by',
				'value' => LLMs_Ledger_Admin::served_by(),
			),
			array(
				'field' => 'other_llms_txt_plugins',
				'value' => implode( ', ', LLMs_Ledger_Health::conflicts() ),
			),
			array(
				'field' => 'connected',
				'value' => LLMs_Ledger_Connect::is_connected() ? 'yes' : 'no',
			),
			array(
				'field' => 'plan',
				'value' => isset( $status['plan'] ) ? $status['plan'] : '-',
			),
			array(
				'field' => 'ai_readiness',
				'value' => $score,
			),
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
	}

	/**
	 * Prints the llms.txt as it's served now.
	 *
	 * ## EXAMPLES
	 *
	 *     wp llms-ledger print > llms.txt
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function print( $args, $assoc_args ) {
		unset( $args, $assoc_args );
		WP_CLI::line( LLMs_Ledger_Generator::get() );
	}

	/**
	 * Rebuilds the cached llms.txt now (it also rebuilds itself when content changes).
	 *
	 * ## EXAMPLES
	 *
	 *     wp llms-ledger rebuild
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function rebuild( $args, $assoc_args ) {
		unset( $args, $assoc_args );
		LLMs_Ledger_Generator::flush_cache();
		LLMs_Ledger_Admin::forget_served_by();
		$lines = substr_count( LLMs_Ledger_Generator::get(), "\n" ) + 1;
		/* translators: %d: number of lines. */
		WP_CLI::success( sprintf( __( 'Rebuilt llms.txt (%d lines).', 'llms-ledger' ), $lines ) );
	}

	/**
	 * Asks LLMs Ledger for the latest status (connected sites only; it doesn't start a new scan).
	 *
	 * ## EXAMPLES
	 *
	 *     wp llms-ledger refresh
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function refresh( $args, $assoc_args ) {
		unset( $args, $assoc_args );
		if ( ! LLMs_Ledger_Connect::is_connected() ) {
			WP_CLI::error( __( 'This site isn\'t connected to LLMs Ledger. Connect it from LLMs Ledger > Overview in wp-admin.', 'llms-ledger' ) );
		}
		LLMs_Ledger_Connect::refresh();
		$this->status( array(), array() );
	}
}
