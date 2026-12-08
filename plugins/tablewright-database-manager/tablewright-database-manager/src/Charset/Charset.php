<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Charset;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Modules\Module;

/** Character set and collation report. Read only, so it has no buttons and no handler. */
final class Charset implements Module {
	public function id(): string {
		return 'charset';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {
		add_filter( 'tablewright_dm_findings', array( self::class, 'findings' ) );
	}

	/**
	 * Adds this module's findings to the Overview list.
	 *
	 * @param mixed $items
	 * @return array<int,mixed>
	 */
	public static function findings( $items ): array {
		$items = is_array( $items ) ? $items : array();
		$r     = Report::rows();
		if ( $r['rows'] ) {
			$items[] = array(
				'id'     => 'charset',
				'level'  => 'warning',
				'safety' => 'manual',
				/* translators: %s: number of tables */
				'title'  => sprintf( _n( '%s table has another character set or collation', '%s tables have another character set or collation', count( $r['rows'] ), 'tablewright-database-manager' ), number_format_i18n( count( $r['rows'] ) ) ),
				'detail' => __( 'Mixed collations can cause "illegal mix of collations" errors and slower joins. The statements to run are on the Reports page.', 'tablewright-database-manager' ),
				'page'   => 'reports',
			);
		}
		return $items;
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$r = Report::rows();
		if ( ! $r['rows'] ) {
			return array();
		}
		return array(
			array(
				'label' => __( 'Tables with another character set or collation', 'tablewright-database-manager' ),
				'value' => sprintf( /* translators: 1: number of tables 2: character set and collation WordPress uses */ __( '%1$s (WordPress uses %2$s)', 'tablewright-database-manager' ), number_format_i18n( count( $r['rows'] ) ), '' !== $r['wanted']['collation'] ? $r['wanted']['collation'] : $r['wanted']['charset'] ),
			),
		);
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** The admin section. Everything is escaped. */
	public static function draw(): void {
		$r = Report::rows();
		echo '<h2>' . esc_html__( 'Character set and collation', 'tablewright-database-manager' ) . '</h2>';
		if ( '' === $r['wanted']['charset'] ) {
			echo '<p>' . esc_html__( 'The character set WordPress uses could not be read, so nothing was compared.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		$uses = '' !== $r['wanted']['collation'] ? $r['wanted']['collation'] : $r['wanted']['charset'];
		if ( ! $r['rows'] ) {
			echo '<p>' . esc_html( sprintf( /* translators: 1: number of tables 2: character set and collation */ __( 'All %1$s tables of this site use %2$s, the same as WordPress.', 'tablewright-database-manager' ), number_format_i18n( $r['checked'] ), $uses ) ) . '</p>';
			return;
		}
		echo '<p>' . esc_html( sprintf( /* translators: 1: number of tables 2: character set and collation */ _n( '%1$s table does not use %2$s, the character set and collation WordPress uses. Mixed collations can cause "illegal mix of collations" errors and slower searches and joins. A table on a 3-byte character set also can not store emoji.', '%1$s tables do not use %2$s, the character set and collation WordPress uses. Mixed collations can cause "illegal mix of collations" errors and slower searches and joins. A table on a 3-byte character set also can not store emoji.', count( $r['rows'] ), 'tablewright-database-manager' ), number_format_i18n( count( $r['rows'] ) ), $uses ) ) . '</p>';
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Table', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Now', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Engine', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Whose', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
		$statements = array();
		foreach ( $r['rows'] as $row ) {
			echo '<tr><td><code>' . esc_html( $row['name'] ) . '</code></td><td>' . esc_html( $row['collation'] ) . '</td><td>' . esc_html( $row['engine'] ) . '</td><td>' . esc_html( (string) size_format( $row['bytes'], 1 ) ) . '</td><td>' . esc_html( $row['core'] ? __( 'WordPress', 'tablewright-database-manager' ) : __( 'A plugin or theme', 'tablewright-database-manager' ) ) . '</td></tr>';
			if ( '' !== $row['statement'] ) {
				$statements[] = $row['statement'];
			}
		}
		echo '</tbody></table></div>';
		if ( $statements ) {
			echo '<details style="margin-top:8px"><summary>' . esc_html__( 'Statements to run (copy them)', 'tablewright-database-manager' ) . '</summary>';
			echo '<p class="description">' . esc_html__( 'This plugin does not change character sets. Take a database backup first, run one table at a time, and check the site afterwards. The change rewrites the table, can fail when an index gets too long, and can change how text sorts. A table that belongs to a plugin is best converted with that plugin\'s own update, if it has one. To switch the storage engine, use Table maintenance.', 'tablewright-database-manager' ) . '</p>';
			echo '<textarea readonly rows="' . (int) min( 12, count( $statements ) + 1 ) . '" class="large-text code" aria-label="' . esc_attr__( 'Statements', 'tablewright-database-manager' ) . '">' . esc_textarea( implode( "\n", $statements ) ) . '</textarea></details>';
		}
	}
}
