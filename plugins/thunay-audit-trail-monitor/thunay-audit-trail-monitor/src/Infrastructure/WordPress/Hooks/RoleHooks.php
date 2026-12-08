<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks;

use ThunayAuditTrailMonitor\Application\Services\RoleChangeDetector;
use ThunayAuditTrailMonitor\Application\UseCases\RecordAuditEvent;
use ThunayAuditTrailMonitor\Domain\ValueObjects\EventType;
use ThunayAuditTrailMonitor\Domain\ValueObjects\ResourceType;
use ThunayAuditTrailMonitor\Infrastructure\Logging\ErrorLogger;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\RequestContext;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\WordPressUserProvider;

/**
 * Audits changes to role definitions, including the built-in WordPress roles
 * and any custom role added by a plugin or theme.
 *
 * WordPress stores every role and its capabilities in the `{prefix}user_roles`
 * option, and WP_Roles::add_role(), remove_role(), add_cap() and remove_cap()
 * all persist through update_option(). Hooking updated_option therefore covers
 * role creation, capability edits and deletion without depending on a specific
 * role-management plugin.
 */
final class RoleHooks extends AbstractHook {

	public function __construct(
		RecordAuditEvent $recordAuditEvent,
		WordPressUserProvider $userProvider,
		RequestContext $requestContext,
		ErrorLogger $errorLogger,
		private readonly RoleChangeDetector $roleChangeDetector,
	) {
		parent::__construct( $recordAuditEvent, $userProvider, $requestContext, $errorLogger );
	}

	public function register(): void {
		add_action( 'updated_option', array( $this, 'onOptionUpdated' ), 10, 3 );
	}

	/**
	 * @param mixed $oldValue
	 * @param mixed $newValue
	 */
	public function onOptionUpdated( string $option, $oldValue, $newValue ): void {
		if ( ! $this->isRolesOption( $option ) ) {
			return;
		}

		if ( ! is_array( $oldValue ) || ! is_array( $newValue ) ) {
			return;
		}

		foreach ( $this->roleChangeDetector->detect( $oldValue, $newValue ) as $change ) {
			$this->recordChange( $change );
		}
	}

	private function isRolesOption( string $option ): bool {
		return wp_roles()->role_key === $option;
	}

	/**
	 * @param array{action: string, slug: string, name: string, capabilities: array<string, bool>, before: array<string, mixed>, after: array<string, mixed>} $change
	 */
	private function recordChange( array $change ): void {
		$label    = $change['name'] !== '' ? $change['name'] : $change['slug'];
		$metadata = array(
			'slug'         => $change['slug'],
			'name'         => $change['name'],
			'capabilities' => $change['capabilities'],
		);

		$eventType = match ( $change['action'] ) {
			RoleChangeDetector::ACTION_CREATED => EventType::ROLE_CREATED,
			RoleChangeDetector::ACTION_DELETED => EventType::ROLE_DELETED,
			default => EventType::ROLE_UPDATED,
		};

		$verb = match ( $change['action'] ) {
			RoleChangeDetector::ACTION_CREATED => 'created',
			RoleChangeDetector::ACTION_DELETED => 'deleted',
			default => 'updated',
		};

		if ( $change['action'] === RoleChangeDetector::ACTION_UPDATED ) {
			$metadata['before'] = $change['before'];
			$metadata['after']  = $change['after'];
		}

		$this->record(
			EventType::fromString( $eventType ),
			ResourceType::fromString( ResourceType::ROLE ),
			null,
			sprintf( 'Role "%s" (%s) %s.', $label, $change['slug'], $verb ),
			$metadata,
		);
	}
}
