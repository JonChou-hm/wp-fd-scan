<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor;

use ThunayAuditTrailMonitor\Application\Contracts\ClockInterface;
use ThunayAuditTrailMonitor\Application\Services\RoleChangeDetector;
use ThunayAuditTrailMonitor\Application\Services\SensitiveDataFilter;
use ThunayAuditTrailMonitor\Application\UseCases\DeleteExpiredAuditLogs;
use ThunayAuditTrailMonitor\Application\UseCases\ExportAuditLogs;
use ThunayAuditTrailMonitor\Application\UseCases\GetAuditLog;
use ThunayAuditTrailMonitor\Application\UseCases\RecordAuditEvent;
use ThunayAuditTrailMonitor\Application\UseCases\SearchAuditLogs;
use ThunayAuditTrailMonitor\Domain\Contracts\AuditLogRepositoryInterface;
use ThunayAuditTrailMonitor\Infrastructure\Cron\RetentionScheduler;
use ThunayAuditTrailMonitor\Infrastructure\Logging\ErrorLogger;
use ThunayAuditTrailMonitor\Infrastructure\Persistence\Database\AuditTableSchema;
use ThunayAuditTrailMonitor\Infrastructure\Persistence\WordPressAuditLogRepository;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Capabilities;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\RequestContext;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\RetentionSettings;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\WordPressClock;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\WordPressUserProvider;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\PluginHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\PostHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\PostMetaHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\RegistrationHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\RoleHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\TermHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\ThemeHooks;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks\UserHooks;
use ThunayAuditTrailMonitor\Presentation\Admin\AdminMenu;
use ThunayAuditTrailMonitor\Presentation\Admin\Controllers\AuditLogController;
use ThunayAuditTrailMonitor\Presentation\Admin\Controllers\SettingsController;
use ThunayAuditTrailMonitor\Presentation\Rest\AuditLogController as RestAuditLogController;
use ThunayAuditTrailMonitor\Shared\Container\Container;

/**
 * Composition root: builds the service container and wires the plugin together.
 */
final class Plugin {

	private static ?self $instance = null;

	private Container $container;

