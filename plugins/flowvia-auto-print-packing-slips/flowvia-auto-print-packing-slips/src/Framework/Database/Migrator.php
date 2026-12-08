<?php
/**
 * Runs pending migrations in version order and records the schema version.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Database;

use Flowvia\AutoPrintPackingSlips\Framework\Logger;
use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

final class Migrator {

	/** @var Migration[]|null */
	private ?array $migrations = null;

	/**
	 * @param array<class-string<Migration>> $classes
	 */
	public function __construct(
		private Plugin $plugin,
		private array $classes,
		private Logger $logger
	) {}

	public function version_option(): string {
		return $this->plugin->prefix() . '_db_version';
	}

	public function current_version(): string {
		return (string) get_option( $this->version_option(), '0' );
	}

	public function latest_version(): string {
		$migrations = $this->migrations();
		return $migrations ? end( $migrations )->version() : '0';
	}

	/** Cheap check on every load; migrates only when the stored version is behind. */
	public function maybe_migrate(): void {
		if ( $this->classes && version_compare( $this->current_version(), $this->latest_version(), '<' ) ) {
			$this->migrate();
		}
	}

	public function migrate(): void {
		$lock = $this->plugin->prefix() . '_migrating';
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

		try {
			foreach ( $this->migrations() as $migration ) {
				if ( version_compare( $migration->version(), $this->current_version(), '>' ) ) {
					$migration->up();
					update_option( $this->version_option(), $migration->version(), false );
					$this->logger->info( 'Migrated database to {version}.', array( 'version' => $migration->version() ) );
				}
			}
		} catch ( \Throwable $e ) {
			$this->logger->critical( 'Migration failed.', array( 'exception' => $e ) );
		} finally {
			delete_transient( $lock );
		}
	}

	public function rollback_all(): void {
		foreach ( array_reverse( $this->migrations() ) as $migration ) {
			$migration->down();
		}
		delete_option( $this->version_option() );
	}

	/** @return Migration[] Sorted by version. */
	private function migrations(): array {
		if ( null === $this->migrations ) {
			$this->migrations = array_map( fn( string $class ) => new $class( $this->plugin->prefix() ), $this->classes );
			usort( $this->migrations, fn( Migration $a, Migration $b ) => version_compare( $a->version(), $b->version() ) );
		}
		return $this->migrations;
	}
}
