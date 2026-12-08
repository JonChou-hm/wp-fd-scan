<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Woo\OrderCleaner;
use Tablewright\DatabaseManager\Woo\Rules;
use Tablewright\DatabaseManager\Woo\SessionCleaner;
use Tablewright\DatabaseManager\Woo\WooOrders;
use WP_CLI;

/**
 * WooCommerce stale order cleaning from the command line. Stale orders (old drafts, failed, cancelled and pending payment orders) go to the WooCommerce trash first.
 * Without --yes it only says what it would do. Completed, processing, on-hold and refunded orders can't be chosen.
 */
final class WooCommands {
	/**
	 * Moves stale failed, cancelled, pending and draft orders to the WooCommerce trash, or deletes the stale orders it moved there for good.
	 *
	 * ## OPTIONS
	 *
	 * [--stage=<stage>]
	 * : trash (default) moves orders to the WooCommerce trash. delete removes, for good, the stale orders this plugin moved to the trash.
	 *
	 * [--status=<list>]
	 * : For the trash stage: a comma list of draft, failed, cancelled, pending. Default all four.
	 *
	 * [--older-than=<days>]
	 * : Age in days. Each kind has a minimum (draft 1, failed 7, cancelled 30, pending 7, trash 30). Default is the saved choice for each kind.
	 *
	 * [--yes]
	 * : Really do it.
	 *
	 * [--confirm=<word>]
	 * : For the delete stage only: DELETE.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright woo orders --status=failed --older-than=90
	 *     wp tablewright woo orders --status=failed --older-than=90 --yes
	 *     wp tablewright woo orders --stage=delete --older-than=45 --yes --confirm=DELETE
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function orders( array $args, array $assoc ): void {
		if ( ! ( new WooOrders() )->available() ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}
		$stage = $assoc['stage'] ?? 'trash';
		if ( ! in_array( $stage, array( 'trash', 'delete' ), true ) ) {
			WP_CLI::error( '--stage must be trash or delete.' );
		}
		$days = isset( $assoc['older-than'] ) ? (int) $assoc['older-than'] : null;
		if ( 'delete' === $stage ) {
			$this->delete( $days, $assoc );
			return;
		}
		$chosen = isset( $assoc['status'] ) ? array_filter( array_map( 'trim', explode( ',', $assoc['status'] ) ) ) : array_keys( Rules::KINDS );
		foreach ( $chosen as $name ) {
			if ( ! isset( Rules::KINDS[ $name ] ) ) {
				WP_CLI::error( sprintf( 'Unknown status "%s". Allowed: %s. Completed, processing, on-hold and refunded orders can not be cleaned.', $name, implode( ', ', array_keys( Rules::KINDS ) ) ) );
			}
			if ( null !== $days && $days < Rules::KINDS[ $name ]['min'] ) {
				WP_CLI::error( sprintf( '--older-than must be at least %d days for %s orders.', Rules::KINDS[ $name ]['min'], $name ) );
			}
		}
		$saved = OrderCleaner::choices();
		$kinds = array();
		foreach ( Rules::KINDS as $name => $k ) {
			$kinds[ $name ] = array(
				'on'   => in_array( $name, $chosen, true ),
				'days' => null !== $days ? $days : $saved['kinds'][ $name ]['days'],
			);
		}
		$choices = Rules::normalize( array( 'kinds' => $kinds ) );
		$p       = OrderCleaner::previewTrash( $choices );
		foreach ( $p['kinds'] as $name => $row ) {
			WP_CLI::log( sprintf( '%s older than %d days: %d', $name, $row['days'], $row['count'] ) );
		}
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would move up to %d orders to the WooCommerce trash. Orders that were paid, have a refund or belong to a subscription are skipped. Re-run with --yes.', $p['total'] ) );
			return;
		}
		$moved   = 0;
		$skipped = 0;
		while ( true ) {
			$left = OrderCleaner::previewTrash( $choices )['total'];
			if ( 0 === $left ) {
				break;
			}
			$r = OrderCleaner::trash( $left, 60.0, $choices );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of orders changed while it was running. Try again.' );
			}
			$moved   += $r['moved'];
			$skipped += $r['skipped'];
			if ( 0 === $r['moved'] && 0 === $r['skipped'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Moved %d orders to the WooCommerce trash, skipped %d. Restore them from WooCommerce, Orders, Trash.', $moved, $skipped ) );
	}

	/**
	 * Deletes expired WooCommerce customer sessions and expired API rate-limit counters. Rows still in date are never touched.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Really do it. Without it the command only says how many rows are expired.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright woo sessions
	 *     wp tablewright woo sessions --yes
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function sessions( array $args, array $assoc ): void {
		if ( ! ( new WooOrders() )->available() ) {
			WP_CLI::error( 'WooCommerce is not active.' );
		}
		$stats = SessionCleaner::stats();
		if ( ! $stats ) {
			WP_CLI::success( 'WooCommerce has no session or rate-limit tables on this site.' );
			return;
		}
		foreach ( $stats as $s ) {
			WP_CLI::log( sprintf( '%s: %d rows, %d expired', $s['table'], $s['rows'], $s['expired'] ) );
		}
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( 'Would delete the expired rows. Re-run with --yes.' );
			return;
		}
		$deleted = 0;
		while ( true ) {
			$r        = SessionCleaner::apply( 60.0 );
			$deleted += $r['deleted'];
			if ( 0 === $r['deleted'] || 0 === $r['left'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Deleted %d expired rows.', $deleted ) );
	}

	/** @param array<string,string> $assoc */
	private function delete( ?int $days, array $assoc ): void {
		$days = $days ?? OrderCleaner::choices()['trash_days'];
		if ( $days < Rules::TRASH_MIN_DAYS ) {
			WP_CLI::error( sprintf( '--older-than must be at least %d days for trashed orders.', Rules::TRASH_MIN_DAYS ) );
		}
		$n = OrderCleaner::previewPurge( $days );
		if ( ! isset( $assoc['yes'] ) ) {
			WP_CLI::log( sprintf( 'Would delete %d stale orders that this plugin moved to the WooCommerce trash %d days ago or more, for good. This can not be undone. Re-run with --yes --confirm=%s.', $n, $days, Rules::confirmWord() ) );
			return;
		}
		if ( Rules::confirmWord() !== ( $assoc['confirm'] ?? '' ) ) {
			WP_CLI::error( sprintf( 'Deleting orders for good needs --confirm=%s.', Rules::confirmWord() ) );
		}
		$deleted = 0;
		$skipped = 0;
		while ( true ) {
			$left = OrderCleaner::previewPurge( $days );
			if ( 0 === $left ) {
				break;
			}
			$r = OrderCleaner::purge( $left, 60.0, $days );
			if ( ! $r['ok'] ) {
				WP_CLI::error( 'The number of orders changed while it was running. Try again.' );
			}
			$deleted += $r['deleted'];
			$skipped += $r['skipped'];
			if ( 0 === $r['deleted'] && 0 === $r['skipped'] ) {
				break;
			}
		}
		WP_CLI::success( sprintf( 'Deleted %d orders for good, skipped %d.', $deleted, $skipped ) );
	}
}
