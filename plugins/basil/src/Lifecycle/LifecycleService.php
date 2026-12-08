<?php
/**
 * Plugin activation, deactivation, and uninstall behavior.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Lifecycle;

use BasilCache\PageCache\CleanupController;
use BasilCache\Rules\RuleRepository;
use Closure;
use Throwable;

/**
 * Coordinates idempotent lifecycle operations across owned boundaries.
 */
final class LifecycleService {

	/**
	 * Create the lifecycle coordinator.
	 *
	 * @param RuleRepository    $rules   Versioned rule storage.
	 * @param CleanupController $cleanup Bounded maintenance coordination.
	 * @param SetupService      $setup   Owned runtime and configuration artifacts.
	 */
	public function __construct(
		private readonly RuleRepository $rules,
		private readonly CleanupController $cleanup,
		private readonly SetupService $setup
	) {
	}

	/**
	 * Initialize private state and maintenance without enabling page caching.
	 *
	 * @param bool $multisite Whether the installation is an unsupported multisite.
	 */
	public function activate( bool $multisite ): bool {
		if ( $multisite ) {
			return false;
		}

		try {
			$this->rules->initialize();
			$state_cleared = $this->cleanup->clear_state();
			$scheduled     = $this->cleanup->schedule();

			return $state_cleared && $scheduled;
		} catch ( Throwable ) {
			return false;
		}
	}

	/**
	 * Disable runtime caching while preserving every configured rule.
	 */
	public function deactivate(): bool {
		$unscheduled   = $this->safely( fn (): bool => $this->cleanup->unschedule() );
		$state_cleared = $this->safely( fn (): bool => $this->cleanup->clear_state() );
		$setup_removed = $this->safely( fn (): bool => $this->setup->disable() );

		return $unscheduled && $state_cleared && $setup_removed;
	}

	/**
	 * Remove runtime artifacts and all exact Basil-owned persistent options.
	 */
	public function uninstall(): bool {
		$runtime_removed = $this->deactivate();
		$rules_removed   = $this->safely( fn (): bool => $this->rules->remove_all() );

		return $runtime_removed && $rules_removed;
	}

	/**
	 * Run one cleanup boundary without preventing independent cleanup attempts.
	 *
	 * @param Closure $operation Zero-argument operation returning success.
	 * @phpstan-param Closure(): bool $operation
	 */
	private function safely( Closure $operation ): bool {
		try {
			return $operation();
		} catch ( Throwable ) {
			return false;
		}
	}
}
