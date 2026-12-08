<?php

namespace Neuroon\Connector\Lifecycle;

use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Container;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Transport\Scheduler;

defined( 'ABSPATH' ) || exit;

final class Lifecycle {
	private const HOOKS = array(
		'nrn_connector_deliver_fact',
		'nrn_connector_sync_consent',
		'nrn_connector_daily_reconciliation',
		'nrn_connector_refresh_capabilities',
		'nrn_connector_sweep',
		'nrn_connector_backfill_tick',
	);

	private $catalog;
	private $merchant;
	private $scheduler;
	private $cleaner;
	private $deactivating = array();

	public function __construct( PluginCatalog $catalog, MerchantSwitch $merchant, Scheduler $scheduler, Cleaner $cleaner ) {
		$this->catalog   = $catalog;
		$this->merchant  = $merchant;
		$this->scheduler = $scheduler;
		$this->cleaner   = $cleaner;
	}

	public static function deactivate( string $plugin_file ): void {
		Container::instance()->get( 'lifecycle' )->on_deactivate( $plugin_file );
	}

	public static function uninstall( string $plugin_file ): void {
		Container::instance()->get( 'lifecycle' )->on_uninstall( $plugin_file );
	}

	public function on_deactivate( string $plugin_file ): void {
		$own = Registry::slug_of( $plugin_file );
		if ( null !== $own ) {
			$this->deactivating[] = $own;
		}
		if ( array() !== $this->others( array_diff( $this->catalog->active(), $this->deactivating ), $plugin_file ) ) {
			return;
		}
		$this->unschedule();
	}

	public function on_uninstall( string $plugin_file ): void {
		if ( array() !== $this->others( $this->catalog->installed(), $plugin_file ) ) {
			return;
		}
		try {
			$this->revoke();
		} finally {
			try {
				$this->unschedule();
			} finally {
				$this->cleaner->wipe();
			}
		}
	}

	private function revoke(): void {
		if ( $this->merchant->has_pending_revocation() ) {
			$this->merchant->retry_pending_revocations();
		}
		if ( $this->merchant->is_on() || $this->merchant->has_pending_acceptance() ) {
			$this->merchant->revoke();
		}
	}

	private function unschedule(): void {
		foreach ( self::HOOKS as $hook ) {
			$this->scheduler->unschedule_all( $hook );
		}
	}

	private function others( array $slugs, string $plugin_file ): array {
		$own = Registry::slug_of( $plugin_file );
		return array_values(
			array_filter(
				$slugs,
				static function ( $slug ) use ( $own ) {
					return $slug !== $own;
				}
			)
		);
	}
}
