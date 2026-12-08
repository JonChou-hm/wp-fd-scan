<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Application\UseCases;

use ThunayAuditTrailMonitor\Application\Contracts\ClockInterface;
use ThunayAuditTrailMonitor\Application\DTOs\RecordAuditEventInput;
use ThunayAuditTrailMonitor\Application\Services\SensitiveDataFilter;
use ThunayAuditTrailMonitor\Domain\Contracts\AuditLogRepositoryInterface;
use ThunayAuditTrailMonitor\Domain\Entities\AuditLog;

/**
 * Records a single audit event.
 */
final class RecordAuditEvent {

	public function __construct(
		private readonly AuditLogRepositoryInterface $repository,
		private readonly ClockInterface $clock,
		private readonly SensitiveDataFilter $sensitiveDataFilter,
	) {
	}

	public function execute( RecordAuditEventInput $input ): AuditLog {
		$metadata               = $input->metadata;
		$metadata['actor_type'] = $input->actor->type()->value;
		$metadata               = $this->sensitiveDataFilter->filter( $metadata );

		$log = AuditLog::create(
			eventType: $input->eventType,
			actor: $input->actor,
			resourceType: $input->resourceType,
			resourceId: $input->resourceId,
			description: $input->description,
			metadata: $metadata,
			ipAddress: $input->ipAddress,
			userAgent: $input->userAgent,
			createdAt: $this->clock->now(),
		);

		$this->repository->save( $log );

		return $log;
	}
}
