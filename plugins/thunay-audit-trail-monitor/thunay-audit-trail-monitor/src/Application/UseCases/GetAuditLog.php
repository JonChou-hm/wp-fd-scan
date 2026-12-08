<?php

declare(strict_types=1);

namespace ThunayAuditTrailMonitor\Application\UseCases;

use ThunayAuditTrailMonitor\Domain\Contracts\AuditLogRepositoryInterface;
use ThunayAuditTrailMonitor\Domain\Entities\AuditLog;

/**
 * Retrieves a single audit log entry.
 */
final class GetAuditLog {

	public function __construct(
		private readonly AuditLogRepositoryInterface $repository,
	) {
	}

	public function execute( int $id ): ?AuditLog {
		if ( $id <= 0 ) {
			return null;
		}

		return $this->repository->findById( $id );
	}
}
