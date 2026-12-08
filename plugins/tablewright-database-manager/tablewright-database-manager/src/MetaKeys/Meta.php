<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\MetaKeys;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Modules\Module;
use Tablewright\DatabaseManager\ScanRun;

/** The biggest meta keys, from the last scan. Read only: it has no buttons and no handler, and never shows a value. */
final class Meta implements Module {
	public const SHOWN = 15;

	public function id(): string {
		return 'meta';
	}

	public function available(): bool {
		return true;
	}

	public function boot(): void {}

	/** @return array<string,string> */
	public static function labels(): array {
		return array(
			'post'    => __( 'Post meta', 'tablewright-database-manager' ),
			'comment' => __( 'Comment meta', 'tablewright-database-manager' ),
			'term'    => __( 'Term meta', 'tablewright-database-manager' ),
			'user'    => __( 'User meta', 'tablewright-database-manager' ),
		);
	}

	/** @return array<string,array<string,mixed>> What the last scan found, per meta type. Empty before a scan. */
	public static function data(): array {
		$r = ScanRun::report();
		return is_array( $r ) && isset( $r['meta'] ) && is_array( $r['meta'] ) ? $r['meta'] : array();
	}

	/** @return list<array{label:string,value:string}> */
	public function stats(): array {
		$rows = array();
		foreach ( self::data() as $type => $d ) {
			if ( empty( $d['rows'] ) ) {
				continue;
			}
			$top    = $d['rows'][0];
			$rows[] = array(
				/* translators: %s: Post meta, Comment meta, Term meta or User meta */
				'label' => sprintf( __( 'Biggest key in %s', 'tablewright-database-manager' ), strtolower( self::labels()[ $type ] ?? $type ) ),
				'value' => sprintf( /* translators: 1: key or group of keys 2: size 3: number of rows */ __( '%1$s, %2$s in %3$s rows', 'tablewright-database-manager' ), $top['prefix'] . ( $top['grouped'] ? '*' : '' ), size_format( (int) $top['bytes'], 1 ), number_format_i18n( (int) $top['rows'] ) ),
			);
		}
		return $rows;
	}

	public function section(): ?callable {
		return array( self::class, 'draw' );
	}

	/** The admin section. Everything is escaped. Key names, counts and sizes only. */
	public static function draw(): void {
		$data = self::data();
		echo '<h2>' . esc_html__( 'Biggest meta keys', 'tablewright-database-manager' ) . '</h2>';
		if ( ! $data ) {
			echo '<p>' . esc_html__( 'Run a scan to see which meta keys take the most room.', 'tablewright-database-manager' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Meta is extra data that plugins attach to posts, comments, terms and users. One plugin writing a few rows per post can fill a database. This lists the biggest keys from the last scan and who uses them. Many plugins build their key names in code, so a key that nothing mentions is not proof that it is unused. Nothing here changes anything. Meta whose post, comment, term or user is gone can be moved to the trash under Safe actions on the Overview page.', 'tablewright-database-manager' ) . '</p>';
		foreach ( self::labels() as $type => $label ) {
			if ( ! isset( $data[ $type ] ) ) {
				continue;
			}
			$d = $data[ $type ];
			echo '<h3>' . esc_html( $label ) . '</h3>';
			if ( empty( $d['rows'] ) ) {
				echo '<p>' . esc_html__( 'No rows.', 'tablewright-database-manager' ) . '</p>';
				continue;
			}
			echo '<p class="description">' . esc_html( sprintf( /* translators: 1: rows 2: size 3: distinct keys */ __( '%1$s rows, %2$s, %3$s different keys.', 'tablewright-database-manager' ), number_format_i18n( (int) $d['total_rows'] ), (string) size_format( (int) $d['total_bytes'], 1 ), number_format_i18n( (int) $d['keys'] ) ) ) . ( ! empty( $d['partial'] ) ? ' ' . esc_html__( 'There are so many keys that only the biggest were kept, so the smaller ones below are approximate.', 'tablewright-database-manager' ) : '' ) . '</p>';
			echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Key', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Rows', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Size', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'Belongs to', 'tablewright-database-manager' ) . '</th><th>' . esc_html__( 'What to do', 'tablewright-database-manager' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $d['rows'], 0, self::SHOWN ) as $r ) {
				$name  = '' === $r['prefix'] ? __( '(no key)', 'tablewright-database-manager' ) : $r['prefix'];
				$owner = (array) ( $r['owner'] ?? array() );
				$who   = (string) ( $owner['label'] ?? ( $owner['slug'] ?? '' ) );
				if ( '' === $who ) {
					$who = 'unreferenced' === ( $owner['kind'] ?? '' ) ? __( 'Nothing installed mentions it', 'tablewright-database-manager' ) : __( 'Unknown', 'tablewright-database-manager' );
				}
				echo '<tr><td><code>' . esc_html( $name . ( $r['grouped'] ? '*' : '' ) ) . '</code>' . ( $r['grouped'] ? ' <span class="description">' . esc_html( sprintf( /* translators: %s: number of keys */ _n( '%s key', '%s keys', (int) $r['count'], 'tablewright-database-manager' ), number_format_i18n( (int) $r['count'] ) ) ) . '</span>' : '' ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['rows'] ) ) . '</td><td>' . esc_html( (string) size_format( (int) $r['bytes'], 1 ) ) . '</td><td>' . esc_html( $who ) . '</td><td>' . esc_html( (string) ( 'leave' === $r['statement'] ? __( 'Leave it', 'tablewright-database-manager' ) : __( 'Review it', 'tablewright-database-manager' ) ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
	}
}