	private function __construct() {
		$this->container = new Container();
		$this->wire();
	}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function boot(): void {
		register_activation_hook( THUNAY_AUDIT_TRAIL_MONITOR_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( THUNAY_AUDIT_TRAIL_MONITOR_FILE, array( $this, 'deactivate' ) );

		$this->register();
		$this->scheduleUpgrades();
	}

	public function activate(): void {
		AuditTableSchema::createTable();
		Capabilities::install();
		$this->container->get( RetentionScheduler::class )->schedule();
	}

	public function deactivate(): void {
		$this->container->get( RetentionScheduler::class )->unschedule();
	}

	private function wire(): void {
		$c = $this->container;

		$c->set( ClockInterface::class, new WordPressClock() );
		$c->set( WordPressUserProvider::class, new WordPressUserProvider() );
		$c->set( RequestContext::class, new RequestContext() );
		$c->set( SensitiveDataFilter::class, new SensitiveDataFilter() );
		$c->set( RoleChangeDetector::class, new RoleChangeDetector() );
		$c->set( RetentionSettings::class, new RetentionSettings() );
		$c->set( ErrorLogger::class, new ErrorLogger() );
		$c->set( AuditLogRepositoryInterface::class, new WordPressAuditLogRepository() );

		$c->factory(
			RecordAuditEvent::class,
			static fn (): RecordAuditEvent => new RecordAuditEvent(
				$c->get( AuditLogRepositoryInterface::class ),
				$c->get( ClockInterface::class ),
				$c->get( SensitiveDataFilter::class ),
			)
		);

		$c->factory(
			SearchAuditLogs::class,
			static fn (): SearchAuditLogs => new SearchAuditLogs(
				$c->get( AuditLogRepositoryInterface::class ),
			)
		);

		$c->factory(
			GetAuditLog::class,
			static fn (): GetAuditLog => new GetAuditLog(
				$c->get( AuditLogRepositoryInterface::class ),
			)
		);

		$c->factory(
			ExportAuditLogs::class,
			static fn (): ExportAuditLogs => new ExportAuditLogs(
				$c->get( AuditLogRepositoryInterface::class ),
			)
		);

		$c->factory(
			DeleteExpiredAuditLogs::class,
			static fn (): DeleteExpiredAuditLogs => new DeleteExpiredAuditLogs(
				$c->get( AuditLogRepositoryInterface::class ),
				$c->get( ClockInterface::class ),
			)
		);

		$this->wireHooks( $c );
		$this->wireCron( $c );
		$this->wirePresentation( $c );
	}

	private function wireHooks( Container $c ): void {
		$hookFactory = static fn ( string $hookClass ): object => new $hookClass(
			$c->get( RecordAuditEvent::class ),
			$c->get( WordPressUserProvider::class ),
			$c->get( RequestContext::class ),
			$c->get( ErrorLogger::class ),
		);

		$c->factory( PostHooks::class, static fn (): PostHooks => $hookFactory( PostHooks::class ) );
		$c->factory( TermHooks::class, static fn (): TermHooks => $hookFactory( TermHooks::class ) );
		$c->factory( UserHooks::class, static fn (): UserHooks => $hookFactory( UserHooks::class ) );
		$c->factory( PluginHooks::class, static fn (): PluginHooks => $hookFactory( PluginHooks::class ) );
		$c->factory( ThemeHooks::class, static fn (): ThemeHooks => $hookFactory( ThemeHooks::class ) );
		$c->factory( PostMetaHooks::class, static fn (): PostMetaHooks => $hookFactory( PostMetaHooks::class ) );
		$c->factory( RegistrationHooks::class, static fn (): RegistrationHooks => $hookFactory( RegistrationHooks::class ) );
		$c->factory(
			RoleHooks::class,
			static fn (): RoleHooks => new RoleHooks(
				$c->get( RecordAuditEvent::class ),
				$c->get( WordPressUserProvider::class ),
				$c->get( RequestContext::class ),
				$c->get( ErrorLogger::class ),
				$c->get( RoleChangeDetector::class ),
			)
		);
	}

	private function wireCron( Container $c ): void {
		$c->factory(
			RetentionScheduler::class,
			static fn (): RetentionScheduler => new RetentionScheduler(
				$c->get( DeleteExpiredAuditLogs::class ),
				$c->get( RetentionSettings::class ),
				$c->get( ErrorLogger::class ),
			)
		);
	}

	private function wirePresentation( Container $c ): void {
		$c->factory(
			AuditLogController::class,
			static fn (): AuditLogController => new AuditLogController(
				$c->get( SearchAuditLogs::class ),
				$c->get( GetAuditLog::class ),
				$c->get( ExportAuditLogs::class ),
			)
		);

		$c->factory(
			SettingsController::class,
			static fn (): SettingsController => new SettingsController(
				$c->get( RetentionSettings::class ),
			)
		);

		$c->factory(
			AdminMenu::class,
			static fn (): AdminMenu => new AdminMenu(
				$c->get( AuditLogController::class ),
				$c->get( SettingsController::class ),
			)
		);

		$c->factory(
			RestAuditLogController::class,
			static fn (): RestAuditLogController => new RestAuditLogController(
				$c->get( SearchAuditLogs::class ),
				$c->get( GetAuditLog::class ),
			)
		);
	}

	private function register(): void {
		foreach ( array(
			PostHooks::class,
			TermHooks::class,
			UserHooks::class,
			PluginHooks::class,
			ThemeHooks::class,
			PostMetaHooks::class,
			RegistrationHooks::class,
			RoleHooks::class,
		) as $hookClass ) {
			$this->container->get( $hookClass )->register();
		}

		$this->container->get( RetentionScheduler::class )->register();
		$this->container->get( AdminMenu::class )->register();
		$this->container->get( RestAuditLogController::class )->register();
	}

	private function scheduleUpgrades(): void {
		add_action(
			'admin_init',
			static function (): void {
				AuditTableSchema::maybeUpgrade();
			}
		);
	}
}
