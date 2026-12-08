<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Infrastructure\WordPress\Hooks;

use Throwable;
use ThunayAuditTrailMonitor\Application\DTOs\RecordAuditEventInput;
use ThunayAuditTrailMonitor\Application\UseCases\RecordAuditEvent;
use ThunayAuditTrailMonitor\Domain\Entities\Actor;
use ThunayAuditTrailMonitor\Domain\ValueObjects\EventType;
use ThunayAuditTrailMonitor\Domain\ValueObjects\ResourceType;
use ThunayAuditTrailMonitor\Infrastructure\Logging\ErrorLogger;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\RequestContext;
use ThunayAuditTrailMonitor\Infrastructure\WordPress\WordPressUserProvider;

/**
 * Base class for WordPress hook adapters: turns raw WordPress hooks into domain
 * events through the RecordAuditEvent use case.
 */
abstract class AbstractHook {

	public function __construct(
		protected readonly RecordAuditEvent $recordAuditEvent,
		protected readonly WordPressUserProvider $userProvider,
		protected readonly RequestContext $requestContext,
		protected readonly ErrorLogger $errorLogger,
	) {
	}

	abstract public function register(): void;

	/**
	 * @param array<string, mixed> $metadata
	 */
	protected function record(
		EventType $eventType,
		ResourceType $resourceType,
		?int $resourceId,
		string $description,
		array $metadata = array(),
		?Actor $actor = null,
	): void {
		try {
			$metadata['context'] = $this->requestContext->context();

			$this->recordAuditEvent->execute(
				new RecordAuditEventInput(
					eventType: $eventType,
					actor: $actor ?? $this->userProvider->currentActor(),
					resourceType: $resourceType,
					resourceId: $resourceId,
					description: $description,
					metadata: $metadata,
					ipAddress: $this->requestContext->ipAddress(),
					userAgent: $this->requestContext->userAgent(),
				)
			);
		} catch ( Throwable $throwable ) {
			// Observing must never break the request being observed.
			$this->errorLogger->error( $throwable->getMessage() );
		}
	}
}
