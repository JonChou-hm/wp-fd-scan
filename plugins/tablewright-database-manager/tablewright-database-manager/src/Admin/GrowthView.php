<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Admin;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Growth\Snapshots;

/** A small inline SVG chart with the same numbers in a table. No outside scripts. */
final class GrowthView {
	public static function render(): void {
		$series = Snapshots::series( 90 );
		echo '<h2>' . esc_html__( 'Growth', 'tablewright-database-manager' ) . '</h2>';
		if ( count( $series ) < 2 ) {
			echo '<p>' . esc_html__( 'The chart appears after two days of snapshots. A daily snapshot is taken automatically, and every scan adds one too.', 'tablewright-database-manager' ) . '</p>';
			self::deltas();
			return;
		}
		$w   = 720;
		$h   = 160;
		$max = max( 1, max( array_column( $series, 'db_bytes' ) ) );
		$min = min( array_column( $series, 'db_bytes' ) );
		$n   = count( $series );
		$pts = array();
		foreach ( $series as $i => $row ) {
			$x     = (int) round( $i * ( $w - 20 ) / ( $n - 1 ) ) + 10;
			$y     = (int) round( $h - 10 - ( ( $row['db_bytes'] - $min ) / max( 1, $max - $min ) ) * ( $h - 20 ) );
			$pts[] = $x . ',' . $y;
		}
		$label = sprintf(
			/* translators: 1: first size 2: last size 3: days */
			__( 'Database size over %3$d days: from %1$s to %2$s.', 'tablewright-database-manager' ),
			size_format( $series[0]['db_bytes'], 1 ),
			size_format( $series[ $n - 1 ]['db_bytes'], 1 ),
			$n
		);
		echo '<svg viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" width="100%" style="max-width:720px;background:#fff;border:1px solid #c3c4c7" role="img" aria-label="' . esc_attr( $label ) . '"><title>' . esc_html( $label ) . '</title>';
		echo '<polyline fill="none" stroke="#2271b1" stroke-width="2" points="' . esc_attr( implode( ' ', $pts ) ) . '"/></svg>';
		echo '<p>' . esc_html( $label ) . '</p>';
		echo '<details><summary>' . esc_html__( 'Show the numbers', 'tablewright-database-manager' ) . '</summary><div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Day', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Database', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Autoloaded options', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		foreach ( array_reverse( array_slice( $series, -30 ) ) as $row ) {
			echo '<tr><td>' . esc_html( $row['day'] ) . '</td><td>' . esc_html( size_format( $row['db_bytes'], 1 ) ) . '</td><td>' . esc_html( size_format( $row['autoload_bytes'], 1 ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></details>';
		self::deltas();
	}

	private static function deltas(): void {
		$g = Snapshots::growth();
		if ( null === $g || ! $g['rows'] ) {
			return;
		}
		echo '<h3>' . esc_html( sprintf( /* translators: 1: date 2: date */ __( 'What changed between the scans of %1$s and %2$s', 'tablewright-database-manager' ), $g['from'], $g['to'] ) ) . '</h3><ul>';
		foreach ( $g['rows'] as $r ) {
			$sign = $r['delta'] > 0 ? '+' : '-';
			echo '<li><code>' . esc_html( $r['prefix'] ) . '</code> ' . esc_html( $sign . size_format( abs( $r['delta'] ), 1 ) ) . '</li>';
		}
		echo '</ul>';
	}
}
